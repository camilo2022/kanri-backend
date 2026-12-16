<?php

namespace App\Services;

use App\Models\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Laravel\Ai\Models\Conversation;
use setasign\Fpdi\Fpdi;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Element\ElementBoolean;
use Smalot\PdfParser\Parser;

/**
 * Adjuntos del chat (imágenes, PDF y Excel/CSV). Se guardan una sola vez, en una carpeta privada (fuera de public) con la
 * forma `assistant/attachments/{user_id}/{conversation_id}/{AAAA-MM-DD Bogotá}/{uuid}.{ext}`, y viven `attachment_days`
 * días: la tarea diaria `assistant:clean-attachments` borra las carpetas de fecha vencidas. El job se los pasa a Claude
 * leyéndolos desde ahí y la pantalla los pide por un endpoint con sesión. No usan FileService ni la tabla `files`.
 * Los restos de `temp/assistant` (tablas ds_chat_* y chat_* huérfanos) los limpia `clean()`.
 */
class AssistantAttachmentService
{
    private const PREFIX = 'chat_';

    private const ROOT = 'assistant/attachments';

    private const SIDE = 1600;

    private const QUALITY = 85;

    private function tempDir(): string
    {
        return storage_path('app/temp/assistant');
    }

    private function root(): string
    {
        return storage_path('app/'.self::ROOT);
    }

    private function today(): string
    {
        return now(config('assistant_chat.timezone'))->format('Y-m-d');
    }

    /**
     * Guarda los adjuntos subidos y devuelve de cada uno su ruta absoluta y relativa a storage/app, el nombre original, el
     * tipo (image, pdf o excel) y sus datos (páginas, hojas, filas).
     *
     * `$prepared` trae, por posición de cada archivo de `$files`, lo que la validación de la petición ya averiguó (tipo real,
     * extensión real, páginas del PDF o texto convertido del Excel) para no volver a abrir el archivo.
     *
     * @param  array<int, UploadedFile>  $images
     * @param  array<int, UploadedFile>  $files
     * @param  array<int, array<string, mixed>>  $prepared
     * @return array<int, array{path: string, relative: string, name: string, size: int, kind: string, ext: string, pages: ?int}>
     */
    public function store(int $user_id, string $conversation_id, array $images, array $files = [], array $prepared = []): array
    {
        if (! $images && ! $files) {
            return [];
        }

        $folder = $this->root().DIRECTORY_SEPARATOR.$user_id.DIRECTORY_SEPARATOR.$conversation_id.DIRECTORY_SEPARATOR.$this->today();

        if (! is_dir($folder)) {
            mkdir($folder, 0775, true);
        }

        $stored = [];

        try {
            foreach ($images as $file) {
                $stored[] = $this->image($file, $folder);
            }

            foreach ($files as $index => $file) {
                $info = $prepared[$index] ?? $this->detect($file) ?? throw new \InvalidArgumentException("«{$file->getClientOriginalName()}» no es un archivo permitido (PDF, Excel o CSV).");

                $stored[] = $info['kind'] === 'pdf'
                    ? $this->move($file, $folder, 'pdf', 'pdf', $info['pages'] ?? null)
                    : $this->spreadsheet($file, $folder, $info);
            }
        } catch (\Throwable $e) {
            $this->delete($stored);

            throw $e;
        }

        return $stored;
    }

    /**
     * Las imágenes se guardan en WebP (máximo 1.600 px por lado, sin ampliar, calidad 85: en un pantallazo la letra pequeña
     * tiene que seguir legible). El GIF se deja como llegó para no perder la animación.
     */
    private function image(UploadedFile $file, string $folder): array
    {
        $extension = strtolower($file->extension() ?: 'png');

        if ($extension === 'gif') {
            return $this->move($file, $folder, 'image', 'gif');
        }

        [$width, $height] = @getimagesize($file->getRealPath()) ?: [0, 0];

        if ($width > File::MAX_IMAGE_SIDE || $height > File::MAX_IMAGE_SIDE) {
            throw new \InvalidArgumentException('La imagen es demasiado grande (máximo '.File::MAX_IMAGE_SIDE.' px por lado).');
        }

        $name = Str::uuid().'.webp';
        $path = $folder.DIRECTORY_SEPARATOR.$name;

        try {
            $image = (new ImageManager(new Driver()))->decodeBinary(file_get_contents($file->getRealPath()));
            $image->scaleDown(width: self::SIDE, height: self::SIDE);
            file_put_contents($path, $image->encodeUsingFormat(Format::WEBP, quality: self::QUALITY)->toString());
        } catch (\Throwable) {
            return $this->move($file, $folder, 'image', $extension);
        }

        return $this->item($path, $file->getClientOriginalName(), 'image');
    }

    /**
     * Qué es de verdad un archivo (PDF o Excel/CSV), por su contenido y no por su nombre: un `.xlsx` renombrado a `.pdf` es un
     * Excel. Un CSV solo se acepta si el contenido es texto Y la extensión declarada es `.csv` (así no entran `.txt`, `.json`
     * u otros archivos de texto). Devuelve null si no es nada de eso.
     *
     * @return array{kind: string, ext: string}|null
     */
    public function detect(UploadedFile $file): ?array
    {
        $handle = @fopen($file->getRealPath(), 'rb');

        if (! $handle) {
            return null;
        }

        $head = (string) fread($handle, 4096);
        fclose($handle);

        if (str_contains(substr($head, 0, 1024), '%PDF-')) {
            return ['kind' => 'pdf', 'ext' => 'pdf'];
        }

        if (str_starts_with($head, "PK\x03\x04")) {
            $zip = new \ZipArchive();
            $xlsx = $zip->open($file->getRealPath()) === true && $zip->locateName('xl/workbook.xml') !== false;
            $zip->close();

            return $xlsx ? ['kind' => 'excel', 'ext' => 'xlsx'] : null;
        }

        if (str_starts_with($head, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
            return ['kind' => 'excel', 'ext' => 'xls'];
        }

        if (strtolower($file->getClientOriginalExtension()) === 'csv' && $head !== '' && ! preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $head)) {
            return ['kind' => 'excel', 'ext' => 'csv'];
        }

        return null;
    }

    /**
     * Excel o CSV: se guarda el original (la pantalla lo muestra) y, junto a él, el texto que lee Claude (`<archivo>.txt`),
     * ya convertido en la validación de la petición para no abrir el archivo otra vez. Los datos de lo leído se anotan para
     * el registro de costos.
     */
    private function spreadsheet(UploadedFile $file, string $folder, array $info): array
    {
        $converted = $info['converted'] ?? app(AssistantSpreadsheetService::class)->convert($file->getRealPath(), $file->getClientOriginalName(), $info['ext']);
        $item = $this->move($file, $folder, 'excel', $info['ext']);
        file_put_contents($item['path'].'.txt', $converted['text']);

        return $item + ['sheets' => count($converted['sheets']), 'rows' => $converted['rows']];
    }

    /**
     * Texto que se le envía a Claude de un Excel o CSV guardado: el archivo `<archivo>.txt` que ya se escribió al guardar (misma
     * carpeta de fecha, así lo borra la limpieza diaria); si no está, se convierte de nuevo. Se envía como archivo y no en base64
     * porque el SDK guarda en la base de datos lo que recibe: un archivo guarda solo su ruta, un texto largo desbordaría la columna.
     */
    public function excelTextFile(array $item): string
    {
        $path = $item['path'].'.txt';

        if (! is_file($path)) {
            file_put_contents($path, app(AssistantSpreadsheetService::class)->convert($item['path'], $item['name'], $item['ext'] ?? null)['text']);
        }

        return $path;
    }

    private function move(UploadedFile $file, string $folder, string $kind, string $extension, ?int $pages = null): array
    {
        $name = Str::uuid().'.'.$extension;
        $file->move($folder, $name);

        return $this->item($folder.DIRECTORY_SEPARATOR.$name, $file->getClientOriginalName(), $kind, $pages);
    }

    private function item(string $path, string $original_name, string $kind, ?int $pages = null): array
    {
        return [
            'path' => $path,
            'relative' => str_replace('\\', '/', substr($path, strlen(storage_path('app')) + 1)),
            'name' => Str::limit($original_name, 120, ''),
            'size' => filesize($path),
            'kind' => $kind,
            'ext' => strtolower(pathinfo($path, PATHINFO_EXTENSION)),
            'pages' => $kind === 'pdf' ? ($pages ?? $this->pages($path)) : null,
        ];
    }

    /**
     * Páginas de un PDF, o null si no se pudo contar. FPDI no abre los PDF con referencias cruzadas comprimidas (Word, Chrome,
     * escáneres), así que el segundo intento los lee con smalot/pdfparser. Un null nunca debe tratarse como 0 páginas.
     */
    public function pages(string $path): ?int
    {
        try {
            return (new Fpdi())->setSourceFile($path) ?: null;
        } catch (\Throwable) {
        }

        try {
            return count((new Parser([], $this->parserConfig()))->parseFile($path)->getPages()) ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function parserConfig(): Config
    {
        $config = new Config();
        $config->setIgnoreEncryption(true);

        return $config;
    }

    /**
     * Indica si el PDF pide contraseña para abrirse (la API de Claude lo rechaza). Los PDF con solo restricciones (copiar,
     * imprimir) se abren con la contraseña vacía y la API los acepta, así que no cuentan. Se comprueba la contraseña vacía
     * contra /U como indica la especificación (revisiones 2 a 4, RC4 y AES de 128 bits). Si no se puede comprobar (AES de
     * 256 bits o estructura rara) devuelve false y el error de la API se traduce en `AssistantChatService::apiError`.
     */
    public function needsPassword(string $path): bool
    {
        $raw = (string) @file_get_contents($path);

        if (! str_contains($raw, '/Encrypt')) {
            return false;
        }

        try {
            $encrypt = (new Parser([], $this->parserConfig()))->parseContent($raw)->getTrailer()->get('Encrypt');
            $revision = (int) $encrypt->get('R')->getContent();

            if (! in_array($revision, [2, 3, 4], true) || ! preg_match('/\/ID\s*\[\s*<([0-9a-fA-F]+)>/', $raw, $id)) {
                return false;
            }

            $user = $encrypt->get('U')->getContent();
            $length = $revision === 2 ? 5 : intdiv((int) ($encrypt->get('Length')->getContent() ?: 40), 8);
            $pad = hex2bin('28BF4E5E4E758A4164004E56FFFA01082E2E00B6D0683E802F0CA9FE6453697A');
            $first_id = hex2bin($id[1]);
            $metadata = $encrypt->get('EncryptMetadata');
            $without_metadata = $revision >= 4 && $metadata instanceof ElementBoolean && $metadata->getContent() === false;

            $hash = md5($pad.substr($encrypt->get('O')->getContent(), 0, 32).pack('V', (int) $encrypt->get('P')->getContent() & 0xFFFFFFFF).$first_id.($without_metadata ? "\xFF\xFF\xFF\xFF" : ''), true);

            for ($i = 0; $revision >= 3 && $i < 50; $i++) {
                $hash = md5(substr($hash, 0, $length), true);
            }

            $key = substr($hash, 0, $length);

            if ($revision === 2) {
                return $this->rc4($key, $pad) !== $user;
            }

            $check = $this->rc4($key, md5($pad.$first_id, true));

            for ($i = 1; $i <= 19; $i++) {
                $check = $this->rc4(implode('', array_map(fn (string $byte) => chr(ord($byte) ^ $i), str_split($key))), $check);
            }

            return substr($check, 0, 16) !== substr($user, 0, 16);
        } catch (\Throwable) {
            return false;
        }
    }

    private function rc4(string $key, string $data): string
    {
        $state = range(0, 255);
        $j = 0;
        $length = strlen($key);

        for ($i = 0; $i < 256; $i++) {
            $j = ($j + $state[$i] + ord($key[$i % $length])) & 255;
            [$state[$i], $state[$j]] = [$state[$j], $state[$i]];
        }

        $i = $j = 0;
        $out = '';

        for ($k = 0, $size = strlen($data); $k < $size; $k++) {
            $i = ($i + 1) & 255;
            $j = ($j + $state[$i]) & 255;
            [$state[$i], $state[$j]] = [$state[$j], $state[$i]];
            $out .= $data[$k] ^ chr($state[($state[$i] + $state[$j]) & 255]);
        }

        return $out;
    }

    public function passwordMessage(string $name): string
    {
        return "«{$name}» está protegido con contraseña. Quítale la protección (o ábrelo e imprímelo como un PDF nuevo) y vuelve a enviarlo.";
    }

    /**
     * Revisa que los adjuntos ya guardados no superen el total de MB ni de páginas, y que cada PDF se haya podido contar.
     * Devuelve el mensaje de error para la persona, o null si todo está dentro de los límites.
     *
     * @param  array<int, array{name: string, kind: string, size: int, pages?: int|null}>  $items
     */
    public function limitsError(array $items): ?string
    {
        $pages = 0;

        foreach ($items as $item) {
            if ($item['kind'] !== 'pdf') {
                continue;
            }

            if ($this->needsPassword($item['path'])) {
                return $this->passwordMessage($item['name']);
            }

            if (! ($item['pages'] ?? null)) {
                return $this->unreadableMessage($item['name']);
            }

            $pages += $item['pages'];
        }

        if ($pages > config('assistant_chat.pdf_max_pages')) {
            return "Los PDF suman {$pages} páginas y el máximo es ".config('assistant_chat.pdf_max_pages').' por mensaje.';
        }

        if (array_sum(array_column($items, 'size')) > config('assistant_chat.attachment_max_total_kb') * 1024) {
            return $this->totalMessage();
        }

        return null;
    }

    public function unreadableMessage(string $name): string
    {
        return "No pude leer cuántas páginas tiene «{$name}». Ábrelo y vuelve a guardarlo como PDF (Imprimir → Guardar como PDF), o envía solo las páginas que necesitas.";
    }

    public function totalMessage(): string
    {
        return 'Los adjuntos suman más de '.(config('assistant_chat.attachment_max_total_kb') / 1024).' MB por mensaje. Envía menos archivos o más livianos.';
    }

    /**
     * Cambia lo que `laravel/ai` guardó del mensaje de la persona (ruta absoluta o el archivo entero en base64) por una
     * referencia corta: tipo, nombre original y ruta relativa a storage/app. Así el mensaje apunta al archivo guardado.
     *
     * @param  array<int, array{relative: string, name: string, kind: string}>  $items
     */
    public function link(string $conversation_id, array $items): void
    {
        if (! $items) {
            return;
        }

        $normalize = fn (?string $path) => str_replace('\\', '/', (string) $path);
        $paths = collect($items)->flatMap(fn (array $item) => [$normalize($item['path']), $normalize($item['path']).'.txt'])->all();

        $message = Conversation::query()->find($conversation_id)?->messages()
            ->where('role', 'user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->first(fn ($candidate) => collect($candidate->attachments ?: [])->contains(fn ($saved) => in_array($normalize($saved['path'] ?? null), $paths, true)));

        if (! $message) {
            return;
        }

        $message->attachments = collect($items)
            ->map(fn (array $item) => [
                'type' => $item['kind'] === 'image' ? 'local-image' : 'local-document',
                'name' => $item['name'],
                'path' => $item['relative'],
                'mime' => null,
                'kind' => $item['kind'],
                'ext' => $item['ext'] ?? strtolower(pathinfo($item['relative'], PATHINFO_EXTENSION)),
            ])
            ->values()
            ->all();
        $message->save();
    }

    /**
     * Archivo guardado de un adjunto del mensaje de una persona, o null si ya se borró o la ruta no le pertenece.
     */
    public function resolve(int $user_id, string $conversation_id, ?string $relative): ?string
    {
        if (! $relative || str_contains($relative, '..')) {
            return null;
        }

        $prefix = self::ROOT.'/'.$user_id.'/'.$conversation_id.'/';
        $relative = str_replace('\\', '/', $relative);

        if (! str_starts_with($relative, $prefix)) {
            return null;
        }

        $path = storage_path('app/'.$relative);

        return is_file($path) ? $path : null;
    }

    /**
     * Hasta qué fecha (Bogotá) se puede ver un adjunto guardado, según la carpeta de fecha de su ruta.
     */
    public function availableUntil(?string $relative): ?string
    {
        if (! $relative || ! preg_match('#/(\d{4}-\d{2}-\d{2})/[^/]+$#', $relative, $match)) {
            return null;
        }

        return Carbon::parse($match[1], config('assistant_chat.timezone'))->addDays(config('assistant_chat.attachment_days'))->format('Y-m-d');
    }

    /**
     * @param  array<int, array{path: string}>  $items
     */
    public function delete(array $items): void
    {
        foreach ($items as $item) {
            foreach ([$item['path'], $item['path'].'.txt'] as $file) {
                is_file($file) && @unlink($file);
            }
        }
    }

    /**
     * Borra los adjuntos guardados de una conversación (para cuando exista el borrado de conversaciones).
     */
    public function purgeConversation(int $user_id, string $conversation_id): void
    {
        $this->removeFolder($this->root().DIRECTORY_SEPARATOR.$user_id.DIRECTORY_SEPARATOR.$conversation_id);
    }

    /**
     * Borra las carpetas de fecha con más de `attachment_days` días (fecha < hoy − días) y las carpetas de conversación y de
     * usuario que quedan vacías. Mira el nombre de la carpeta, no cada archivo.
     *
     * @return array{deleted_mb: float, stored_mb: float}
     */
    public function purgeExpired(): array
    {
        $limit = now(config('assistant_chat.timezone'))->subDays(config('assistant_chat.attachment_days'))->format('Y-m-d');
        $deleted = 0;

        foreach (glob($this->root().'/*/*/*', GLOB_ONLYDIR) ?: [] as $day) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', basename($day)) && basename($day) < $limit) {
                $deleted += $this->removeFolder($day);
            }
        }

        foreach (array_merge(glob($this->root().'/*/*', GLOB_ONLYDIR) ?: [], glob($this->root().'/*', GLOB_ONLYDIR) ?: []) as $folder) {
            if (! (glob($folder.'/*') ?: [])) {
                @rmdir($folder);
            }
        }

        return [
            'deleted_mb' => round($deleted / 1048576, 2),
            'stored_mb' => round($this->size($this->root()) / 1048576, 2),
        ];
    }

    private function removeFolder(string $folder): int
    {
        if (! is_dir($folder)) {
            return 0;
        }

        $bytes = $this->size($folder);

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
            $entry->isDir() ? @rmdir($entry->getPathname()) : @unlink($entry->getPathname());
        }

        @rmdir($folder);

        return $bytes;
    }

    private function size(string $folder): int
    {
        if (! is_dir($folder)) {
            return 0;
        }

        $bytes = 0;

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS)) as $entry) {
            $bytes += $entry->getSize();
        }

        return $bytes;
    }

    /**
     * Red de seguridad por hora: borra de `temp/assistant` las tablas del chat (ds_chat_*) y los restos chat_* con más de
     * `temp_clean_minutes`. No toca los adjuntos guardados ni los ds_* con nombre aleatorio del MCP.
     */
    public function clean(): int
    {
        $limit = now()->subMinutes(config('assistant_chat.temp_clean_minutes'))->getTimestamp();
        $deleted = 0;

        foreach (array_merge(glob($this->tempDir().'/'.self::PREFIX.'*') ?: [], glob($this->tempDir().'/ds_chat_*') ?: []) as $file) {
            if (is_file($file) && filemtime($file) < $limit && @unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }
}

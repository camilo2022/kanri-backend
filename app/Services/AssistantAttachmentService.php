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
     * @param  array<int, UploadedFile>  $images
     * @param  array<int, UploadedFile>  $files
     * @return array<int, array{path: string, relative: string, name: string, size: int, kind: string, pages: ?int}>
     */
    public function store(int $user_id, string $conversation_id, array $images, array $files = []): array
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

            foreach ($files as $file) {
                $stored[] = strtolower($file->getClientOriginalExtension()) === 'pdf'
                    ? $this->move($file, $folder, 'pdf', 'pdf')
                    : $this->spreadsheet($file, $folder);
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
     * Excel o CSV: se guarda el original (la pantalla lo muestra). El texto que lee Claude se arma al enviar el turno
     * (`excelText`) y los datos de lo leído se anotan aquí para el registro de costos.
     */
    private function spreadsheet(UploadedFile $file, string $folder): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $converted = app(AssistantSpreadsheetService::class)->convert($file->getRealPath(), $file->getClientOriginalName());
        $item = $this->move($file, $folder, 'excel', $extension);

        return $item + ['sheets' => count($converted['sheets']), 'rows' => $converted['rows']];
    }

    /**
     * Texto que se le envía a Claude de un Excel o CSV guardado: se escribe junto al original (misma carpeta de fecha, así
     * lo borra la limpieza diaria) y se devuelve su ruta. Se envía como archivo y no en base64 porque el SDK guarda en la
     * base de datos lo que recibe: un archivo guarda solo su ruta, un texto largo desbordaría la columna.
     */
    public function excelTextFile(array $item): string
    {
        $path = $item['path'].'.txt';
        file_put_contents($path, app(AssistantSpreadsheetService::class)->convert($item['path'], $item['name'])['text']);

        return $path;
    }

    private function move(UploadedFile $file, string $folder, string $kind, string $extension): array
    {
        $name = Str::uuid().'.'.$extension;
        $file->move($folder, $name);

        return $this->item($folder.DIRECTORY_SEPARATOR.$name, $file->getClientOriginalName(), $kind);
    }

    private function item(string $path, string $original_name, string $kind): array
    {
        return [
            'path' => $path,
            'relative' => str_replace('\\', '/', substr($path, strlen(storage_path('app')) + 1)),
            'name' => Str::limit($original_name, 120, ''),
            'size' => filesize($path),
            'kind' => $kind,
            'pages' => $kind === 'pdf' ? $this->pages($path) : null,
        ];
    }

    /**
     * Páginas de un PDF, o null si no se pudo contar (por ejemplo, formatos con referencias cruzadas comprimidas).
     */
    public function pages(string $path): ?int
    {
        try {
            return (new Fpdi())->setSourceFile($path);
        } catch (\Throwable) {
            $raw = (string) @file_get_contents($path);
            $count = preg_match_all('/\/Type\s*\/Page(?![s\w])/', $raw);

            return $count ?: null;
        }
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

        $message = Conversation::query()->find($conversation_id)?->messages()
            ->where('role', 'user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if (! $message) {
            return;
        }

        $message->attachments = collect($items)
            ->map(fn (array $item) => [
                'type' => $item['kind'] === 'image' ? 'local-image' : 'local-document',
                'name' => $item['name'],
                'path' => $item['relative'],
                'mime' => null,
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
            if (is_file($item['path'])) {
                @unlink($item['path']);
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

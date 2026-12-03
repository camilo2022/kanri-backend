<?php

namespace App\Services;

use App\Jobs\SendNotification;
use App\Models\Area;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\NotificationType;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Process;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;
use DOMXPath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class NotificationService
{
    public const RECIPIENT_MODELS = [
        Permission::class,
        Role::class,
        Area::class,
        Position::class,
        Employee::class,
        Process::class,
    ];

    public const OPERATORS = ['filled', 'empty', 'equals', 'not_equals'];

    private const ALLOWED_TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li', 'span', 'h2', 'h3'];

    private const REMOVED_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'link', 'meta', 'svg', 'math', 'form', 'input', 'button', 'textarea', 'select'];

    private const DATE_FORMATS = [
        'DD/MM/YYYY' => 'd/m/Y',
        'DD-MM-YYYY' => 'd-m-Y',
        'YYYY-MM-DD' => 'Y-m-d',
        'DD/MM/YY' => 'd/m/y',
        'DD MMM YYYY' => 'd M Y',
        'D de MMMM de YYYY' => 'j \d\e F \d\e Y',
    ];

    private const DATETIME_FORMATS = [
        'DD/MM/YYYY HH:mm' => 'd/m/Y H:i',
        'DD-MM-YYYY HH:mm' => 'd-m-Y H:i',
        'DD/MM/YYYY hh:mm A' => 'd/m/Y h:i A',
        'YYYY-MM-DD HH:mm' => 'Y-m-d H:i',
        'HH:mm' => 'H:i',
    ];

    private const FORMAT_LABELS = [
        'DD/MM/YYYY' => 'Día/mes/año',
        'DD-MM-YYYY' => 'Día-mes-año',
        'YYYY-MM-DD' => 'Año-mes-día',
        'DD/MM/YY' => 'Día/mes/AA',
        'DD MMM YYYY' => 'Día mes (abreviado) año',
        'D de MMMM de YYYY' => 'Día de mes de año',
        'DD/MM/YYYY HH:mm' => 'Día/mes/año hora:minutos',
        'DD-MM-YYYY HH:mm' => 'Día-mes-año hora:minutos',
        'DD/MM/YYYY hh:mm A' => 'Día/mes/año hora:minutos AM/PM',
        'YYYY-MM-DD HH:mm' => 'Año-mes-día hora:minutos',
        'HH:mm' => 'Hora:minutos',
        '#.##0' => 'Miles con punto',
        '#.##0,0' => 'Miles con punto y 1 decimal',
        '#.##0,00' => 'Miles con punto y 2 decimales',
        '###0' => 'Sin separador de miles',
        '0,00' => '2 decimales sin miles',
        '#,##0.00' => 'Miles con coma y 2 decimales',
    ];

    private const ENTITY_FORMATS = [
        'name' => 'Nombre',
        'description' => 'Descripción',
        'code' => 'Código',
        'code_name' => 'Código y nombre',
        'code_description' => 'Código y descripción',
        'name_description' => 'Nombre y descripción',
    ];

    private const NUMBER_FORMATS = [
        '#.##0' => [0, ',', '.'],
        '#.##0,0' => [1, ',', '.'],
        '#.##0,00' => [2, ',', '.'],
        '###0' => [0, ',', ''],
        '0,00' => [2, ',', ''],
        '#,##0.00' => [2, '.', ','],
    ];

    /**
     * Única puerta de entrada de las notificaciones: busca el tipo, resuelve quién la recibe, arma el mensaje con la
     * plantilla del tipo, guarda una fila por destinatario y manda cada una a la cola.
     *
     * $context trae los registros del evento con los nombres que usan las variables del tipo (settings.variables):
     * 'technical_sheet', 'production_order', 'process', 'subprocess', 'operation', 'user' (quien hace la acción),
     * 'movement' y 'notice', cada uno como modelo o arreglo. Los ids de 'process', 'subprocess' y 'operation' sirven
     * además para los destinatarios que exigen el proceso del evento.
     * $options: 'model' (registro de origen), 'path' (pantalla a la que lleva) y 'once_per_day' (no repite el aviso a
     * la misma persona por el mismo registro en el mismo día).
     */
    public function notificar(string $key, array $context, array $options = []): Collection
    {
        $notification_type = NotificationType::key($key)->first();

        if (! $notification_type || blank($notification_type->settings->title ?? null) || blank($notification_type->settings->message ?? null)) {
            return collect();
        }

        $context = $this->completeContext($context);
        $message = $this->render($notification_type, $context);
        $model = $options['model'] ?? null;
        $notifications = collect();

        foreach ($this->recipients($notification_type, $context) as $user) {
            if (($options['once_per_day'] ?? false) && $model && $this->alreadyNotifiedToday($notification_type, $user, $model)) {
                continue;
            }

            $notification = new Notification;
            $notification->notification_type_id = $notification_type->id;
            $notification->user_id = $user->id;
            $notification->title = $notification_type->settings->title;
            $notification->message = $message;
            $notification->path = $options['path'] ?? null;
            $notification->model_type = $model ? $model::class : null;
            $notification->model_id = $model?->getKey();
            $notification->status = Notification::PENDING;
            $notification->save();

            SendNotification::dispatch($notification->id);

            $notifications->push($notification);
        }

        return $notifications;
    }

    /**
     * Une a quienes resuelve cada destinatario de settings.recipients: un modelo (permiso, rol, área, cargo, empleado o
     * proceso) con los registros elegidos. Un destinatario con `by_process` solo alcanza a quienes además tienen el
     * proceso, subproceso u operación del evento; los demás no tienen esa condición.
     */
    public function recipients(NotificationType $notification_type, array $context): Collection
    {
        $users = collect();

        foreach ($notification_type->settings->recipients ?? [] as $recipient) {
            $ids = array_values((array) ($recipient->model_ids ?? []));

            if ($ids === []) {
                continue;
            }

            $query = User::query();

            match ($recipient->model_type) {
                Permission::class => $query->whereHas('permissions', fn ($permission) => $permission->whereIn('permissions.id', $ids)),
                Role::class => $query->whereHas('roles', fn ($role) => $role->whereIn('roles.id', $ids)),
                Employee::class => $query->whereIn('users.employee_id', $ids),
                Position::class => $query->whereHas('employee', fn ($employee) => $employee->whereIn('position_id', $ids)),
                Area::class => $query->whereHas('employee', fn ($employee) => $employee->whereHas('position', fn ($position) => $position->whereHas('area', fn ($area) => $area->whereIn('subitems.id', $ids)))),
                Process::class => $query->whereHas('processes', fn ($process) => $process->whereIn('subitems.id', $ids)),
                default => $query->whereRaw('1 = 0'),
            };

            if ($recipient->by_process ?? false) {
                if (! $this->filterByProcess($query, $context)) {
                    continue;
                }
            }

            $users = $users->merge($query->get());
        }

        return $users->unique('id')->values();
    }

    /**
     * Opciones de formato de cada tipo de dato, con su nombre descriptivo (día/mes/año…) para mostrarlo en el globo de formato.
     */
    public static function formats(): array
    {
        $label = fn ($format) => ['value' => $format, 'label' => self::FORMAT_LABELS[$format] ?? $format];

        return [
            'date' => collect(array_keys(self::DATE_FORMATS))->map($label)->all(),
            'datetime' => collect(array_keys(self::DATETIME_FORMATS))->map($label)->all(),
            'entity' => collect(self::ENTITY_FORMATS)->map(fn ($label, $format) => ['value' => $format, 'label' => $label])->values()->all(),
            'number' => collect(array_keys(self::NUMBER_FORMATS))->map($label)->all(),
        ];
    }

    /**
     * Deja solo las etiquetas y estilos que produce el editor de mensajes (negrita, cursiva, subrayado, listas, tamaño,
     * color, alineación, variables con su formato y textos condicionales); todo lo demás se elimina antes de guardar.
     */
    public function clean(string $html): string
    {
        [$document, $root] = $this->load($html);

        $this->cleanChildren($root);

        return $this->export($document, $root);
    }

    private function filterByProcess($query, array $context): bool
    {
        $process_id = data_get($context, 'process.id');
        $subprocess_id = data_get($context, 'subprocess.id');
        $operation_id = data_get($context, 'operation.id');

        if (! $process_id && ! $subprocess_id && ! $operation_id) {
            return false;
        }

        $query->where(function ($users) use ($process_id, $subprocess_id, $operation_id) {
            if ($process_id) {
                $users->orWhereHas('processes', fn ($process) => $process->where('subitems.id', $process_id));
            }
            if ($subprocess_id) {
                $users->orWhereHas('subprocesses', fn ($subprocess) => $subprocess->where('subitems.id', $subprocess_id));
            }
            if ($operation_id) {
                $users->orWhereHas('operations', fn ($operation) => $operation->where('subitems.id', $operation_id));
            }
        });

        return true;
    }

    private function completeContext(array $context): array
    {
        $production_order = $context['production_order'] ?? null;

        if ($production_order && ! isset($context['technical_sheet'])) {
            $context['technical_sheet'] = $production_order->technical_sheet;
        }

        return $context;
    }

    private function render(NotificationType $notification_type, array $context): string
    {
        [$document, $root] = $this->load($notification_type->settings->message);

        $fields = $this->fields($notification_type);

        foreach (iterator_to_array((new DOMXPath($document))->query('//*[@data-variable]')) as $chip) {
            $field = $fields[$chip->getAttribute('data-variable')] ?? null;
            $value = $field ? $this->formatValue(data_get($context, $field['field']), $field['type'], $chip->getAttribute('data-format') ?: null) : '';

            $chip->parentNode->replaceChild($document->createTextNode($value), $chip);
        }

        return $this->export($document, $root);
    }

    private function fields(NotificationType $notification_type): array
    {
        $fields = [];

        foreach ($notification_type->settings->variables ?? [] as $tab) {
            foreach ($tab->groups ?? [] as $group) {
                foreach ($group->fields ?? [] as $field) {
                    $path = array_filter([$tab->path ?? '', $group->path ?? '', $field->field], fn ($segment) => $segment !== '');

                    $fields[$field->key] = ['field' => implode('.', $path), 'type' => $field->type ?? 'text'];
                }
            }
        }

        return $fields;
    }

    private function formatEntity(mixed $value, ?string $format): string
    {
        $name = trim((string) data_get($value, 'name'));
        $description = trim((string) data_get($value, 'description'));
        $code = trim((string) data_get($value, 'settings.code'));

        return match ($format) {
            'description' => $description,
            'code' => $code,
            'code_name' => collect([$code, $name])->filter()->unique()->join(' - '),
            'code_description' => collect([$code, $description])->filter()->unique()->join(' - '),
            'name_description' => collect([$name, $description])->filter()->unique()->join(' - '),
            default => $name,
        };
    }

    private function formatValue(mixed $value, string $type, ?string $format): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            if ($type === 'entity') {
                return $this->formatEntity($value, $format);
            }

            if (in_array($type, ['date', 'datetime'], true)) {
                $formats = $type === 'date' ? self::DATE_FORMATS : self::DATETIME_FORMATS;
                $date = $value instanceof CarbonInterface ? $value : Carbon::parse($value);

                return $date->copy()->locale('es')->translatedFormat($formats[$format] ?? array_values($formats)[0]);
            }

            if ($type === 'number' && $format && isset(self::NUMBER_FORMATS[$format]) && is_numeric($value)) {
                [$decimals, $decimal_separator, $thousands_separator] = self::NUMBER_FORMATS[$format];

                return number_format((float) $value, $decimals, $decimal_separator, $thousands_separator);
            }
        } catch (\Throwable) {
            return (string) $value;
        }

        return match (true) {
            $value instanceof CarbonInterface => $value->format('d/m/Y'),
            is_array($value) || $value instanceof Collection => collect($value)->map(fn ($item) => $this->formatValue($item, 'text', null))->filter()->join(', '),
            is_scalar($value) || $value instanceof \Stringable => (string) $value,
            default => '',
        };
    }

    private function load(string $html): array
    {
        $document = new DOMDocument('1.0', 'UTF-8');

        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"?><div id="notification-root">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        return [$document, $document->getElementById('notification-root')];
    }

    private function export(DOMDocument $document, DOMElement $root): string
    {
        $html = '';

        foreach ($root->childNodes as $child) {
            $html .= $document->saveHTML($child);
        }

        return $html;
    }

    private function cleanChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof DOMText) {
                continue;
            }

            if (! $node instanceof DOMElement || in_array(strtolower($node->tagName), self::REMOVED_TAGS, true)) {
                $parent->removeChild($node);

                continue;
            }

            $this->cleanChildren($node);

            if (! in_array(strtolower($node->tagName), self::ALLOWED_TAGS, true)) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);

                continue;
            }

            $this->cleanAttributes($node);
        }
    }

    private function cleanAttributes(DOMElement $element): void
    {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = $attribute->name;
            $value = $attribute->value;
            $is_span = $element->tagName === 'span';

            $allowed = match ($name) {
                'data-variable' => $is_span && preg_match('/^[a-z0-9_]+$/', $value) === 1,
                'data-format' => $is_span && preg_match('/^[A-Za-z0-9_ #\/\-:.,]{1,40}$/', $value) === 1,
                'class' => $is_span && $value === 'var-chip',
                'style' => $this->cleanStyle($value) !== '',
                default => false,
            };

            if (! $allowed) {
                $element->removeAttribute($name);

                continue;
            }

            if ($name === 'style') {
                $element->setAttribute('style', $this->cleanStyle($value));
            }
        }
    }

    private function cleanStyle(string $style): string
    {
        $rules = [
            'font-size' => '/^\d{1,3}(\.\d+)?(px|pt|em|rem|%)$/',
            'color' => '/^(#[0-9a-f]{3,8}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*[01]?(\.\d+)?\s*)?\)|[a-z]+)$/i',
            'text-align' => '/^(left|center|right|justify)$/',
        ];

        $clean = [];

        foreach (explode(';', $style) as $declaration) {
            [$property, $value] = array_pad(array_map('trim', explode(':', $declaration, 2)), 2, '');
            $property = strtolower($property);

            if (isset($rules[$property]) && preg_match($rules[$property], $value) === 1) {
                $clean[] = $property.': '.$value;
            }
        }

        return implode('; ', $clean);
    }

    private function alreadyNotifiedToday(NotificationType $notification_type, User $user, Model $model): bool
    {
        return Notification::where('notification_type_id', $notification_type->id)
            ->where('user_id', $user->id)
            ->where('model_type', $model::class)
            ->where('model_id', $model->getKey())
            ->whereDate('created_at', today())
            ->exists();
    }
}

<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Convierte los valores de una auditoría en lo que lee una persona: el nombre de cada campo sale del comentario de su
 * columna y los valores se traducen (identificadores, fechas, sí o no). Lo que no es columna (relaciones y datos dentro
 * de `settings`) no tiene comentario, por eso sus nombres están aquí.
 *
 * Solo se usa al consultar las auditorías; no cambia lo que se guarda.
 */
class AuditChanges
{
    private const UNNAMED = 'Dato sin nombre';

    private const CHANGED = 'Modificada';

    private const SECRET = 'Cambiada';

    /** No le dicen nada a quien revisa el historial. */
    private const HIDDEN = ['uuid', 'item_id', 'guard_name', 'metadata', 'model_type', 'remember_token'];

    private const SECRETS = ['password', 'remember_token'];

    /** Campos que no son columna de su tabla: relaciones que se asocian o sincronizan. */
    public const FIELD_LABELS = [
        'after_processes' => 'Procesos siguientes',
        'after_subprocesses' => 'Subprocesos siguientes',
        'colors' => 'Colores',
        'date' => 'Fecha',
        'document_type' => 'Tipo de documento',
        'provider' => 'Proveedor',
        'fabric_id' => 'Tela',
        'file_type' => 'Tipo de archivo',
        'group' => 'Grupo',
        'model_id' => 'Registro asociado',
        'permissions' => 'Permisos',
        'person_type' => 'Tipo de persona',
        'pieces' => 'Piezas',
        'process' => 'Proceso',
        'processes' => 'Procesos',
        'roles' => 'Roles',
        'rolls' => 'Rollos',
        'settings' => 'Configuraciones',
        'sizes' => 'Tallas',
        'operations' => 'Operaciones',
        'subprocesses' => 'Subprocesos',
        'stop_type' => 'Tipo de parada',
        'subprocess' => 'Subproceso',
        'supplier_type' => 'Tipo de proveedor',
        'supplies' => 'Insumos',
        'supply_type' => 'Tipo de insumo',
        'technical_sheet_relation' => 'Ficha técnica relacionada',
        'technical_sheets' => 'Fichas técnicas',
        'typology' => 'Tipología',
        'variants' => 'Variantes',
    ];

    /** Datos dentro de `settings`. */
    public const SETTINGS_LABELS = [
        'any_workstation' => 'Cualquier puesto de trabajo',
        'available_minutes' => 'Minutos disponibles',
        'base_time' => 'Tiempo base',
        'capacities' => 'Capacidades',
        'capacity' => 'Capacidad',
        'code' => 'Código',
        'color' => 'Color',
        'current_run' => 'Corrida actual',
        'curve_row' => 'Fila de la curva',
        'date' => 'Fecha',
        'dead_minutes' => 'Minutos muertos',
        'duration_minutes' => 'Duración',
        'efficiency' => 'Eficiencia',
        'end' => 'Fin',
        'end_date' => 'Fecha de fin',
        'finished_at' => 'Hora de finalización',
        'finished_product' => 'Producto terminado',
        'goal_hour' => 'Meta por hora',
        'has_account_bank' => 'Tiene cuenta bancaria',
        'has_data_bank' => 'Pide datos bancarios',
        'has_data_person' => 'Pide datos de persona',
        'has_defined_time_range' => 'Tiene rango de tiempo definido',
        'has_person' => 'Tiene persona',
        'has_supplies' => 'Tiene insumos',
        'has_variants' => 'Tiene variantes',
        'heigth' => 'Alto',
        'in_production_order' => 'Pertenece a la orden de producción',
        'in_productivity' => 'Mide productividad',
        'in_technical_sheet' => 'Pertenece a la ficha técnica',
        'meters' => 'Metros',
        'minutes' => 'Minutos',
        'next_conditions' => 'Condiciones para continuar',
        'only_after_previous' => 'Solo después del anterior',
        'operation_flow' => 'Orden de las operaciones',
        'operations' => 'Operaciones',
        'paragraph' => 'Texto explicativo',
        'people' => 'Personas',
        'priority_checks' => 'Controles de prioridad',
        'produced' => 'Producidas',
        'productivity_measurement' => 'Medición de productividad',
        'quantity' => 'Cantidad',
        'range_time' => 'Rango de tiempo',
        'reprocesses' => 'Reprocesos',
        'rolls' => 'Rollos',
        'rule_id' => 'Regla',
        'sale' => 'Venta',
        'scanned_at' => 'Hora de escaneo',
        'schedule_units' => 'Unidades al programar',
        'scheduled' => 'Programación',
        'simultaneous_operations' => 'Operaciones simultáneas',
        'standard_minutes' => 'Minutos estándar',
        'start' => 'Inicio',
        'start_date' => 'Fecha de inicio',
        'stop_minutes' => 'Minutos de parada',
        'stops' => 'Paradas',
        'subprocess_flow' => 'Orden de los subprocesos',
        'subprocesses' => 'Subprocesos',
        'supply' => 'Insumo',
        'time' => 'Tiempo',
        'time_multiplier' => 'Cantidad que se digita al programar',
        'time_unit' => 'Unidad de tiempo',
        'unit_time' => 'Tiempo por unidad',
        'units' => 'Unidades',
        'units_entry' => 'Registro de unidades',
        'validations' => 'Validaciones',
        'values' => 'Valores',
        'width' => 'Ancho',
        'work_in_progress' => 'Trabajo en proceso',
        'worked_minutes' => 'Minutos trabajados',
        'workstation' => 'Puesto de trabajo',
    ];

    /** Datos de `settings` que son la estructura interna de una tabla o formulario: solo se avisa que cambiaron. */
    private const STRUCTURE_LABELS = [
        'dinamic' => 'Tabla de la ficha',
        'form' => 'Formulario',
        'schema' => 'Tabla de la ficha',
        'static' => 'Tabla de la ficha',
    ];

    private const HIDDEN_SETTINGS = ['uuid', 'units_at'];

    /** Datos que viven dentro de las estructuras de `settings` (formularios, tablas de la ficha, opciones, avisos). */
    public const DETAIL_LABELS = [
        'active' => 'Activa',
        'body' => 'Cuerpo',
        'calibre' => 'Calibre',
        'cardinality' => 'Cardinalidad',
        'cell' => 'Celda',
        'column' => 'Columna',
        'conditions' => 'Condiciones',
        'colspan' => 'Columnas que ocupa',
        'depend' => 'Depende de',
        'description' => 'Descripción',
        'event' => 'Evento',
        'field' => 'Dato que guarda',
        'header' => 'Encabezado',
        'icon' => 'Icono',
        'id' => 'ID',
        'ids' => 'Tallas',
        'insert_values' => 'Insertar valores',
        'label' => 'Nombre',
        'measure' => 'Medida',
        'message' => 'Mensaje',
        'model' => 'Elige de',
        'name' => 'Nombre',
        'operation_id' => 'Operación',
        'option' => 'Opción',
        'options' => 'Opciones',
        'origin_id' => 'Origen',
        'param' => 'Parámetro',
        'path' => 'Ruta',
        'piece_id' => 'Pieza',
        'recipients' => 'Destinatarios',
        'regex' => 'Expresión de validación',
        'rowspan' => 'Filas que ocupa',
        'rules' => 'Validación',
        'size_id' => 'Talla',
        'sizes' => 'Tallas',
        'unit' => 'Unidad',
        'subprocess_id' => 'Subproceso',
        'supplier_type_id' => 'Tipo de proveedor',
        'supply_id' => 'Insumo',
        'supply_type_id' => 'Tipo de insumo',
        'thread_type' => 'Tipo de hilo',
        'title' => 'Título',
        'tone' => 'Tono',
        'trademark' => 'Marca',
        'trigger' => 'Disparador',
        'type' => 'Tipo de campo',
    ];

    /** Qué es cada elemento de una lista, para que la fila diga «Campo «ANCHO»» y no solo «ANCHO». */
    private const ITEM_NOUNS = [
        'Capacidades' => 'Capacidad',
        'Cuerpo' => 'Columna',
        'Encabezado' => 'Columna',
        'Formulario' => 'Campo',
        'Tallas' => 'Origen',
        'Validaciones' => 'Validación',
    ];

    /** Cómo se lee cada regla de validación de un campo. */
    private const RULE_LABELS = [
        'array' => 'Lista',
        'boolean' => 'Sí o no',
        'date' => 'Fecha',
        'email' => 'Correo',
        'integer' => 'Entero',
        'numeric' => 'Numérico',
        'string' => 'Texto',
    ];

    /** Cómo se llama cada tipo de campo de un formulario. */
    private const TYPE_LABELS = [
        'associated' => 'Asociado',
        'boolean' => 'Sí o no',
        'date' => 'Fecha',
        'derived' => 'Calculado',
        'number' => 'Numérico',
        'photo' => 'Foto',
        'select' => 'Selector',
        'selectdinamic' => 'Selector dinámico',
        'text' => 'Texto',
        'textarea' => 'Texto largo',
    ];

    /** Líneas que se muestran por estructura; si hay más, se resume con conteos y nombres. */
    private const MAX_LINES = 20;

    private const MAX_NAMES = 5;

    /** Datos de control dentro de una estructura: no dicen nada a quien revisa el cambio. */
    private const HIDDEN_DETAIL = ['uuid', 'units_at', 'created_at', 'updated_at', 'deleted_at'];

    /** Datos con los que se reconoce un elemento de una lista de objetos, y con los que se le pone nombre. */
    private const IDENTITY_KEYS = ['id', 'field', 'key', 'code', 'name', 'label'];

    private const NAME_KEYS = ['label', 'title', 'name', 'field', 'code'];

    /** @var array<string, array<string, array{comment: string, type: string}>> */
    private static array $columns = [];

    /**
     * Valores anteriores y nuevos con el nombre legible de cada campo: ['old' => [nombre => valor], 'new' => [...]].
     *
     * @param  array  $resolved  nombres de sus llaves foráneas (AuditResolver::forAudits): [campo => [id => nombre]]
     */
    public static function of($audit, array $resolved): array
    {
        $table = class_exists($audit->auditable_type) ? (new $audit->auditable_type)->getTable() : null;
        $old = (array) $audit->old_values;
        $new = (array) $audit->new_values;
        $changes = ['old' => [], 'new' => []];

        foreach (array_keys($old + $new) as $field) {
            if (in_array($field, self::HIDDEN, true) && ! in_array($field, self::SECRETS, true)) {
                continue;
            }
            if ($field === 'settings') {
                self::settings($old[$field] ?? null, $new[$field] ?? null, $changes);

                continue;
            }
            if (in_array($field, self::SECRETS, true)) {
                if ($field === 'password') {
                    $changes['new'][self::label($table, $field)] = self::SECRET;
                }

                continue;
            }
            $type = $new['model_type'] ?? $old['model_type'] ?? null;
            $label = self::label($table, $field);
            foreach (['old' => $old, 'new' => $new] as $side => $values) {
                if (array_key_exists($field, $values)) {
                    $changes[$side][$label] = self::value($table, $field, $values[$field], $resolved, $type);
                }
            }
        }

        return $changes;
    }

    /** Unidades que llevaba el registro de trabajo en esos valores: suma de `settings.produced`. */
    public static function producedUnits($values): int
    {
        return (int) array_sum((array) (self::decode(((array) $values)['settings'] ?? null)['produced'] ?? []));
    }

    /** Oculta los valores secretos en una respuesta que entrega los valores crudos. */
    public static function maskSecrets($values)
    {
        if (! is_array($values)) {
            return $values;
        }
        foreach (self::SECRETS as $field) {
            if (array_key_exists($field, $values)) {
                $values[$field] = self::SECRET;
            }
        }

        return $values;
    }

    public static function label(?string $table, string $field): string
    {
        $comment = $table ? (self::columns($table)[$field]['comment'] ?? null) : null;

        return $comment ?: (self::FIELD_LABELS[$field] ?? self::UNNAMED);
    }

    /** @return array<string, array{comment: string, type: string}> */
    private static function columns(string $table): array
    {
        return self::$columns[$table] ??= collect(Schema::getColumns($table))
            ->mapWithKeys(fn ($column) => [$column['name'] => ['comment' => (string) $column['comment'], 'type' => $column['type_name']]])
            ->all();
    }

    private static function value(?string $table, string $field, $value, array $resolved, $type)
    {
        if ($value === null || $value === '') {
            return $value;
        }
        if (is_array($value)) {
            return self::relationNames($value);
        }
        if ($field === 'model_id') {
            return self::morph($value, $type);
        }
        if (str_ends_with($field, '_id') && is_numeric($value)) {
            $name = $resolved[$field][(int) $value] ?? null;

            return $name ? "{$name} (#{$value})" : "#{$value}";
        }
        if ($table && (self::columns($table)[$field]['type'] ?? null) === 'tinyint') {
            return $value ? 'Sí' : 'No';
        }

        return self::scalar($value);
    }

    private static function scalar($value)
    {
        if (is_bool($value)) {
            return $value ? 'Sí' : 'No';
        }
        if (! is_string($value)) {
            return $value;
        }
        if (str_starts_with($value, 'App\\Models\\')) {
            return AuditResolver::MODEL_NAMES[class_basename($value)] ?? self::UNNAMED;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || preg_match('/^\d{4}-\d{2}-\d{2} 00:00:00$/', $value)) {
            return Carbon::parse($value)->format('d/m/Y');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $value)) {
            return Carbon::parse($value)->setTimezone(config('app.timezone'))->format('d/m/Y h:i A');
        }
        if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $value)) {
            return Carbon::parse($value)->format('h:i A');
        }

        return $value;
    }

    private static function morph($value, $type): string
    {
        if (! is_string($type)) {
            return "#{$value}";
        }
        $name = AuditResolver::labelsOf($type, [(int) $value])[(int) $value] ?? null;
        $kind = AuditResolver::MODEL_NAMES[class_basename($type)] ?? null;

        return trim(($kind ? "{$kind}: " : '') . ($name ? "{$name} (#{$value})" : "#{$value}"));
    }

    /** Los registros asociados llegan como lista de objetos: se muestra el nombre de cada uno. */
    private static function relationNames(array $list): array
    {
        return array_values(array_map(function ($item) {
            if (! is_array($item)) {
                return is_numeric($item) ? "#{$item}" : $item;
            }

            return $item['title'] ?? $item['name'] ?? $item['names'] ?? $item['code'] ?? $item['consecutive'] ?? (isset($item['id']) ? "#{$item['id']}" : self::UNNAMED);
        }, $list));
    }

    /** Solo lo que cambió dentro de `settings`, cada dato con su nombre. */
    private static function settings($old, $new, array &$changes): void
    {
        $old = self::decode($old);
        $new = self::decode($new);

        foreach (array_keys($old + $new) as $key) {
            $before = $old[$key] ?? null;
            $after = $new[$key] ?? null;
            if (! is_string($key) || in_array($key, self::HIDDEN_SETTINGS, true) || $before == $after) {
                continue;
            }
            if (isset(self::STRUCTURE_LABELS[$key])) {
                self::structure(self::STRUCTURE_LABELS[$key], $before, $after, $changes);

                continue;
            }
            $label = self::SETTINGS_LABELS[$key] ?? self::DETAIL_LABELS[$key] ?? self::humanize($key);
            if (self::isFlat($before) && self::isFlat($after)) {
                foreach (array_keys((array) $before + (array) $after) as $sub_key) {
                    $old_value = $before[$sub_key] ?? null;
                    $new_value = $after[$sub_key] ?? null;
                    if ($old_value == $new_value) {
                        continue;
                    }
                    $name = self::SETTINGS_LABELS[$sub_key] ?? self::UNNAMED;
                    self::setting([$label, $name], $old_value, $new_value, $changes);
                }

                continue;
            }
            if (is_array($before) || is_array($after)) {
                self::structure($label, $before, $after, $changes);

                continue;
            }
            self::setting($label, $before, $after, $changes, $key);
        }
    }

    /** @param  string|array<int, string>  $label  nombre del dato, o su camino si va dentro de otro */
    private static function setting($label, $before, $after, array &$changes, ?string $key = null): void
    {
        $label = (array) $label;
        $format = function ($value) use ($key) {
            if ($key && str_ends_with($key, '_id') && is_numeric($value)) {
                $class = 'App\\Models\\' . Str::studly(Str::beforeLast($key, '_id'));
                $name = AuditResolver::labelsOf($class, [(int) $value])[(int) $value] ?? null;

                return $name ? "{$name} (#{$value})" : "#{$value}";
            }

            return is_array($value) ? self::CHANGED : self::scalar($value);
        };
        if ($before !== null) {
            self::nest($changes['old'], $label, $format($before));
        }
        if ($after !== null) {
            self::nest($changes['new'], $label, $format($after));
        }
    }

    /** Objeto de un nivel con todos sus datos conocidos, como `scheduled`. */
    private static function isFlat($value): bool
    {
        if ($value === null) {
            return true;
        }
        if (! is_array($value) || ! Arr::isAssoc($value)) {
            return false;
        }
        foreach ($value as $sub_key => $sub_value) {
            if (is_array($sub_value) || ! isset(self::SETTINGS_LABELS[$sub_key])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Lo que cambió dentro de una estructura de `settings` (un formulario, una tabla, una lista de reglas): cada dato con su
     * camino, por ejemplo «Formulario › COLORES › Etiqueta». Si son más de MAX_LINES se resume con conteos y nombres.
     */
    private static function structure(string $label, $before, $after, array &$changes): void
    {
        $lines = [];
        self::compare([$label], null, $before, $after, $lines);

        // «Debe existir en» repite a «Elige de» cuando cambian juntos (el campo elige de una lista y la regla lo valida contra ella)
        $chooses = array_map(fn ($line) => implode('|', array_slice($line['path'], 0, -1)), array_filter($lines, fn ($line) => end($line['path']) === self::DETAIL_LABELS['model']));
        $lines = array_values(array_filter($lines, fn ($line) => end($line['path']) !== 'Debe existir en' || ! in_array(implode('|', array_slice($line['path'], 0, -1)), $chooses, true)));

        if (! $lines) {
            $changes['new'][self::unique($label, $changes)] = 'Sin cambios en los datos (solo el orden o el formato)';

            return;
        }
        foreach (array_slice($lines, 0, self::MAX_LINES) as $line) {
            self::put($line, $changes);
        }
        if (count($lines) > self::MAX_LINES) {
            $changes['new'][self::unique("{$label} (otros cambios)", $changes)] = self::summary(array_slice($lines, self::MAX_LINES));
        }
    }

    /**
     * @param  array<int, string>  $path
     * @param  array<int, array{path: array<int, string>, kind: string, old: mixed, new: mixed, item?: bool}>  $lines
     */
    private static function compare(array $path, ?string $key, $before, $after, array &$lines): void
    {
        if (self::canon($before) === self::canon($after)) {
            return;
        }

        $old = self::shape($before);
        $new = self::shape($after);

        if ($key === 'rules' && self::isRuleList($before) && self::isRuleList($after)) {
            self::compareRules($path, (array) $before, (array) $after, $lines);

            return;
        }
        if (in_array($old, ['map', 'empty'], true) && in_array($new, ['map', 'empty'], true)) {
            $before = (array) $before;
            $after = (array) $after;

            foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $field) {
                if (in_array($field, self::HIDDEN_DETAIL, true)) {
                    continue;
                }
                // Una estructura dentro de otra con el mismo nombre («Tabla de la ficha › Tabla de la ficha») no repite la etiqueta
                $label = self::keyLabel($field);
                self::compare(end($path) === $label ? $path : [...$path, $label], is_string($field) ? $field : null, $before[$field] ?? null, $after[$field] ?? null, $lines);
            }

            return;
        }
        if (in_array($old, ['list', 'empty'], true) && in_array($new, ['list', 'empty'], true)) {
            self::compareLists($path, $key, (array) $before, (array) $after, $lines);

            return;
        }

        $lines[] = [
            'path' => $path,
            'kind' => $old === 'empty' ? 'added' : ($new === 'empty' ? 'removed' : 'changed'),
            'old' => self::leaf($key, $before),
            'new' => self::leaf($key, $after),
        ];
    }

    private static function isRuleList($value): bool
    {
        return $value === null || $value === [] || (is_array($value) && array_is_list($value) && count(array_filter($value, 'is_string')) === count($value));
    }

    /** Las reglas de un campo se comparan por lo que significan (obligatorio, mínimo, máximo…), no como texto de código. */
    private static function compareRules(array $path, array $before, array $after, array &$lines): void
    {
        $parent = array_slice($path, 0, -1);
        $old = self::parseRules($before);
        $new = self::parseRules($after);

        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $attribute) {
            $was = $old[$attribute] ?? null;
            $now = $new[$attribute] ?? null;
            if ($was === $now) {
                continue;
            }
            $lines[] = ['path' => [...$parent, $attribute], 'kind' => $was === null ? 'added' : ($now === null ? 'removed' : 'changed'), 'old' => $was, 'new' => $now];
        }
    }

    /** @return array<string, string> */
    private static function parseRules(array $rules): array
    {
        $parsed = [];
        foreach ($rules as $rule) {
            if ($rule === 'required') {
                $parsed['¿Es obligatorio?'] = 'Sí';
            } elseif ($rule === 'nullable') {
                $parsed['¿Es obligatorio?'] = 'No (es opcional)';
            } elseif (str_starts_with($rule, 'min:')) {
                $parsed['Valor mínimo'] = substr($rule, 4);
            } elseif (str_starts_with($rule, 'max:')) {
                $parsed['Valor máximo'] = substr($rule, 4);
            } elseif (preg_match('/^exists:.*App\\\\Models\\\\(\w+)::ITEM_ID/', $rule, $found)) {
                $parsed['Debe existir en'] = AuditResolver::MODEL_NAMES[$found[1]] ?? $found[1];
            } elseif (isset(self::RULE_LABELS[$rule])) {
                $parsed['Tipo de dato'] = self::RULE_LABELS[$rule];
            } else {
                $parsed['Otras validaciones'] = ltrim(($parsed['Otras validaciones'] ?? '') . ', ' . $rule, ', ');
            }
        }

        return $parsed;
    }

    /** Listas: las de datos sueltos se comparan enteras; las de objetos, elemento por elemento (por su `id` o `field`, o por posición). */
    private static function compareLists(array $path, ?string $key, array $before, array $after, array &$lines): void
    {
        $all = [...$before, ...$after];
        $objects = $all !== [] && count(array_filter($all, 'is_array')) === count($all);

        if (! $objects) {
            $lines[] = [
                'path' => $path,
                'kind' => $before === [] ? 'added' : ($after === [] ? 'removed' : 'changed'),
                'old' => self::leaf($key, $before),
                'new' => self::leaf($key, $after),
            ];

            return;
        }

        $identity = self::identity($before, $after);
        $old = $identity ? self::indexed($before, $identity) : $before;
        $new = $identity ? self::indexed($after, $identity) : $after;

        foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $id) {
            $item = $new[$id] ?? $old[$id] ?? [];
            $name = self::itemName($item, $id, $identity, self::ITEM_NOUNS[end($path)] ?? null);
            $described = self::describe($item, $identity);
            // «Tallas › MEDIO CLARO › Tallas: 3CM» se lee «Tallas › MEDIO CLARO: 3CM»
            if (is_array($described) && count($described) === 1 && key($described) === end($path)) {
                $described = current($described);
            }

            if (! array_key_exists($id, $old)) {
                $lines[] = ['path' => [...$path, $name], 'kind' => 'added', 'old' => null, 'new' => $described, 'item' => true];
            } elseif (! array_key_exists($id, $new)) {
                $lines[] = ['path' => [...$path, $name], 'kind' => 'removed', 'old' => $described, 'new' => null, 'item' => true];
            } else {
                self::compare([...$path, $name], null, $old[$id], $new[$id], $lines);
            }
        }
    }

    /** Con qué dato se reconoce cada elemento: el primero que todos tienen y no se repite (`id`, `field`… o un `algo_id`). */
    private static function identity(array $before, array $after): ?string
    {
        $candidates = self::IDENTITY_KEYS;
        foreach (array_merge(...array_map('array_keys', array_values(array_filter([...$before, ...$after], 'is_array')))) as $key) {
            if (is_string($key) && str_ends_with($key, '_id') && ! in_array($key, $candidates, true)) {
                $candidates[] = $key;
            }
        }

        foreach ($candidates as $key) {
            foreach ([$before, $after] as $list) {
                $values = array_column($list, $key);
                if (count($values) !== count($list) || count(array_filter($values, 'is_scalar')) !== count($list) || count(array_unique(array_map('strval', $values))) !== count($list)) {
                    continue 2;
                }
            }

            return $key;
        }

        return null;
    }

    private static function indexed(array $list, string $identity): array
    {
        $indexed = [];
        foreach ($list as $item) {
            $indexed[(string) $item[$identity]] = $item;
        }

        return $indexed;
    }

    /** Cómo se nombra un elemento de una lista: «Campo «ANCHO»», «Tallas de MEDIO CLARO (#497)», «Validación #1». */
    private static function itemName(array $item, $position, ?string $identity, ?string $noun): string
    {
        foreach (self::NAME_KEYS as $key) {
            if (isset($item[$key]) && is_scalar($item[$key]) && $item[$key] !== '') {
                return (string) $item[$key];
            }
        }
        if ($identity && isset($item[$identity]) && is_scalar($item[$identity])) {
            $value = self::leaf($identity, $item[$identity]);

            return $identity === 'id' ? ($noun ?? 'Elemento') . " #{$value}" : (string) $value;
        }

        return ($noun ?? 'Elemento') . ' ' . (((int) $position) + 1);
    }

    /** Qué es un elemento agregado o eliminado: su tipo, su mensaje o, si es pequeño, sus datos. */
    private static function describe(array $item, ?string $identity = null): ?array
    {
        $type = $item['type'] ?? null;
        if (is_string($type) && isset(self::TYPE_LABELS[$type])) {
            return array_filter([
                self::DETAIL_LABELS['type'] => self::TYPE_LABELS[$type],
                self::DETAIL_LABELS['model'] => ! empty($item['model']) ? self::leaf('model', $item['model']) : null,
            ]);
        }
        foreach (['message', 'description'] as $key) {
            if (isset($item[$key]) && is_string($item[$key]) && $item[$key] !== '') {
                return [self::keyLabel($key) => Str::limit($item[$key], 90)];
            }
        }

        $pairs = [];
        foreach ($item as $key => $value) {
            if (! is_string($key) || $key === $identity || in_array($key, self::HIDDEN_DETAIL, true) || self::shape($value) === 'empty') {
                continue;
            }
            $pairs[self::keyLabel($key)] = Str::limit((string) self::leaf($key, $value), 60);
        }

        return $pairs && count($pairs) <= 4 ? $pairs : null;
    }

    private static function shape($value): string
    {
        if ($value === null || $value === '' || $value === []) {
            return 'empty';
        }
        if (! is_array($value)) {
            return 'scalar';
        }

        return array_is_list($value) ? 'list' : 'map';
    }

    /** Valor sin diferencias de formato: vacíos iguales, números y textos iguales, llaves ordenadas. */
    private static function canon($value)
    {
        if (is_array($value)) {
            $value = array_map(fn ($item) => self::canon($item), $value);
            if (! array_is_list($value)) {
                ksort($value);
            }

            return $value === [] ? null : $value;
        }

        if (in_array($value, ['true', 'false'], true)) {
            return $value === 'true';
        }

        return $value === '' || $value === null ? null : (is_bool($value) ? $value : (string) $value);
    }

    private static function leaf(?string $key, $value)
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        if (is_array($value)) {
            if ($key === 'ids') {
                return implode(', ', array_map(fn ($id) => is_numeric($id) ? (self::subitem((int) $id) ?? "#{$id}") : (string) $id, $value));
            }

            return implode(', ', array_map(fn ($item) => is_array($item) ? json_encode($item, JSON_UNESCAPED_UNICODE) : (string) (self::scalar($item) ?? ''), $value));
        }
        if ($key === 'type' && isset(self::TYPE_LABELS[$value])) {
            return self::TYPE_LABELS[$value];
        }
        if ($key === 'field' && is_string($value)) {
            $friendly = self::FIELD_LABELS[$value] ?? self::SETTINGS_LABELS[$value]
                ?? (str_ends_with($value, '_id') ? (AuditResolver::MODEL_NAMES[Str::studly(Str::beforeLast($value, '_id'))] ?? $value) : $value);

            // Con el nombre técnico al lado, dos campos que se llaman igual en español se distinguen («Proveedor (provider)» y «Proveedor (supplier_id)»)
            return $friendly === $value ? $value : "{$friendly} ({$value})";
        }
        if ($key && str_ends_with($key, '_id') && is_numeric($value)) {
            $class = 'App\\Models\\' . Str::studly(Str::beforeLast($key, '_id'));
            // Si el dato tiene su propio catálogo y el número ya no está ahí (los identificadores se renumeraron), no se le inventa nombre
            $name = class_exists($class) ? (AuditResolver::labelsOf($class, [(int) $value])[(int) $value] ?? null) : self::subitem((int) $value);

            return $name ? "{$name} (#{$value})" : "#{$value}";
        }

        return self::scalar($value);
    }

    /** Nombre de un elemento de cualquier catálogo (talla, color, tipo de bota…) por su identificador. */
    private static function subitem(int $id): ?string
    {
        return AuditResolver::labelsOf(\App\Models\Subitem::class, [$id])[$id] ?? null;
    }

    private static function keyLabel($key): string
    {
        if (is_int($key)) {
            return 'Elemento ' . ($key + 1);
        }

        $known = self::STRUCTURE_LABELS[$key] ?? self::SETTINGS_LABELS[$key] ?? self::DETAIL_LABELS[$key] ?? null;
        if (! $known && str_ends_with($key, '_id')) {
            $known = AuditResolver::MODEL_NAMES[Str::studly(Str::beforeLast($key, '_id'))] ?? null;
        }

        return $known ?? self::humanize($key);
    }

    /** Una llave técnica (`insert_values`) se lee «Insert values»; las que ya traen mayúsculas o acentos (nombres de opciones) se dejan. */
    private static function humanize(string $key): string
    {
        return preg_match('/^[a-z0-9_]+$/', $key) ? ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $key))) : $key;
    }

    /** @param  array{path: array<int, string>, kind: string, old: mixed, new: mixed, item?: bool}  $line */
    private static function put(array $line, array &$changes): void
    {
        $path = self::free($line['path'], $changes);
        $kind = $line['kind'];

        if ($kind === 'added') {
            self::nest($changes['new'], $path, $line['new'] ?? 'Agregado');
        } elseif ($kind === 'removed') {
            self::nest($changes['old'], $path, $line['old'] ?? 'Eliminado');
        } else {
            self::nest($changes['old'], $path, $line['old']);
            self::nest($changes['new'], $path, $line['new']);
        }
    }

    /** Guarda el valor dentro de un árbol por su camino: ['Formulario', 'ANCHO', 'Obligatorio'] → [Formulario => [ANCHO => [Obligatorio => valor]]]. */
    private static function nest(array &$tree, array $path, $value): void
    {
        $last = array_pop($path);
        $node = &$tree;
        foreach ($path as $segment) {
            if (! isset($node[$segment]) || ! is_array($node[$segment])) {
                $node[$segment] = [];
            }
            $node = &$node[$segment];
        }
        $node[$last] = $value;
    }

    /** Si ese camino ya lo usa otro dato de este cambio (dos elementos con el mismo nombre), el último tramo lleva un número. */
    private static function free(array $path, array $changes): array
    {
        $last = array_pop($path);
        for ($n = 2, $name = $last; self::taken($changes, [...$path, $name]); $n++) {
            $name = "{$last} ({$n})";
        }

        return [...$path, $name];
    }

    private static function taken(array $changes, array $path): bool
    {
        foreach (['old', 'new'] as $side) {
            $node = $changes[$side];
            foreach ($path as $segment) {
                if (! is_array($node) || ! array_key_exists($segment, $node)) {
                    continue 2;
                }
                $node = $node[$segment];
            }

            return true;
        }

        return false;
    }

    /** Si el nombre ya está en uso en este cambio (dos elementos con la misma etiqueta), se le agrega un número. */
    private static function unique(string $name, array $changes): string
    {
        $candidate = $name;
        for ($n = 2; isset($changes['old'][$candidate]) || isset($changes['new'][$candidate]); $n++) {
            $candidate = "{$name} ({$n})";
        }

        return $candidate;
    }

    /** @param  array<int, array{path: array<int, string>, kind: string, old: mixed, new: mixed, item?: bool}>  $lines */
    private static function summary(array $lines): string
    {
        $added = array_values(array_filter($lines, fn ($line) => $line['kind'] === 'added' && ($line['item'] ?? false)));
        $removed = array_values(array_filter($lines, fn ($line) => $line['kind'] === 'removed' && ($line['item'] ?? false)));
        $other = count($lines) - count($added) - count($removed);
        $parts = [];

        if ($added) {
            $parts[] = count($added) . ' agregado(s): ' . self::names($added);
        }
        if ($removed) {
            $parts[] = count($removed) . ' eliminado(s): ' . self::names($removed);
        }
        if ($other) {
            $parts[] = $other . ' dato(s) modificado(s)';
        }

        return implode(' · ', $parts);
    }

    private static function names(array $lines): string
    {
        $names = array_map(fn ($line) => end($line['path']), $lines);
        $shown = implode(', ', array_slice($names, 0, self::MAX_NAMES));

        return count($names) > self::MAX_NAMES ? $shown . ' y ' . (count($names) - self::MAX_NAMES) . ' más' : $shown;
    }

    private static function decode($value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }
}

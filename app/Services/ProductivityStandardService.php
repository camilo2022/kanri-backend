<?php

namespace App\Services;

use App\Models\ProductivityDetail;
use App\Models\Rule;

/**
 * Arma `settings.standard` para los trabajos que no lo tienen (migración). Las capacidades salen de la regla del trabajo a la
 * fecha del trabajo: si la regla no se editó después del inicio (o lo que cambió está en su auditoría) los valores son
 * exactos; si no hay forma de probarlo se usan los actuales y se marca `reconstructed`.
 */
class ProductivityStandardService
{
    public const NO_AUDIT = 'regla sin auditoría (cargada por el ETL)';

    public const CREATED_AFTER = 'regla creada después del trabajo';

    public const BUTTONS = 'botones de la ficha actuales';

    public const CORRECTED = 'regla corregida después del trabajo (se usan los valores actuales)';

    /**
     * Reglas cuya edición posterior corrigió un error de captura (27548, PREPARACION: se pasó de 30 min a 30 seg el 28-oct-2026):
     * sus trabajos anteriores usan los valores actuales y no los de la auditoría, que darían eficiencias imposibles (decisión del usuario).
     */
    public const CORRECTED_RULES = [27548];

    public function __construct(private ProductivityDetailService $service) {}

    /**
     * @return array{standard: array<string, mixed>, reconstructed: bool, reasons: array<int, string>}|array{error: string}
     */
    public function build(ProductivityDetail $detail): array
    {
        $rule = $detail->rule;
        $workstation = $detail->model;
        $order = $detail->production_order;

        if (! $rule) {
            return ['error' => 'sin regla'];
        }

        if (! $workstation) {
            return ['error' => 'sin puesto'];
        }

        $reasons = [];
        [$settings, $proved, $why] = $this->ruleSettingsAt($rule, $detail);

        if (! $proved) {
            $reasons[] = $why;
        }

        $clone = $rule->replicate();
        $clone->settings = $settings;
        $capacities = $clone->capacities();

        // Lo que se copió al iniciar (por lote) es la capacidad real de ese día para esas personas
        $copy = $detail->settings->capacity ?? null;
        if ($copy && isset($copy->people)) {
            $entry = [
                'people' => (int) $copy->people,
                'time' => (float) ($copy->time ?? 0),
                'time_unit' => ($copy->time_unit ?? 'min') === 'seg' ? 'seg' : 'min',
            ];
            $entries = [$entry];

            // Si después se corrigieron los empleados, la capacidad copiada se conserva también para las personas de ahora:
            // hoy el cálculo usa la copia sin mirar cuántos son (la regla «sin capacidad para N personas» no se cambia todavía)
            $people = max(1, $detail->employees()->count());
            if ($people !== $entry['people']) {
                $entries[] = [...$entry, 'people' => $people];
            }

            $capacities = collect($capacities)->reject(fn ($item) => in_array($item['people'], array_column($entries, 'people'), true))->merge($entries)->sortBy('people')->values()->all();
        }

        $mode = $this->service->multiplierOf($workstation)['mode'] ?? 'none';

        if ($mode === 'buttons') {
            $reasons[] = self::BUTTONS;
        }

        $value = match (true) {
            $mode === 'manual' => (float) ($detail->settings->multiplier ?? 0) ?: 1.0,
            $mode === 'buttons' && $order => $this->service->factor($order, $workstation),
            default => 1.0,
        };

        $standard = [
            'measurement' => $this->service->measuredByUnits($workstation) ? 'units' : 'lot',
            'capacities' => $capacities,
            'factor' => ['mode' => $mode, 'value' => $value],
        ];

        if ($reasons) {
            $standard['reconstructed'] = true;
        }

        return ['standard' => $standard, 'reconstructed' => (bool) $reasons, 'reasons' => $reasons];
    }

    /**
     * Configuración de la regla en la fecha del trabajo, si se puede probar con su auditoría.
     *
     * - Hubo cambios de `settings` después del inicio: los valores de antes del primero (old_values) son los de ese día.
     * - No los hubo y la regla se creó (auditada) antes del trabajo: la actual es la de ese día.
     * - Si no, la actual sin prueba.
     *
     * @return array{0: object, 1: bool, 2: ?string} [settings, probado, motivo si no se pudo probar]
     */
    public function ruleSettingsAt(Rule $rule, ProductivityDetail $detail): array
    {
        $audits = $rule->audits()->orderBy('id')->get();
        $start = $detail->start;

        $changed_after = $audits->first(fn ($audit) => $audit->event === 'updated'
            && $audit->created_at->gt($start)
            && array_key_exists('settings', (array) $audit->old_values));

        if ($changed_after && in_array($rule->id, self::CORRECTED_RULES, true)) {
            return [$rule->settings, false, self::CORRECTED];
        }

        if ($changed_after) {
            $old = ((array) $changed_after->old_values)['settings'];

            return [is_string($old) ? json_decode($old) : (object) json_decode(json_encode($old)), true, null];
        }

        $created = $audits->first(fn ($audit) => $audit->event === 'created');

        if ($created && $created->created_at->lte($start)) {
            return [$rule->settings, true, null];
        }

        return [$rule->settings, false, $created ? self::CREATED_AFTER : self::NO_AUDIT];
    }
}

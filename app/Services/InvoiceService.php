<?php

namespace App\Services;

use App\Models\Headquarter;

/**
 * Facturas con las que se despacha una orden de despacho. El número se escribe tal cual aparece en el sistema (FBE10 o
 * FVE-3716): el prefijo son las letras iniciales y el número los dígitos finales. Cada sistema verifica a su manera: Siesa
 * con su API y Visual TNS con su base de datos. En ambos el código sale de la configuración de la sede: el centro de
 * operación en Siesa y la sucursal en Visual TNS.
 */
class InvoiceService
{
    public const SIESA = 'siesa';

    public const TNS = 'tns';

    public const SYSTEMS = [self::SIESA, self::TNS];

    /**
     * Separa el número tal cual se escribe en prefijo y número: «FBE10» => FBE y 10. Null si no tiene esa forma.
     *
     * @return array{prefix: string, number: string}|null
     */
    public function parse(string $invoice): ?array
    {
        if (! preg_match('/^([A-Za-z]+)[-\s]?(\d+)$/', trim($invoice), $match)) {
            return null;
        }

        return ['prefix' => strtoupper($match[1]), 'number' => ltrim($match[2], '0') ?: '0'];
    }

    /**
     * Verifica la factura en su sistema con el código que la sede tiene en él: `exists` es true si existe, false si el
     * sistema respondió que no existe y null si no se pudo consultar (sede sin ese sistema, sin conexión o error), con el
     * motivo en `message`. `verified` solo es true cuando existe.
     *
     * @return array{verified: bool, exists: ?bool, message: ?string}
     */
    public function verify(string $system, string $prefix, string $number, Headquarter $headquarter): array
    {
        $code = data_get(collect(data_get($headquarter->settings, 'syncs', []))->firstWhere('system', $system), 'code');

        if (! $code) {
            return ['verified' => false, 'exists' => null, 'message' => 'La sede '.$headquarter->name.' no tiene configurado el código de '.($system === self::TNS ? 'Visual TNS' : 'Siesa').'.'];
        }

        try {
            $exists = match ($system) {
                self::SIESA => app(SiesaService::class)->invoiceExists($prefix, $number, (string) $code),
                self::TNS => app(TnsService::class)->invoiceExists($prefix, $number, (string) $code),
                default => null,
            };
        } catch (\Throwable $e) {
            return ['verified' => false, 'exists' => null, 'message' => $e->getMessage()];
        }

        return ['verified' => $exists === true, 'exists' => $exists, 'message' => null];
    }
}

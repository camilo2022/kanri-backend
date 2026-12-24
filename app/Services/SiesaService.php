<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Consulta del inventario de la API de Siesa (la misma que usa el filtro de Siver): inicia sesión una vez y, si el token
 * vence, vuelve a iniciar y repite la consulta. El inventario de una referencia se pide una sola vez por petición.
 */
class SiesaService
{
    private ?string $token = null;

    /** @var array<string, array<int, array<string, mixed>>> */
    private array $inventories = [];

    /**
     * Unidades disponibles por talla (nombre de la talla => unidades) de una referencia en una bodega de Siesa, en el centro de
     * operación de la sede. Cada registro es real (una talla puede estar en varias ubicaciones), así que se suman todos.
     */
    public function inventory(string $reference, string $warehouse_code, string $operation_center): Collection
    {
        return collect($this->rows($reference, $operation_center))
            ->where('IdBodega', $warehouse_code)
            ->groupBy(fn ($row) => $this->sizeName($row['IdExtension1'] ?? ''))
            ->map(fn (Collection $rows) => (int) $rows->sum('Disponible'));
    }

    /**
     * Inventario completo de una bodega de Siesa en el centro de operación: extensión 1 es la talla y extensión 2 el color.
     *
     * @return array<int, array{reference: string, size: string, color: string, quantity: int}>
     */
    public function warehouseInventory(string $warehouse_code, string $operation_center): array
    {
        return collect($this->get('/API_GT/api/orgBless/getInvPorBodega', ['CodigoBodega' => $warehouse_code, 'CentroOperacion' => $operation_center]))
            ->where('IdBodega', $warehouse_code)
            ->map(fn ($row) => [
                'reference' => strtoupper(trim($row['Referencia'])),
                'size' => strtoupper(trim($row['IdExtension1'])),
                'color' => strtoupper(trim($row['IdExtension2'])),
                'quantity' => (int) $row['Disponible'],
            ])->values()->all();
    }

    /**
     * ¿Existe la factura en Siesa? Consulta el encabezado por prefijo y número en el centro de operación de la sede;
     * existe si la API devuelve al menos una fila.
     */
    public function invoiceExists(string $prefix, string $number, string $operation_center): bool
    {
        return count($this->get('/API_GT/api/orgBless/getFacturasEncabezado', [
            'PrefijoFac' => $prefix,
            'NumFac' => $number,
            'CentroOperacion' => $operation_center,
        ])) > 0;
    }

    /** Nombre de la talla en Kanri a partir de la extensión de Siesa: «06» es T06 y «XS» es TXS. */
    public function sizeName(string $extension): string
    {
        $extension = strtoupper(trim($extension));

        return 'T'.(ctype_digit($extension) ? sprintf('%02d', (int) $extension) : $extension);
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(string $reference, string $operation_center): array
    {
        return $this->inventories[$operation_center.'|'.$reference] ??= $this->get('/API_GT/api/orgBless/getInvPorBodega', [
            'Referencia' => $reference,
            'CentroOperacion' => $operation_center,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function get(string $path, array $query): array
    {
        $response = $this->request()->withToken($this->token())->get($path, $query);

        if ($response->status() === 401) {
            $this->token = null;
            $response = $this->request()->withToken($this->token())->get($path, $query);
        }

        $response->throw();

        $detail = $response->json('detail');

        if ($detail === null) {
            return [];
        }

        if (! is_array($detail)) {
            throw new \RuntimeException('La API de Siesa devolvió un formato inesperado en '.$path.'.');
        }

        return $detail;
    }

    private function request()
    {
        return Http::baseUrl(config('services.siesa.url'))->timeout(60);
    }

    private function token(): string
    {
        if ($this->token === null) {
            if (empty(config('services.siesa.username')) || empty(config('services.siesa.password'))) {
                throw new \RuntimeException('Faltan SIESA_USERNAME o SIESA_PASSWORD en el .env.');
            }

            $response = $this->request()->asForm()->post('/API_GT/api/login/authenticate', [
                'Username' => config('services.siesa.username'),
                'Password' => config('services.siesa.password'),
            ])->throw();

            $this->token = str_replace('"', '', $response->body());
        }

        return $this->token;
    }
}

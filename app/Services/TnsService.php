<?php

namespace App\Services;

use Illuminate\Support\Collection;
use PDO;

/**
 * Consultas a Visual TNS (base Firebird 2.5) por PDO directo con la extensión pdo_firebird: la conexión se configura en
 * `services.tns` (TNS_HOST, TNS_PORT, TNS_DATABASE, TNS_USERNAME, TNS_PASSWORD). Las facturas son las filas de KARDEX con
 * CODCOMP = 'FV', el prefijo es K.CODPREFIJO, el número K.NUMERO (con ceros a la izquierda) y la sucursal K.SUCID.
 */
class TnsService
{
    public const DISCONNECTED = 'Visual TNS no está disponible: no se pudo conectar.';

    private ?PDO $pdo = null;

    /**
     * ¿Existe la factura en la sucursal de Visual TNS? Si no se puede conectar lanza una excepción con el motivo, para que
     * quien registre la factura la deje como no verificada, sin inventar un resultado.
     */
    public function invoiceExists(string $prefix, string $number, string $branch): bool
    {
        $statement = $this->connection()->prepare(
            "SELECT FIRST 1 1 FROM KARDEX K WHERE K.CODCOMP = 'FV' AND K.CODPREFIJO = CAST(? AS VARCHAR(10)) AND TRIM(LEADING '0' FROM K.NUMERO) = CAST(? AS VARCHAR(20)) AND K.SUCID = ?"
        );
        $statement->execute([$prefix, ltrim($number, '0') ?: '0', (int) $branch]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Inventario completo de una bodega de Visual TNS en la sucursal indicada (la de las existencias: hay bodegas sin sucursal o con existencias de varias).
     *
     * @return array<int, array{reference: string, size: string, color: string, quantity: int}>
     */
    public function warehouseInventory(string $warehouse_code, string $branch): array
    {
        return $this->stock($warehouse_code, $branch, '');
    }

    /** Unidades por talla (código de la talla => unidades) de una referencia en una bodega de Visual TNS. */
    public function inventory(string $reference, string $warehouse_code, string $branch): Collection
    {
        return collect($this->stock($warehouse_code, $branch, explode('-', strtoupper($reference))[0]))
            ->where('reference', $this->withoutM($reference))
            ->groupBy('size')
            ->map(fn (Collection $rows) => (int) $rows->sum('quantity'));
    }

    /**
     * Existencias por material. El código de barras es REFERENCIA-TALLA-COLOR y la referencia puede llevar un guion
     * (MV2241M-BC-12-05). Medellín le agrega una M al número: 72446M es la 72446 de Kanri.
     */
    private function stock(string $warehouse_code, string $branch, string $prefix): array
    {
        $statement = $this->connection()->prepare(
            'SELECT M.CODIGO, SUM(SM.EXISTENC) FROM SALMATERIAL SM JOIN MATERIAL M ON M.MATID = SM.MATID JOIN BODEGA B ON B.BODID = SM.BODID
            WHERE B.CODIGO = CAST(? AS VARCHAR(10)) AND SM.SUCID = ? AND SM.EXISTENC <> 0 AND M.CODIGO STARTING WITH CAST(? AS VARCHAR(40))
            GROUP BY M.CODIGO'
        );
        $statement->execute([$warehouse_code, (int) $branch, $prefix]);

        $items = [];

        foreach ($statement->fetchAll(PDO::FETCH_NUM) as [$code, $quantity]) {
            $parts = explode('-', strtoupper(trim($code)));

            if (count($parts) < 3) {
                continue;
            }

            $color = trim(array_pop($parts));
            $size = trim(array_pop($parts));
            $items[] = ['reference' => $this->withoutM(implode('-', $parts)), 'size' => $size, 'color' => $color, 'quantity' => (int) $quantity];
        }

        return $items;
    }

    /** Referencia como está en Kanri, sin la M que va después del número: 72313M-WB es 72313-WB. */
    private function withoutM(string $reference): string
    {
        return preg_replace('/(?<=\d)M(?=-|$)/', '', strtoupper(trim($reference)));
    }

    private function connection(): PDO
    {
        if ($this->pdo === null) {
            $config = config('services.tns');

            if (! extension_loaded('pdo_firebird') || empty($config['database'])) {
                throw new \RuntimeException(self::DISCONNECTED);
            }

            $host = $config['host'].(empty($config['port']) ? '' : '/'.$config['port']);

            try {
                $this->pdo = new PDO(
                    "firebird:dbname={$host}:{$config['database']};charset=UTF8",
                    $config['username'],
                    $config['password'],
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
                );
            } catch (\PDOException) {
                throw new \RuntimeException(self::DISCONNECTED);
            }
        }

        return $this->pdo;
    }
}

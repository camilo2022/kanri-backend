<?php

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\RunsAssistantTool;
use App\Models\User;
use App\Services\AssistantTransferService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ShowTransfers implements Tool
{
    use RunsAssistantTool;

    /** Hasta cuántos traslados se le describen a Claude uno por uno (con su identificador, para poder proponer aceptarlos). */
    private const LISTED = 10;

    public function __construct(private User $user, private string $run_id) {}

    public function name(): string
    {
        return 'show_transfers';
    }

    public function description(): Stringable|string
    {
        return 'Le muestra a la persona los traslados (movimientos) pendientes por aceptar como tablas de curva: uno o dos directo debajo de tu respuesta y, si son más, un botón que abre una ventana agrupada por referencia con buscador. Úsala SIEMPRE que pregunten qué traslados o movimientos hay pendientes, de todos o de una referencia o lote. Kanri arma las tablas con los datos reales: tú no escribes cifras ni tablas, solo una frase corta con cuántos hay. Con `scope` «mine» muestra los que llegan a los procesos de la persona (lo normal para «por aceptar») y con «all» los de toda la empresa.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'scope' => $schema->string()->enum(app(AssistantTransferService::class)->scopes())->description('mine: los que llegan a los procesos de la persona (por defecto). all: todos los pendientes de la empresa, solo si lo pide.'),
            'reference' => $schema->string()->description('Referencia o lote que pidió la persona, por ejemplo CK363002 o CK363002-A. Déjalo vacío si pregunta por todos.'),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $scope = in_array($request['scope'] ?? null, app(AssistantTransferService::class)->scopes(), true) ? $request['scope'] : AssistantTransferService::MINE;
        $reference = trim((string) ($request['reference'] ?? '')) ?: null;
        $parameters = ['alcance' => $scope, 'referencia' => $reference];

        return $this->execute($this->user, 'show_transfers', $parameters, function () use ($scope, $reference) {
            $service = app(AssistantTransferService::class);
            $rows = $service->find($this->user, $scope, $reference);

            if ($rows === []) {
                return ['ok' => true, 'count' => 0, 'message' => 'No hay traslados pendientes'.($reference ? " de {$reference}" : '').($scope === AssistantTransferService::MINE ? ' que lleguen a los procesos de la persona' : '').'. Díselo; si preguntó por los suyos, puedes ofrecerle ver los de toda la empresa.'];
            }

            $summary = [
                'scope' => $scope,
                'reference' => $reference,
                'count' => count($rows),
                'references' => count(array_unique(array_column($rows, 'reference'))),
                'units' => array_sum(array_column($rows, 'total')),
            ];

            $service->register($this->run_id, $summary);

            return [
                'ok' => true,
                'count' => $summary['count'],
                'references' => $summary['references'],
                'units' => $summary['units'],
                'message' => 'Las tablas ya están en la pantalla debajo de tu respuesta'.($summary['count'] > 2 ? ' (un botón que abre la ventana)' : '').'. Escribe UNA frase corta con cuántos traslados hay, de cuántas referencias y el total de unidades; no repitas las tablas ni ofrezcas acciones. Nunca muestres los identificadores.',
            ] + ($summary['count'] <= self::LISTED ? [
                'traslados' => array_map(fn (array $row) => [
                    'id' => $row['id'],
                    'referencia' => $row['reference'],
                    'de' => $row['from'],
                    'a' => $row['to'],
                    'bodega' => $row['bodega'],
                    'total' => $row['total'],
                    'tallas' => implode(', ', array_map(fn (array $size) => $size['name'].' '.$size['units'], $row['sizes'])),
                ], $rows),
            ] : []);
        });
    }
}

@if (!empty($footer))
    @include('pdf.partials.footer', ['kanri' => $kanri, 'code' => $code ?? 'DO-FR-01', 'version' => $version ?? '01', 'address' => $address ?? null])
@else
@php
    // Orden de despacho, impresa con Chrome (ChromePdfService) en A4 horizontal con el diseño de la orden de producción:
    // solo la información del cliente y lo que se filtró (una tabla por marca con la curva de cada referencia, solo con las
    // tallas que existen en alguna referencia). Quién la trabajó, la guía y la transportadora van en el rótulo.
    $join = fn(...$parts) => collect($parts)->filter(fn($part) => filled($part))->implode(' - ') ?: '-';

    // Las referencias que se despachan: las pendientes y canceladas ya no son parte de la orden
    $lines = $order->details->reject(fn($line) => in_array($line->status, ['Pendiente', 'Cancelado'], true))->values();
    $sizes = $lines->flatMap(fn($line) => $line->quantities->map(fn($quantity) => $quantity->size))->filter()->unique('id')->sortBy('id')->values();
    $quantity_of = fn($line, $size) => (int) ($line->quantities->firstWhere('size_id', $size->id)?->quantity ?? 0);
    $line_total = fn($line) => (int) $line->quantities->sum('quantity');
    $brands = $lines->groupBy(fn($line) => $line->order_detail->product->trademark->name ?? 'SIN MARCA')->sortKeys();
    $units = $lines->sum($line_total);
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>{{ $name }}</title>
    <style>
        @include('pdf.partials.styles')
    </style>
</head>

<body class="po">
    <table class="kh">
        <tr>
            <td style="width: 22%;"><img src="{{ $logo }}" style="width: 105px;"></td>
            <td class="kh-title">ORDEN DE DESPACHO</td>
            <td style="width: 14%;"><img src="{{ $qr }}" style="width: 74px; height: 74px;"></td>
        </tr>
    </table>

    <div class="hero">
        <div class="hero-ref"><span>Consecutivo</span><b>{{ $order->consecutive }}</b></div>
        <div class="hero-side">
            <div><span>Sede</span><b>{{ $order->headquarter->name ?? '-' }}</b></div>
            <div><span>Colección</span><b>{{ $join($order->collection->name ?? null, $order->collection->description ?? null) }}</b></div>
        </div>
    </div>

    <div class="sec">
        <div class="sec-title">Información del cliente</div>
        <div class="grid">
            <div class="kv kv-span2"><span>Cliente (grupo)</span><b>{{ $order->branch->company->customer->name ?? '-' }}</b></div>
            <div class="kv kv-span2"><span>Razón social</span><b>{{ $order->branch->company->name ?? '-' }}</b></div>
            <div class="kv"><span>Documento</span><b>{{ $join($order->branch->company->document_type->name ?? null, $order->branch->company->document ?? null) }}</b></div>
            <div class="kv"><span>Correo de la razón social</span><b>{{ $order->branch->company->email ?? '-' }}</b></div>
            <div class="kv"><span>Teléfono de la razón social</span><b>{{ $order->branch->company->phone ?? '-' }}</b></div>
            <div class="kv"><span>Sucursal</span><b>{{ $join($order->branch->code, $order->branch->name) }}</b></div>
            <div class="kv kv-span2"><span>Dirección</span><b>{{ $order->branch->address ?? '-' }}</b></div>
            <div class="kv"><span>Barrio</span><b>{{ $order->branch->neighborhood ?? '-' }}</b></div>
            <div class="kv"><span>Ciudad</span><b>{{ $order->branch->location->name ?? '-' }}</b></div>
            <div class="kv"><span>Departamento</span><b>{{ $order->branch->location->department->name ?? '-' }}</b></div>
            <div class="kv"><span>País</span><b>{{ $order->branch->location->department->country->name ?? $order->branch->location->country->name ?? '-' }}</b></div>
            <div class="kv"><span>Teléfono</span><b>{{ trim(($order->branch->phone_country->code ?? '') . ' ' . $order->branch->phone) ?: '-' }}</b></div>
            <div class="kv"><span>Correo</span><b>{{ $order->branch->email ?? '-' }}</b></div>
        </div>
    </div>

    <div class="sec">
        <div class="sec-title">Referencias por marca</div>
        <div class="tcard">
            <table class="t sizes">
                <thead>
                    <tr>
                        <th rowspan="2" class="left" style="width: 12%;">Referencia</th>
                        <th rowspan="2" class="left" style="width: 9%;">Pedido</th>
                        <th rowspan="2" class="left" style="width: 17%;">Vendedor</th>
                        <th colspan="{{ $sizes->count() }}">Curva</th>
                        <th rowspan="2" style="width: 7%;">Total</th>
                    </tr>
                    <tr>
                        @foreach ($sizes as $size)
                            <th>{{ $size->name }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($brands as $brand => $brand_lines)
                        <tr class="brand">
                            <td colspan="{{ $sizes->count() + 4 }}">{{ $brand }}</td>
                        </tr>
                        @foreach ($brand_lines as $line)
                            <tr>
                                <td class="name strong left">{{ $line->order_detail->product->code ?? '-' }}</td>
                                <td class="left">{{ $line->order_detail->order->consecutive ?? '-' }}</td>
                                <td class="left">{{ ($person = $line->order_detail->order->created_by?->employee?->person) ? mb_strtoupper(trim($person->names . ' ' . $person->last_names)) : '-' }}</td>
                                @foreach ($sizes as $size)
                                    <td>{{ $quantity_of($line, $size) }}</td>
                                @endforeach
                                <td class="sum">{{ $line_total($line) }}</td>
                            </tr>
                        @endforeach
                        <tr class="subtotal">
                            <td colspan="3" class="left">Subtotal {{ $brand }}</td>
                            @foreach ($sizes as $size)
                                <td>{{ $brand_lines->sum(fn($line) => $quantity_of($line, $size)) }}</td>
                            @endforeach
                            <td>{{ $brand_lines->sum($line_total) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td colspan="3" class="left">Total de la orden</td>
                        @foreach ($sizes as $size)
                            <td>{{ $lines->sum(fn($line) => $quantity_of($line, $size)) }}</td>
                        @endforeach
                        <td>{{ $units }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</body>

</html>
@endif

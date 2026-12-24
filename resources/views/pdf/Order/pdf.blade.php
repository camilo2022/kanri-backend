@if (!empty($footer))
    @include('pdf.partials.footer', ['kanri' => $kanri, 'code' => $code ?? 'PD-FR-01', 'version' => $version ?? '01', 'address' => $address ?? null])
@else
@php
    // Pedido, impreso con Chrome (ChromePdfService) en A4 vertical (como el pedido del sistema de ventas y la ficha técnica)
    // con el diseño de la orden de producción y la ficha: arriba el pedido y el cliente completo; debajo las referencias
    // agrupadas por marca con su curva. La dirección de la sede va en el pie de cada hoja.
    $join = fn(...$parts) => collect($parts)->filter(fn($part) => filled($part))->implode(' - ') ?: '-';
    $badge = fn($status) => match ($status) {
        'Aprobado', 'Autorizado', 'Despachado' => ['#ECFDF5', '#047857'],
        'Pendiente', 'Comprometido' => ['#FFFBEB', '#B45309'],
        'Cancelado', 'Rechazado', 'Suspendido' => ['#FEF2F2', '#B91C1C'],
        default => ['#F3F4F6', '#6B7280'],
    };

    $details = $order->details->values();
    $sizes = $details->flatMap(fn($detail) => $detail->quantities->map(fn($quantity) => $quantity->size))->filter()->unique('id')->sortBy('id')->values();
    $quantity_of = fn($detail, $size) => (int) ($detail->quantities->firstWhere('size_id', $size->id)?->quantity ?? 0);
    $detail_total = fn($detail) => (int) $detail->quantities->sum('quantity');
    $brands = $details->groupBy(fn($detail) => $detail->product->trademark->name ?? 'SIN MARCA')->sortKeys();
    $units = $details->sum($detail_total);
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
            <td class="kh-title">PEDIDO</td>
            <td style="width: 14%;"><img src="{{ $qr }}" style="width: 74px; height: 74px;"></td>
        </tr>
    </table>

    <div class="hero">
        <div class="hero-ref"><span>Pedido</span><b>{{ $order->consecutive }}</b></div>
        <div class="hero-side">
            <div><span>Sucursal</span><b>{{ $join($order->branch->code, $order->branch->name) }}</b></div>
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
        <div class="sec-title">Información del pedido</div>
        <div class="grid">
            @php
                [$seller_bg, $seller_color] = $badge($order->status_seller);
                [$managed_bg, $managed_color] = $badge($order->status_managed);
            @endphp
            <div class="kv"><span>Fecha del pedido</span><b>{{ $order->created_at?->format('d/m/Y h:i a') ?? '-' }}</b></div>
            <div class="kv"><span>Sede</span><b>{{ $order->headquarter->name ?? '-' }}</b></div>
            <div class="kv kv-span2"><span>Vendedor</span><b>{{ mb_strtoupper(trim(($order->created_by->employee->person->names ?? '') . ' ' . ($order->created_by->employee->person->last_names ?? ''))) ?: '-' }}</b></div>
            <div class="kv"><span>Tipo de despacho</span><b>{{ $order->dispatch_type ?? '-' }}</b></div>
            <div class="kv kv-span2"><span>Fecha de despacho (indicativa)</span><b>{{ $order->dispatch_date?->format('d/m/Y') ?? '-' }}</b></div>
            <div class="kv"><span>Estado del vendedor</span><b class="badge" style="background: {{ $seller_bg }}; color: {{ $seller_color }};">{{ mb_strtoupper($order->status_seller) }}</b></div>
            <div class="kv"><span>Estado de cartera</span><b class="badge" style="background: {{ $managed_bg }}; color: {{ $managed_color }};">{{ mb_strtoupper($order->status_managed) }}</b></div>
            <div class="kv"><span>Referencias</span><b>{{ $details->count() }}</b></div>
            <div class="kv kv-span2"><span>Unidades</span><b>{{ number_format($units, 0, ',', '.') }}</b></div>
            <div class="kv kv-span2"><span>Observación del vendedor</span><b>{{ $order->observation_seller ?: 'N/A' }}</b></div>
            <div class="kv kv-span2"><span>Observación de cartera</span><b>{{ $order->observation_managed ?: 'N/A' }}</b></div>
        </div>
    </div>

    <div class="sec">
        <div class="sec-title">Referencias por marca</div>
        <div class="tcard">
            <table class="t sizes">
                <thead>
                    <tr>
                        <th rowspan="2" class="left" style="width: 13%;">Referencia</th>
                        <th rowspan="2" class="left" style="width: 17%;">Categoría</th>
                        <th rowspan="2" class="left" style="width: 12%;">Estado</th>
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
                    @foreach ($brands as $brand => $brand_details)
                        <tr class="brand">
                            <td colspan="{{ $sizes->count() + 4 }}">{{ $brand }}</td>
                        </tr>
                        @foreach ($brand_details as $detail)
                            @php [$detail_bg, $detail_color] = $badge($detail->status); @endphp
                            <tr>
                                <td class="name strong left">{{ $detail->product->code ?? '-' }}</td>
                                <td class="left">{{ $detail->product->subcategory->name ?? '-' }}</td>
                                <td class="left"><b class="badge" style="background: {{ $detail_bg }}; color: {{ $detail_color }};">{{ mb_strtoupper($detail->status) }}</b></td>
                                @foreach ($sizes as $size)
                                    <td>{{ $quantity_of($detail, $size) }}</td>
                                @endforeach
                                <td class="sum">{{ $detail_total($detail) }}</td>
                            </tr>
                        @endforeach
                        <tr class="subtotal">
                            <td colspan="3" class="left">Subtotal {{ $brand }}</td>
                            @foreach ($sizes as $size)
                                <td>{{ $brand_details->sum(fn($detail) => $quantity_of($detail, $size)) }}</td>
                            @endforeach
                            <td>{{ $brand_details->sum($detail_total) }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td colspan="3" class="left">Total del pedido</td>
                        @foreach ($sizes as $size)
                            <td>{{ $details->sum(fn($detail) => $quantity_of($detail, $size)) }}</td>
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

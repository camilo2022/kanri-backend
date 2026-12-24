@if (!empty($footer))
    @include('pdf.partials.footer', ['kanri' => $kanri, 'code' => $code ?? 'GLD-FR-02', 'version' => $version ?? '02', 'address' => $address ?? null])
@else
@php
    // PDF de la orden de empaque (el rótulo), impreso con Chrome (ChromePdfService) en A4 horizontal con el diseño de la orden
    // de producción: una hoja por paquete con la guía, el consecutivo de la orden de despacho, el destinatario completo, el
    // contenido del paquete («paquete X de N», tipo, peso, referencias y unidades), las facturas y las personas que la trabajaron.
    $order = $packing->dispatch_order;
    $packages = $packing->packages->sortBy('number')->values();
    $branch = $order->branch;
    $company = $branch->company;
    $join = fn(...$parts) => collect($parts)->filter(fn($part) => filled($part))->implode(' - ') ?: '-';
    $invoices = collect(data_get($order->settings, 'invoices', []))->map(fn($invoice) => $invoice['prefix'] . '-' . $invoice['number'])->implode(', ') ?: '-';
    $guide = $order->guide ?: '-';
    $total = $packages->count();
    $department = $branch->location instanceof \App\Models\City ? ($branch->location->department->name ?? null) : null;
    $city = $branch->location->name ?? null;
    $phone = collect([$branch->phone_country?->code ?? null, $branch->phone])->filter()->implode(' ');

    // Logo de la transportadora incrustado en la hoja
    $logo_file = $order->carrier?->logo?->pdf_path;
    $carrier_logo = $logo_file && is_file($logo_file) ? 'data:' . mime_content_type($logo_file) . ';base64,' . base64_encode(file_get_contents($logo_file)) : null;
@endphp
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>{{ $name }}</title>
    <style>
        @include('pdf.partials.styles')

        .hero-side b.lb-guide {
            font-family: "Poppins", sans-serif;
            font-size: 44px;
            font-weight: 600;
            color: var(--navy);
            letter-spacing: 2px;
        }

        .hero-side b.lb-pack {
            font-family: "Poppins", sans-serif;
            font-size: 30px;
            font-weight: 600;
            color: var(--ink);
        }

        .lb-from {
            padding: 8px 12px;
            border: 1px solid var(--line);
            border-radius: 6px;
            font-size: 10px;
            line-height: 1.5;
            color: var(--ink2);
        }

        .lb-from b {
            color: var(--ink);
        }

        .lb-page {
            break-after: page;
        }

        .lb-page .sec {
            margin-top: 10px;
        }

        .lb-page .kv {
            padding: 6px 10px;
        }

        .lb-page:last-child {
            break-after: auto;
        }
    </style>
</head>

<body class="po">
    @foreach ($packages as $index => $package)
        @php
            $lines = $package->details->groupBy('dispatch_order_detail_id');
            $units = (int) $package->details->sum('quantity');
        @endphp
        <div class="lb-page">
            <table class="kh">
                <tr>
                    <td style="width: 22%;"><img src="{{ $logo }}" style="width: 105px;"></td>
                    <td class="kh-title">RÓTULO DE DESPACHO</td>
                    <td style="width: 14%;"><img src="{{ $qr }}" style="width: 74px; height: 74px;"></td>
                </tr>
            </table>

            <div class="hero">
                <div class="hero-ref"><span>Orden de despacho</span><b>{{ $order->consecutive }}</b></div>
                <div class="hero-side">
                    <div><span>N° guía de despacho</span><b class="lb-guide">{{ $guide }}</b></div>
                    <div><span>Paquete</span><b class="lb-pack">{{ $package->number }} de {{ $total }}</b></div>
                </div>
            </div>

            <div class="sec">
                <div class="lb-from">
                    <b>REMITENTE · {{ $order->headquarter->enterprise->name ?? '-' }}</b> · {{ $join($order->headquarter->enterprise->document_type->name ?? null, $order->headquarter->enterprise->document ?? null) }}<br>
                    {{ collect([$order->headquarter?->address, $order->headquarter?->neighborhood, $order->headquarter?->location?->name, $order->headquarter?->location?->department?->name])->filter()->implode(' · ') }}
                </div>
            </div>

            <div class="sec">
                <div class="sec-title">Destinatario</div>
                <div class="grid">
                    <div class="kv kv-span2"><span>Cliente</span><b>{{ $company->name ?? '-' }}</b></div>
                    <div class="kv"><span>NIT - sucursal</span><b>{{ ($company->document ?? '-') . '-' . $branch->code }}</b></div>
                    <div class="kv"><span>Sucursal</span><b>{{ $branch->name }}</b></div>
                    <div class="kv"><span>Departamento</span><b>{{ $department ?? '-' }}</b></div>
                    <div class="kv"><span>Ciudad</span><b>{{ $city ?? '-' }}</b></div>
                    <div class="kv kv-span2"><span>Dirección</span><b>{{ $branch->address }}{{ $branch->neighborhood ? ' · ' . $branch->neighborhood : '' }}</b></div>
                    <div class="kv kv-wide"><span>Teléfono</span><b>{{ $phone ?: '-' }}</b></div>
                </div>
            </div>

            <div class="sec">
                <div class="sec-title">Contenido del paquete</div>
                <div class="grid">
                    <div class="kv"><span>Empaque</span><b>{{ strtoupper($package->package_type->name ?? '-') }}</b></div>
                    <div class="kv"><span>Peso</span><b>{{ rtrim(rtrim(number_format((float) $package->weight, 2, ',', '.'), '0'), ',') }} kg</b></div>
                    <div class="kv"><span>Referencias</span><b>{{ $lines->count() }}</b></div>
                    <div class="kv"><span>Unidades</span><b>{{ $units }} UNDS</b></div>
                    <div class="kv kv-span2"><span>Transportadora</span><b>@if ($carrier_logo)<img src="{{ $carrier_logo }}" style="height: 30px; vertical-align: middle; margin-right: 8px;">@endif{{ $order->carrier->name ?? '-' }}</b></div>
                    <div class="kv kv-span2"><span>Facturas</span><b>{{ $invoices }}</b></div>
                </div>
            </div>

            <div class="sec">
                <div class="sec-title">Personas</div>
                <div class="grid people" style="grid-template-columns: repeat(5, 1fr);">
                    <div class="kv"><span>Filtró</span><b>{{ ($person = $order->created_by?->employee?->person) ? mb_strtoupper(trim($person->names . ' ' . $person->last_names)) : 'N/A' }}</b></div>
                    <div class="kv"><span>Alistó</span><b>{{ ($person = $order->picking_order?->created_by?->employee?->person) ? mb_strtoupper(trim($person->names . ' ' . $person->last_names)) : 'N/A' }}</b></div>
                    <div class="kv"><span>Empacó</span><b>{{ ($person = $packing->created_by?->employee?->person) ? mb_strtoupper(trim($person->names . ' ' . $person->last_names)) : 'N/A' }}</b></div>
                    <div class="kv"><span>Facturó</span><b>{{ ($person = $order->invoiced_audit?->user?->employee?->person) ? mb_strtoupper(trim($person->names . ' ' . $person->last_names)) : 'N/A' }}</b></div>
                    <div class="kv"><span>Despachó</span><b>{{ ($person = $order->dispatched_audit?->user?->employee?->person) ? mb_strtoupper(trim($person->names . ' ' . $person->last_names)) : 'N/A' }}</b></div>
                </div>
            </div>
        </div>
    @endforeach
</body>

</html>
@endif

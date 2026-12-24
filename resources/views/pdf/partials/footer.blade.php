{{-- Pie de página: plantilla de Chrome aparte que se repite en cada hoja. Con `$address` (dirección de la sede de la empresa) la muestra encima --}}
<style>
    @foreach ([['Inter', 400, 'Inter-Regular'], ['Inter', '500 800', 'Inter-Bold']] as [$family, $weight, $file])
        @font-face {
            font-family: "{{ $family }}";
            font-weight: {{ $weight }};
            src: url("data:font/ttf;base64,{{ base64_encode(file_get_contents(storage_path('fonts/' . $file . '.ttf'))) }}") format("truetype");
        }
    @endforeach

    .kf {
        width: calc(100% - 40mm);
        margin: 0 20mm;
        border-top: 1.2px solid #334155;
        padding-top: 6px;
        display: flex;
        align-items: center;
        gap: 20px;
        font-family: "Inter", sans-serif;
        color: #0f172a;
        -webkit-print-color-adjust: exact;
    }

    .kf-meta {
        flex: 1;
        display: grid;
        grid-template-columns: auto auto;
        gap: 1px 22px;
        font-size: 7.5px;
        font-weight: 700;
    }

    .kf-meta span {
        display: inline-block;
        width: 78px;
        color: #64748b;
        font-size: 6.5px;
        font-weight: 400;
        text-transform: uppercase;
        letter-spacing: 0.6px;
    }

    .kf-address {
        flex: 1.2;
        font-size: 7.5px;
        line-height: 1.5;
    }

    .kf-address span {
        display: block;
        color: #64748b;
        font-size: 6.5px;
        font-weight: 400;
        text-transform: uppercase;
        letter-spacing: 0.6px;
    }
</style>
<div class="kf">
    <img src="{{ $kanri }}" style="height: 28px;">
    @if (!empty($address))
        <div class="kf-address"><span>Dirección de la sede</span><b>{{ $address }}</b></div>
    @endif
    <div class="kf-meta">
        <div><span>Código</span>{{ $code ?? '-' }}</div>
        <div><span>Versión</span>{{ $version ?? '01' }}</div>
        <div><span>Vigente desde</span>{{ $since ?? '13/04/2026' }}</div>
        <div><span>Impreso</span>{{ now()->format('d/m/Y · h:i a') }}</div>
    </div>
    <div style="font-size: 8.5px;">Página <b class="pageNumber"></b> de <b class="totalPages"></b></div>
</div>

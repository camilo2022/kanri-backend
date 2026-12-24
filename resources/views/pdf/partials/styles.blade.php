{{-- Fuentes y estilos compartidos de los PDF (los mismos de la orden de producción y la ficha técnica) más lo propio de las tablas agrupadas por marca --}}
@foreach ([['Inter', 400, 'Inter-Regular'], ['Inter', '500 800', 'Inter-Bold'], ['Poppins', 400, 'Poppins-Regular'], ['Poppins', '500 800', 'Poppins-SemiBold']] as [$family, $weight, $file])
    @font-face {
        font-family: "{{ $family }}";
        font-weight: {{ $weight }};
        src: url("file:///{{ ltrim(str_replace('\\', '/', storage_path('fonts/' . $file . '.ttf')), '/') }}") format("truetype");
    }
@endforeach

{!! file_get_contents(resource_path('css/pdf.styles.css')) !!}

/* Tablas con las referencias agrupadas por marca: una fila de título por marca y su subtotal */
table.t.sizes td.left,
table.t.sizes th.left {
    text-align: left;
}

table.t.sizes tr.brand td {
    background: var(--blue-50);
    color: var(--navy);
    font-family: "Poppins", sans-serif;
    font-weight: 600;
    font-size: 9.5px;
    letter-spacing: 1px;
    text-transform: uppercase;
    text-align: left;
}

table.t.sizes tr.subtotal td {
    background: #f8fafc;
    font-weight: 700;
    color: var(--ink);
}

.po-two {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 18px;
}

.po-two .grid {
    grid-template-columns: repeat(2, 1fr);
}

.people {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
}

/* Más compacto que la orden de producción: la tabla empieza en la página 1 y sigue en la siguiente, con su encabezado repetido */
body.po .sec {
    margin-top: 14px;
}

body.po .tcard {
    break-inside: auto;
}

body.po table.t.sizes tr {
    break-inside: avoid;
}

body.po table.t.sizes thead {
    display: table-header-group;
}

body.po .people .kv {
    break-inside: avoid;
}

body.po .grid.people {
    break-inside: avoid;
}


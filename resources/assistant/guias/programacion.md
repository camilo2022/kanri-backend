# Guía: programación

Sirve para responder qué lotes están programados un día en un proceso o en un puesto, cuántas unidades son, en qué estado están y cuándo se programó un lote. Los nombres de tablas y columnas de esta guía son solo para armar el SQL: nunca se los muestres a la persona.

## Cómo está guardado

- **Lote** = referencia + corte, por ejemplo BL172051-A. Se arma con `products.code` y `production_orders.cut`. El consecutivo PO… es interno: no lo muestres.
- **Código que escribe la persona:** lo que va antes del ÚLTIMO guion es la referencia y lo que va después es el corte. BL172051-A → referencia BL172051, corte A. Si la referencia trae guiones (ABC-12-B), la referencia es ABC-12 y el corte B.
- **Fecha por proceso:** `production_order_details` con `model_type = 'App\\Models\\Process'`, `model_id` = el proceso (tabla `subitems`, del catálogo cuyo nombre en `items` es «Procesos») y la fecha en `settings.date` ('AAAA-MM-DD'). Es UNA fecha por lote y proceso; esa fila no trae unidades.
- **Unidades del lote:** suma de `production_order_detail_quantities.quantity` de las filas de `production_order_details` con `model_type = 'App\\Models\\Product'`, de TODOS los destinos (NACIONAL, MEDELLIN, STARA). Es la curva total del lote, NO las unidades que llegaron al proceso. Dilo siempre: «unidades del lote».
- **Programación por puesto:** `productivity_details` con `model_type = 'App\\Models\\Subprocess'` (`model_id` = el puesto, en `subitems`, del catálogo «Subprocesos»), unida a su turno (`productivity`, columna `date`). `settings.scheduled` trae `start`, `end` y `units`; si existe `settings.scanned_at` ya se empezó a trabajar; `settings.produced` es lo producido.
- **Estado de la ficha en el proceso:** `technical_sheet_details.status` (Pendiente, En revision, Aprobado). Pendiente bloquea programar y trabajar ese proceso. Los procesos que no están en la ficha (por ejemplo SATELITE) no tienen estado: viene NULL, di «sin estado».
- **Estado del lote:** `production_orders.status` (Pendiente o Aprobado).
- Para encontrar un proceso o un puesto se une `subitems` con `items` por el NOMBRE del catálogo ('Procesos' o 'Subprocesos'), nunca por un número fijo.

## Nombres

Procesos que se programan: CORTE, ALISTAMIENTO, SATELITE, CONFECCION, ENSAMBLE, PRETINTORERIA, LAVANDERIA, TERMINACIÓN. Otros procesos: DISEÑO, BODEGA, EXTRAVIADO.

Puestos (subprocesos):
- CORTE: EXTENDIDO, CORTADO, ETIQUETADO, REVISIÓN CORTE.
- ALISTAMIENTO: EMBONAR, PINZAS, CERRADORA, PARCHADORA, COLLARÍN, CIERRES.
- CONFECCION: MODULO 1 a MODULO 7.
- ENSAMBLE: UNIR PRETINA, EMPRETINADO, ABRIR Y CORTAR PUNTAS, HACER PUNTAS, HACER BOTAS, PASANTERA.
- PRETINTORERIA: PRESILLA, MOLL, VOLTEAR PANTALÓN, OJAL, DESPELUZADO.
- LAVANDERIA: MANUALIDADES SIN QUÍMICOS, ARRUGAS, MANUALIDADES CON QUÍMICOS, LAVADO 1, EFECTO TRAPO, LAVADO 2, SEDA, CENTRIFUGADO 1, SECADO 1, LAVADO 3, CENTRIFUGADO 2, SECADO 2, REVISIÓN, PLANCHA.
- TERMINACIÓN: TACHES, GARRA, TRANSFERS, MESÓN, CAUCHO, METER TIRA, CORDÓN + OJAL, CONTADOR, CORTAR PASADOR, REVISIÓN DE CALIDAD.

Ojo: REVISIÓN (lavandería), REVISIÓN CORTE (corte) y REVISIÓN DE CALIDAD (terminación) son puestos distintos. Si la persona dice solo «revisión» sin decir el proceso, pregúntale cuál. Con `=` el nombre no distingue mayúsculas ni tildes ('revision corte' encuentra REVISIÓN CORTE), pero debe ser el nombre completo.

## Qué esperar de los datos

- «Hoy» y «mañana» salen de la fecha del contexto. Las fechas van en el SQL como 'AAAA-MM-DD' (por ejemplo '2026-12-09'); nunca uses CURDATE(), NOW() ni CURRENT_DATE, para que al volver a ejecutar la consulta traiga el mismo día.
- Si una consulta no devuelve filas, dilo así, ofrece la fecha del proceso (consulta lotes_proceso_fecha) y no inventes.

## Consultas (cambia solo lo que está entre corchetes: [PROCESO], [PUESTO], [FECHA], [REFERENCIA], [CORTE])

### lotes_proceso_fecha

Lotes programados en un proceso en una fecha, con unidades del lote y estados.

```sql
SELECT CONCAT(pr.code, '-', po.cut) AS lote, COALESCE(u.unidades, 0) AS unidades_lote, po.status AS estado_lote, tsd.status AS estado_ficha_en_proceso
FROM production_order_details d
JOIN subitems p ON p.id = d.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN technical_sheet_details tsd ON tsd.technical_sheet_id = ts.id AND tsd.model_type = 'App\\Models\\Process' AND tsd.model_id = p.id
LEFT JOIN (SELECT dp.production_order_id, SUM(q.quantity) AS unidades FROM production_order_details dp JOIN production_order_detail_quantities q ON q.production_order_detail_id = dp.id WHERE dp.model_type = 'App\\Models\\Product' GROUP BY dp.production_order_id) u ON u.production_order_id = po.id
WHERE d.model_type = 'App\\Models\\Process' AND p.name = '[PROCESO]' AND JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.date')) = '[FECHA]'
ORDER BY lote LIMIT 50
```

### totales_proceso_fecha

Totales por estado de la ficha de los lotes de un proceso en una fecha. Úsala SIEMPRE antes de la lista.

```sql
SELECT tsd.status AS estado_ficha_en_proceso, COUNT(*) AS lotes, SUM(COALESCE(u.unidades, 0)) AS unidades_lote
FROM production_order_details d
JOIN subitems p ON p.id = d.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN technical_sheet_details tsd ON tsd.technical_sheet_id = ts.id AND tsd.model_type = 'App\\Models\\Process' AND tsd.model_id = p.id
LEFT JOIN (SELECT dp.production_order_id, SUM(q.quantity) AS unidades FROM production_order_details dp JOIN production_order_detail_quantities q ON q.production_order_detail_id = dp.id WHERE dp.model_type = 'App\\Models\\Product' GROUP BY dp.production_order_id) u ON u.production_order_id = po.id
WHERE d.model_type = 'App\\Models\\Process' AND p.name = '[PROCESO]' AND JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.date')) = '[FECHA]'
GROUP BY tsd.status
```

### lotes_puesto_fecha

Lotes programados en un puesto (subproceso) en una fecha, con hora, unidades y si ya se inició.

```sql
SELECT CONCAT(pr.code, '-', po.cut) AS lote, JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.scheduled.start')) AS inicio, JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.scheduled.end')) AS fin, JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.scheduled.units')) AS unidades, IF(JSON_EXTRACT(d.settings, '$.scanned_at') IS NULL, 'sin iniciar', 'iniciado') AS trabajo
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id
JOIN subitems s ON s.id = d.model_id
JOIN items isp ON isp.id = s.item_id AND isp.name = 'Subprocesos'
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
WHERE d.model_type = 'App\\Models\\Subprocess' AND s.name = '[PUESTO]' AND DATE(t.date) = '[FECHA]' AND JSON_EXTRACT(d.settings, '$.scheduled') IS NOT NULL
ORDER BY inicio LIMIT 50
```

### estado_lote

Estado y fecha programada de un lote en cada proceso. Separa antes el código que dio la persona: lo que va antes del ÚLTIMO guion es [REFERENCIA] y lo que va después es [CORTE] (BL172051-A → BL172051 y A).

```sql
SELECT p.name AS proceso, tsd.status AS estado_ficha_en_proceso, JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.date')) AS fecha_programada, po.status AS estado_lote
FROM production_orders po
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
JOIN technical_sheet_details tsd ON tsd.technical_sheet_id = ts.id AND tsd.model_type = 'App\\Models\\Process'
JOIN subitems p ON p.id = tsd.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
LEFT JOIN production_order_details d ON d.production_order_id = po.id AND d.model_type = 'App\\Models\\Process' AND d.model_id = p.id
WHERE pr.code = '[REFERENCIA]' AND po.cut = '[CORTE]'
ORDER BY p.id
```

## Cómo presentar el resultado (siempre igual)

1. Primero el total en una frase: «Hoy en corte hay 9 lotes, 1.509 unidades del lote.» Aclara siempre que son unidades del lote.
2. Luego los totales por estado de la ficha, una línea cada uno (siempre, aunque la persona haya pedido un solo estado).
3. Luego la lista corta: hasta 10 lotes con su código, unidades del lote y estado. Si hay más: «y N más; dime si quieres verlos todos».
4. Si pidió un puesto: lote, hora de inicio y fin, unidades y si ya se inició.
5. Si pidió un lote: el estado del lote, y por cada proceso su estado de ficha y su fecha programada.
6. Si no hay filas, dilo con claridad («no hay lotes programados…») y no completes con estimados.

## Sugerencias

Preguntas sugeridas que Kanri muestra en el chat (no son para Blessi: esta sección no se le envía a Claude). Cada una solo se ofrece si la persona tiene permiso para leer las tablas y catálogos que pide. `usa`: proceso (se llena con uno de sus procesos asignados, al azar; sin procesos se usa `pregunta_general`), puesto (un puesto de uno de sus procesos) o ninguno.

### programacion_dia
- titulo: Programación del día
- descripcion: Mira qué lotes hay programados hoy.
- icono: calendar
- tablas: production_order_details, production_orders, production_order_detail_quantities, technical_sheets, technical_sheet_details, products
- catalogos: Procesos
- usa: proceso
- pregunta: ¿Qué hay programado hoy en {proceso}?
- pregunta_general: ¿Qué lotes hay programados para hoy?

### estado_lote
- titulo: Estado de un lote
- descripcion: Consulta en qué va un lote y cuándo se programó.
- icono: lot
- tablas: production_orders, production_order_details, technical_sheets, technical_sheet_details, products
- catalogos: Procesos
- usa: ninguno
- pregunta: Quiero saber el estado de un lote

### programacion_puesto
- titulo: Programación por puesto
- descripcion: Revisa qué hay hoy en un puesto de trabajo.
- icono: station
- tablas: productivity_details, productivity, production_orders, technical_sheets, products
- catalogos: Subprocesos
- usa: puesto
- pregunta: ¿Qué hay hoy en {puesto}?

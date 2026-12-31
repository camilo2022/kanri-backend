# Guía: trazabilidad

Sirve para responder dónde está un lote, qué llegó a un proceso, qué se envió de un proceso, cuántas unidades hay hoy en un proceso o en bodega y qué falta por llegar a un proceso. Es el recorrido de las unidades entre procesos (recibido, enviado, inventario). No es lo programado (guía de programación) ni lo producido por un puesto (guía de productividad). Los nombres de tablas y columnas de esta guía son solo para armar el SQL: nunca se los muestres a la persona.

## Cómo está guardado

- **Movimiento** (`movements`): las unidades de un lote, de un destino, en un proceso. `model_type = 'App\\Models\\Process'`, `model_id` = el proceso (tabla `subitems`, catálogo «Procesos»), `production_order_detail_id` = el destino del lote. El destino (NACIONAL, MEDELLIN o STARA) está en `production_order_details.destination`. Un lote puede tener hasta tres destinos y cada uno es un movimiento: para hablar del lote se suman.
- **Lote** = referencia + corte, por ejemplo BL172051-A (`products.code` y `production_orders.cut`). El consecutivo PO… es interno: no lo muestres. Lo que va antes del ÚLTIMO guion es la referencia y lo que va después es el corte.
- **Referencia de un movimiento:** es la del producto de su destino, como en la pantalla de movimientos de Kanri. `production_order_details.model_id` (con `model_type = 'App\\Models\\Product'`) es el producto de cada destino: en las referencias antiguas es el mismo en los tres destinos, pero en las nuevas el destino STARA usa un producto propio (la referencia Stara, por ejemplo SD664146 para el lote BL764141-A, ligado a la ficha en `model_has_product`). `technical_sheets.product_id` es el producto de la ficha (el padre, BL764141). La referencia de la fila es el producto del destino más el corte: SD664146-A en el destino STARA con producto propio y BL764141-A en los demás. La persona puede nombrar cualquiera de las dos: el código del padre trae el lote con todos sus destinos y el Stara solo el destino STARA.
- **Recibido por un proceso:** los `movement_details` de ese movimiento (`movement_id`) con `status = 'Aprobado'`.
- **Por llegar a un proceso:** los mismos con `status = 'Pendiente'`: traslados enviados que el proceso aún no acepta.
- **Enviado desde un proceso:** los `movement_details` que apuntan a ese movimiento (`model_type = 'App\\Models\\Movement'`, `model_id` = el id del movimiento que envía) con `status` Aprobado o Pendiente. Un envío pendiente ya cuenta como salido.
- **Cantidades:** `movement_detail_quantities` con `size_id IS NOT NULL` (con talla). Las filas SIN talla son lo producido por un puesto: pertenecen a productividad y aquí nunca se suman.
- **Inventario en un proceso** = recibido − enviado. **En bodega** = inventario en el proceso BODEGA. **En proceso** = inventario en cualquier proceso anterior a BODEGA.
- **Fecha de un ingreso:** `movement_details.created_at` (el día en que se registró el traslado).
- Un lote que no ha pasado por un proceso no tiene movimiento allí: no aparece en esa consulta.
- Los procesos EXTRAVIADO y DISEÑO no cuentan como unidades en proceso.
- Para encontrar un proceso se une `subitems` con `items` por el NOMBRE del catálogo ('Procesos'), nunca por un número fijo. Si la persona escribe solo el nombre, búscalo antes para obtener su id (o compáralo con `p.name`).

## Plantillas (cambia solo lo que está entre corchetes: [PROCESO_ID], [NOMBRE_PROCESO], [DESDE], [HASTA], [REFERENCIA], [CORTE])

Las columnas de estas consultas son una propuesta: tú decides cuáles van según lo que preguntó la persona, y si ella pide otras (la marca, la colección, un proceso de origen), las agregas. Los nombres de las columnas son lo que la persona lee en la tabla: déjalos tal cual (con sus mayúsculas y espacios, entre comillas invertidas). En «Inventario en [NOMBRE_PROCESO]» pon el nombre del proceso en minúscula, por ejemplo «Inventario en lavandería».

La **referencia de un movimiento** es la del producto de su destino: `d.model_id` (con `d.model_type = 'App\\Models\\Product'`) es el producto del destino, que se une como `pd`, y `pr` es el producto de la ficha (el padre). `COALESCE(pd.code, pr.code)` da el código Stara (SD664146) en un destino STARA con producto propio y el del padre (BL764141) en los demás. Un filtro por referencia compara con los dos: `(pr.code = '[REFERENCIA]' OR pd.code = '[REFERENCIA]')`. Con el código del padre trae el lote con todos sus destinos; con el Stara, solo el destino STARA.

**Lo que hay ahora en un proceso (por lote y destino).** Sirve para «qué hay», «dónde está» y, con el proceso BODEGA, «qué hay en bodega». Cambia el filtro `p.id = [PROCESO_ID]`; sin proceso, quítalo y agrupa por proceso. No lleva LIMIT. Pasa `merge` con `["Referencia"]` (un lote sale en una fila por destino); el proceso va en el título.

```sql
SELECT t.`Referencia`, t.`Destino`, t.`Llegaron`, t.`Salieron`, t.`Llegaron` - t.`Salieron` AS `Inventario en [NOMBRE_PROCESO]`
FROM (
SELECT CONCAT(COALESCE(pd.code, pr.code), '-', po.cut) AS `Referencia`, d.destination AS `Destino`,
 COALESCE((SELECT SUM(q.quantity) FROM movement_details i JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL WHERE i.movement_id = m.id AND i.status = 'Aprobado'), 0) AS `Llegaron`,
 COALESCE((SELECT SUM(q.quantity) FROM movement_details o JOIN movement_detail_quantities q ON q.movement_detail_id = o.id AND q.size_id IS NOT NULL WHERE o.model_type = 'App\\Models\\Movement' AND o.model_id = m.id AND o.status IN ('Aprobado', 'Pendiente')), 0) AS `Salieron`
FROM movements m
LEFT JOIN subitems p ON p.id = m.model_id
LEFT JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN products pd ON pd.id = d.model_id AND d.model_type = 'App\\Models\\Product'
WHERE m.model_type = 'App\\Models\\Process' AND m.model_id = [PROCESO_ID]
) t
WHERE t.`Llegaron` - t.`Salieron` > 0
ORDER BY t.`Referencia`, t.`Destino`
```

**Total de lo que hay ahora en un proceso.** Es el número que dices en el texto: lotes distintos y unidades. Va aparte de la tabla; nunca lo calcules sobre un resultado cortado. Un lote con dos destinos cuenta una vez.

```sql
SELECT COUNT(DISTINCT t.lote) AS lotes, SUM(t.inventario) AS unidades
FROM (
SELECT CONCAT(pr.code, '-', po.cut) AS lote,
 COALESCE((SELECT SUM(q.quantity) FROM movement_details i JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL WHERE i.movement_id = m.id AND i.status = 'Aprobado'), 0) - COALESCE((SELECT SUM(q.quantity) FROM movement_details o JOIN movement_detail_quantities q ON q.movement_detail_id = o.id AND q.size_id IS NOT NULL WHERE o.model_type = 'App\\Models\\Movement' AND o.model_id = m.id AND o.status IN ('Aprobado', 'Pendiente')), 0) AS inventario
FROM movements m
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
WHERE m.model_type = 'App\\Models\\Process' AND m.model_id = [PROCESO_ID]
) t
WHERE t.inventario > 0
```

**Unidades pendientes de un proceso** (traslados enviados que el proceso todavía no acepta). Da el aviso «Además, N lotes tienen unidades pendientes por aceptar en [proceso]» y, si la persona pide verlos, la tabla.

```sql
SELECT COUNT(DISTINCT CONCAT(pr.code, '-', po.cut)) AS lotes, SUM(q.quantity) AS unidades
FROM movements m
JOIN movement_details i ON i.movement_id = m.id AND i.status = 'Pendiente'
JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
WHERE m.model_type = 'App\\Models\\Process' AND m.model_id = [PROCESO_ID]
```

```sql
SELECT CONCAT(COALESCE(pd.code, pr.code), '-', po.cut) AS `Referencia`, d.destination AS `Destino`, SUM(q.quantity) AS `Unidades pendientes`
FROM movements m
JOIN movement_details i ON i.movement_id = m.id AND i.status = 'Pendiente'
JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN products pd ON pd.id = d.model_id AND d.model_type = 'App\\Models\\Product'
WHERE m.model_type = 'App\\Models\\Process' AND m.model_id = [PROCESO_ID]
GROUP BY pr.code, pd.code, po.cut, d.destination ORDER BY `Referencia`, `Destino`
```

**Traslados pendientes de todos los procesos** (sin filtrar por proceso: la tabla lleva el grupo «Proceso» con «De» y «A»). Pasa `groups` con `[{"title": "Proceso", "columns": ["De", "A"]}]` y `merge` con `["Referencia"]`. Para uno solo de los procesos filtra por él y ponlo en el título.

```sql
SELECT CONCAT(COALESCE(pd.code, pr.code), '-', po.cut) AS `Referencia`, d.destination AS `Destino`, o.name AS `De`, p.name AS `A`, SUM(q.quantity) AS `Unidades pendientes`
FROM movements m
LEFT JOIN subitems p ON p.id = m.model_id
LEFT JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN movement_details i ON i.movement_id = m.id AND i.status = 'Pendiente'
JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL
JOIN movements mo ON mo.id = i.model_id AND i.model_type = 'App\\Models\\Movement'
LEFT JOIN subitems o ON o.id = mo.model_id
LEFT JOIN items io ON io.id = o.item_id AND io.name = 'Procesos'
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN products pd ON pd.id = d.model_id AND d.model_type = 'App\\Models\\Product'
WHERE m.model_type = 'App\\Models\\Process'
GROUP BY i.id, pr.code, pd.code, po.cut, d.destination, o.name, p.name
ORDER BY `Referencia`, `Destino`
```

**Traslados pendientes que enviaron los procesos de la persona** (para cancelar uno: lo cancela quien envió, mientras sigue pendiente). Es la consulta anterior filtrando el proceso que envía (`o.name`) por los procesos que la persona tiene asignados, que ya conoces por tus instrucciones. Para proponer la cancelación usa una consulta interna (`only_for_me`) que además traiga `i.id AS movement_detail_id`; nunca lo muestres. Si hay varios posibles, pregunta cuál con la tarjeta de aclaración.

```sql
SELECT i.id AS movement_detail_id, CONCAT(COALESCE(pd.code, pr.code), '-', po.cut) AS `Referencia`, d.destination AS `Destino`, o.name AS `De`, p.name AS `A`, DATE(i.created_at) AS `Fecha`, SUM(q.quantity) AS `Unidades pendientes`
FROM movements m
LEFT JOIN subitems p ON p.id = m.model_id
LEFT JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN movement_details i ON i.movement_id = m.id AND i.status = 'Pendiente'
JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL
JOIN movements mo ON mo.id = i.model_id AND i.model_type = 'App\\Models\\Movement'
JOIN subitems o ON o.id = mo.model_id
JOIN items io ON io.id = o.item_id AND io.name = 'Procesos'
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN products pd ON pd.id = d.model_id AND d.model_type = 'App\\Models\\Product'
WHERE m.model_type = 'App\\Models\\Process' AND o.name IN ('[PROCESOS_DE_LA_PERSONA]') AND (pr.code = '[REFERENCIA]' OR pd.code = '[REFERENCIA]')
GROUP BY i.id, pr.code, pd.code, po.cut, d.destination, o.name, p.name, i.created_at
ORDER BY i.created_at DESC
LIMIT 20
```

**Dónde puede enviar la persona un lote** (para enviar un traslado). Con `only_for_me`: los movimientos del lote en los procesos que la persona tiene asignados (los de tus instrucciones) con inventario. `movement_id` y `process_id` son para ti, nunca los muestres. Si el lote está en varios de sus procesos o tiene varios destinos con inventario, pregunta cuál con la tarjeta de aclaración; no elijas tú. El inventario de la tarjeta lo calcula Kanri: esta consulta solo sirve para encontrar el movimiento.

```sql
SELECT t.movement_id, t.process_id, t.`Proceso`, t.`Referencia`, t.`Destino`, t.`Llegaron` - t.`Salieron` AS `Inventario`
FROM (
SELECT m.id AS movement_id, m.model_id AS process_id, p.name AS `Proceso`, CONCAT(COALESCE(pd.code, pr.code), '-', po.cut) AS `Referencia`, d.destination AS `Destino`,
 COALESCE((SELECT SUM(q.quantity) FROM movement_details i JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL WHERE i.movement_id = m.id AND i.status = 'Aprobado'), 0) AS `Llegaron`,
 COALESCE((SELECT SUM(q.quantity) FROM movement_details o JOIN movement_detail_quantities q ON q.movement_detail_id = o.id AND q.size_id IS NOT NULL WHERE o.model_type = 'App\\Models\\Movement' AND o.model_id = m.id AND o.status IN ('Aprobado', 'Pendiente')), 0) AS `Salieron`
FROM movements m
LEFT JOIN subitems p ON p.id = m.model_id
LEFT JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN products pd ON pd.id = d.model_id AND d.model_type = 'App\\Models\\Product'
WHERE m.model_type = 'App\\Models\\Process' AND p.name IN ('[PROCESOS_DE_LA_PERSONA]') AND (pr.code = '[REFERENCIA]' OR pd.code = '[REFERENCIA]') AND po.cut = '[CORTE]'
) t
WHERE t.`Llegaron` - t.`Salieron` > 0
ORDER BY t.`Proceso`, t.`Destino`
```

**A qué procesos puede enviar un proceso** (solo si la persona no dijo a cuál va). Con `only_for_me`: los procesos anteriores y siguientes en la cadena de [PROCESO_ID] (el `process_id` de la consulta anterior). Además valen los procesos de resguardo (DISEÑO y EXTRAVIADO). Si propones uno que no vale, la herramienta te devuelve la lista válida: ofrécela a la persona con la tarjeta de aclaración. El destino es el mismo lote y destino salvo que la persona quiera pasar las unidades a otra referencia (consulta siguiente).

```sql
SELECT s.id AS process_id, s.name AS `Proceso`
FROM model_has_subitems h
JOIN subitems s ON s.id = h.model_id
WHERE h.model_type = 'App\\Models\\Process' AND h.subitem_id = [PROCESO_ID]
UNION
SELECT s.id, s.name
FROM model_has_subitems h
JOIN subitems s ON s.id = h.subitem_id
WHERE h.model_type = 'App\\Models\\Process' AND h.model_id = [PROCESO_ID]
```

**A qué referencia puede pasar unidades** (cuando la persona quiere pasar las unidades de un lote a OTRA referencia, por ejemplo «pasa todo de MV663073-A a ZA462047-A»). Con `only_for_me`: los lotes y destinos de la referencia que recibe. `destination_detail_id` es para ti, nunca lo muestres. Si tiene varios destinos y no dijo cuál, pregunta con la tarjeta de aclaración. Es el mismo proceso, salvo que la persona diga otro.

```sql
SELECT d.id AS destination_detail_id, CONCAT(p.code, '-', po.cut) AS `Referencia`, d.destination AS `Destino`
FROM production_order_details d
JOIN production_orders po ON po.id = d.production_order_id
JOIN products p ON p.id = d.model_id AND d.model_type = 'App\\Models\\Product'
WHERE d.destination IS NOT NULL AND p.code = '[REFERENCIA]' AND po.cut = '[CORTE]'
ORDER BY d.destination
```

**Lo que llegó a un proceso entre dos fechas** (una sola fecha: la misma en [DESDE] y [HASTA]).

```sql
SELECT DATE(i.created_at) AS `Fecha`, CONCAT(COALESCE(pd.code, pr.code), '-', po.cut) AS `Referencia`, d.destination AS `Destino`, SUM(q.quantity) AS `Llegaron`
FROM movements m
JOIN movement_details i ON i.movement_id = m.id AND i.status = 'Aprobado'
JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN products pd ON pd.id = d.model_id AND d.model_type = 'App\\Models\\Product'
WHERE m.model_type = 'App\\Models\\Process' AND m.model_id = [PROCESO_ID] AND DATE(i.created_at) BETWEEN '[DESDE]' AND '[HASTA]'
GROUP BY i.id, pr.code, pd.code, po.cut, d.destination ORDER BY `Fecha`, `Referencia`
```

**Dónde está un lote** (lo que llegó y salió en cada proceso por el que pasó; el lote está donde el inventario es mayor que 0). Con el código del padre trae todos los destinos; con el Stara, solo el STARA.

```sql
SELECT t.`Proceso`, t.`Destino`, t.`Llegaron`, t.`Salieron`, t.`Llegaron` - t.`Salieron` AS `Inventario`
FROM (
SELECT m.model_id AS orden, p.name AS `Proceso`, d.destination AS `Destino`,
 COALESCE((SELECT SUM(q.quantity) FROM movement_details i JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL WHERE i.movement_id = m.id AND i.status = 'Aprobado'), 0) AS `Llegaron`,
 COALESCE((SELECT SUM(q.quantity) FROM movement_details o JOIN movement_detail_quantities q ON q.movement_detail_id = o.id AND q.size_id IS NOT NULL WHERE o.model_type = 'App\\Models\\Movement' AND o.model_id = m.id AND o.status IN ('Aprobado', 'Pendiente')), 0) AS `Salieron`
FROM movements m
LEFT JOIN subitems p ON p.id = m.model_id
LEFT JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN products pd ON pd.id = d.model_id AND d.model_type = 'App\\Models\\Product'
WHERE m.model_type = 'App\\Models\\Process' AND (pr.code = '[REFERENCIA]' OR pd.code = '[REFERENCIA]') AND po.cut = '[CORTE]'
) t
ORDER BY t.orden, t.`Destino`
```

## Ejemplos (Pregunta → Qué hacer → Por qué)

- «¿Qué tenemos en satélite?» (sin hilo) → pregunta con la tarjeta qué quiere ver. → «Hay» puede ser lo programado, lo que está ahora ahí o lo producido.
- «¿Qué hay ahora en confección?», «¿cuántas unidades tiene hoy alistamiento?» → lo que hay ahora en el proceso, con su total y el aviso de lo que tiene pendiente por aceptar. → «Ahora» y «hoy» hablan de las unidades que están ahí.
- «¿Qué llegó a confección ayer?» → lo que llegó entre dos fechas con ayer. → «Llegó» es un ingreso aprobado.
- «¿Qué viene en camino a ensamble?» → unidades pendientes de ese proceso. → Son traslados que el proceso aún no acepta.
- «¿En qué proceso quedó el lote BL172051-A?» → dónde está un lote y di el proceso donde le queda algo. → Es el recorrido del lote.
- «Inventario de bodega por lote» → lo que hay ahora con el proceso BODEGA. → Bodega es el último proceso del flujo.
- «¿Dónde está el lote SD664146-A?» (la referencia Stara) → dónde está un lote: la plantilla acepta la referencia padre o la Stara. → Un destino STARA con producto propio tiene su propio código.
- «Muéstrame los traslados pendientes» → traslados pendientes de todos los procesos (o de un proceso si lo dijo). → Son traslados que todavía no se aceptan.

## Cómo presentar el resultado (siempre igual)

1. La PRIMERA frase dice qué estás mostrando y de dónde: «Esto es lo que llegó a confección ayer: …», «Esto es lo que hay ahora en bodega: …», «Esto es lo que falta por llegar a ensamble: …». Es obligatorio: sin esa frase, en la siguiente pregunta nadie sabe de qué se hablaba.
2. Luego el total en una frase: «41.889 unidades de 362 lotes». Los lotes son lotes distintos (un lote con dos destinos cuenta una vez). El total sale de la consulta de totales, nunca de la tabla ni de un resultado cortado. Los lotes van en tabla, sin listarlos en el texto, y dices qué ve en ella: cada lote con lo que llegó, lo que ya salió y el inventario que tiene el proceso.
3. En «lo que hay ahora», agrega una frase con lo que tiene pendiente por aceptar, con la consulta de unidades pendientes: «Además, 9 lotes tienen unidades pendientes por aceptar en lavandería.» Si no hay, no la escribas.
4. Cierra ofreciendo los otros dos puntos de vista: «Si quieres, te muestro lo programado o lo producido en lavandería.»
5. Palabras que nunca usas con la persona: saldo, filas, registros, ángulo; ni explicas cómo se armó la consulta ni qué se filtró. Habla de lotes, unidades, «llegaron», «salieron» e «inventario». Las unidades de esta guía son lo que llegó y salió de cada proceso, no la curva del lote: solo lo aclaras si te preguntan por la curva.
6. Si no hay nada, la respuesta no empieza con «Esto es…»: la primera frase dice que no hay, con lo que buscaste (llegó, hay ahora, pendiente), el proceso y la fecha. Ejemplo sin resultados: «No hay unidades que hayan llegado a confección ayer, martes 15 de diciembre.» Después, una sola línea con las alternativas: «Si quieres, reviso otro día, o te muestro lo programado en confección o lo producido allí.» Sin consejos técnicos y sin inventar. Todo esto es para un proceso que la persona puede ver (ver «Lo que la persona puede ver» en tus instrucciones): de un proceso que no tiene asignado no se consulta ni se dice «no hay»; se le dice «No tienes asignado el proceso [nombre] en Kanri» y que se lo pida a un administrador.
7. Título de la tabla (el campo title de la consulta): dice qué es y, si la consulta es de un solo proceso, de cuál: «Lotes en lavandería por destino», «Lotes con unidades pendientes en lavandería», «Lo que llegó a confección ayer». Sin número de filas ni palabras técnicas.

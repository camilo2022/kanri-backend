# Guía: trazabilidad

Sirve para responder dónde está un lote, qué llegó a un proceso, qué se envió de un proceso, cuántas unidades hay hoy en un proceso o en bodega y qué falta por llegar a un proceso. Es el recorrido de las unidades entre procesos (recibido, enviado, inventario). No es lo programado (guía de programación) ni lo producido por un puesto (guía de productividad). Los nombres de tablas y columnas de esta guía son solo para armar el SQL: nunca se los muestres a la persona.

## Cómo está guardado

- **Movimiento** (`movements`): las unidades de un lote, de un destino, en un proceso. `model_type = 'App\\Models\\Process'`, `model_id` = el proceso (tabla `subitems`, catálogo «Procesos»), `production_order_detail_id` = el destino del lote. El destino (NACIONAL, MEDELLIN o STARA) está en `production_order_details.destination`. Un lote puede tener hasta tres destinos y cada uno es un movimiento: para hablar del lote se suman.
- **Lote** = referencia + corte, por ejemplo BL172051-A (`products.code` y `production_orders.cut`). El consecutivo PO… es interno: no lo muestres. Lo que va antes del ÚLTIMO guion es la referencia y lo que va después es el corte.
- **Recibido por un proceso:** los `movement_details` de ese movimiento (`movement_id`) con `status = 'Aprobado'`.
- **Por llegar a un proceso:** los mismos con `status = 'Pendiente'`: traslados enviados que el proceso aún no acepta.
- **Enviado desde un proceso:** los `movement_details` que apuntan a ese movimiento (`model_type = 'App\\Models\\Movement'`, `model_id` = el id del movimiento que envía) con `status` Aprobado o Pendiente. Un envío pendiente ya cuenta como salido.
- **Cantidades:** `movement_detail_quantities` con `size_id IS NOT NULL` (con talla). Las filas SIN talla son lo producido por un puesto: pertenecen a productividad y aquí nunca se suman.
- **Inventario en un proceso** = recibido − enviado. **En bodega** = inventario en el proceso BODEGA. **En proceso** = inventario en cualquier proceso anterior a BODEGA.
- **Fecha de un ingreso:** `movement_details.created_at` (el día en que se registró el traslado).
- Un lote que no ha pasado por un proceso no tiene movimiento allí: no aparece en esa consulta.
- Los procesos EXTRAVIADO y DISEÑO no cuentan como unidades en proceso.
- Para encontrar un proceso se une `subitems` con `items` por el NOMBRE del catálogo ('Procesos'), nunca por un número fijo. Si la persona escribe solo el nombre, búscalo antes para obtener su id (o compáralo con `p.name`).

## Convive con show_transfers

Cuando la persona pide VER los traslados pendientes por aceptar (los suyos o los de una referencia o lote), usa show_transfers como siempre: Kanri arma las tablas. Esta guía cubre el resto: cifras por proceso, por lote y por fecha. Cuando show_transfers se retire, los pendientes se contestarán con las consultas de abajo.

## Plantillas (cambia solo lo que está entre corchetes: [PROCESO_ID], [DESDE], [HASTA], [REFERENCIA], [CORTE])

**Inventario hoy en un proceso (por lote y destino).** Sirve para «qué hay», «cuántas unidades hay» y, con el proceso BODEGA, «qué hay en bodega». Cambia el filtro `p.id = [PROCESO_ID]`; sin proceso, quítalo y agrupa por proceso.

```sql
SELECT p.name AS proceso, CONCAT(pr.code, '-', po.cut) AS lote, d.destination AS destino,
 COALESCE((SELECT SUM(q.quantity) FROM movement_details i JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL WHERE i.movement_id = m.id AND i.status = 'Aprobado'), 0) AS recibido,
 COALESCE((SELECT SUM(q.quantity) FROM movement_details o JOIN movement_detail_quantities q ON q.movement_detail_id = o.id AND q.size_id IS NOT NULL WHERE o.model_type = 'App\\Models\\Movement' AND o.model_id = m.id AND o.status IN ('Aprobado', 'Pendiente')), 0) AS enviado
FROM movements m
JOIN subitems p ON p.id = m.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
WHERE m.model_type = 'App\\Models\\Process' AND p.id = [PROCESO_ID]
HAVING recibido - enviado > 0
ORDER BY lote LIMIT 50
```

**Recibido en un proceso entre dos fechas** (una sola fecha: la misma en [DESDE] y [HASTA]).

```sql
SELECT DATE(i.created_at) AS fecha, CONCAT(pr.code, '-', po.cut) AS lote, SUM(q.quantity) AS recibido
FROM movements m
JOIN movement_details i ON i.movement_id = m.id AND i.status = 'Aprobado'
JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
WHERE m.model_type = 'App\\Models\\Process' AND m.model_id = [PROCESO_ID] AND DATE(i.created_at) BETWEEN '[DESDE]' AND '[HASTA]'
GROUP BY i.id, fecha, lote ORDER BY fecha, lote LIMIT 50
```

**Por llegar a un proceso** (traslados pendientes de aceptar).

```sql
SELECT CONCAT(pr.code, '-', po.cut) AS lote, SUM(q.quantity) AS por_llegar
FROM movements m
JOIN movement_details i ON i.movement_id = m.id AND i.status = 'Pendiente'
JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
WHERE m.model_type = 'App\\Models\\Process' AND m.model_id = [PROCESO_ID]
GROUP BY lote ORDER BY lote LIMIT 50
```

**Dónde está un lote** (recibido y enviado en cada proceso por el que pasó; el inventario es la resta y el lote está donde sea mayor que 0).

```sql
SELECT p.name AS proceso, d.destination AS destino,
 COALESCE((SELECT SUM(q.quantity) FROM movement_details i JOIN movement_detail_quantities q ON q.movement_detail_id = i.id AND q.size_id IS NOT NULL WHERE i.movement_id = m.id AND i.status = 'Aprobado'), 0) AS recibido,
 COALESCE((SELECT SUM(q.quantity) FROM movement_details o JOIN movement_detail_quantities q ON q.movement_detail_id = o.id AND q.size_id IS NOT NULL WHERE o.model_type = 'App\\Models\\Movement' AND o.model_id = m.id AND o.status IN ('Aprobado', 'Pendiente')), 0) AS enviado
FROM movements m
JOIN subitems p ON p.id = m.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN production_order_details d ON d.id = m.production_order_detail_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
WHERE m.model_type = 'App\\Models\\Process' AND pr.code = '[REFERENCIA]' AND po.cut = '[CORTE]'
ORDER BY p.id LIMIT 50
```

## Ejemplos (Pregunta → Qué hacer → Por qué)

- «¿Qué tenemos en satélite?» (sin hilo) → pregunta el ángulo con la tarjeta. → «Hay» puede ser lo programado, lo que está ahora ahí o lo producido.
- «¿Qué hay ahora en confección?», «¿cuántas unidades tiene hoy alistamiento?» → inventario hoy en el proceso. → «Ahora» y «hoy» hablan de las unidades que están ahí.
- «¿Qué llegó a confección ayer?» → recibido entre dos fechas con ayer. → «Llegó» es un ingreso aprobado.
- «¿Qué viene en camino a ensamble?» → por llegar. → Son traslados pendientes de aceptar.
- «¿En qué proceso quedó el lote BL172051-A?» → dónde está un lote y di el proceso donde queda inventario. → Es el recorrido del lote.
- «Inventario de bodega por lote» → inventario hoy con el proceso BODEGA. → Bodega es el último proceso del flujo.
- «Muéstrame los traslados pendientes» → show_transfers. → Esa herramienta arma las tablas con permisos.

## Cómo presentar el resultado (siempre igual)

1. La PRIMERA frase dice el ángulo y a qué se refiere: «Esto es lo que llegó a confección ayer: …», «Esto es lo que hay ahora en bodega: …», «Esto es lo que falta por llegar a ensamble: …». Es obligatorio: sin esa frase, en la siguiente pregunta nadie sabe de qué ángulo se hablaba.
2. Luego el total de unidades y los lotes (hasta 10, con su código y unidades; los destinos del mismo lote se suman). Si hay más: «y N más; dime si quieres verlos todos».
3. Las unidades de esta guía son las que recibió o tiene el proceso, no la curva del lote. Dilo cuando haga falta.
4. Si no hay filas, dilo con claridad y di qué ángulo buscaste: «No encontré unidades recibidas en confección ayer». Ofrece los otros dos ángulos: «Si quieres, te muestro lo programado o lo producido». Sin consejos técnicos y sin inventar.

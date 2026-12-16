# Guía: productividad

Sirve para responder cuántas unidades se produjeron en un puesto o un proceso, quién trabajó, cuándo se trabajó un lote, cuánto se lleva de una referencia y qué eficiencia tuvo un trabajo, un puesto o un turno. Es lo HECHO por los puestos de trabajo. No es lo planeado (guía de programación) ni lo que llegó o está en un proceso (guía de trazabilidad). Los nombres de tablas y columnas de esta guía son solo para armar el SQL: nunca se los muestres a la persona.

## Cómo está guardado

- **Turno** (`productivity`): el día de trabajo de un proceso. `model_type = 'App\\Models\\Process'`, `model_id` = el proceso (tabla `subitems`, catálogo «Procesos»), `date`, `start_time`, `end_time`.
- **Trabajo** (`productivity_details`): un lote trabajado en un puesto dentro de un turno. `model_type = 'App\\Models\\Subprocess'`, `model_id` = el puesto (`subitems`, catálogo «Subprocesos»), `production_order_id` = el lote, `start` y `end` = cuándo empezó y terminó de verdad (`end` vacío = en curso). Si solo tiene `settings.scheduled`, está programado y aún no se ha trabajado.
- **Producido:** son las filas de `movement_detail_quantities` SIN talla (`size_id IS NULL`), una por cada ingreso sobre el que el trabajo produjo. Se unen al trabajo por `productivity_detail_models` (`model_type = 'App\\Models\\MovementDetailQuantity'`, `model_id` = el id de esa fila). Lo producido de un trabajo es la suma de su `quantity`. Las filas CON talla son lo recibido: pertenecen a trazabilidad y aquí no se suman.
- **Quién trabajó:** `productivity_detail_models` con `model_type = 'App\\Models\\Employee'` → `employees` → `people` (nombres y apellidos). Nunca muestres documento, teléfono, correo ni dirección.
- **Paradas:** `productivity_detail_models` con `model_type = 'App\\Models\\Stop'`; `settings.start` y `settings.end` dicen cuánto duró (sin `end` = abierta, no se cuenta).
- **Estándar del trabajo (`productivity_details.settings.standard`, congelado al trabajar):** `measurement` ('units' = por unidad), `capacities[0].time` con `time_unit` ('seg' o 'min') = tiempo de UNA persona por UNA unidad, y `factor` (`mode` 'none' = 1; si no, multiplica por `factor.value`).
- La fecha de un trabajo es la del turno (`productivity.date`).

## Eficiencia

**Eficiencia = minutos estándar ÷ minutos trabajados × 100**, calculada así en cada nivel:
- **Por trabajo:** estándar = producido × tiempo por unidad (en minutos) × factor; trabajado = (duración del trabajo − paradas cerradas) × número de personas.
- **Por puesto en un turno o un rango:** suma de los estándar de sus trabajos ÷ suma de los trabajados. NO promedies los porcentajes de cada trabajo.
- **Por turno (todo el proceso):** la misma suma sobre todos sus puestos. Un lote pasa por varios puestos, así que el «producido» del turno es la suma de lo que hizo cada puesto, no unidades distintas.
- Solo se calcula para trabajos con `measurement = 'units'` y terminados (`end` lleno). Los demás se dejan fuera y dices cuántos son si importa.
- Interpretación: 100 % es cumplir el estándar; más es mejor que el estándar.

## Plantillas (cambia solo lo que está entre corchetes: [PROCESO_ID], [PUESTO_ID], [FECHA], [DESDE], [HASTA], [REFERENCIA], [CORTE])

**Producido por un puesto entre dos fechas** (un solo día: la misma fecha en [DESDE] y [HASTA]).

```sql
SELECT DATE(t.date) AS fecha, s.name AS puesto, CONCAT(pr.code, '-', po.cut) AS lote, SUM(q.quantity) AS producido
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id
JOIN subitems s ON s.id = d.model_id
JOIN items isp ON isp.id = s.item_id AND isp.name = 'Subprocesos'
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
JOIN productivity_detail_models pm ON pm.productivity_detail_id = d.id AND pm.model_type = 'App\\Models\\MovementDetailQuantity'
JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL
WHERE d.model_type = 'App\\Models\\Subprocess' AND s.id = [PUESTO_ID] AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
GROUP BY d.id, fecha, puesto, lote ORDER BY fecha, lote LIMIT 50
```

**Producido en un proceso entre dos fechas, por puesto.**

```sql
SELECT DATE(t.date) AS fecha, s.name AS puesto, SUM(q.quantity) AS producido
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
JOIN subitems s ON s.id = d.model_id
JOIN items isp ON isp.id = s.item_id AND isp.name = 'Subprocesos'
JOIN productivity_detail_models pm ON pm.productivity_detail_id = d.id AND pm.model_type = 'App\\Models\\MovementDetailQuantity'
JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL
WHERE d.model_type = 'App\\Models\\Subprocess' AND t.model_id = [PROCESO_ID] AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
GROUP BY fecha, puesto ORDER BY fecha, puesto LIMIT 50
```

**Quién trabajó en un puesto entre dos fechas.**

```sql
SELECT DATE(t.date) AS fecha, CONCAT(pe.names, ' ', pe.last_names) AS empleado, CONCAT(pr.code, '-', po.cut) AS lote
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id
JOIN subitems s ON s.id = d.model_id
JOIN items isp ON isp.id = s.item_id AND isp.name = 'Subprocesos'
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
JOIN productivity_detail_models pm ON pm.productivity_detail_id = d.id AND pm.model_type = 'App\\Models\\Employee'
JOIN employees e ON e.id = pm.model_id
JOIN people pe ON pe.id = e.person_id
WHERE d.model_type = 'App\\Models\\Subprocess' AND s.id = [PUESTO_ID] AND d.start IS NOT NULL AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
ORDER BY fecha, empleado LIMIT 50
```

**Cuándo se trabajó un lote** (fecha, proceso y puesto, con lo producido y si sigue en curso). Para una referencia sin corte quita `po.cut = '[CORTE]'`.

```sql
SELECT DATE(t.date) AS fecha, p.name AS proceso, s.name AS puesto, CONCAT(pr.code, '-', po.cut) AS lote, COALESCE(SUM(q.quantity), 0) AS producido, IF(d.end IS NULL, 'en curso', 'terminado') AS trabajo
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
JOIN subitems p ON p.id = t.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN subitems s ON s.id = d.model_id
JOIN items isp ON isp.id = s.item_id AND isp.name = 'Subprocesos'
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN productivity_detail_models pm ON pm.productivity_detail_id = d.id AND pm.model_type = 'App\\Models\\MovementDetailQuantity'
LEFT JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL
WHERE d.model_type = 'App\\Models\\Subprocess' AND pr.code = '[REFERENCIA]' AND po.cut = '[CORTE]' AND d.start IS NOT NULL
GROUP BY d.id, fecha, proceso, puesto, lote ORDER BY fecha, proceso, puesto LIMIT 50
```

**Cuánto se lleva producido de una referencia, por proceso y lote.**

```sql
SELECT p.name AS proceso, CONCAT(pr.code, '-', po.cut) AS lote, SUM(q.quantity) AS producido
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
JOIN subitems p ON p.id = t.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
JOIN productivity_detail_models pm ON pm.productivity_detail_id = d.id AND pm.model_type = 'App\\Models\\MovementDetailQuantity'
JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL
WHERE d.model_type = 'App\\Models\\Subprocess' AND pr.code = '[REFERENCIA]'
GROUP BY p.id, p.name, lote ORDER BY lote, p.id LIMIT 50
```

**Eficiencia por puesto y total del proceso** entre dos fechas. La última fila (puesto vacío) es el total del turno o del rango: preséntala como «total del proceso». Para un solo puesto agrega `AND d.model_id = [PUESTO_ID]`.

```sql
SELECT s.name AS puesto, SUM(pt.producido) AS producido,
 ROUND(SUM(pt.producido * JSON_EXTRACT(d.settings, '$.standard.capacities[0].time') / IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.capacities[0].time_unit')) = 'seg', 60, 1) * IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.factor.mode')) = 'none', 1, JSON_EXTRACT(d.settings, '$.standard.factor.value'))), 1) AS minutos_estandar,
 ROUND(SUM((TIMESTAMPDIFF(SECOND, d.start, d.end) / 60 - COALESCE(paradas.minutos, 0)) * personas.n), 1) AS minutos_trabajados,
 ROUND(100 * SUM(pt.producido * JSON_EXTRACT(d.settings, '$.standard.capacities[0].time') / IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.capacities[0].time_unit')) = 'seg', 60, 1) * IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.factor.mode')) = 'none', 1, JSON_EXTRACT(d.settings, '$.standard.factor.value'))) / SUM((TIMESTAMPDIFF(SECOND, d.start, d.end) / 60 - COALESCE(paradas.minutos, 0)) * personas.n), 1) AS eficiencia_pct
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
JOIN subitems s ON s.id = d.model_id
JOIN items isp ON isp.id = s.item_id AND isp.name = 'Subprocesos'
JOIN (SELECT pm.productivity_detail_id AS detalle, SUM(q.quantity) AS producido FROM productivity_detail_models pm JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL WHERE pm.model_type = 'App\\Models\\MovementDetailQuantity' GROUP BY pm.productivity_detail_id) pt ON pt.detalle = d.id
JOIN (SELECT productivity_detail_id AS detalle, COUNT(*) AS n FROM productivity_detail_models WHERE model_type = 'App\\Models\\Employee' GROUP BY productivity_detail_id) personas ON personas.detalle = d.id
LEFT JOIN (SELECT productivity_detail_id AS detalle, SUM(TIMESTAMPDIFF(SECOND, JSON_UNQUOTE(JSON_EXTRACT(settings, '$.start')), JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end')))) / 60 AS minutos FROM productivity_detail_models WHERE model_type = 'App\\Models\\Stop' AND JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end')) IS NOT NULL GROUP BY productivity_detail_id) paradas ON paradas.detalle = d.id
WHERE d.model_type = 'App\\Models\\Subprocess' AND JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.measurement')) = 'units' AND d.end IS NOT NULL AND t.model_id = [PROCESO_ID] AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
GROUP BY s.name WITH ROLLUP
```

## Ejemplos (Pregunta → Qué hacer → Por qué)

- «¿Cuándo fue trabajada la referencia CC262305?» → cuándo se trabajó un lote, sin corte si no lo dio. → «Fue trabajada» es pasado: lo hecho por los puestos, directo y sin tarjeta.
- «¿Cuántas unidades produjo ayer el módulo 3?» → producido por un puesto con ayer. → «Produjo» es lo hecho.
- «¿Qué empleados estuvieron en el módulo 5 el viernes?» → quién trabajó con ese día. → Los empleados salen de los trabajos.
- «¿Qué avance tiene la referencia BL172051?» (sin hilo) → pregunta el ángulo con la tarjeta. → «Avance» puede ser lo producido, lo recibido en un proceso o lo programado.
- «¿Qué eficiencia tuvo el ensamble el lunes?» → eficiencia por puesto y total del proceso. → La eficiencia es de productividad aunque compare con el estándar.
- «¿Y qué avance tiene la otra referencia?» con un hilo de productividad → producido de una referencia, sin preguntar. → El hilo ya fijó el ángulo.

## Cómo presentar el resultado (siempre igual)

1. La PRIMERA frase dice el ángulo y a qué se refiere: «Esto es lo producido en la cerradora esta semana: …», «Esto es lo producido de la referencia BL172051 hasta hoy: …». Es obligatorio: sin esa frase, en la siguiente pregunta nadie sabe de qué ángulo se hablaba.
2. Luego el total y el detalle por puesto o por lote (hasta 10; si hay más: «y N más; dime si quieres verlos todos»). Las unidades son las producidas por los puestos, no la curva del lote.
3. En eficiencia di el porcentaje por puesto, el total y de qué día o rango es; con una frase corta sobre si cumplió el estándar. No muestres minutos ni fórmulas salvo que los pidan.
4. Si no hay filas, dilo con claridad y di qué ángulo buscaste: «No encontré producción de la cerradora esta semana». Ofrece los otros dos ángulos: «Si quieres, te muestro lo programado o lo que llegó». Sin consejos técnicos y sin inventar.

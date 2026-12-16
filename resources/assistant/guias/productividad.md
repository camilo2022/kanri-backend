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
SELECT DATE(t.date) AS `Fecha`, s.name AS `Puesto`, CONCAT(pr.code, '-', po.cut) AS `Referencia`, SUM(q.quantity) AS `Producido`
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
GROUP BY d.id, `Fecha`, `Puesto`, `Referencia` ORDER BY `Fecha`, `Referencia`
```

**Producido en un proceso entre dos fechas, por puesto.**

```sql
SELECT DATE(t.date) AS `Fecha`, s.name AS `Puesto`, SUM(q.quantity) AS `Producido`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
JOIN subitems s ON s.id = d.model_id
JOIN items isp ON isp.id = s.item_id AND isp.name = 'Subprocesos'
JOIN productivity_detail_models pm ON pm.productivity_detail_id = d.id AND pm.model_type = 'App\\Models\\MovementDetailQuantity'
JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL
WHERE d.model_type = 'App\\Models\\Subprocess' AND t.model_id = [PROCESO_ID] AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
GROUP BY `Fecha`, `Puesto` ORDER BY `Fecha`, `Puesto`
```

**Quién trabajó en un puesto entre dos fechas.**

```sql
SELECT DATE(t.date) AS `Fecha`, CONCAT(pe.names, ' ', pe.last_names) AS `Empleado`, CONCAT(pr.code, '-', po.cut) AS `Referencia`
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
ORDER BY `Fecha`, `Empleado`
```

**Cuándo se trabajó un lote** (fecha, proceso y puesto, con lo producido y si sigue en curso). Para una referencia sin corte quita `po.cut = '[CORTE]'`.

```sql
SELECT DATE(t.date) AS `Fecha`, p.name AS `Proceso`, s.name AS `Puesto`, CONCAT(pr.code, '-', po.cut) AS `Referencia`, COALESCE(SUM(q.quantity), 0) AS `Producido`, IF(d.end IS NULL, 'en curso', 'terminado') AS `Trabajo`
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
WHERE d.model_type = 'App\\Models\\Subprocess' AND (pr.code = '[REFERENCIA]' OR po.id IN (SELECT dp.production_order_id FROM production_order_details dp JOIN products ps ON ps.id = dp.model_id WHERE dp.model_type = 'App\\Models\\Product' AND ps.code = '[REFERENCIA]')) AND po.cut = '[CORTE]' AND d.start IS NOT NULL
GROUP BY d.id, `Fecha`, `Proceso`, `Puesto`, `Referencia` ORDER BY `Fecha`, `Proceso`, `Puesto`
```

**Cuánto se lleva producido de una referencia, por proceso y lote.**

```sql
SELECT p.name AS `Proceso`, CONCAT(pr.code, '-', po.cut) AS `Referencia`, SUM(q.quantity) AS `Producido`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
JOIN subitems p ON p.id = t.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
JOIN productivity_detail_models pm ON pm.productivity_detail_id = d.id AND pm.model_type = 'App\\Models\\MovementDetailQuantity'
JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL
WHERE d.model_type = 'App\\Models\\Subprocess' AND (pr.code = '[REFERENCIA]' OR po.id IN (SELECT dp.production_order_id FROM production_order_details dp JOIN products ps ON ps.id = dp.model_id WHERE dp.model_type = 'App\\Models\\Product' AND ps.code = '[REFERENCIA]'))
GROUP BY p.id, p.name, `Referencia` ORDER BY `Referencia`, p.id
```

**Eficiencia por puesto** entre dos fechas. Para un solo puesto agrega `AND d.model_id = [PUESTO_ID]`.

```sql
SELECT s.name AS `Puesto`, SUM(pt.producido) AS `Producido`,
 ROUND(SUM(pt.producido * JSON_EXTRACT(d.settings, '$.standard.capacities[0].time') / IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.capacities[0].time_unit')) = 'seg', 60, 1) * IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.factor.mode')) = 'none', 1, JSON_EXTRACT(d.settings, '$.standard.factor.value'))), 1) AS `Minutos estándar`,
 ROUND(SUM((TIMESTAMPDIFF(SECOND, d.start, d.end) / 60 - COALESCE(paradas.minutos, 0)) * personas.n), 1) AS `Minutos trabajados`,
 ROUND(100 * SUM(pt.producido * JSON_EXTRACT(d.settings, '$.standard.capacities[0].time') / IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.capacities[0].time_unit')) = 'seg', 60, 1) * IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.factor.mode')) = 'none', 1, JSON_EXTRACT(d.settings, '$.standard.factor.value'))) / SUM((TIMESTAMPDIFF(SECOND, d.start, d.end) / 60 - COALESCE(paradas.minutos, 0)) * personas.n), 1) AS `Eficiencia %`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
JOIN subitems s ON s.id = d.model_id
JOIN items isp ON isp.id = s.item_id AND isp.name = 'Subprocesos'
JOIN (SELECT pm.productivity_detail_id AS detalle, SUM(q.quantity) AS producido FROM productivity_detail_models pm JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL WHERE pm.model_type = 'App\\Models\\MovementDetailQuantity' GROUP BY pm.productivity_detail_id) pt ON pt.detalle = d.id
JOIN (SELECT productivity_detail_id AS detalle, COUNT(*) AS n FROM productivity_detail_models WHERE model_type = 'App\\Models\\Employee' GROUP BY productivity_detail_id) personas ON personas.detalle = d.id
LEFT JOIN (SELECT productivity_detail_id AS detalle, SUM(TIMESTAMPDIFF(SECOND, JSON_UNQUOTE(JSON_EXTRACT(settings, '$.start')), JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end')))) / 60 AS minutos FROM productivity_detail_models WHERE model_type = 'App\\Models\\Stop' AND JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end')) IS NOT NULL GROUP BY productivity_detail_id) paradas ON paradas.detalle = d.id
WHERE d.model_type = 'App\\Models\\Subprocess' AND JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.measurement')) = 'units' AND d.end IS NOT NULL AND t.model_id = [PROCESO_ID] AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
GROUP BY s.name ORDER BY s.name
```

**Eficiencia total del proceso** entre dos fechas (el total del turno o del rango, en una sola fila): es la misma consulta sin agrupar por puesto. Preséntalo como «total del proceso» después de los puestos. Para un solo puesto no se usa.

```sql
SELECT 'Total del proceso' AS `Puesto`, SUM(pt.producido) AS `Producido`,
 ROUND(SUM(pt.producido * JSON_EXTRACT(d.settings, '$.standard.capacities[0].time') / IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.capacities[0].time_unit')) = 'seg', 60, 1) * IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.factor.mode')) = 'none', 1, JSON_EXTRACT(d.settings, '$.standard.factor.value'))), 1) AS `Minutos estándar`,
 ROUND(SUM((TIMESTAMPDIFF(SECOND, d.start, d.end) / 60 - COALESCE(paradas.minutos, 0)) * personas.n), 1) AS `Minutos trabajados`,
 ROUND(100 * SUM(pt.producido * JSON_EXTRACT(d.settings, '$.standard.capacities[0].time') / IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.capacities[0].time_unit')) = 'seg', 60, 1) * IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.factor.mode')) = 'none', 1, JSON_EXTRACT(d.settings, '$.standard.factor.value'))) / SUM((TIMESTAMPDIFF(SECOND, d.start, d.end) / 60 - COALESCE(paradas.minutos, 0)) * personas.n), 1) AS `Eficiencia %`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
JOIN subitems s ON s.id = d.model_id
JOIN items isp ON isp.id = s.item_id AND isp.name = 'Subprocesos'
JOIN (SELECT pm.productivity_detail_id AS detalle, SUM(q.quantity) AS producido FROM productivity_detail_models pm JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL WHERE pm.model_type = 'App\\Models\\MovementDetailQuantity' GROUP BY pm.productivity_detail_id) pt ON pt.detalle = d.id
JOIN (SELECT productivity_detail_id AS detalle, COUNT(*) AS n FROM productivity_detail_models WHERE model_type = 'App\\Models\\Employee' GROUP BY productivity_detail_id) personas ON personas.detalle = d.id
LEFT JOIN (SELECT productivity_detail_id AS detalle, SUM(TIMESTAMPDIFF(SECOND, JSON_UNQUOTE(JSON_EXTRACT(settings, '$.start')), JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end')))) / 60 AS minutos FROM productivity_detail_models WHERE model_type = 'App\\Models\\Stop' AND JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end')) IS NOT NULL GROUP BY productivity_detail_id) paradas ON paradas.detalle = d.id
WHERE d.model_type = 'App\\Models\\Subprocess' AND JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.measurement')) = 'units' AND d.end IS NOT NULL AND t.model_id = [PROCESO_ID] AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
```

## Ejemplos (Pregunta → Qué hacer → Por qué)

- «¿Cuándo fue trabajada la referencia CC262305?» → cuándo se trabajó un lote, sin corte si no lo dio. → «Fue trabajada» es pasado: lo hecho por los puestos, directo y sin tarjeta.
- «¿Cuántas unidades produjo ayer el módulo 3?» → producido por un puesto con ayer. → «Produjo» es lo hecho.
- «¿Qué empleados estuvieron en el módulo 5 el viernes?» → quién trabajó con ese día. → Los empleados salen de los trabajos.
- «¿Qué avance tiene la referencia BL172051?» (sin hilo) → pregunta el ángulo con la tarjeta. → «Avance» puede ser lo producido, lo recibido en un proceso o lo programado.
- «¿Qué eficiencia tuvo el ensamble el lunes?» → eficiencia por puesto y eficiencia total del proceso. → La eficiencia es de productividad aunque compare con el estándar.
- «¿Y qué avance tiene la otra referencia?» con un hilo de productividad → producido de una referencia, sin preguntar. → El hilo ya fijó el ángulo.

## Cómo presentar el resultado (siempre igual)

1. La PRIMERA frase dice qué estás mostrando y a qué se refiere: «Esto es lo producido en la cerradora esta semana: …», «Esto es lo producido de la referencia BL172051 hasta hoy: …». Es obligatorio: sin esa frase, en la siguiente pregunta nadie sabe de qué se hablaba.
2. Luego el total, que sale de una consulta aparte con SUM y COUNT (nunca de un resultado cortado), y el detalle por puesto o por lote en tabla cuando son varios puestos o lotes, sin listarlos en el texto. Las unidades son las producidas por los puestos, no la curva del lote.
3. En eficiencia di el porcentaje por puesto, el total del proceso (de su consulta aparte) y de qué día o rango es; con una frase corta sobre si cumplió el estándar. No muestres minutos ni fórmulas salvo que los pidan.
4. Si no hay nada, la respuesta no empieza con «Esto es lo producido…»: la primera frase dice que no hay, con lo producido, el puesto o proceso y la fecha. Ejemplo sin resultados: «No hay producción registrada en la cerradora esta semana, del 14 al 18 de diciembre.» Después, una sola línea con las alternativas: «Si quieres, reviso otra semana, o te muestro lo programado en la cerradora o lo que llegó al alistamiento.» Sin consejos técnicos y sin inventar.
5. Palabras que nunca usas con la persona: saldo, filas, registros, ángulo; ni explicas cómo se armó la consulta. Habla de puestos, lotes, unidades, minutos y eficiencia. Una referencia Stara (por ejemplo SD664146) es otro código del mismo lote: las consultas por referencia la encuentran igual que a la referencia padre.
6. Con tabla: pasa `merge` con `["Fecha"]` (y `["Fecha", "Puesto"]` si cada puesto sale en varias filas). Ponle un título que diga qué es, por ejemplo «Producido por puesto en ensamble esta semana».

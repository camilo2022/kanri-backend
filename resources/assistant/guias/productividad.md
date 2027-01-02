# Guía: productividad

Sirve para responder cuántas unidades se produjeron en un puesto o un proceso, quién trabajó, cuándo se trabajó un lote, cuánto se lleva de una referencia y qué eficiencia tuvo un trabajo, un puesto o un turno. Es lo HECHO por los puestos de trabajo. No es lo planeado (guía de programación) ni lo que llegó o está en un proceso (guía de trazabilidad). Los nombres de tablas y columnas de esta guía son solo para armar el SQL: nunca se los muestres a la persona.

## Cómo está guardado

- **Turno** (`productivity`): el día de trabajo de un proceso. `model_type = 'App\\Models\\Process'`, `model_id` = el proceso (tabla `subitems`, catálogo «Procesos»), `date`, `start_time`, `end_time`.
- **Trabajo** (`productivity_details`): un lote trabajado en un puesto dentro de un turno. `model_id` = el puesto: es el id de un subproceso, de una operación o del PROCESO mismo (en CORTE los trabajos están guardados con el proceso como puesto), y se une con `subitems` por ese id, sin mirar el tipo ni el catálogo (usa LEFT JOIN: si el catálogo del puesto está cerrado para la persona, el trabajo igual sale), `production_order_id` = el lote, `start` y `end` = cuándo empezó y terminó de verdad (`end` vacío = en curso). Si solo tiene `settings.scheduled`, está programado y aún no se ha trabajado.
- **Producido (hay DOS formas y un trabajo solo tiene una):** (1) Los procesos que cuentan con el +1 o digitan el total al finalizar (todos menos el primero de la cadena): filas de `movement_detail_quantities` SIN talla (`size_id IS NULL`), una por cada ingreso sobre el que el trabajo produjo, unidas al trabajo por `productivity_detail_models` (`model_type = 'App\\Models\\MovementDetailQuantity'`, `model_id` = el id de esa fila); lo producido es la suma de su `quantity`. (2) El primer proceso de la cadena, en su último puesto (hoy CORTE, que trabaja por lote): al finalizar el trabajo crea su propio INGRESO, un `movement_details` con `model_type = 'App\\Models\\ProductivityDetail'` y `model_id` = el trabajo, con sus cantidades CON talla (`size_id` lleno); lo producido es la suma de esas `quantity`. La forma NO depende de si el proceso mide «por lote» o «por unidades» (ENSAMBLE mide por lote y aun así suma con el +1): depende de si es el primer proceso, porque solo ese puesto crea ingresos propios, y quien crea el ingreso no suma con el +1; por eso en las consultas se toma `COALESCE(contador, ingreso, 0)` por trabajo y nunca se cuenta doble. Las demás filas con talla (lo que llega por traslados) son lo recibido: pertenecen a trazabilidad y aquí no se suman. Si la persona pregunta por «lo producido» en CORTE y sale 0, revisa que la consulta incluya el ingreso del trabajo.
- **Curva trabajada (producido por talla):** solo existe en los trabajos que crean su propio ingreso (la segunda forma de producido: los procesos que trabajan el lote completo, por lote; el primer proceso de la cadena, hoy CORTE, es el ejemplo, no la regla). Es la suma por talla (`movement_detail_quantities.size_id`, `quantity`) de TODOS los ingresos de los trabajos del lote o del turno, no solo de uno. Los procesos que cuentan con el +1 o digitan el total registran lo trabajado por unidades, SIN talla: ahí no hay curva trabajada y solo se da el total producido. La curva programada de la orden (`production_order_detail_quantities`) es otra cosa: no es lo trabajado y solo se muestra si la persona la pide expresamente, aparte y con el rótulo «curva programada de la orden».
- **Quién trabajó:** `productivity_detail_models` con `model_type = 'App\\Models\\Employee'` → `employees` → `people` (nombres y apellidos). Nunca muestres documento, teléfono, correo ni dirección.
- **Paradas registradas:** `productivity_detail_models` con `model_type = 'App\\Models\\Stop'`; `settings.start` y `settings.end` dicen cuánto duró (sin `end` = abierta, no se cuenta). El nombre de la parada es `subitems.name` unido por `model_id` (no está en `settings`; las filas viejas traen una copia en `settings.name` que no se usa). Se recortan al horario del trabajo (lo que cae fuera del inicio y el fin no cuenta).
- **Parada de parte de las personas:** si la parada trae `settings.people`, solo pararon esas personas (sin esa llave paró todo el trabajo); descuenta sus minutos × esas personas, no × todas.
- **Descanso del turno:** `productivity.settings.break` = `{start, end}` en hora local `HH:MM` (un solo descanso; hoy solo lo tienen los turnos migrados). La pantalla lo cuenta como una parada programada («DESCANSO DEL TURNO») de todo trabajo cuyo horario lo cruce, recortado a ese cruce (completo, parcial o ninguno). Es distinto de las paradas registradas: preséntalas por separado. El total detenido une los intervalos como la pantalla: lo que se traslapa (dos paradas a la vez, o una parada dentro del descanso) no se cuenta dos veces, así que puede ser menor que registradas + descanso. En un trabajo en curso no se calcula (la pantalla usa la hora actual): di que sigue en curso.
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

**Producido por un puesto entre dos fechas** (un solo día: la misma fecha en [DESDE] y [HASTA]). Una fila por trabajo.

```sql
SELECT DATE(t.date) AS `Fecha`, s.name AS `Puesto`, CONCAT(pr.code, '-', po.cut) AS `Referencia`, COALESCE(cont.producido, ing.producido, 0) AS `Producido`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id
LEFT JOIN subitems s ON s.id = d.model_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN (SELECT pm.productivity_detail_id AS detalle, SUM(q.quantity) AS producido FROM productivity_detail_models pm JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL WHERE pm.model_type = 'App\\Models\\MovementDetailQuantity' GROUP BY pm.productivity_detail_id) cont ON cont.detalle = d.id
LEFT JOIN (SELECT md.model_id AS detalle, SUM(qi.quantity) AS producido FROM movement_details md JOIN movement_detail_quantities qi ON qi.movement_detail_id = md.id AND qi.size_id IS NOT NULL WHERE md.model_type = 'App\\Models\\ProductivityDetail' GROUP BY md.model_id) ing ON ing.detalle = d.id
WHERE d.model_id = [PUESTO_ID] AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
ORDER BY `Fecha`, `Referencia`
```

**Producido en un proceso entre dos fechas, por puesto.**

```sql
SELECT DATE(t.date) AS `Fecha`, s.name AS `Puesto`, SUM(COALESCE(cont.producido, ing.producido, 0)) AS `Producido`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
LEFT JOIN subitems s ON s.id = d.model_id
LEFT JOIN (SELECT pm.productivity_detail_id AS detalle, SUM(q.quantity) AS producido FROM productivity_detail_models pm JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL WHERE pm.model_type = 'App\\Models\\MovementDetailQuantity' GROUP BY pm.productivity_detail_id) cont ON cont.detalle = d.id
LEFT JOIN (SELECT md.model_id AS detalle, SUM(qi.quantity) AS producido FROM movement_details md JOIN movement_detail_quantities qi ON qi.movement_detail_id = md.id AND qi.size_id IS NOT NULL WHERE md.model_type = 'App\\Models\\ProductivityDetail' GROUP BY md.model_id) ing ON ing.detalle = d.id
WHERE t.model_id = [PROCESO_ID] AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
GROUP BY `Fecha`, `Puesto` ORDER BY `Fecha`, `Puesto`
```

**Quién trabajó en un puesto entre dos fechas.**

```sql
SELECT DATE(t.date) AS `Fecha`, CONCAT(pe.names, ' ', pe.last_names) AS `Empleado`, CONCAT(pr.code, '-', po.cut) AS `Referencia`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id
LEFT JOIN subitems s ON s.id = d.model_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
JOIN productivity_detail_models pm ON pm.productivity_detail_id = d.id AND pm.model_type = 'App\\Models\\Employee'
JOIN employees e ON e.id = pm.model_id
JOIN people pe ON pe.id = e.person_id
WHERE d.model_id = [PUESTO_ID] AND d.start IS NOT NULL AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
ORDER BY `Fecha`, `Empleado`
```

**Cuándo se trabajó un lote** (fecha, proceso y puesto, con lo producido y si sigue en curso). Para una referencia sin corte quita `po.cut = '[CORTE]'`.

```sql
SELECT DATE(t.date) AS `Fecha`, p.name AS `Proceso`, s.name AS `Puesto`, CONCAT(pr.code, '-', po.cut) AS `Referencia`, COALESCE(cont.producido, ing.producido, 0) AS `Producido`, IF(d.end IS NULL, 'en curso', 'terminado') AS `Trabajo`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
LEFT JOIN subitems p ON p.id = t.model_id
LEFT JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
LEFT JOIN subitems s ON s.id = d.model_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN (SELECT pm.productivity_detail_id AS detalle, SUM(q.quantity) AS producido FROM productivity_detail_models pm JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL WHERE pm.model_type = 'App\\Models\\MovementDetailQuantity' GROUP BY pm.productivity_detail_id) cont ON cont.detalle = d.id
LEFT JOIN (SELECT md.model_id AS detalle, SUM(qi.quantity) AS producido FROM movement_details md JOIN movement_detail_quantities qi ON qi.movement_detail_id = md.id AND qi.size_id IS NOT NULL WHERE md.model_type = 'App\\Models\\ProductivityDetail' GROUP BY md.model_id) ing ON ing.detalle = d.id
WHERE (pr.code = '[REFERENCIA]' OR po.id IN (SELECT dp.production_order_id FROM production_order_details dp JOIN products ps ON ps.id = dp.model_id WHERE dp.model_type = 'App\\Models\\Product' AND ps.code = '[REFERENCIA]')) AND po.cut = '[CORTE]' AND d.start IS NOT NULL
ORDER BY `Fecha`, `Proceso`, `Puesto`
```

**Cuánto se lleva producido de una referencia, por proceso y lote.**

```sql
SELECT p.name AS `Proceso`, CONCAT(pr.code, '-', po.cut) AS `Referencia`, SUM(COALESCE(cont.producido, ing.producido, 0)) AS `Producido`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
LEFT JOIN subitems p ON p.id = t.model_id
LEFT JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN (SELECT pm.productivity_detail_id AS detalle, SUM(q.quantity) AS producido FROM productivity_detail_models pm JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL WHERE pm.model_type = 'App\\Models\\MovementDetailQuantity' GROUP BY pm.productivity_detail_id) cont ON cont.detalle = d.id
LEFT JOIN (SELECT md.model_id AS detalle, SUM(qi.quantity) AS producido FROM movement_details md JOIN movement_detail_quantities qi ON qi.movement_detail_id = md.id AND qi.size_id IS NOT NULL WHERE md.model_type = 'App\\Models\\ProductivityDetail' GROUP BY md.model_id) ing ON ing.detalle = d.id
WHERE (pr.code = '[REFERENCIA]' OR po.id IN (SELECT dp.production_order_id FROM production_order_details dp JOIN products ps ON ps.id = dp.model_id WHERE dp.model_type = 'App\\Models\\Product' AND ps.code = '[REFERENCIA]'))
GROUP BY t.model_id, p.name, `Referencia` ORDER BY `Referencia`, t.model_id
```

**Curva trabajada de un lote** (producido por talla, sumando todos los trabajos del lote). El catálogo de tallas va con LEFT JOIN: si la persona no puede leerlo, las filas no desaparecen. Si no devuelve filas, el proceso no trabaja por talla: da el total producido (consulta de arriba) y di que lo trabajado se registra por unidades, sin talla.

```sql
SELECT sz.name AS `Talla`, SUM(qi.quantity) AS `Producido`
FROM productivity_details d
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
JOIN movement_details md ON md.model_type = 'App\\Models\\ProductivityDetail' AND md.model_id = d.id
JOIN movement_detail_quantities qi ON qi.movement_detail_id = md.id AND qi.size_id IS NOT NULL
LEFT JOIN subitems sz ON sz.id = qi.size_id
LEFT JOIN items isz ON isz.id = sz.item_id AND isz.name = 'Tallas'
WHERE (pr.code = '[REFERENCIA]' OR po.id IN (SELECT dp.production_order_id FROM production_order_details dp JOIN products ps ON ps.id = dp.model_id WHERE dp.model_type = 'App\\Models\\Product' AND ps.code = '[REFERENCIA]')) AND po.cut = '[CORTE]'
GROUP BY qi.size_id, sz.name ORDER BY qi.size_id
```

**Curva trabajada de un turno** (todos los trabajos del turno de un proceso en un día, por talla).

```sql
SELECT sz.name AS `Talla`, SUM(qi.quantity) AS `Producido`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
JOIN movement_details md ON md.model_type = 'App\\Models\\ProductivityDetail' AND md.model_id = d.id
JOIN movement_detail_quantities qi ON qi.movement_detail_id = md.id AND qi.size_id IS NOT NULL
LEFT JOIN subitems sz ON sz.id = qi.size_id
LEFT JOIN items isz ON isz.id = sz.item_id AND isz.name = 'Tallas'
WHERE t.model_id = [PROCESO_ID] AND DATE(t.date) = '[FECHA]'
GROUP BY qi.size_id, sz.name ORDER BY qi.size_id
```

**Quién trabajó en un lote y a qué hora** (una fila por trabajo, con las personas y el horario).

```sql
SELECT DATE(t.date) AS `Fecha`, p.name AS `Proceso`, s.name AS `Puesto`, CONCAT(pr.code, '-', po.cut) AS `Referencia`, DATE_FORMAT(d.start, '%H:%i') AS `Inicio`, DATE_FORMAT(d.end, '%H:%i') AS `Fin`, emp.personas AS `Personas`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
LEFT JOIN subitems p ON p.id = t.model_id
LEFT JOIN subitems s ON s.id = d.model_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN (SELECT pm.productivity_detail_id AS detalle, GROUP_CONCAT(CONCAT(pe.names, ' ', pe.last_names) ORDER BY pe.names SEPARATOR ', ') AS personas FROM productivity_detail_models pm JOIN employees e ON e.id = pm.model_id JOIN people pe ON pe.id = e.person_id WHERE pm.model_type = 'App\\Models\\Employee' GROUP BY pm.productivity_detail_id) emp ON emp.detalle = d.id
WHERE (pr.code = '[REFERENCIA]' OR po.id IN (SELECT dp.production_order_id FROM production_order_details dp JOIN products ps ON ps.id = dp.model_id WHERE dp.model_type = 'App\\Models\\Product' AND ps.code = '[REFERENCIA]')) AND po.cut = '[CORTE]' AND d.start IS NOT NULL
ORDER BY `Fecha`, d.start
```

**Paradas de un lote, por trabajo.** Trae las paradas registradas, el descanso del turno recortado al horario del trabajo y el total detenido (con los traslapes unidos, igual que la pantalla). Úsala tal cual, no armes otra. Un trabajo en curso sale con las tres columnas vacías y «en curso».

```sql
SELECT CONCAT(pr.code, '-', po.cut) AS `Referencia`, s.name AS `Puesto`, DATE_FORMAT(d.start, '%H:%i') AS `Inicio`, DATE_FORMAT(d.end, '%H:%i') AS `Fin`, IF(d.end IS NULL, 'en curso', 'terminado') AS `Trabajo`, IF(d.end IS NULL, NULL, COALESCE(reg.minutos, 0)) AS `Paradas registradas (min)`, IF(d.end IS NULL, NULL, COALESCE(br.minutos, 0)) AS `Descanso del turno (min)`, IF(d.end IS NULL, NULL, COALESCE(tot.minutos, 0)) AS `Total detenido (min)`
FROM productivity_details d
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN subitems s ON s.id = d.model_id
LEFT JOIN (SELECT a.detalle, ROUND(SUM(TIMESTAMPDIFF(SECOND, a.desde, a.hasta)) / 60, 2) AS minutos FROM (SELECT pm.productivity_detail_id AS detalle, GREATEST(d.start, CAST(JSON_UNQUOTE(JSON_EXTRACT(pm.settings, '$.start')) AS DATETIME)) AS desde, LEAST(d.end, COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(pm.settings, '$.end')) AS DATETIME), d.end)) AS hasta FROM productivity_detail_models pm JOIN productivity_details d ON d.id = pm.productivity_detail_id WHERE pm.model_type = 'App\\Models\\Stop' AND d.end IS NOT NULL) a WHERE a.hasta > a.desde GROUP BY a.detalle) reg ON reg.detalle = d.id
LEFT JOIN (SELECT b.detalle, ROUND(SUM(TIMESTAMPDIFF(SECOND, b.desde, b.hasta)) / 60, 2) AS minutos FROM (SELECT d.id AS detalle, GREATEST(d.start, TIMESTAMP(DATE(t.date), JSON_UNQUOTE(JSON_EXTRACT(t.settings, '$.break.start')))) AS desde, LEAST(d.end, TIMESTAMP(DATE(t.date), JSON_UNQUOTE(JSON_EXTRACT(t.settings, '$.break.end')))) AS hasta FROM productivity_details d JOIN productivity t ON t.id = d.productivity_id WHERE JSON_EXTRACT(t.settings, '$.break.start') IS NOT NULL AND JSON_EXTRACT(t.settings, '$.break.end') IS NOT NULL AND d.end IS NOT NULL) b WHERE b.hasta > b.desde GROUP BY b.detalle) br ON br.detalle = d.id
LEFT JOIN (SELECT w.detalle, ROUND(SUM(IF(w.hasta > GREATEST(w.desde, COALESCE(w.tope, w.desde)), TIMESTAMPDIFF(SECOND, GREATEST(w.desde, COALESCE(w.tope, w.desde)), w.hasta), 0)) / 60, 2) AS minutos FROM (SELECT u.detalle, u.desde, u.hasta, MAX(u.hasta) OVER (PARTITION BY u.detalle ORDER BY u.desde, u.hasta ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING) AS tope FROM (SELECT pm.productivity_detail_id AS detalle, GREATEST(d.start, CAST(JSON_UNQUOTE(JSON_EXTRACT(pm.settings, '$.start')) AS DATETIME)) AS desde, LEAST(d.end, COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(pm.settings, '$.end')) AS DATETIME), d.end)) AS hasta FROM productivity_detail_models pm JOIN productivity_details d ON d.id = pm.productivity_detail_id WHERE pm.model_type = 'App\\Models\\Stop' AND d.end IS NOT NULL UNION ALL SELECT d.id AS detalle, GREATEST(d.start, TIMESTAMP(DATE(t.date), JSON_UNQUOTE(JSON_EXTRACT(t.settings, '$.break.start')))) AS desde, LEAST(d.end, TIMESTAMP(DATE(t.date), JSON_UNQUOTE(JSON_EXTRACT(t.settings, '$.break.end')))) AS hasta FROM productivity_details d JOIN productivity t ON t.id = d.productivity_id WHERE JSON_EXTRACT(t.settings, '$.break.start') IS NOT NULL AND JSON_EXTRACT(t.settings, '$.break.end') IS NOT NULL AND d.end IS NOT NULL) u WHERE u.hasta > u.desde) w GROUP BY w.detalle) tot ON tot.detalle = d.id
WHERE (pr.code = '[REFERENCIA]' OR po.id IN (SELECT dp.production_order_id FROM production_order_details dp JOIN products ps ON ps.id = dp.model_id WHERE dp.model_type = 'App\\Models\\Product' AND ps.code = '[REFERENCIA]')) AND po.cut = '[CORTE]' AND d.start IS NOT NULL
ORDER BY d.start
```

**Detalle de las paradas de un lote** (cada parada registrada y el descanso del turno con su hora y sus minutos). Úsala cuando pidan cuáles fueron las paradas.

```sql
SELECT CONCAT(pr.code, '-', po.cut) AS `Referencia`, s.name AS `Puesto`, x.tipo AS `Tipo`, x.nombre AS `Nombre`, DATE_FORMAT(x.desde, '%H:%i') AS `Desde`, DATE_FORMAT(x.hasta, '%H:%i') AS `Hasta`, ROUND(TIMESTAMPDIFF(SECOND, x.desde, x.hasta) / 60, 2) AS `Minutos`
FROM (SELECT pm.productivity_detail_id AS detalle, 'Parada registrada' AS tipo, COALESCE(sp.name, 'PARADA') AS nombre, GREATEST(d.start, CAST(JSON_UNQUOTE(JSON_EXTRACT(pm.settings, '$.start')) AS DATETIME)) AS desde, LEAST(d.end, COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(pm.settings, '$.end')) AS DATETIME), d.end)) AS hasta FROM productivity_detail_models pm JOIN productivity_details d ON d.id = pm.productivity_detail_id LEFT JOIN subitems sp ON sp.id = pm.model_id WHERE pm.model_type = 'App\\Models\\Stop' AND d.end IS NOT NULL UNION ALL SELECT d.id AS detalle, 'Descanso del turno' AS tipo, 'DESCANSO DEL TURNO' AS nombre, GREATEST(d.start, TIMESTAMP(DATE(t.date), JSON_UNQUOTE(JSON_EXTRACT(t.settings, '$.break.start')))) AS desde, LEAST(d.end, TIMESTAMP(DATE(t.date), JSON_UNQUOTE(JSON_EXTRACT(t.settings, '$.break.end')))) AS hasta FROM productivity_details d JOIN productivity t ON t.id = d.productivity_id WHERE JSON_EXTRACT(t.settings, '$.break.start') IS NOT NULL AND JSON_EXTRACT(t.settings, '$.break.end') IS NOT NULL AND d.end IS NOT NULL) x
JOIN productivity_details d ON d.id = x.detalle
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN subitems s ON s.id = d.model_id
WHERE x.hasta > x.desde AND (pr.code = '[REFERENCIA]' OR po.id IN (SELECT dp.production_order_id FROM production_order_details dp JOIN products ps ON ps.id = dp.model_id WHERE dp.model_type = 'App\\Models\\Product' AND ps.code = '[REFERENCIA]')) AND po.cut = '[CORTE]'
ORDER BY x.desde, x.hasta
```

**Eficiencia por puesto** entre dos fechas. Para un solo puesto agrega `AND d.model_id = [PUESTO_ID]`.

```sql
SELECT s.name AS `Puesto`, SUM(pt.producido) AS `Producido`,
 ROUND(SUM(pt.producido * JSON_EXTRACT(d.settings, '$.standard.capacities[0].time') / IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.capacities[0].time_unit')) = 'seg', 60, 1) * IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.factor.mode')) = 'none', 1, JSON_EXTRACT(d.settings, '$.standard.factor.value'))), 1) AS `Minutos estándar`,
 ROUND(SUM((TIMESTAMPDIFF(SECOND, d.start, d.end) / 60 - COALESCE(paradas.minutos, 0)) * personas.n), 1) AS `Minutos trabajados`,
 ROUND(100 * SUM(pt.producido * JSON_EXTRACT(d.settings, '$.standard.capacities[0].time') / IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.capacities[0].time_unit')) = 'seg', 60, 1) * IF(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.factor.mode')) = 'none', 1, JSON_EXTRACT(d.settings, '$.standard.factor.value'))) / SUM((TIMESTAMPDIFF(SECOND, d.start, d.end) / 60 - COALESCE(paradas.minutos, 0)) * personas.n), 1) AS `Eficiencia %`
FROM productivity_details d
JOIN productivity t ON t.id = d.productivity_id AND t.model_type = 'App\\Models\\Process'
LEFT JOIN subitems s ON s.id = d.model_id
JOIN (SELECT pm.productivity_detail_id AS detalle, SUM(q.quantity) AS producido FROM productivity_detail_models pm JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL WHERE pm.model_type = 'App\\Models\\MovementDetailQuantity' GROUP BY pm.productivity_detail_id) pt ON pt.detalle = d.id
JOIN (SELECT productivity_detail_id AS detalle, COUNT(*) AS n FROM productivity_detail_models WHERE model_type = 'App\\Models\\Employee' GROUP BY productivity_detail_id) personas ON personas.detalle = d.id
LEFT JOIN (SELECT productivity_detail_id AS detalle, SUM(TIMESTAMPDIFF(SECOND, JSON_UNQUOTE(JSON_EXTRACT(settings, '$.start')), JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end')))) / 60 AS minutos FROM productivity_detail_models WHERE model_type = 'App\\Models\\Stop' AND JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end')) IS NOT NULL GROUP BY productivity_detail_id) paradas ON paradas.detalle = d.id
WHERE JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.measurement')) = 'units' AND d.end IS NOT NULL AND t.model_id = [PROCESO_ID] AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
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
LEFT JOIN subitems s ON s.id = d.model_id
JOIN (SELECT pm.productivity_detail_id AS detalle, SUM(q.quantity) AS producido FROM productivity_detail_models pm JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL WHERE pm.model_type = 'App\\Models\\MovementDetailQuantity' GROUP BY pm.productivity_detail_id) pt ON pt.detalle = d.id
JOIN (SELECT productivity_detail_id AS detalle, COUNT(*) AS n FROM productivity_detail_models WHERE model_type = 'App\\Models\\Employee' GROUP BY productivity_detail_id) personas ON personas.detalle = d.id
LEFT JOIN (SELECT productivity_detail_id AS detalle, SUM(TIMESTAMPDIFF(SECOND, JSON_UNQUOTE(JSON_EXTRACT(settings, '$.start')), JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end')))) / 60 AS minutos FROM productivity_detail_models WHERE model_type = 'App\\Models\\Stop' AND JSON_UNQUOTE(JSON_EXTRACT(settings, '$.end')) IS NOT NULL GROUP BY productivity_detail_id) paradas ON paradas.detalle = d.id
WHERE JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.standard.measurement')) = 'units' AND d.end IS NOT NULL AND t.model_id = [PROCESO_ID] AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
```

## Respuesta completa de un lote

Cuando preguntan por lo TRABAJADO o lo PRODUCIDO de un lote («qué se trabajó del lote X», «cuánto se produjo del lote X»), arma la respuesta con todo lo que existe de ese lote, cada dato de su consulta: cuándo y en qué puesto (cuándo se trabajó un lote), quién trabajó y el horario, las paradas (registradas y descanso del turno, por separado y con el total), el producido y la curva trabajada (si la hay). No lo hagas para cualquier otra pregunta de productividad: una pregunta puntual (solo quién trabajó, solo el producido) se contesta con lo que pidieron.

Nunca digas «no encontré», «Kanri no tiene» ni «Kanri no registra» de algo que no consultaste: si no lo consultaste, lo consultas o lo ofreces («si quieres te digo quién trabajó»). Eso solo se dice cuando la consulta se ejecutó y volvió vacía.

La eficiencia no sale de estas consultas ni se calcula aquí: Kanri la calcula en la pantalla de productividad. Si te la piden de un trabajo medido por lote, di exactamente eso («Kanri la calcula en la pantalla de productividad; yo no la calculo para este tipo de trabajo») y no inventes un número.

## Ejemplos (Pregunta → Qué hacer → Por qué)

- «¿Cuándo fue trabajada la referencia CC262305?» → cuándo se trabajó un lote, sin corte si no lo dio. → «Fue trabajada» es pasado: lo hecho por los puestos, directo y sin tarjeta.
- «¿Cuántas unidades produjo ayer el módulo 3?» → producido por un puesto con ayer. → «Produjo» es lo hecho.
- «¿Qué empleados estuvieron en el módulo 5 el viernes?» → quién trabajó con ese día. → Los empleados salen de los trabajos.
- «¿Qué avance tiene la referencia BL172051?» (sin hilo) → pregunta el ángulo con la tarjeta. → «Avance» puede ser lo producido, lo recibido en un proceso o lo programado.
- «¿Qué curva se trabajó del lote ZC172031-A?» → curva trabajada de un lote; si no hay filas, el total producido y que ese proceso registra por unidades, sin talla. → La curva trabajada solo existe donde el trabajo crea su ingreso; nunca la curva programada como si fuera trabajada.
- «¿Qué eficiencia tuvo el ensamble el lunes?» → eficiencia por puesto y eficiencia total del proceso. → La eficiencia es de productividad aunque compare con el estándar.
- «¿Y qué avance tiene la otra referencia?» con un hilo de productividad → producido de una referencia, sin preguntar. → El hilo ya fijó el ángulo.

## Cómo presentar el resultado (siempre igual)

1. La PRIMERA frase dice qué estás mostrando y a qué se refiere: «Esto es lo producido en la cerradora esta semana: …», «Esto es lo producido de la referencia BL172051 hasta hoy: …». Es obligatorio: sin esa frase, en la siguiente pregunta nadie sabe de qué se hablaba.
2. Luego el total, que sale de una consulta aparte con SUM y COUNT (nunca de un resultado cortado), y el detalle por puesto o por lote en tabla cuando son varios puestos o lotes, sin listarlos en el texto. Las unidades son las producidas por los puestos, no la curva del lote.
3. En eficiencia di el porcentaje por puesto, el total del proceso (de su consulta aparte) y de qué día o rango es; con una frase corta sobre si cumplió el estándar. No muestres minutos ni fórmulas salvo que los pidan.
4. Si no hay nada, la respuesta no empieza con «Esto es lo producido…»: la primera frase dice que no hay, con lo producido, el puesto o proceso y la fecha. Ejemplo sin resultados: «No hay producción registrada en la cerradora esta semana, del 14 al 18 de diciembre.» Después, una sola línea con las alternativas: «Si quieres, reviso otra semana, o te muestro lo programado en la cerradora o lo que llegó al alistamiento.» Sin consejos técnicos y sin inventar. Todo esto es para un proceso que la persona puede ver (ver «Lo que la persona puede ver» en tus instrucciones): de un proceso que no tiene asignado no se consulta ni se dice «no hay»; se le dice «No tienes asignado el proceso [nombre] en Kanri» y que se lo pida a un administrador.
5. Palabras que nunca usas con la persona: saldo, filas, registros, ángulo; ni explicas cómo se armó la consulta. Habla de puestos, lotes, unidades, minutos y eficiencia. Una referencia Stara (por ejemplo SD664146) es otro código del mismo lote: las consultas por referencia la encuentran igual que a la referencia padre.
6. Con tabla: pasa `merge` con `["Fecha"]` (y `["Fecha", "Puesto"]` si cada puesto sale en varias filas). Ponle un título que diga qué es, por ejemplo «Producido por puesto en ensamble esta semana».

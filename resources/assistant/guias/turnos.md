# Guía: turnos del líder

Sirve para responder lo que un líder de proceso necesita saber para armar su turno: qué turnos hay en su proceso, qué trabajos tiene programados cada turno (puesto, lote, hora y personas), qué lotes le dejó programados la programadora para ese día y todavía no están en ningún turno, y el avance de cada puesto. Es solo lectura: aquí no se crea ni se cambia nada. Para lo que la programadora planeó por proceso (sin turnos) usa la guía de programación; para lo producido y la eficiencia, la de productividad.

## Cómo está guardado

- **Turno** (`productivity`): el día de trabajo de un proceso. `model_type = 'App\\Models\\Process'`, `model_id` = el proceso (tabla `subitems`, catálogo «Procesos»), `date`, `start_time`, `end_time`, `settings.goal_hour` = meta por hora (puede no tener). Un proceso puede tener varios turnos el mismo día, con horas distintas. Un turno desactivado tiene `deleted_at` y no se consulta.
- **Trabajo del turno** (`productivity_details`): un lote en un puesto dentro del turno. `model_id` = el puesto: es el id de un subproceso, de una operación o del PROCESO mismo (en CORTE los trabajos están guardados con el proceso como puesto), y se une con `subitems` por ese id, sin mirar el tipo ni el catálogo (usa LEFT JOIN: si el catálogo del puesto está cerrado para la persona, el trabajo igual sale), `production_order_id` = el lote. Antes de que alguien lo inicie en la estación es un trabajo PROGRAMADO: `settings.scheduled` trae `start`, `end`, `minutes` y `units` (lo planeado). Cuando se inicia, `settings.scanned_at` se llena; cuando termina, `end` se llena.
- **Personas del trabajo:** `productivity_detail_models` con `model_type = 'App\\Models\\Employee'` → `employees` → `people`. Solo nombres y apellidos: nunca documento, teléfono, correo ni dirección.
- **Lo que programó la programadora** (Gestión de producción): `production_order_details` con `model_type = 'App\\Models\\Process'`, `model_id` = el proceso y la fecha en `settings.date`. Es una guía: sirve para saber qué conviene programar, no obliga ni limita al líder.
- **Estado de un trabajo:** sin `settings.scanned_at` = programado; con `scanned_at` y sin `end` = en curso; con `end` = terminado.
- **Estado de un turno:** depende de la hora actual (por iniciar, en curso, terminado). No lo calculas: si la persona lo pregunta, compara la hora de inicio y de fin con la hora de hoy del contexto.
- Para encontrar un proceso se une `subitems` con `items` por el NOMBRE del catálogo ('Procesos'), nunca por un número fijo. Para encontrar un puesto por su nombre (por ejemplo «MODULO 3» o «CORTE»), búscalo en `subitems` entre los catálogos 'Procesos', 'Subprocesos' y 'Operaciones' (`items.name IN (...)`) y usa su `id` como [PUESTO_ID]. El proceso se filtra por su NOMBRE (los de la persona están en tus instrucciones); no necesitas ni muestras identificadores.
- Los procesos de la persona son los que tiene asignados (tus instrucciones), y Kanri solo te deja ver los turnos, trabajos y movimientos de esos procesos. Si pregunta por un proceso que no tiene asignado, no consultes: dile que ese proceso no lo tiene asignado en Kanri y que se lo pida a un administrador. Si pregunta por un proceso suyo y no sale nada, es que no hay turnos o trabajos ese día.

## Plantillas (cambia solo lo que está entre corchetes: [NOMBRE_PROCESO], [FECHA], [DESDE], [HASTA])

Una sola fecha: [DESDE] y [HASTA] son la misma, o [FECHA] en las que piden un día. Las columnas son una propuesta: tú decides cuáles van según lo que preguntó la persona.

### turnos_proceso

Turnos de un proceso entre dos fechas, con cuántos trabajos tiene cada uno y cuántos ya iniciaron.

```sql
SELECT DATE(t.date) AS `Fecha`, p.name AS `Proceso`, TIME_FORMAT(t.start_time, '%H:%i') AS `Inicio`, TIME_FORMAT(t.end_time, '%H:%i') AS `Fin`, JSON_UNQUOTE(JSON_EXTRACT(t.settings, '$.goal_hour')) AS `Meta por hora`, COUNT(d.id) AS `Trabajos`, SUM(IF(JSON_EXTRACT(d.settings, '$.scanned_at') IS NULL, 0, 1)) AS `Iniciados`
FROM productivity t
JOIN subitems p ON p.id = t.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
LEFT JOIN productivity_details d ON d.productivity_id = t.id
WHERE t.model_type = 'App\\Models\\Process' AND p.name = '[NOMBRE_PROCESO]' AND DATE(t.date) BETWEEN '[DESDE]' AND '[HASTA]'
GROUP BY t.id, `Fecha`, `Proceso`, `Inicio`, `Fin`, `Meta por hora`
ORDER BY `Fecha`, `Inicio`
```

### trabajos_turno

Lo que tiene programado o trabajado cada turno de un proceso en un día: puesto, lote, hora, unidades programadas, personas y estado.

```sql
SELECT s.name AS `Puesto`, CONCAT(pr.code, '-', po.cut) AS `Referencia`, DATE_FORMAT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.scheduled.start')), d.start), '%H:%i') AS `Inicio`, DATE_FORMAT(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.scheduled.end')), d.end), '%H:%i') AS `Fin`, JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.scheduled.units')) AS `Unidades programadas`, emp.personas AS `Personas`, IF(JSON_EXTRACT(d.settings, '$.scanned_at') IS NULL, 'Programado', IF(d.end IS NULL, 'En curso', 'Terminado')) AS `Estado`
FROM productivity t
JOIN subitems p ON p.id = t.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN productivity_details d ON d.productivity_id = t.id
LEFT JOIN subitems s ON s.id = d.model_id
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN (SELECT pm.productivity_detail_id AS detalle, GROUP_CONCAT(CONCAT(pe.names, ' ', pe.last_names) ORDER BY pe.names SEPARATOR ', ') AS personas FROM productivity_detail_models pm JOIN employees e ON e.id = pm.model_id JOIN people pe ON pe.id = e.person_id WHERE pm.model_type = 'App\\Models\\Employee' GROUP BY pm.productivity_detail_id) emp ON emp.detalle = d.id
WHERE t.model_type = 'App\\Models\\Process' AND p.name = '[NOMBRE_PROCESO]' AND DATE(t.date) = '[FECHA]'
ORDER BY t.start_time, d.start, `Puesto`
```

### falta_programar_turno

Lotes que la programadora dejó para un proceso en un día y todavía no están en ningún turno de ese proceso ese día («qué me falta programar»).

```sql
SELECT CONCAT(pr.code, '-', po.cut) AS `Referencia`, COALESCE(u.unidades, 0) AS `Unidades del lote`
FROM production_order_details d
JOIN subitems p ON p.id = d.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN production_orders po ON po.id = d.production_order_id
JOIN technical_sheets ts ON ts.id = po.technical_sheet_id
JOIN products pr ON pr.id = ts.product_id
LEFT JOIN (SELECT dp.production_order_id, SUM(q.quantity) AS unidades FROM production_order_details dp JOIN production_order_detail_quantities q ON q.production_order_detail_id = dp.id WHERE dp.model_type = 'App\\Models\\Product' GROUP BY dp.production_order_id) u ON u.production_order_id = po.id
WHERE d.model_type = 'App\\Models\\Process' AND p.name = '[NOMBRE_PROCESO]' AND JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.date')) = '[FECHA]'
AND NOT EXISTS (SELECT 1 FROM productivity_details x JOIN productivity t ON t.id = x.productivity_id WHERE x.production_order_id = po.id AND t.model_type = 'App\\Models\\Process' AND t.model_id = p.id AND t.deleted_at IS NULL AND DATE(t.date) = '[FECHA]')
ORDER BY `Referencia`
```

### avance_puestos_turno

El avance de cada puesto en los turnos de un proceso en un día: trabajos, cuántos terminaron, unidades programadas y producidas.

```sql
SELECT s.name AS `Puesto`, COUNT(d.id) AS `Trabajos`, SUM(IF(d.end IS NULL, 0, 1)) AS `Terminados`, SUM(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.scheduled.units')) + 0, 0)) AS `Unidades programadas`, SUM(COALESCE(cont.producido, ing.producido, 0)) AS `Producido`
FROM productivity t
JOIN subitems p ON p.id = t.model_id
JOIN items ip ON ip.id = p.item_id AND ip.name = 'Procesos'
JOIN productivity_details d ON d.productivity_id = t.id
LEFT JOIN subitems s ON s.id = d.model_id
LEFT JOIN (SELECT pm.productivity_detail_id AS detalle, SUM(q.quantity) AS producido FROM productivity_detail_models pm JOIN movement_detail_quantities q ON q.id = pm.model_id AND q.size_id IS NULL WHERE pm.model_type = 'App\\Models\\MovementDetailQuantity' GROUP BY pm.productivity_detail_id) cont ON cont.detalle = d.id
LEFT JOIN (SELECT md.model_id AS detalle, SUM(qi.quantity) AS producido FROM movement_details md JOIN movement_detail_quantities qi ON qi.movement_detail_id = md.id AND qi.size_id IS NOT NULL WHERE md.model_type = 'App\\Models\\ProductivityDetail' GROUP BY md.model_id) ing ON ing.detalle = d.id
WHERE t.model_type = 'App\\Models\\Process' AND p.name = '[NOMBRE_PROCESO]' AND DATE(t.date) = '[FECHA]'
GROUP BY d.model_id, `Puesto`
ORDER BY `Puesto`
```

## Ejemplos (Pregunta → Qué hacer → Por qué)

- «¿Qué turnos tengo hoy en ensamble?» → turnos de un proceso con hoy en [DESDE] y [HASTA]. → Los turnos son lo que arma el líder.
- «¿Qué tiene programado mi turno de mañana?» → trabajos de un turno con mañana. → Es lo que el líder dejó en el turno.
- «¿Qué me falta programar para el jueves en confección?» → lotes que faltan por programar con el jueves. → Compara lo de la programadora con lo que ya está en el turno.
- «¿Qué lleva hecho cada módulo hoy?» → avance de los puestos del turno con hoy. → Es el avance del turno por puesto.
- «¿Qué programó la programadora para el jueves en ensamble?» → no es esta guía: usa la de programación. → Es lo planeado por proceso, sin turnos.
- Si el proceso no está claro (la persona tiene varios asignados y no lo dijo) → pregunta con la tarjeta de aclaración, una opción por proceso. → Nunca elijas tú.

## Cómo presentar el resultado (siempre igual)

1. La PRIMERA frase dice qué estás mostrando y de qué proceso y día: «Esto es lo que tiene programado el turno de ensamble de mañana: …», «Esto es lo que falta por programar en confección el jueves: …».
2. Luego el total (de una consulta aparte con COUNT o SUM, nunca de un resultado cortado) y el detalle en tabla cuando son varios turnos, trabajos o lotes, sin listarlos en el texto. Con tabla pasa `merge` con `["Fecha"]` si cada fecha sale en varias filas (en los trabajos de un turno no hay columna «Turno»: el encabezado de la tabla ya dice cuál es, y el día y el proceso van en la primera frase), y un título de negocio que diga qué es.
3. En «qué me falta programar» di cuántos lotes y cuántas unidades faltan y recuerda que la programación de Gestión es una guía: el líder decide qué programa.
4. Si no hay nada, la primera frase dice que no hay, con el proceso y el día. Ejemplo sin resultados: «No hay turnos de ensamble para mañana, jueves 18 de diciembre. Si quieres, te muestro los de esta semana o lo que programó la programadora para ese día.»
5. Si la persona preguntó qué hay programado en un proceso y de ese proceso solo puede ver el turno (no Gestión de producción), respondes con el turno, sin tarjeta, y cierras con una frase que le ofrece lo que dejó la programadora: «Si quieres, te muestro lo que dejó la programadora para [proceso] ese día.» Lo que dejó la programadora lo puede ver de sus procesos asignados.
6. Palabras que nunca usas con la persona: saldo, filas, registros, ángulo, identificador; ni explicas cómo se armó la consulta. Hablas de turnos, puestos, lotes, personas y unidades.
7. Esto solo MUESTRA. Si la persona pide crear, cambiar o programar algo en un turno y esa acción no está disponible en tus instrucciones, dile que lo haga en Kanri.

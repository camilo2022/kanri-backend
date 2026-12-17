# Mapa de datos de Kanri (para armar consultas cuando ninguna guía cubre la pregunta)

Nunca muestres estos nombres a la persona: son solo para armar el SQL.

## Catálogos
- Todos los catálogos viven en `subitems` (id, item_id, name, description, settings JSON). El nombre de cada catálogo está en `items`.
  Para un catálogo se une por su NOMBRE, nunca por un número: `JOIN items i ON i.id = s.item_id AND i.name = 'Marcas'`.
- Catálogos: Áreas, Cargos, Géneros, Categorías, Subcategorías, Grupos, Subgrupos, Marcas, Tallas, Tipos de Prenda,
  Tipos de Bota, Tipos de Cotilla, Tipos de Trasero, Tipos de Pretina, Colores, Tonos de Lavado, Procesos, Subprocesos,
  Operaciones, Tipos de Proveedores, Tipos de Insumo, Insumos, Colección, Piezas, Proveedores, Tipologias, Reglas.
- Relaciones entre catálogos: `model_has_subitems (model_type, model_id, subitem_id)`. `model_type` lleva la clase con
  barra doble en el SQL ('App\\Models\\Trademark'). Esa tabla mezcla muchos catálogos: filtra SIEMPRE por el nombre del
  catálogo de destino (subitem_id) uniendo con items.
  - Marca (Trademark) → su Grupo. Talla (Size) → su Marca. Subcategoría (Subcategory) → su Categoría.
  - Cargo (Position) → su Área. Subproceso (Subprocess) → su Proceso. Operación (Operation) → su Subproceso.
  - Insumo (Supply) → su Tipo de Insumo. Proveedor (Supplier) → su Tipo de Proveedor.
  - Orden de producción (ProductionOrder) → su Color (catálogo Colores).

## Producto y ficha
- `products` (code = la referencia, trademark_id → Marcas, subcategory_id → Subcategorías).
- `technical_sheets` (product_id → products; collection_id → Colección; garment_type_id → Tipos de Prenda; subgroup_id → Subgrupos;
  wash_tone_id → Tonos de Lavado; color_id → Colores; boot_type_id, yoke_type_id, back_type_id, waistband_type_id → sus tipos).
  status: Pendiente, En revision, Aprobado.
- `technical_sheet_details`: estado de la ficha por proceso, subproceso u operación (technical_sheet_id, model_type, model_id, status).

## Producción
- `production_orders` = el lote (technical_sheet_id → technical_sheets; cut = el corte; production_place BLESS o SATELITE;
  status Pendiente o Aprobado; supplier_id → Proveedores). Código de lote = products.code + '-' + production_orders.cut.
- `production_order_details` (production_order_id; model_type Piece, Process, Supply o Product; model_id; destination NACIONAL,
  MEDELLIN o STARA; settings JSON). `production_order_detail_quantities` (production_order_detail_id, size_id → Tallas, quantity).
- `movements` (model_type Process, model_id = el proceso, production_order_detail_id; status Ingreso, Salida o Movimiento)
  → `movement_details` (movement_id; status Pendiente, Aprobado o Cancelado) → `movement_detail_quantities`
  (movement_detail_id, size_id, quantity). Lo recibido SIEMPRE tiene talla (size_id lleno). Una fila SIN talla (size_id vacío) es
  lo producido por un trabajo (el +1 de la estación) sobre ese ingreso: no es lo recibido y nunca se suma como tal; para
  recibido o stock se filtra `size_id IS NOT NULL`. Cada trabajo tiene una fila sin talla por cada ingreso sobre el que produjo.
  Excepción: en el PRIMER proceso de la cadena (CORTE) el trabajo no suma con el +1; al finalizar crea su propio ingreso
  (`movement_details` con model_type ProductivityDetail y model_id = el trabajo) con cantidades CON talla, y eso es lo que produjo.
- `productivity` (turno: model_type Process, model_id, date, start_time, end_time) → `productivity_details`
  (productivity_id, model_type Process, Subprocess u Operation —el puesto: en CORTE es el proceso mismo—, model_id, production_order_id, start, end, settings JSON)
  → `productivity_detail_models` (model_type Employee o Stop: quién trabajó o la parada; model_type MovementDetailQuantity:
  el vínculo del trabajo con sus filas de producido sin talla, con model_id = el id de esa fila).

## Los tres ángulos de una pregunta sobre lotes
Una misma frase sobre lotes puede hablar de tres cosas distintas. Cada ángulo sale de tablas distintas y no se mezclan en una respuesta, salvo que la pregunta lo pida (la eficiencia compara lo producido con el estándar del trabajo):
- **Programación (lo planeado):** `production_order_details` con `model_type` Process y la fecha en `settings.date` (por proceso), y `productivity_details` con `settings.scheduled` (por puesto).
- **Trazabilidad (lo que llegó, salió o está en un proceso):** `movements`, `movement_details` y `movement_detail_quantities` CON talla. Aprobado = recibido; Pendiente = por llegar; las salidas de un movimiento son los `movement_details` de otros movimientos con `model_type` Movement y `model_id` = ese movimiento. Inventario = recibido − enviado.
- **Productividad (lo hecho por los puestos):** `productivity`, `productivity_details` (con `start` y `end`), `productivity_detail_models` (quién trabajó, paradas y el vínculo con lo producido) y `movement_detail_quantities` SIN talla.
Las guías de programación, trazabilidad y productividad traen las consultas ya armadas para cada ángulo.

## Personas
- `employees` (person_id → people; position_id → Cargos; start_date = fecha de ingreso y end_date = fecha de fin del contrato; end_date NO dice si el empleado está activo: eso lo dice deleted_at, ver «Activo e inactivo»)
  → `people` (names, last_names, document, gender_id → Géneros).
- Los datos personales sensibles (documento, teléfono, correo, dirección) no se muestran en el chat.
- Ubicación: `countries`, `departments`, `cities`.

## Insumos, rollos y metros disponibles
- Un **rollo** es un insumo: vive en `subitems` (catálogo «Insumos», uniendo `items` por nombre) con nombre como «ROLLO 15874» y descripción como «IBIZA BLACK · 59.0 M». Sus datos están en `settings` (JSON): `settings.values.meters` = los metros del rollo, `settings.values.width` = el ancho, `settings.values.roll` = el número del rollo y `settings.values.entry_date` = la fecha de entrada. **La descripción («IBIZA BLACK · 59.0 M») es solo un texto armado con la tela, el color y los metros: nunca saques la tela ni el color de ahí** (IBIZA BLACK no es una tela). (`settings.values.used` es un dato viejo que vino del Siver: no se usa para saber la disponibilidad.)
- **Tela, color y proveedor de un rollo** son relaciones en `model_has_subitems` donde `subitem_id` = el rollo: la fila con `model_type = 'App\\Models\\Supply'` trae en `model_id` el insumo que es su **tela** (IBIZA); la de `model_type = 'App\\Models\\Color'`, su **color** (catálogo Colores: NEGRO, AZUL…, que es el color real aunque la descripción diga BLACK); la de `model_type = 'App\\Models\\Supplier'`, su proveedor. Al revés, los rollos de una tela son las filas con `model_type = 'App\\Models\\Supply'` y `model_id` = la tela (siempre unidas a `subitems` de «Insumos», porque esa tabla también guarda el tipo de cada insumo). Las telas de una **referencia** son los insumos de su ficha técnica: filas con `model_type = 'App\\Models\\TechnicalSheet'`, `model_id` = la ficha y `subitem_id` = el insumo.
- Un rollo se **asigna a un lote** con una fila de `production_order_details` (`model_type = 'App\\Models\\Supply'`, `model_id` = el id del rollo, `production_order_id` = el lote) cuyos metros asignados están en `settings.quantity`.
- **Metros disponibles de un rollo** = `settings.values.meters` − la suma de `settings.quantity` de todas sus asignaciones. Es la misma cuenta que hace Kanri al asignar un rollo a un lote («la cantidad solicitada supera la cantidad disponible del rollo»). Sí puedes consultar esa disponibilidad: cuando pregunten si un rollo tiene metros para asignar, calcula esta resta y di los metros del rollo, los asignados y los disponibles. No mandes a la persona a otro lado.

```sql
SELECT s.name AS `Rollo`, CAST(JSON_UNQUOTE(JSON_EXTRACT(s.settings, '$.values.meters')) AS DECIMAL(12,2)) AS `Metros del rollo`,
 COALESCE((SELECT SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.quantity')) AS DECIMAL(12,2))) FROM production_order_details d WHERE d.model_type = 'App\\Models\\Supply' AND d.model_id = s.id), 0) AS `Metros asignados`
FROM subitems s
JOIN items i ON i.id = s.item_id AND i.name = 'Insumos'
WHERE s.name = '[ROLLO]'
```
- Rollos de las telas de una referencia, con su color y sus metros (para «¿qué rollos hay para la referencia X?» o «¿hay metros para asignar?»; sin la referencia, quita ese filtro y pon el rollo o la tela):

```sql
SELECT s.name AS `Rollo`, tela.name AS `Tela`, co.name AS `Color`, CAST(JSON_UNQUOTE(JSON_EXTRACT(s.settings, '$.values.meters')) AS DECIMAL(12,2)) AS `Metros del rollo`,
 COALESCE((SELECT SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(d.settings, '$.quantity')) AS DECIMAL(12,2))) FROM production_order_details d WHERE d.model_type = 'App\\Models\\Supply' AND d.model_id = s.id), 0) AS `Metros asignados`
FROM technical_sheets ts
JOIN products pr ON pr.id = ts.product_id
JOIN model_has_subitems fs ON fs.model_type = 'App\\Models\\TechnicalSheet' AND fs.model_id = ts.id
JOIN subitems tela ON tela.id = fs.subitem_id
JOIN model_has_subitems rl ON rl.model_type = 'App\\Models\\Supply' AND rl.model_id = tela.id
JOIN subitems s ON s.id = rl.subitem_id
JOIN items i ON i.id = s.item_id AND i.name = 'Insumos'
LEFT JOIN model_has_subitems mc ON mc.model_type = 'App\\Models\\Color' AND mc.subitem_id = s.id
LEFT JOIN subitems co ON co.id = mc.model_id
WHERE pr.code = '[REFERENCIA]'
```
- Los metros disponibles salen de restar «Metros asignados» a «Metros del rollo» (en la tabla puedes calcular esa columna en el SQL). Un rollo solo se puede asignar a una referencia si es de una de sus telas.
- Asignar el rollo a una referencia es una acción de escritura que Blessi no hace: dile a la persona cuántos metros hay y que lo agregue en la ficha o en el lote.

## Activo e inactivo
- En Kanri un registro está **activo si `deleted_at` es NULL** e **inactivo si `deleted_at` tiene fecha**. Vale para empleados, catálogos (marcas, cargos, procesos, colecciones…), personas, usuarios y toda entidad con borrado lógico. Ninguna otra columna define si algo está activo: `end_date` de un empleado es la fecha de fin de su contrato, no su estado; un `status` es el estado de un proceso, no si el registro existe.
- Las consultas ya excluyen los eliminados por defecto (el ejecutor del asistente filtra `deleted_at IS NULL` en cada tabla), así que para «activos» **no hace falta ningún filtro extra**: una consulta normal ya trae solo activos.
- Para «inactivos», «retirados», «eliminados» o «dados de baja» se pasa `include_deleted = true` y se filtra `deleted_at IS NOT NULL` (con `include_deleted` solo, se traen activos e inactivos mezclados).

## Reglas para consultar con el mapa
- Los registros eliminados (deleted_at) ya vienen excluidos (ver «Activo e inactivo»). Escribe siempre solo las columnas necesarias. LIMIT solo en consultas internas (only_for_me); las que van a tabla no llevan LIMIT, el servidor pone su tope.
- Los valores de JSON se leen con JSON_UNQUOTE(JSON_EXTRACT(settings, '$.campo')).

## Tablas: columnas y combinar celdas
- Las columnas las decide Blessi según la consulta; si la persona pide otras en su mensaje (la marca, la colección, un proceso), se agregan. Los nombres de las columnas son lo que la persona lee: alias en lenguaje del negocio, entre comillas invertidas.
- Proceso: si la consulta es de un solo proceso, el proceso va en el título de la tabla («Lotes en lavandería por destino»). Si no se filtra por proceso y la tabla es de traslados o movimientos (tiene origen y destino), lleva el grupo «Proceso» con las columnas «De» y «A» (`groups`). En otras tablas (programación, productividad) el proceso es una columna «Proceso» sencilla.
- Combinar celdas (`merge`): las primeras columnas de la tabla cuyo valor se repite en filas seguidas, por ejemplo «Referencia» cuando un lote sale en una fila por destino. Se pasan en orden, de corrido desde la primera columna.
- La Marca sale de `products.trademark_id` (catálogo Marcas) y la Colección de `technical_sheets.collection_id` (catálogo Colección), unidos por el nombre del catálogo.
- La tabla no lleva filtros por columna: la persona filtra con el buscador de la tabla. La tabla del chat (10 filas o menos) también combina celdas.

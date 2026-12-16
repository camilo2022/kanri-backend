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
- `productivity` (turno: model_type Process, model_id, date, start_time, end_time) → `productivity_details`
  (productivity_id, model_type Process o Subprocess, model_id, production_order_id, start, end, settings JSON)
  → `productivity_detail_models` (model_type Employee o Stop: quién trabajó o la parada; model_type MovementDetailQuantity:
  el vínculo del trabajo con sus filas de producido sin talla, con model_id = el id de esa fila).

## Los tres ángulos de una pregunta sobre lotes
Una misma frase sobre lotes puede hablar de tres cosas distintas. Cada ángulo sale de tablas distintas y no se mezclan en una respuesta, salvo que la pregunta lo pida (la eficiencia compara lo producido con el estándar del trabajo):
- **Programación (lo planeado):** `production_order_details` con `model_type` Process y la fecha en `settings.date` (por proceso), y `productivity_details` con `settings.scheduled` (por puesto).
- **Trazabilidad (lo que llegó, salió o está en un proceso):** `movements`, `movement_details` y `movement_detail_quantities` CON talla. Aprobado = recibido; Pendiente = por llegar; las salidas de un movimiento son los `movement_details` de otros movimientos con `model_type` Movement y `model_id` = ese movimiento. Inventario = recibido − enviado.
- **Productividad (lo hecho por los puestos):** `productivity`, `productivity_details` (con `start` y `end`), `productivity_detail_models` (quién trabajó, paradas y el vínculo con lo producido) y `movement_detail_quantities` SIN talla.
Las guías de programación, trazabilidad y productividad traen las consultas ya armadas para cada ángulo.

## Personas
- `employees` (person_id → people; position_id → Cargos; start_date, end_date: sin end_date = activo)
  → `people` (names, last_names, document, gender_id → Géneros).
- Los datos personales sensibles (documento, teléfono, correo, dirección) no se muestran en el chat.
- Ubicación: `countries`, `departments`, `cities`.

## Reglas para consultar con el mapa
- Los registros eliminados (deleted_at) ya vienen excluidos. Escribe siempre solo las columnas necesarias. LIMIT solo en consultas internas (only_for_me); las que van a tabla no llevan LIMIT, el servidor pone su tope.
- Los valores de JSON se leen con JSON_UNQUOTE(JSON_EXTRACT(settings, '$.campo')).

## Tablas: columnas, combinar celdas y filtros
- Las columnas las decide Blessi según la consulta; si la persona pide otras en su mensaje (la marca, la colección, un proceso), se agregan. Los nombres de las columnas son lo que la persona lee: alias en lenguaje del negocio, entre comillas invertidas.
- Proceso: si la consulta es de un solo proceso, el proceso va en el título de la tabla («Lotes en lavandería por destino»). Si no se filtra por proceso y la tabla es de traslados o movimientos (tiene origen y destino), lleva el grupo «Proceso» con las columnas «De» y «A» (`groups`). En otras tablas (programación, productividad) el proceso es una columna «Proceso» sencilla.
- Combinar celdas (`merge`): las primeras columnas de la tabla cuyo valor se repite en filas seguidas, por ejemplo «Referencia» cuando un lote sale en una fila por destino. Se pasan en orden, de corrido desde la primera columna.
- Filtros (`filters`): Blessi los pide cuando la columna está en la tabla. Propiedades filtrables por entidad:
  - Movimientos y traslados: Destino, Proceso (De y A), Marca y Colección.
  - Productividad: Proceso, Puesto y Empleado.
  - Programación: Proceso, Puesto, Marca, Colección, Estado del lote y Estado en el proceso.
  - Lotes y órdenes de producción: Estado del lote, Marca, Colección y Lugar de producción.
  - Productos y fichas técnicas: Marca, Colección, Categoría, Subcategoría, Tipo de prenda y Estado de la ficha.
  - Personas y usuarios: Cargo, Área y Estado.
- La Marca sale de `products.trademark_id` (catálogo Marcas) y la Colección de `technical_sheets.collection_id` (catálogo Colección), unidos por el nombre del catálogo.
- Si Blessi no pide filtros, Kanri ofrece de respaldo los de las columnas de texto con 2 a 10 valores distintos (máximo 4). La tabla del chat (10 filas o menos) lleva combinación de celdas pero no filtros.

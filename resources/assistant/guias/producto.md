# Guía: producto (referencia, marca, subcategoría y categoría)

Sirve para responder de qué marca, subcategoría o categoría es una referencia. Los nombres de tablas y columnas son solo para armar el SQL: nunca se los muestres a la persona.

## Cómo está guardado

- **Referencia** = el código del producto (`products.code`, por ejemplo ZA462046). Es lo que la persona escribe cuando pregunta por una referencia SIN lote. Para estas preguntas NO hace falta el lote ni el corte: no se lo pidas.
- **Marca:** `products.trademark_id` apunta a `subitems`, del catálogo cuyo nombre en `items` es «Marcas».
- **Subcategoría:** `products.subcategory_id` apunta a `subitems`, del catálogo «Subcategorías».
- **Categoría:** cada subcategoría se relaciona con su categoría en `model_has_subitems` (`model_type = 'App\\Models\\Subcategory'`, `model_id` = la subcategoría, `subitem_id` = el catálogo relacionado). Esa tabla trae también otros catálogos (códigos contables): solo vale el que pertenece al catálogo «Categorías». Siempre se une por el NOMBRE del catálogo en `items`, nunca por un número fijo.
- Si la persona escribe la referencia con un error (por ejemplo Z462046 en vez de ZA462046), no la corrijas por tu cuenta: busca códigos parecidos con `referencias_parecidas` y pregúntale si se refería a alguno.

## Consultas (cambia solo lo que está entre corchetes: [REFERENCIA], [TEXTO])

### datos_producto

Marca, subcategoría y categoría de una referencia.

```sql
SELECT pr.code AS referencia, tm.name AS marca, sc.name AS subcategoria, (SELECT ca.name FROM model_has_subitems msc JOIN subitems ca ON ca.id = msc.subitem_id JOIN items ica ON ica.id = ca.item_id AND ica.name = 'Categorías' WHERE msc.model_id = sc.id AND msc.model_type = 'App\\Models\\Subcategory' LIMIT 1) AS categoria
FROM products pr
LEFT JOIN subitems tm ON tm.id = pr.trademark_id
LEFT JOIN items itm ON itm.id = tm.item_id AND itm.name = 'Marcas'
LEFT JOIN subitems sc ON sc.id = pr.subcategory_id
WHERE pr.code = '[REFERENCIA]'
```

### referencias_parecidas

Códigos de referencia que contienen un texto (cuando no se encontró la referencia tal cual la escribió la persona).

```sql
SELECT pr.code AS referencia FROM products pr WHERE pr.code LIKE '%[TEXTO]%' ORDER BY pr.code LIMIT 10
```

## Cómo presentar el resultado (siempre igual)

1. Una frase con todo lo que se pidió: «La referencia ZA462046 es de la marca ZARETH, subcategoría MOLDEADOR COTILLA y categoría MOLDEADOR.»
2. Si solo preguntó una cosa (marca o categoría), responde esa primero y puedes agregar el resto en la misma frase.
3. Si la consulta no devuelve filas, dilo («no encontré la referencia X») y ofrece los códigos parecidos si hay. No inventes datos.
4. Si algún dato viene vacío (por ejemplo una subcategoría sin categoría), dilo así: «esa referencia no tiene categoría registrada».
5. Otros datos del producto (por ejemplo el grupo de la marca, colores o tallas) no tienen una consulta en esta guía: arma la consulta con el mapa de datos.

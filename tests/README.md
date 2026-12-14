# Pruebas del backend

Las pruebas usan **solo** la base MySQL `kanri_testing`, nunca `kanri_etl` ni otra base real.

## Preparar la base (una vez, y cada vez que cambien las migraciones)

```
php artisan test:prepare
```

El comando tiene fijo `kanri_testing`: se niega a correr en producción o si el nombre de la base no termina en `_testing`, crea la base si no existe, hace `migrate:fresh` y carga ítems, módulos, roles y permisos. No hace falta escribir ningún nombre de base ni variable de entorno.

## Correr las pruebas

```
php artisan test
php artisan test --filter=PartialUpdate
```

## Seguros

- `phpunit.xml` fuerza `DB_CONNECTION=mysql`, `DB_DATABASE=kanri_testing` y `DB_URL` vacío.
- `Tests\TestCase` revisa antes de cada prueba **todas** las conexiones de `config/database.php` (incluida `assistant_readonly`): si alguna apunta a una base que no termina en `_testing`, o si la conexión por defecto no está realmente conectada a una, la prueba se cancela.
- La conexión de solo lectura (`kanri_readonly`) no tiene permisos sobre `kanri_testing`: las pruebas no la usan.
- Cada prueba corre dentro de una transacción (`DatabaseTransactions`) que se revierte al terminar: crea sus propios datos (prefijo `ZTEST`) y no deja nada. Los ítems, roles y permisos de la siembra no se tocan.

## Estructura

- `tests/Support/PartialUpdateCatalog.php`: una entrada por entidad con edición parcial (cómo se crea, qué campo cambia y con qué valor, relaciones y validaciones). **Para convertir una entidad nueva, se agrega aquí y ya recibe todas las pruebas genéricas.**
- `tests/Feature/PartialUpdate/PartialUpdateTest.php`: pruebas genéricas por entidad (un solo campo, cuerpo completo, vacío, sin campos, único, auditoría).
- `tests/Feature/PartialUpdate/CrossValidationTest.php`: validaciones que dependen de otro campo (colecciones, tallas, códigos, apartados, paradas, tipologías, cargos).
- `tests/Unit/PartialUpdateServiceTest.php`: la comparación «lo enviado es igual a lo guardado» (espacios, null, números, `settings`, listas).
- `tests/Support/MakesUsers.php`: crea el usuario de prueba con el permiso exacto de la ruta.

<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use ReflectionMethod;

trait MakesUsers
{
    /**
     * Usuario de prueba con permisos directos (el sistema solo acepta permisos directos). El usuario exige un empleado,
     * pero estas pruebas no lo usan: se inserta sin revisar la llave foránea y se vuelve a activar.
     *
     * @param  array<int, string>  $permissions
     */
    protected function makeUser(array $permissions): User
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            $user = new User;
            $user->employee_id = random_int(900000, 99999999);
            $user->username = 'ztest'.uniqid();
            $user->password = 'secreto-de-prueba';
            $user->save();
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $user->givePermissionTo($permissions);

        return $user;
    }

    private function updateRoute(string $entity)
    {
        $action = 'App\\Http\\Controllers\\'.$entity.'Controller@update';

        return collect(Route::getRoutes()->getRoutes())->first(fn ($route) => $route->getActionName() === $action && in_array('PUT', $route->methods(), true));
    }

    /**
     * Inicia sesión con un usuario que solo tiene el permiso de la ruta de editar de la entidad.
     */
    protected function actingAsUpdater(string $entity): User
    {
        $route = $this->updateRoute($entity);
        $request = (new ReflectionMethod($route->getControllerClass(), 'update'))->getParameters()[0]->getType()->getName();
        $user = $this->makeUser((new ReflectionClass($request))->newInstanceWithoutConstructor()->permissions());

        $this->actingAs($user, 'sanctum');

        return $user;
    }

    protected function updateUri(string $entity, Model $record): string
    {
        return '/'.preg_replace('/\{\w+\}/', (string) $record->getKey(), $this->updateRoute($entity)->uri());
    }

    /**
     * Crea un registro como lo hacen los controladores (atributo por atributo, así los casts de settings se aplican).
     */
    protected function make(string $entity, array $attributes): Model
    {
        $record = new ('App\\Models\\'.$entity);

        foreach ($attributes as $key => $value) {
            $record->{$key} = $value;
        }

        $record->save();

        return $record;
    }
}

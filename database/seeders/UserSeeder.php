<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Operation;
use App\Models\Permission;
use App\Models\Person;
use App\Models\Process;
use App\Models\Role;
use App\Models\Subprocess;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    // Personas con usuario, por cédula. Sus empleados vienen de SIESA: si el empleado todavía no existe, se omite y el seeder se
    // puede volver a correr cuando ya estén cargados.
    private const DOCUMENTS = [
        '1090416651', // Carlos Eduardo Laverde Contreras (Sistemas)
        '1004845200', // Camilo Andrés Acacio Gutiérrez (Sistemas)
        '1092940254', // María Zaray Cortez Castro (Sistemas)
        '1093792527', // Lendy Thalia Peñaranda Ramírez
        '88242589', // Yerzon Mauricio Villamizar Santiesteban
        '37398470', // Nathali Peña Vergara
        '1005061632', // Angi Daniela Pabón Suárez
        '88218963', // Mario Zambrano Leal
        '1090371099', // Edwin Yair Amaya Galván
    ];

    private const PARTICLES = ['DE', 'DEL', 'LA', 'LAS', 'LOS', 'Y', 'DA', 'DI', 'VAN', 'VON'];

    public function run(): void
    {
        foreach (self::DOCUMENTS as $document) {
            $employee = Employee::whereHas('person', fn ($person) => $person->where('document', $document))->first();

            if (! $employee || User::withTrashed()->where('employee_id', $employee->id)->exists()) {
                continue;
            }

            $user = new User();
            $user->employee_id = $employee->id;
            $user->username = DB::select('CALL generate_username(?)', [$employee->person_id])[0]->username;
            $user->password = Hash::make($this->password($employee->person));
            $user->save();

            if ($employee->position?->area->contains('name', 'SISTEMAS')) {
                $user->syncRoles(Role::all());
                $user->syncPermissions(Permission::all());
                $user->processes()->syncWithoutDetaching(Process::pluck('id'));
                $user->subprocesses()->syncWithoutDetaching(Subprocess::pluck('id'));
                $user->operations()->syncWithoutDetaching(Operation::pluck('id'));
            }
        }
    }

    // Iniciales de los 2 primeros nombres y los 2 primeros apellidos (la primera en mayúscula) + cédula + punto
    private function password(Person $person): string
    {
        return ucfirst(strtolower($this->initials($person->names).$this->initials($person->last_names))).$person->document.'.';
    }

    private function initials(string $text): string
    {
        $words = preg_split('/\s+/', trim(Str::upper(Str::ascii($text))), -1, PREG_SPLIT_NO_EMPTY);
        $initials = '';
        $taken = 0;

        foreach ($words as $index => $word) {
            if (in_array($word, self::PARTICLES, true) && $index < count($words) - 1) {
                continue;
            }

            $initials .= $word[0];

            if (++$taken === 2) {
                break;
            }
        }

        return $initials;
    }
}

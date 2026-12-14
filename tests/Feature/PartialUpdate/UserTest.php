<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Usuarios: edición enviando solo lo que cambia. La contraseña nunca cambia ni se borra por no llegar; igual a la actual cuenta
 * como no enviada; el empleado no se puede vaciar.
 */
class UserTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private const PASSWORD = 'Actual1234!x';

    private User $user;

    /** @var array<int, Employee> */
    private array $employees = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);

        foreach ([1, 2, 3] as $n) {
            $this->employees[$n] = $this->employee();
        }

        $this->user = $this->account($this->employees[1], 'ztuser1');
        $this->account($this->employees[3], 'ztuser3');
        $this->actingAsUpdater('User');
    }

    private function account(Employee $employee, string $username): User
    {
        $user = new User;
        $user->employee_id = $employee->id;
        $user->username = $username.random_int(100, 999);
        $user->password = Hash::make(self::PASSWORD);
        $user->save();

        return $user;
    }

    private function edit(array $data)
    {
        return $this->putJson($this->updateUri('User', $this->user), $data);
    }

    private function password(): string
    {
        return $this->user->fresh()->password;
    }

    public function test_the_employee_changes_alone_and_the_password_and_sessions_stay(): void
    {
        $this->user->createToken('sesion');
        $hash = $this->password();

        $this->edit(['employee_id' => $this->employees[2]->id])->assertOk();

        $this->assertSame($this->employees[2]->id, $this->user->fresh()->employee_id);
        $this->assertSame($hash, $this->password());
        $this->assertSame(1, $this->user->tokens()->count());
    }

    public function test_an_empty_password_is_never_a_change_and_never_clears_it(): void
    {
        $hash = $this->password();

        $this->edit(['employee_id' => $this->employees[2]->id, 'password' => null, 'password_confirmation' => null])->assertOk();
        $this->edit(['employee_id' => $this->employees[1]->id, 'password' => '', 'password_confirmation' => ''])->assertOk();

        $this->assertSame($hash, $this->password());
        $this->edit(['password' => null, 'password_confirmation' => null])->assertStatus(422)->assertJsonValidationErrors(['fields']);
        $this->assertSame($hash, $this->password());
    }

    public function test_a_new_password_changes_it_and_closes_the_sessions(): void
    {
        $this->user->createToken('sesion');

        $this->edit(['password' => 'Nueva1234!xy', 'password_confirmation' => 'Nueva1234!xy'])->assertOk();

        $this->assertTrue(Hash::check('Nueva1234!xy', $this->password()));
        $this->assertSame($this->employees[1]->id, $this->user->fresh()->employee_id);
        $this->assertSame(0, $this->user->tokens()->count());
    }

    public function test_the_same_password_counts_as_not_sent(): void
    {
        $this->user->createToken('sesion');
        $hash = $this->password();

        $this->edit(['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');

        $this->edit(['employee_id' => $this->employees[2]->id, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertOk();
        $this->assertSame($hash, $this->password());
        $this->assertSame(1, $this->user->tokens()->count());
        $this->assertSame($this->employees[2]->id, $this->user->fresh()->employee_id);
    }

    public function test_the_employee_cannot_be_emptied_or_taken_by_another_user(): void
    {
        $this->edit(['employee_id' => null])->assertStatus(422)->assertJsonValidationErrors(['employee_id']);
        $this->edit(['employee_id' => ''])->assertStatus(422)->assertJsonValidationErrors(['employee_id']);
        $this->edit(['employee_id' => $this->employees[3]->id])->assertStatus(422)->assertJsonValidationErrors(['employee_id']);
        $this->assertSame($this->employees[1]->id, $this->user->fresh()->employee_id);
    }

    public function test_empty_unchanged_and_password_confirmation_rules(): void
    {
        $this->edit([])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit(['password_confirmation' => 'Nueva1234!xy'])->assertStatus(422)->assertJsonValidationErrors(['fields']);
        $this->edit(['employee_id' => $this->employees[1]->id])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
        $this->edit(['password' => 'Nueva1234!xy'])->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->edit(['password' => 'Nueva1234!xy', 'password_confirmation' => 'Otra1234!xyz'])->assertStatus(422)->assertJsonValidationErrors(['password']);
    }

    public function test_the_full_body_as_the_screen_sends_it_and_the_audit(): void
    {
        $this->edit(['employee_id' => $this->employees[2]->id, 'password' => '', 'password_confirmation' => ''])->assertOk();

        $audit = $this->user->audits()->where('event', 'updated')->latest('id')->first();

        $this->assertSame(['employee_id'], array_keys($audit->new_values));
    }
}

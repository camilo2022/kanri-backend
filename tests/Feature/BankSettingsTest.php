<?php

namespace Tests\Feature;

use App\Models\AccountType;
use App\Models\Bank;
use App\Services\BankAccountService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Configuración de un banco: los tipos de cuenta de sus reglas quedan relacionados con el banco, la cuenta de un proveedor
 * solo acepta tipos relacionados, lo ya guardado se acepta aunque esté desactivado y enviar lo mismo no guarda nada.
 */
class BankSettingsTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function rule(AccountType $type, string $regex = '/^[0-9]{11}$/'): array
    {
        return ['account_type_id' => $type->id, 'regex' => $regex, 'message' => 'Debe tener 11 números'];
    }

    private function send(Bank $bank, array $rules)
    {
        return $this->putJson('/api/banks/setting/'.$bank->id, ['settings' => ['validations' => $rules]]);
    }

    public function test_the_rules_relate_the_bank_with_its_account_types_and_the_account_only_accepts_related_ones(): void
    {
        $this->actingAs($this->makeUser(['banks.settings']), 'sanctum');
        $savings = $this->make('AccountType', ['name' => 'ZTEST AHORROS', 'description' => 'ZTEST']);
        $current = $this->make('AccountType', ['name' => 'ZTEST CORRIENTE', 'description' => 'ZTEST']);
        $bank = $this->make('Bank', ['name' => 'ZTEST BANCO', 'description' => 'ZTEST', 'settings' => ['validations' => []]]);

        $this->send($bank, [$this->rule($savings)])->assertSuccessful();
        $this->assertSame([$savings->id], $bank->account_types()->pluck('subitems.id')->all());

        $service = app(BankAccountService::class);
        $this->assertNull($service->accountError($bank->id, $savings->id, '12345678901'));
        $this->assertSame(['account_type_id', 'El banco no maneja este tipo de cuenta.'], $service->accountError($bank->id, $current->id, '12345678901'));
        $this->assertSame('account_number', $service->accountError($bank->id, $savings->id, '123')[0]);

        $this->send($bank, [$this->rule($savings)])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');

        $this->send($bank, [$this->rule($current)])->assertSuccessful();
        $this->assertSame([$current->id], $bank->account_types()->pluck('subitems.id')->all());
    }

    public function test_a_deactivated_account_type_is_kept_if_the_bank_had_it_and_rejected_if_new(): void
    {
        $this->actingAs($this->makeUser(['banks.settings']), 'sanctum');
        $old = $this->make('AccountType', ['name' => 'ZTEST TIPO VIEJO', 'description' => 'ZTEST']);
        $new = $this->make('AccountType', ['name' => 'ZTEST TIPO NUEVO', 'description' => 'ZTEST']);
        $bank = $this->make('Bank', ['name' => 'ZTEST BANCO DOS', 'description' => 'ZTEST', 'settings' => ['validations' => [$this->rule($old)]]]);
        $bank->account_types()->sync([$old->id]);
        $old->delete();
        $new->delete();

        $this->send($bank, [$this->rule($old, '/^[0-9]{10}$/')])->assertSuccessful();
        $this->send($bank, [$this->rule($old, '/^[0-9]{10}$/'), $this->rule($new)])->assertStatus(422)->assertJsonValidationErrors(['settings.validations.1.account_type_id']);
        $this->assertNull(app(BankAccountService::class)->accountError($bank->id, $old->id, '1234567890'));
    }
}

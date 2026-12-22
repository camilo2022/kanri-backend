<?php

namespace Tests\Feature\PartialUpdate;

use App\Models\BankAccount;
use App\Models\File;
use App\Models\Person;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Editar un proveedor enviando solo lo que cambia, también dentro de sus bloques person y account_bank.
 */
class SupplierTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private int $bank_id;

    private int $account_type_id;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    private function setupBank(): void
    {
        \App\Models\FileSubtype::find(11)->file_type()->sync([2]);
        $this->account_type_id = $this->catalog('AccountType', 'ZTEST TIPO CUENTA');
        $bank = $this->make('Bank', [
            'name' => 'ZTEST BANCO',
            'description' => 'ZTEST BANCO',
            'settings' => ['validations' => [['account_type_id' => $this->account_type_id, 'regex' => '/^\d{10}$/', 'message' => 'La cuenta debe tener 10 dígitos.']]],
        ]);
        $bank->account_types()->sync([$this->account_type_id]);
        $this->bank_id = $bank->id;
    }

    /**
     * @param  array{person?: bool, account?: bool, certificate?: bool, type?: array}  $options
     */
    private function supplier(array $options = []): Supplier
    {
        $this->setupBank();
        $type = $this->make('SupplierType', [
            'name' => 'ZTEST TIPO PROVEEDOR '.random_int(100, 999),
            'description' => 'ZTEST',
            'settings' => ($options['type'] ?? []) + ['has_person' => true, 'has_account_bank' => true, 'in_production_order' => false, 'paragraph' => null],
        ]);

        $supplier = $this->make('Supplier', ['name' => 'ZTEST PROVEEDOR', 'description' => 'ZTEST DESCRIPCION', 'settings' => ['code' => '4321']]);
        $supplier->supplier_type()->sync([$type->id]);

        if ($options['person'] ?? true) {
            $supplier->person()->attach($this->person()->id);
        }

        if ($options['account'] ?? true) {
            $account = $supplier->bank_account()->create(['bank_id' => $this->bank_id, 'account_type_id' => $this->account_type_id, 'account_number' => '1234567890']);

            if ($options['certificate'] ?? true) {
                $file = new File;
                $file->model_id = $account->id;
                $file->model_type = BankAccount::class;
                $file->file_type_id = 2;
                $file->file_subtype_id = 11;
                $file->name = 'certificado.pdf';
                $file->path = 'ztest/certificado.pdf';
                $file->save();
            }
        }

        return $supplier;
    }

    private function edit(Supplier $supplier, array $data)
    {
        return $this->putJson($this->updateUri('Supplier', $supplier), $data);
    }

    private function snapshot(Supplier $supplier): array
    {
        $strip = function (?array $attributes) {
            unset($attributes['updated_at']);

            return $attributes;
        };

        return [
            'supplier' => $strip($supplier->fresh()->getAttributes()),
            'person' => $strip($supplier->person()->first()?->getAttributes()),
            'account' => $strip($supplier->bank_account()->first()?->getAttributes()),
            'certificates' => File::where('model_type', BankAccount::class)->count(),
        ];
    }

    private function actAs(): void
    {
        $this->actingAsUpdater('Supplier');
    }

    public function test_the_top_fields_change_alone_without_touching_the_person_or_the_account(): void
    {
        $supplier = $this->supplier();
        $this->actAs();

        foreach (['name' => 'ZTEST PROVEEDOR DOS', 'description' => 'ZTEST OTRA DESCRIPCION'] as $field => $value) {
            $before = $this->snapshot($supplier);
            $this->edit($supplier, [$field => $value])->assertOk();
            $after = $this->snapshot($supplier);

            $this->assertSame($before['person'], $after['person']);
            $this->assertSame($before['account'], $after['account']);
            $this->assertSame([$field], array_keys(array_diff_assoc($after['supplier'], $before['supplier'])));
        }

        $before = $this->snapshot($supplier);
        $this->edit($supplier, ['settings' => ['code' => '4322']])->assertOk();
        $this->assertSame($before['person'], $this->snapshot($supplier)['person']);
        $this->assertSame('4322', $supplier->fresh()->settings->code);
    }

    public function test_one_person_field_changes_only_that_column_of_the_person(): void
    {
        $supplier = $this->supplier();
        $this->actAs();

        foreach (['phone' => '3109998877', 'names' => 'Nuevo Nombre', 'address' => 'Otra Calle 5', 'birth_date' => '1980-03-04'] as $field => $value) {
            $before = $this->snapshot($supplier);

            $this->edit($supplier, ['person' => [$field => $value]])->assertOk();

            $after = $this->snapshot($supplier);
            $this->assertSame([$field], array_keys(array_diff_assoc($after['person'], $before['person'])), "Proveedor: person.{$field}");
            $this->assertSame($before['supplier'], $after['supplier']);
            $this->assertSame($before['account'], $after['account']);
        }
    }

    public function test_person_fields_are_validated_against_the_stored_values(): void
    {
        $supplier = $this->supplier();
        $other_country = $this->country();
        $this->actAs();

        $this->edit($supplier, ['person' => ['phone' => '12345']])->assertStatus(422)->assertJsonValidationErrors(['person.phone']);
        $this->edit($supplier, ['person' => ['document' => 'ABC']])->assertStatus(422)->assertJsonValidationErrors(['person.document']);
        $this->edit($supplier, ['person' => ['phone_country_id' => $other_country->id]])->assertStatus(422)->assertJsonValidationErrors(['person.phone']);
        $this->edit($supplier, ['person' => ['phone_country_id' => $other_country->id, 'phone' => '3105556677']])->assertOk();
        $this->edit($supplier, ['person' => ['location_id' => $other_country->id]])->assertStatus(422)->assertJsonValidationErrors(['person.location_type']);
        $this->edit($supplier, ['person' => ['location_type' => 'country']])->assertStatus(422)->assertJsonValidationErrors(['person.location_id']);
        $this->edit($supplier, ['person' => ['location_type' => 'country', 'location_id' => $other_country->id]])->assertOk();
        $this->edit($supplier, ['person' => ['names' => '']])->assertStatus(422)->assertJsonValidationErrors(['person.names']);
        $this->edit($supplier, ['person' => ['email' => null]])->assertOk();
        $this->assertNull($supplier->person()->first()->email);
    }

    public function test_a_supplier_without_person_needs_the_whole_block_to_create_it_and_an_empty_block_does_nothing(): void
    {
        $supplier = $this->supplier(['person' => false]);
        $country = $this->country();
        $this->actAs();

        $this->edit($supplier, ['person' => []])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($supplier, ['person' => ['names' => 'Solo Nombre']])->assertStatus(422)->assertJsonValidationErrors(['person.document', 'person.phone', 'person.location_type']);
        $this->assertNull($supplier->person()->first());

        $this->edit($supplier, ['name' => 'ZTEST PROVEEDOR NUEVO', 'person' => []])->assertOk();
        $this->assertNull($supplier->person()->first());

        $this->edit($supplier, ['person' => [
            'document_type_id' => $this->documentType('ZTEST DOC NUEVO'),
            'document' => '77777777',
            'names' => 'Persona Nueva',
            'last_names' => 'Apellido',
            'gender_id' => $this->catalog('Gender', 'ZTEST GEN NUEVO'),
            'birth_date' => '1992-02-02',
            'blood_type_id' => $this->catalog('BloodType', 'ZTEST SANGRE NUEVA'),
            'location_type' => 'country',
            'location_id' => $country->id,
            'address' => 'Calle 1',
            'phone_country_id' => $country->id,
            'phone' => '3001112233',
        ]])->assertOk();

        $this->assertSame('77777777', $supplier->person()->first()->document);
    }

    public function test_one_account_field_changes_only_that_column_and_the_number_uses_the_stored_bank(): void
    {
        $supplier = $this->supplier();
        $this->actAs();
        $before = $this->snapshot($supplier);

        $this->edit($supplier, ['account_bank' => ['account_number' => '123']])->assertStatus(422)->assertJsonValidationErrors(['account_bank.account_number']);
        $this->assertSame($before, $this->snapshot($supplier));

        $this->edit($supplier, ['account_bank' => ['account_number' => '0987654321']])->assertOk();
        $after = $this->snapshot($supplier);

        $this->assertSame(['account_number'], array_keys(array_diff_assoc($after['account'], $before['account'])));
        $this->assertSame($before['person'], $after['person']);
        $this->assertSame($before['certificates'], $after['certificates']);

        $other_type = $this->catalog('AccountType', 'ZTEST OTRO TIPO');
        $this->edit($supplier, ['account_bank' => ['account_type_id' => $other_type]])->assertStatus(422)->assertJsonValidationErrors(['account_bank.account_type_id']);
    }

    public function test_a_supplier_without_account_needs_all_the_fields_and_the_certificate(): void
    {
        Storage::fake('public');
        $supplier = $this->supplier(['account' => false]);
        $this->actAs();
        $uri = $this->updateUri('Supplier', $supplier);

        $this->edit($supplier, ['account_bank' => ['account_number' => '1234567890']])->assertStatus(422)->assertJsonValidationErrors(['account_bank.bank_id', 'account_bank.account_type_id']);

        $complete = ['bank_id' => $this->bank_id, 'account_type_id' => $this->account_type_id, 'account_number' => '1234567890'];
        $this->edit($supplier, ['account_bank' => $complete])->assertStatus(422)->assertJsonValidationErrors(['account_bank.bank_certificate']);
        $this->assertNull($supplier->bank_account()->first());

        $this->post($uri, [
            '_method' => 'PUT',
            'account_bank' => $complete + ['new_bank_certificate' => ['file' => UploadedFile::fake()->create('ZTEST PROVEEDOR.pdf', 20, 'application/pdf'), 'file_subtype_id' => 11]],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame('1234567890', $supplier->bank_account()->first()->account_number);
        $this->assertNotNull($supplier->bank_account()->first()->bank_certificate);
    }

    public function test_the_certificate_is_only_required_when_the_account_has_none(): void
    {
        Storage::fake('public');
        $with = $this->supplier();
        $this->actAs();

        $this->edit($with, ['account_bank' => ['account_number' => '5555555555']])->assertOk();
        $this->assertSame(1, File::where('model_type', BankAccount::class)->count());

        $without = $this->supplier(['certificate' => false]);
        $before = File::where('model_type', BankAccount::class)->count();

        $this->edit($without, ['account_bank' => ['account_number' => '6666666666']])->assertStatus(422)->assertJsonValidationErrors(['account_bank.bank_certificate']);

        $this->post($this->updateUri('Supplier', $without), [
            '_method' => 'PUT',
            'account_bank' => ['account_number' => '6666666666', 'new_bank_certificate' => ['file' => UploadedFile::fake()->create('ZTEST PROVEEDOR.pdf', 20, 'application/pdf'), 'file_subtype_id' => 11]],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame($before + 1, File::where('model_type', BankAccount::class)->count());
    }

    public function test_the_certificate_alone_replaces_it_without_touching_the_account_data(): void
    {
        Storage::fake('public');
        $supplier = $this->supplier();
        $this->actAs();
        $before = $this->snapshot($supplier);

        $this->post($this->updateUri('Supplier', $supplier), [
            '_method' => 'PUT',
            'account_bank' => ['new_bank_certificate' => ['file' => UploadedFile::fake()->create('ZTEST PROVEEDOR.pdf', 20, 'application/pdf'), 'file_subtype_id' => 11]],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame($before['account'], $this->snapshot($supplier)['account']);
        $this->assertSame($before['person'], $this->snapshot($supplier)['person']);
    }

    public function test_a_new_certificate_must_be_named_like_the_supplier(): void
    {
        Storage::fake('public');
        $supplier = $this->supplier();
        $this->actAs();
        $uri = $this->updateUri('Supplier', $supplier);
        $send = fn (array $data) => $this->post($uri, ['_method' => 'PUT'] + $data, ['Accept' => 'application/json']);
        $certificate = fn (string $name) => ['new_bank_certificate' => ['file' => UploadedFile::fake()->create($name, 20, 'application/pdf'), 'file_subtype_id' => 11]];

        $send(['account_bank' => $certificate('otro nombre.pdf')])
            ->assertStatus(422)->assertJsonValidationErrors(['account_bank.bank_certificate' => 'El nombre del certificado bancario debe coincidir con el nombre del proveedor.']);

        $send(['name' => 'ZTEST PROVEEDOR NUEVO', 'account_bank' => $certificate('ZTEST PROVEEDOR.pdf')])
            ->assertStatus(422)->assertJsonValidationErrors(['account_bank.bank_certificate']);

        $send(['name' => 'ZTEST PROVEEDOR NUEVO', 'account_bank' => $certificate('ZTEST PROVEEDOR NUEVO.pdf')])->assertOk();

        $this->edit($supplier, ['account_bank' => ['account_number' => '7777777777']])->assertOk();
    }

    public function test_the_history_of_a_supplier_includes_its_person_and_its_account(): void
    {
        config(['audit.console' => true]);
        $supplier = $this->supplier();
        $user = $this->actingAsUpdater('Supplier');
        $user->givePermissionTo('supplier_types.suppliers.audit');

        $this->edit($supplier, ['person' => ['phone' => '3009998877'], 'account_bank' => ['account_number' => '2222222222']])->assertOk();

        $keys = collect($this->getJson('/api/typification/supplier_types/suppliers/audit/'.$supplier->id)->assertSuccessful()->json('data.audits'))
            ->flatMap(fn ($audit) => array_keys($audit['new_values']))->all();

        $this->assertContains('Teléfono', $keys);
        $this->assertContains('Número de cuenta', $keys);
    }

    public function test_the_type_sent_by_the_screen_is_ignored_and_empty_or_unchanged_requests_are_reported(): void
    {
        $supplier = $this->supplier();
        $other_type = $this->make('SupplierType', ['name' => 'ZTEST OTRO TIPO PROV', 'description' => 'ZTEST', 'settings' => ['has_person' => false, 'has_account_bank' => false, 'in_production_order' => false, 'paragraph' => null]]);
        $this->actAs();

        $this->edit($supplier, ['supplier_type_id' => $other_type->id, 'name' => 'ZTEST PROVEEDOR TRES'])->assertOk();
        $this->assertSame($supplier->supplier_type()->first()->id, $supplier->fresh()->supplier_type()->first()->id);
        $this->assertNotSame($other_type->id, $supplier->supplier_type()->first()->id);

        $this->edit($supplier, [])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->edit($supplier, ['person' => [], 'account_bank' => []])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');

        $person = $supplier->person()->first();
        $this->edit($supplier, [
            'name' => ' ZTEST PROVEEDOR TRES ',
            'person' => ['phone' => $person->phone, 'names' => $person->names],
            'account_bank' => ['account_number' => '1234567890'],
        ])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');
    }

    public function test_the_code_is_unique_and_cannot_be_empty_and_the_audit_only_shows_what_changed(): void
    {
        $supplier = $this->supplier();
        $other = $this->make('Supplier', ['name' => 'ZTEST PROVEEDOR OTRO', 'description' => 'ZTEST', 'settings' => ['code' => '9999']]);
        $this->actAs();

        $this->edit($supplier, ['settings' => ['code' => '9999']])->assertStatus(422)->assertJsonValidationErrors(['settings.code']);
        $this->edit($supplier, ['settings' => ['code' => '']])->assertStatus(422)->assertJsonValidationErrors(['settings.code']);
        $this->edit($supplier, ['name' => ''])->assertStatus(422)->assertJsonValidationErrors(['name']);

        $this->edit($supplier, ['description' => 'ZTEST NUEVA DESCRIPCION'])->assertOk();
        $audit = $supplier->audits()->where('event', 'updated')->latest('id')->first();
        $this->assertSame(['description'], array_keys($audit->new_values));
        $this->assertNotNull($other);
    }

    public function test_a_type_without_person_or_account_ignores_those_blocks(): void
    {
        $supplier = $this->supplier(['person' => false, 'account' => false, 'type' => ['has_person' => false, 'has_account_bank' => false]]);
        $this->actAs();

        $this->edit($supplier, ['person' => ['names' => 'X'], 'account_bank' => ['account_number' => '1']])
            ->assertStatus(422)->assertJsonPath('errors.fields.0', 'No enviaste ningún campo para actualizar.');
        $this->assertNull($supplier->person()->first());
        $this->assertNull($supplier->bank_account()->first());
        $this->assertInstanceOf(Person::class, $this->person());
    }
}

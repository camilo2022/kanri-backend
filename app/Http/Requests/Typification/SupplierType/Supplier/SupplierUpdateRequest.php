<?php

namespace App\Http\Requests\Typification\SupplierType\Supplier;

use App\Models\AccountType;
use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\BloodType;
use App\Models\DocumentType;
use App\Models\FileSubtype;
use App\Models\Gender;
use App\Models\Person;
use App\Models\Supplier;
use App\Models\SupplierType;
use App\Services\BankAccountService;
use App\Services\ContactValidationService;
use App\Services\LegalPersonService;
use App\Services\LocationService;
use App\Services\PartialUpdateService;
use App\Services\CatalogService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;

/**
 * Editar un proveedor enviando solo lo que cambia, también dentro de sus bloques:
 * - `person` y `account_bank`: si el proveedor ya tiene la persona o la cuenta, se edita campo por campo y lo que no llega
 *   se toma de lo guardado; si no la tiene, es una creación y se exigen todos sus campos. Un bloque vacío no hace nada.
 * - El tipo de proveedor es el que el proveedor ya tiene (editar no lo cambia): `supplier_type_id` no se usa.
 * - El certificado bancario solo se exige si la cuenta no tiene uno; si existe y no llega uno nuevo, se conserva.
 */
class SupplierUpdateRequest extends FormRequest
{
    private const PERSON_FIELDS = ['document_type_id', 'document', 'names', 'last_names', 'gender_id', 'birth_date', 'blood_type_id', 'email', 'location_type', 'location_id', 'address', 'neighborhood', 'phone_country_id', 'phone'];

    private const ACCOUNT_FIELDS = ['bank_id', 'account_type_id', 'account_number'];

    private ?Supplier $stored_supplier = null;

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors(),
        ], 422));
    }

    public function authorize(): bool
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        return ['supplier_types.suppliers.update'];
    }

    private function supplier(): ?Supplier
    {
        return $this->stored_supplier ??= Supplier::find($this->route('id'));
    }

    private function supplierType(): ?SupplierType
    {
        return $this->supplier()?->supplier_type()->first();
    }

    private function storedPerson(): ?Person
    {
        return $this->supplier()?->person()->first();
    }

    private function storedAccount(): ?BankAccount
    {
        return $this->supplier()?->bank_account()->first();
    }

    /**
     * Lo que llegó de un bloque, solo con sus campos conocidos; vacío si el bloque no llegó o llegó vacío.
     *
     * @return array<string, mixed>
     */
    private function block(string $key, array $fields): array
    {
        $block = $this->input($key);

        return is_array($block) ? Arr::only($block, $fields) : [];
    }

    private function sentPerson(): array
    {
        return $this->supplierType()?->settings?->has_person ? $this->block('person', self::PERSON_FIELDS) : [];
    }

    private function sentAccount(): array
    {
        $account = $this->supplierType()?->settings?->has_account_bank ? $this->block('account_bank', self::ACCOUNT_FIELDS) : [];

        return $account + ($this->hasFile('account_bank.new_bank_certificate.file') ? ['certificate' => true] : []);
    }

    public function rules(): array
    {
        $rules = [
            'id' => ['required', 'exists:subitems,id,item_id,'.Supplier::ITEM_ID],
            'name' => ['sometimes', 'required', 'uppercase', 'string', 'min:4', 'max:50', 'unique:subitems,name,'.$this->route('id').',id,item_id,'.Supplier::ITEM_ID],
            'description' => ['sometimes', 'required', 'uppercase', 'string', 'max:255', 'unique:subitems,description,'.$this->route('id').',id,item_id,'.Supplier::ITEM_ID],
            'settings' => ['sometimes', 'required', 'array'],
            'settings.code' => ['required_with:settings', 'numeric', 'no_leading_zero', 'digits_between:1,5'],
        ];

        if ($this->sentPerson()) {
            $stored = $this->storedPerson();
            $presence = $stored ? ['sometimes', 'required'] : ['required'];
            $person_id = $stored?->id;
            $legal = $this->isLegalPerson();

            $rules['person'] = ['array'];
            $rules['person.document_type_id'] = [...$presence, 'numeric', 'exists:subitems,id,item_id,'.DocumentType::ITEM_ID];
            $rules['person.document'] = [...$presence, 'string', 'max:30', 'unique:people,document,'.$person_id];
            $rules['person.email'] = ['sometimes', 'nullable', 'string', 'email', 'max:255', 'unique:people,email,'.$person_id];
            $rules['person.names'] = $legal
                ? [...$presence, 'string', 'max:'.LegalPersonService::NAME_MAX, 'regex:'.LegalPersonService::NAME_REGEX]
                : [...$presence, 'string', 'regex:/^[A-Za-zÁÉÍÓÚáéíóúÑñ\s]+$/'];
            $rules['person.last_names'] = $legal ? ['sometimes', 'nullable'] : [...$presence, 'string', 'regex:/^[A-Za-zÁÉÍÓÚáéíóúÑñ\s]+$/'];
            $rules['person.gender_id'] = $legal ? ['sometimes', 'nullable'] : [...$presence, 'numeric', 'exists:subitems,id,item_id,'.Gender::ITEM_ID];
            $rules['person.birth_date'] = $legal ? ['sometimes', 'nullable'] : [...$presence, 'date', 'date_format:Y-m-d', 'after_or_equal:-90 years', 'before_or_equal:-18 years'];
            $rules['person.blood_type_id'] = $legal ? ['sometimes', 'nullable'] : [...$presence, 'numeric', 'exists:subitems,id,item_id,'.BloodType::ITEM_ID];
            // El tipo y el id de la ubicación viajan juntos: si llega uno, llega el otro
            $rules['person.location_type'] = [$stored ? 'filled' : 'required', 'required_with:person.location_id', 'string', 'in:'.implode(',', array_keys(LocationService::LOCATION_TYPES))];
            $rules['person.location_id'] = [$stored ? 'filled' : 'required', 'required_with:person.location_type', 'integer'];
            $rules['person.address'] = [...$presence, 'string', 'max:255'];
            $rules['person.neighborhood'] = ['sometimes', 'nullable', 'string', 'uppercase', 'max:100'];
            $rules['person.phone_country_id'] = [...$presence, 'integer', 'exists:countries,id'];
            $rules['person.phone'] = [...$presence, 'string', 'max:20'];
        }

        if ($this->sentAccount()) {
            $presence = $this->storedAccount() ? ['sometimes', 'required'] : ['required'];

            $rules['account_bank'] = ['array'];
            $rules['account_bank.bank_id'] = [...$presence, 'numeric', 'exists:subitems,id,item_id,'.Bank::ITEM_ID];
            $rules['account_bank.account_number'] = [...$presence, 'string', 'max:30'];
            $rules['account_bank.account_type_id'] = [...$presence, 'numeric', 'exists:subitems,id,item_id,'.AccountType::ITEM_ID];
            $rules['account_bank.new_bank_certificate'] = ['nullable', 'array'];
            $rules['account_bank.new_bank_certificate.file'] = ['nullable', 'file', 'mimes:pdf', 'max:10240'];
            $rules['account_bank.new_bank_certificate.file_subtype_id'] = ['required_with:account_bank.new_bank_certificate.file', 'nullable', 'numeric', 'exists:subitems,id,item_id,'.FileSubtype::ITEM_ID];
        }

        return $rules;
    }

    private function isLegalPerson(): bool
    {
        $document_type_id = $this->has('person.document_type_id') ? $this->integer('person.document_type_id') : (int) $this->storedPerson()?->document_type_id;

        return app(LegalPersonService::class)->isLegal($document_type_id);
    }

    public function messages(): array
    {
        return [
            'person.phone_country_id.required' => ContactValidationService::PHONE_COUNTRY_REQUIRED,
            'person.phone.required' => ContactValidationService::PHONE_REQUIRED,
            'person.birth_date.before_or_equal' => 'La persona debe ser mayor de edad.',
            'person.birth_date.after_or_equal' => 'La fecha de nacimiento no puede ser de hace más de 90 años.',
            'person.last_names.regex' => 'Usa solo letras y espacios; no se permiten números ni símbolos.',
            'person.names.regex' => $this->isLegalPerson() ? 'Usa solo letras, números, espacios y . , & - ( ) /.' : 'Usa solo letras y espacios; no se permiten números ni símbolos.',
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del proveedor',
            'name' => 'Nombre',
            'description' => 'Descripción',
            'settings' => 'Configuraciones',
            'settings.code' => 'Código',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $supplier = $this->supplier();
            $person = $this->sentPerson();
            $account = $this->sentAccount();
            $top = $this->only(['name', 'description', 'settings']);

            if (! $top && ! $person && ! $account) {
                $validator->errors()->add('fields', 'No enviaste ningún campo para actualizar.');

                return;
            }

            if (! $supplier) {
                return;
            }

            $stored_person = $this->storedPerson();
            $stored_account = $this->storedAccount();

            app(CatalogService::class)->rejectDeactivated($validator, [
                'person.document_type_id' => [DocumentType::class, $stored_person?->document_type_id],
                'person.gender_id' => [Gender::class, $stored_person?->gender_id],
                'person.blood_type_id' => [BloodType::class, $stored_person?->blood_type_id],
                'account_bank.bank_id' => [Bank::class, $stored_account?->bank_id],
                'account_bank.account_type_id' => [AccountType::class, $stored_account?->account_type_id],
            ]);

            if ($this->has('settings') && $this->filled('settings.code')) {
                $exists = Supplier::withTrashed()
                    ->where('settings->code', $this->input('settings.code'))
                    ->whereKeyNot($this->route('id'))
                    ->exists();

                if ($exists) {
                    $validator->errors()->add('settings.code', __('validation.unique'));
                }
            }

            if ($person) {
                $this->validatePerson($validator, $person);
            }

            if ($account) {
                $this->validateAccount($validator, $account);
            }

            $this->validateCertificateName($validator, $supplier);

            if ($validator->errors()->isNotEmpty() || isset($account['certificate'])) {
                return;
            }

            $parts = [];

            if ($top) {
                $parts[] = app(PartialUpdateService::class)->unchanged($supplier, $top);
            }

            if ($person) {
                if (isset($person['location_type'])) {
                    $person['location_type'] = LocationService::LOCATION_TYPES[$person['location_type']] ?? $person['location_type'];
                }

                $parts[] = app(PartialUpdateService::class)->unchanged($this->storedPerson(), $person);
            }

            if ($account) {
                $parts[] = app(PartialUpdateService::class)->unchanged($this->storedAccount(), $account);
            }

            if (! in_array(false, $parts, true)) {
                $validator->errors()->add('fields', 'No hiciste ningún cambio para actualizar.');
            }
        });
    }

    /**
     * Persona de contacto: mismas reglas que una persona (documento según su tipo, teléfono según su país, ubicación al
     * último nivel). Lo que no llega se toma de la persona guardada.
     */
    private function validatePerson($validator, array $sent): void
    {
        $contact = app(ContactValidationService::class);
        $location = app(LocationService::class);
        $stored = $this->storedPerson();
        $errors = $validator->errors();
        $value = fn (string $key) => array_key_exists($key, $sent) ? $sent[$key] : $stored?->{$key};

        $contact->mergePhoneRequired($errors, 'person.phone_country_id', 'person.phone');

        if (Arr::hasAny($sent, ['document_type_id', 'document']) && ! $errors->hasAny(['person.document_type_id', 'person.document'])
            && ($error = $contact->documentError((int) $value('document_type_id'), (string) $value('document')))) {
            $errors->add('person.document', $error);
        }

        if (array_key_exists('phone_country_id', $sent) && ! array_key_exists('phone', $sent) && $stored && ! $errors->has('person.phone_country_id') && (int) $sent['phone_country_id'] !== (int) $stored->phone_country_id) {
            $errors->add('person.phone', 'Al cambiar el país debes enviar también el teléfono.');
        } elseif (Arr::hasAny($sent, ['phone_country_id', 'phone']) && ! $errors->hasAny(['person.phone_country_id', 'person.phone'])) {
            if (! (int) $value('phone_country_id')) {
                $errors->add('person.phone_country_id', 'La persona no tiene país del teléfono: envíalo también.');
            } elseif ($error = $contact->phoneError((int) $value('phone_country_id'), (string) $value('phone'))) {
                $errors->add('person.phone', $error);
            }
        }

        if (Arr::hasAny($sent, ['location_type', 'location_id']) && ! $errors->hasAny(['person.location_type', 'person.location_id'])
            && ($error = $location->locationError((string) ($sent['location_type'] ?? ''), (int) ($sent['location_id'] ?? 0)))) {
            $errors->add('person.location_id', $error);
        }
    }

    /**
     * El certificado nuevo debe llamarse como el proveedor (el enviado o, si no llega, el guardado), con la misma comparación
     * que al crear. Sin archivo nuevo no se valida nada.
     */
    private function validateCertificateName($validator, $supplier): void
    {
        $file = $this->file('account_bank.new_bank_certificate.file');

        if (! $file) {
            return;
        }

        $normalize = fn ($value) => mb_strtoupper(preg_replace('/[^A-Z0-9]/u', '', iconv('UTF-8', 'ASCII//TRANSLIT', trim((string) $value))));
        $name = $this->has('name') ? $this->input('name') : $supplier->name;

        if ($normalize($name) !== $normalize(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))) {
            $validator->errors()->add('account_bank.bank_certificate', 'El nombre del certificado bancario debe coincidir con el nombre del proveedor.');
        }
    }

    /**
     * Cuenta bancaria: el número se revisa contra la regla de su banco y tipo de cuenta, con lo que quedaría (lo enviado o
     * lo guardado), solo si algo de eso cambió, para no bloquear cuentas registradas antes de configurar el banco. El
     * certificado solo se exige si la cuenta no tiene uno.
     */
    private function validateAccount($validator, array $sent): void
    {
        $stored = $this->storedAccount();
        $errors = $validator->errors();
        $value = fn (string $key) => array_key_exists($key, $sent) ? $sent[$key] : $stored?->{$key};

        $changed = ! $stored
            || (array_key_exists('bank_id', $sent) && (int) $stored->bank_id !== (int) $sent['bank_id'])
            || (array_key_exists('account_type_id', $sent) && (int) $stored->account_type_id !== (int) $sent['account_type_id'])
            || (array_key_exists('account_number', $sent) && (string) $stored->account_number !== (string) $sent['account_number']);

        if ($changed
            && ! $errors->hasAny(['account_bank.bank_id', 'account_bank.account_type_id', 'account_bank.account_number'])
            && ($error = app(BankAccountService::class)->accountError((int) $value('bank_id'), (int) $value('account_type_id'), (string) $value('account_number')))) {
            $errors->add('account_bank.'.$error[0], $error[1]);
        }

        $has_certificate = $stored?->bank_certificate !== null;

        if (! $has_certificate && ! isset($sent['certificate'])) {
            $errors->add('account_bank.bank_certificate', 'El certificado bancario es obligatorio.');
        }
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);

        if (is_array($this->input('person'))) {
            $this->merge(['person' => app(LegalPersonService::class)->uppercased($this->input('person')) + $this->input('person')]);
        }
    }

    protected function passedValidation()
    {
        if ($this->input('person.location_type')) {
            $this->merge(['person' => ['location_type' => LocationService::LOCATION_TYPES[$this->input('person.location_type')]] + $this->input('person')]);
        }
    }
}

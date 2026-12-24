<?php

namespace App\Http\Requests\WashTone;

use App\Models\Subprocess;
use App\Models\WashTone;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class WashToneDeleteRequest extends FormRequest
{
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
        return ['wash_tones.delete'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,deleted_at,NULL,item_id,'.WashTone::ITEM_ID],
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->has('id')) {
                return;
            }

            $wash_tone_id = (int) $this->route('id');

            $names = Subprocess::query()
                ->get()
                ->filter(function ($subprocess) use ($wash_tone_id) {
                    $conditions = json_decode(json_encode($subprocess->settings->next_conditions ?? []), true);

                    return collect($conditions)->contains(
                        fn ($condition) => in_array($wash_tone_id, array_map('intval', $condition['wash_tone_ids'] ?? []), true)
                    );
                })
                ->pluck('name');

            if ($names->isNotEmpty()) {
                $validator->errors()->add('id', 'No se puede desactivar: este tono está en las condiciones de '.$names->implode(', ').'. Quítalo primero de ahí.');
            }
        });
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del tono de lavado',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}

<?php

namespace App\Http\Requests\Management\Collection;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Subcategory;
use App\Models\Trademark;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class CollectionFindRequest extends FormRequest
{
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Error de validación.',
            'attributes' => $this->attributes(),
            'errors' => $validator->errors()
        ], 422));
    }

    public function authorize(): bool
    {
        return app(PermissionService::class)->authorize($this->user(), $this->permissions());
    }

    public function permissions(): array
    {
        return ['management.collections.find', 'management.production.find'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,item_id,' . Collection::ITEM_ID],
            'search' => ['nullable', 'string', 'max:100'],
            'trademark_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,' . Trademark::ITEM_ID],
            'category_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,' . Category::ITEM_ID],
            'subcategory_id' => ['nullable', 'integer', 'exists:subitems,id,item_id,' . Subcategory::ITEM_ID],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador de la colección',
            'search' => 'Código del producto',
            'trademark_id' => 'Identificador de la marca',
            'category_id' => 'Identificador de la categoría',
            'subcategory_id' => 'Identificador de la subcategoría',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}

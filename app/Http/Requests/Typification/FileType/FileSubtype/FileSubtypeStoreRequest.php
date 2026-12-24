<?php

namespace App\Http\Requests\Typification\FileType\FileSubtype;

use App\Models\FileSubtype;
use App\Models\FileType;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class FileSubtypeStoreRequest extends FormRequest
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
        return ['file_types.file_subtypes.store'];
    }

    public function rules(): array
    {

        return [
            'file_type_id' => ['required', 'exists:subitems,id,item_id,'.FileType::ITEM_ID],
            'name' => ['required', 'uppercase', 'string', 'min:4', 'max:50', 'unique:subitems,name,NULL,id,item_id,'.FileSubtype::ITEM_ID],
            'description' => ['required', 'uppercase', 'string', 'max:255', 'unique:subitems,description,NULL,id,item_id,'.FileSubtype::ITEM_ID],
        ];
    }

    public function attributes(): array
    {
        return [
            'file_type_id' => 'Identificador del tipo de archivo',
            'name' => 'Nombre',
            'description' => 'Descripción',
        ];
    }
}

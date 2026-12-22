<?php

namespace App\Http\Requests\Typification\FileType;

use App\Models\File;
use App\Models\FileSubtype;
use App\Models\FileType;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class FileTypeDeleteRequest extends FormRequest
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
        return ['file_types.delete'];
    }

    public function rules(): array
    {
        return [
            'id' => ['required', 'exists:subitems,id,deleted_at,NULL,item_id,'.FileType::ITEM_ID],
        ];
    }

    public function attributes(): array
    {
        return [
            'id' => 'Identificador del tipo de archivo',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $id = (int) $this->input('id');

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $subtypes = FileType::find($id)?->file_subtypes()->withTrashed()->pluck('subitems.id')->all() ?? [];

            if (
                in_array($id, FileType::SYSTEM_IDS, true)
                || array_intersect($subtypes, FileSubtype::SYSTEM_IDS)
                || File::where('file_type_id', $id)->orWhereIn('file_subtype_id', $subtypes)->exists()
            ) {
                $validator->errors()->add('id', 'No se puede desactivar porque Kanri lo usa para guardar archivos.');
            }
        });
    }

    protected function prepareForValidation()
    {
        $this->merge(['id' => $this->route('id')]);
    }
}

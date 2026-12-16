<?php

namespace App\Http\Requests\Assistant\Chat;

use App\Models\File;
use App\Services\AssistantAttachmentService;
use App\Services\AssistantChatService;
use App\Services\AssistantSpreadsheetService;
use App\Services\PermissionService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AssistantChatMessageStoreRequest extends FormRequest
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
        return ['assistant.chat'];
    }

    public function rules(): array
    {
        return [
            'conversation_id' => ['nullable', 'string', 'max:64'],
            'message' => ['required_without_all:images,files', 'nullable', 'string', 'max:2000'],
            'context' => ['nullable', 'string', 'max:500'],
            'clarification_reply' => ['nullable', 'boolean'],
            'clarification_answers' => ['nullable', 'array', 'max:3'],
            'clarification_answers.*.question' => ['required', 'integer', 'min:0', 'max:2'],
            'clarification_answers.*.options' => ['nullable', 'array', 'max:4'],
            'clarification_answers.*.options.*' => ['integer', 'min:0', 'max:3'],
            'clarification_answers.*.text' => ['nullable', 'string', 'max:120'],
            'model' => ['nullable', 'string', 'in:'.implode(',', array_keys(config('assistant_chat.models')))],
            'images' => ['nullable', 'array', 'max:'.config('assistant_chat.attachment_max_count')],
            'images.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.config('assistant_chat.image_max_kb'), 'dimensions:max_width='.File::MAX_IMAGE_SIDE.',max_height='.File::MAX_IMAGE_SIDE],
            'files' => ['nullable', 'array', 'max:'.config('assistant_chat.attachment_max_count')],
            'files.*' => ['file', 'max:'.config('assistant_chat.pdf_max_kb')],
        ];
    }

    /**
     * Con adjuntos la petición va como multipart y la lista de respuestas llega como texto JSON.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('clarification_answers'))) {
            $this->merge(['clarification_answers' => json_decode($this->input('clarification_answers'), true)]);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $conversation_id = $this->input('conversation_id');
            $this->validateAttachments($validator);

            if ($conversation_id && ! $validator->errors()->has('conversation_id') && ! (new AssistantChatService())->ownsConversation($this->user(), $conversation_id)) {
                $validator->errors()->add('conversation_id', 'La conversación no existe.');
            }
        });
    }

    /**
     * Lo que averiguó la validación de cada archivo de `files` (tipo real, páginas del PDF, texto del Excel), por posición, para
     * que guardar los adjuntos no vuelva a abrirlos.
     *
     * @var array<int, array<string, mixed>>
     */
    public array $prepared = [];

    /**
     * Máximo de adjuntos por mensaje (imágenes y archivos juntos) y de páginas sumando todos los PDF del mensaje.
     */
    private function validateAttachments(Validator $validator): void
    {
        if ($validator->errors()->has('images') || $validator->errors()->has('files')) {
            return;
        }

        $max = config('assistant_chat.attachment_max_count');

        if (count($this->file('images', [])) + count($this->file('files', [])) > $max) {
            $validator->errors()->add('files', "Máximo {$max} adjuntos por mensaje (imágenes y archivos juntos).");

            return;
        }

        $attachments = app(AssistantAttachmentService::class);
        $total = array_sum(array_map(fn ($file) => $file->getSize(), [...$this->file('images', []), ...$this->file('files', [])]));

        if ($total > config('assistant_chat.attachment_max_total_kb') * 1024) {
            $validator->errors()->add('files', $attachments->totalMessage());

            return;
        }

        $pages = 0;

        foreach ($this->file('files', []) as $index => $file) {
            $info = $attachments->detect($file);

            if (! $info) {
                $validator->errors()->add('files', "«{$file->getClientOriginalName()}» no es un archivo permitido (PDF, Excel o CSV).");

                continue;
            }

            if ($info['kind'] === 'pdf') {
                if ($attachments->needsPassword($file->getRealPath())) {
                    $validator->errors()->add('files', $attachments->passwordMessage($file->getClientOriginalName()));

                    continue;
                }

                $count = $attachments->pages($file->getRealPath());

                if (! $count) {
                    $validator->errors()->add('files', $attachments->unreadableMessage($file->getClientOriginalName()));

                    continue;
                }

                $pages += $count;
                $this->prepared[$index] = $info + ['pages' => $count];

                continue;
            }

            if ($file->getSize() > config('assistant_chat.excel_max_kb') * 1024) {
                $validator->errors()->add('files', "«{$file->getClientOriginalName()}» pesa más de ".(config('assistant_chat.excel_max_kb') / 1024).' MB.');

                continue;
            }

            try {
                $this->prepared[$index] = $info + ['converted' => app(AssistantSpreadsheetService::class)->convert($file->getRealPath(), $file->getClientOriginalName(), $info['ext'])];
            } catch (\InvalidArgumentException $e) {
                $validator->errors()->add('files', $e->getMessage());
            }
        }

        if ($pages > config('assistant_chat.pdf_max_pages')) {
            $validator->errors()->add('files', "Los PDF suman {$pages} páginas y el máximo es ".config('assistant_chat.pdf_max_pages').' por mensaje.');
        }
    }

    public function attributes(): array
    {
        return [
            'conversation_id' => 'Conversación',
            'message' => 'Mensaje',
            'context' => 'Datos de la pantalla',
            'clarification_reply' => 'Respuesta de aclaración',
            'clarification_answers' => 'Opciones elegidas de la aclaración',
            'clarification_answers.*.question' => 'Pregunta de la aclaración',
            'clarification_answers.*.options' => 'Opciones elegidas',
            'clarification_answers.*.options.*' => 'Opción elegida',
            'clarification_answers.*.text' => 'Respuesta escrita',
            'model' => 'Modelo',
            'images' => 'Imágenes',
            'images.*' => 'Imagen',
            'files' => 'Archivos',
            'files.*' => 'Archivo',
        ];
    }
}

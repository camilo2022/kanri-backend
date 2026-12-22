<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * Reglas de validación de un tipo de documento: la expresión vacía da un solo error, la no válida aclara que va entre barras
 * y enviar lo mismo que ya está guardado no cambia nada.
 */
class DocumentTypeSettingsTest extends TestCase
{
    use DatabaseTransactions, MakesUsers;

    private function rule(array $override = []): array
    {
        return $override + ['id' => 1, 'regex' => '/^[0-9]+$/', 'message' => 'Solo números', 'created_at' => '2026-12-22T10:00:00Z', 'updated_at' => null, 'deleted_at' => null];
    }

    private function send($type, array $rules)
    {
        return $this->putJson('/api/typification/person_types/document_types/settings/'.$type->id, ['settings' => ['validations' => $rules]]);
    }

    public function test_empty_invalid_and_unchanged_rules(): void
    {
        $this->actingAs($this->makeUser(['person_types.document_types.settings']), 'sanctum');
        $type = $this->make('DocumentType', ['name' => 'ZTEST DOCUMENTO', 'description' => 'ZTEST', 'settings' => ['validations' => [$this->rule()]]]);

        $empty = $this->send($type, [$this->rule(['regex' => ''])])->assertStatus(422);
        $this->assertSame(['Este campo es obligatorio.'], $empty->json('errors')['settings.validations.0.regex']);

        $invalid = $this->send($type, [$this->rule(['regex' => 'abc('])])->assertStatus(422);
        $this->assertSame(['Debe ser una expresión regular válida, entre barras. Ej: /^[0-9]+$/'], $invalid->json('errors')['settings.validations.0.regex']);

        $this->send($type, [$this->rule(['updated_at' => '2026-12-22T11:00:00Z'])])->assertStatus(422)->assertJsonPath('errors.fields.0', 'No hiciste ningún cambio para actualizar.');

        $this->send($type, [$this->rule(['message' => 'Solo dígitos'])])->assertSuccessful();
    }
}

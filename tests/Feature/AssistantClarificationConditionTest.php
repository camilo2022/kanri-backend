<?php

namespace Tests\Feature;

use App\Mcp\McpFailure;
use App\Services\AssistantClarificationService;
use Tests\TestCase;

/**
 * Una pregunta de la tarjeta de aclaración puede salir solo si en una anterior se eligió cierta opción (la «segunda cara» de la tarjeta).
 */
class AssistantClarificationConditionTest extends TestCase
{
    private function questions(array $second): array
    {
        return [
            ['question' => '¿Cómo lo hago?', 'chip' => 'Envío', 'options' => [['label' => 'Enviar solo las 46'], ['label' => 'Redistribuir unidades por tallas']], 'default' => 'Enviar solo las 46'],
            ['question' => 'Faltan 4 unidades: ¿de cuál talla las tomo?', 'chip' => 'Talla', 'options' => [['label' => 'Talla 14', 'description' => 'Hay 67'], ['label' => 'Talla 18']], 'default' => 'Talla 14'] + $second,
        ];
    }

    public function test_a_question_can_depend_on_the_option_chosen_in_a_previous_one(): void
    {
        $clean = (new AssistantClarificationService)->normalize('Para enviarlo, dime esto:', $this->questions(['only_if' => ['question' => 1, 'option' => 'redistribuir unidades por tallas']]));

        $this->assertArrayNotHasKey('only_if', $clean['questions'][0]);
        $this->assertSame(['question' => 0, 'option' => 1], $clean['questions'][1]['only_if']);
    }

    public function test_a_question_without_condition_stays_as_before(): void
    {
        $clean = (new AssistantClarificationService)->normalize('Dime esto:', $this->questions([]));

        $this->assertArrayNotHasKey('only_if', $clean['questions'][1]);
    }

    public function test_a_condition_must_point_to_a_previous_question_and_one_of_its_options(): void
    {
        foreach ([
            ['question' => 2, 'option' => 'Talla 14'],
            ['question' => 1, 'option' => 'No existe'],
            ['question' => 0, 'option' => 'Enviar solo las 46'],
        ] as $only_if) {
            try {
                (new AssistantClarificationService)->normalize('Dime esto:', $this->questions(['only_if' => $only_if]));
                $this->fail('Una condición que no apunta a una opción anterior no debe aceptarse');
            } catch (McpFailure $failure) {
                $this->assertStringContainsString('only_if', $failure->payload['message']);
            }
        }
    }
}

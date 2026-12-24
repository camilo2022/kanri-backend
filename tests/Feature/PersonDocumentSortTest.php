<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Person;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El documento se guarda como texto, pero los que son solo dígitos se ordenan por valor y los demás van al final.
 */
class PersonDocumentSortTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private function sortedDocuments(string $dir): array
    {
        $documents = ['1000090444', '9716625', '950011', '91249681', 'ASISTENTE-IA'];

        foreach ($documents as $document) {
            $this->person(['document' => $document]);
        }

        return Person::query()->whereIn('document', $documents)->sort('document', $dir)->pluck('document')->all();
    }

    public function test_numeric_documents_ascend_by_value_and_text_goes_last(): void
    {
        $this->assertSame(['950011', '9716625', '91249681', '1000090444', 'ASISTENTE-IA'], $this->sortedDocuments('asc'));
    }

    public function test_employees_sort_the_person_document_the_same_way(): void
    {
        $documents = ['1000090444', '9716625', '950011', 'ASISTENTE-IA'];

        foreach ($documents as $document) {
            $this->employee(['person_id' => $this->person(['document' => $document])->id]);
        }

        foreach (['asc' => ['950011', '9716625', '1000090444', 'ASISTENTE-IA'], 'desc' => ['1000090444', '9716625', '950011', 'ASISTENTE-IA']] as $dir => $expected) {
            $sorted = Employee::query()->whereHas('person', fn ($person) => $person->whereIn('document', $documents))->sort('document', $dir)->get()->map(fn ($employee) => $employee->person->document)->all();

            $this->assertSame($expected, $sorted);
        }
    }

    public function test_numeric_documents_descend_by_value_and_text_still_goes_last(): void
    {
        $this->assertSame(['1000090444', '91249681', '9716625', '950011', 'ASISTENTE-IA'], $this->sortedDocuments('desc'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\MakesPeople;
use Tests\Support\MakesUsers;
use Tests\TestCase;

/**
 * El buscador de usuarios encuentra por # (id exacto), usuario, nombre y documento del empleado.
 */
class UserSearchTest extends TestCase
{
    use DatabaseTransactions, MakesPeople, MakesUsers;

    private function userWithDocument(string $document): User
    {
        $employee = $this->employee(['person_id' => $this->person(['document' => $document])->id]);
        $user = $this->makeUser([]);
        $user->employee_id = $employee->id;
        $user->save();

        return $user;
    }

    public function test_search_by_number_matches_only_that_id(): void
    {
        $user = $this->userWithDocument('7770000001');
        $other = $this->userWithDocument('7770000002');

        $found = User::search((string) $user->id)->pluck('id');

        $this->assertTrue($found->contains($user->id));
        $this->assertFalse($found->contains($other->id));
    }

    public function test_search_by_employee_document(): void
    {
        $user = $this->userWithDocument('7770000003');
        $other = $this->userWithDocument('7770000004');

        $found = User::search('7770000003')->pluck('id');

        $this->assertTrue($found->contains($user->id));
        $this->assertFalse($found->contains($other->id));
        $this->assertTrue(User::search('77700000')->pluck('id')->contains($other->id));
    }
}

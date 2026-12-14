<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Depends;
use Tests\TestCase;

/**
 * Una prueba que deja apagadas las llaves foráneas no puede afectar a la siguiente.
 */
class ForeignKeyGuardTest extends TestCase
{
    public function test_a_test_that_turns_the_checks_off_and_ends_without_turning_them_on(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        $this->assertSame(0, (int) DB::selectOne('select @@foreign_key_checks as v')->v);
    }

    #[Depends('test_a_test_that_turns_the_checks_off_and_ends_without_turning_them_on')]
    public function test_the_next_test_starts_with_the_checks_on(): void
    {
        $this->assertSame(1, (int) DB::selectOne('select @@foreign_key_checks as v')->v);
    }
}

<?php

namespace Tests;

use App\Support\TestDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        TestDatabase::assertSafe();

        // Las llaves foráneas siempre empiezan encendidas: ninguna prueba puede heredar el estado de otra
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    protected function tearDown(): void
    {
        // Y siempre terminan encendidas, aunque la prueba haya fallado con ellas apagadas
        try {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        } catch (\Throwable) {
        }

        parent::tearDown();
    }
}

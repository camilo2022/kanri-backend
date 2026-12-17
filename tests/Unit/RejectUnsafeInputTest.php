<?php

namespace Tests\Unit;

use App\Http\Middleware\RejectUnsafeInput;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class RejectUnsafeInputTest extends TestCase
{
    private function pass(array $data): Request
    {
        $request = Request::create('/api/boot_types/store', 'POST', $data);

        (new RejectUnsafeInput)->handle($request, fn ($request) => 'ok');

        return $request;
    }

    public function test_collapses_repeated_spaces_and_tabs(): void
    {
        $request = $this->pass([
            'name' => 'PRUEBA   CLAUDE',
            'description' => "UNA \t DESCRIPCION   LARGA",
            'settings' => ['code' => '12', 'note' => 'A    B'],
        ]);

        $this->assertSame('PRUEBA CLAUDE', $request->input('name'));
        $this->assertSame('UNA DESCRIPCION LARGA', $request->input('description'));
        $this->assertSame('A B', $request->input('settings.note'));
        $this->assertSame('12', $request->input('settings.code'));
    }

    public function test_leaves_passwords_and_regex_untouched(): void
    {
        $request = $this->pass([
            'password' => 'a   b',
            'regex' => '/a  b/',
        ]);

        $this->assertSame('a   b', $request->input('password'));
        $this->assertSame('/a  b/', $request->input('regex'));
    }
}

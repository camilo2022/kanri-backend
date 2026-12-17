<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Antes de validar, reemplaza los espacios y tabulaciones repetidos de cada texto por uno solo (TrimStrings solo recorta los
 * extremos), para que la regla `unique` no deje pasar «PRUEBA   CLAUDE» cuando ya existe «PRUEBA CLAUDE».
 *
 * Rechaza (422) los textos con caracteres de control o con etiquetas HTML/script, para que no se guarden en la base de
 * datos ni se muestren después en pantallas o reportes. Las contraseñas y las expresiones regulares se dejan pasar. Los
 * mensajes de los tipos de notificación (los escribe un editor de texto) pueden traer etiquetas: el controlador las
 * limpia antes de guardarlas.
 */
class RejectUnsafeInput
{
    private const EXCLUDED_KEYS = ['password', 'password_confirmation', 'current_password', 'regex'];

    private const HTML_ALLOWED = [
        'api/notification_types/store' => '/^settings\.message$/',
        'api/notification_types/update/*' => '/^settings\.message$/',
    ];

    public function handle(Request $request, Closure $next)
    {
        $request->merge($this->collapseSpaces($request->input()));

        $errors = [];

        foreach (Arr::dot($request->except(self::EXCLUDED_KEYS)) as $field => $value) {
            if (! is_string($value) || $this->isExcluded($field)) {
                continue;
            }

            if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
                $errors[$field] = ['Contiene caracteres no permitidos.'];
            } elseif (! $this->allowsHtml($request, $field) && preg_match('/<\s*\/?\s*[a-z!][^>]*>?/i', $value)) {
                $errors[$field] = ['No se permiten etiquetas HTML ni scripts.'];
            }
        }

        if ($errors) {
            return response()->json(['message' => 'Error de validación.', 'errors' => $errors], 422);
        }

        return $next($request);
    }

    private function collapseSpaces(array $data): array
    {
        foreach ($data as $key => $value) {
            if (in_array($key, self::EXCLUDED_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->collapseSpaces($value);
            } elseif (is_string($value)) {
                $data[$key] = preg_replace('/[ \t]{2,}/u', ' ', $value) ?? $value;
            }
        }

        return $data;
    }

    private function isExcluded(string $field): bool
    {
        return in_array(last(explode('.', $field)), self::EXCLUDED_KEYS, true);
    }

    private function allowsHtml(Request $request, string $field): bool
    {
        foreach (self::HTML_ALLOWED as $route => $pattern) {
            if ($request->is($route) && preg_match($pattern, $field) === 1) {
                return true;
            }
        }

        return false;
    }
}

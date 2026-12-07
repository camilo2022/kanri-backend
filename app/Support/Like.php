<?php

namespace App\Support;

class Like
{
    /**
     * Escapa % y _ (y la barra) para que un texto buscado con LIKE se tome literal y no como comodín.
     */
    public static function escape(string $term): string
    {
        return addcslashes($term, '%_\\');
    }
}

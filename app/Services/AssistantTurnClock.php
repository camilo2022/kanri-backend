<?php

namespace App\Services;

/**
 * Reloj de un turno de Blessi: arranca cuando empieza el job y reparte el presupuesto de tiempo entre las llamadas a Claude y
 * las herramientas. Se registra con `scoped` para que cada job del worker empiece con su reloj en cero.
 */
class AssistantTurnClock
{
    private ?float $started_at = null;

    public function start(?float $at = null): void
    {
        $this->started_at = $at ?? microtime(true);
    }

    public function started(): bool
    {
        return $this->started_at !== null;
    }

    public function elapsed(): float
    {
        return $this->started_at === null ? 0.0 : microtime(true) - $this->started_at;
    }

    public function remaining(): float
    {
        return config('assistant_chat.turn_budget_seconds') - $this->elapsed();
    }

    /**
     * ¿Ya pasó el punto en que las herramientas dejan de ejecutar y Claude debe responder con lo que tiene?
     */
    public function toolsClosed(): bool
    {
        return $this->started() && $this->elapsed() >= config('assistant_chat.turn_tools_cutoff_seconds');
    }

    /**
     * ¿Queda tiempo para otra llamada a Claude?
     */
    public function hasTimeForCall(): bool
    {
        return ! $this->started() || $this->remaining() >= config('assistant_chat.turn_min_call_seconds');
    }

    /**
     * Segundos que se le dan a la próxima llamada a Claude: el máximo por llamada o lo que queda del turno (menos un margen).
     */
    public function callTimeout(): int
    {
        $max = config('assistant_chat.call_timeout_seconds');

        return $this->started() ? max(1, min($max, (int) floor($this->remaining()) - 3)) : $max;
    }
}

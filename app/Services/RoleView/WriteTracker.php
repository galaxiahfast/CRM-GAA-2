<?php

namespace App\Services\RoleView;

/**
 * Nota si, durante una acción de Livewire (un botón, un campo que se guarda…), algo intentó guardar en la base
 * en la vista de becario. El cambio se deshace igual; esto solo sirve para avisarle a la persona que no se guardó.
 */
class WriteTracker
{
    private bool $armed = false;

    private bool $attempted = false;

    public function arm(): void
    {
        $this->armed = true;
    }

    /** Termina la acción: lo que se dibuje después (o se refresque solo) ya no cuenta. */
    public function disarm(): void
    {
        $this->armed = false;
    }

    public function record(string $sql): void
    {
        if ($this->armed && preg_match('/^\s*(insert|update|delete|replace|upsert|merge|truncate)\b/i', $sql)) {
            $this->attempted = true;
        }
    }

    /** Devuelve si hubo un intento de guardar desde la última vez y vuelve a empezar. */
    public function pull(): bool
    {
        $attempted = $this->attempted;
        $this->armed = false;
        $this->attempted = false;

        return $attempted;
    }
}

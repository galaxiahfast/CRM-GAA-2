<?php

namespace App\Livewire;

/**
 * Resumen anual de un cliente como ventana emergente del Panel general (antes era una página aparte).
 * Reutiliza el cálculo de CustomerReport, pero se monta dentro del panel y no cambia de pantalla.
 */
class AnnualReportModal extends CustomerReport
{
    public function mount($customerId = null, $year = null)
    {
        $this->loadReport($customerId, (int) ($year ?: now()->year));
    }

    /** Avisa a la pantalla que la abrió (el detalle del cliente) para que la quite; así se puede volver a abrir. */
    public function closeAnnualReport(): void
    {
        $this->dispatch('annual-report-closed');
    }

    public function render()
    {
        return view('livewire.annual-report-modal');
    }
}

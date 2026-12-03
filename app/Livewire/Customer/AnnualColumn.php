<?php

namespace App\Livewire\Customer;

use App\Livewire\CustomerReport;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;

/**
 * Columna «Avance del año» del detalle del cliente: el porcentaje de cada mes del año elegido, por servicio (antes estaba en
 * el menú de tres puntos del Panel general y después en una ventana aparte). Reutiliza el cálculo del resumen anual.
 */
class AnnualColumn extends CustomerReport
{
    /** Mes que se está viendo en el detalle (se marca en la lista). */
    #[Reactive]
    public $currentMonth = null;

    public function mount($customerId = null, $year = null, $currentMonth = null)
    {
        $this->currentMonth = $currentMonth;
        $this->loadReport($customerId, (int) ($year ?: now()->year));
    }

    /** Al elegir un mes de la lista, el detalle del cliente pasa a ese mes. */
    public function pickMonth(int $month): void
    {
        $this->dispatch('annual-month-picked', month: $month);
    }

    /** Al subir, reemplazar o eliminar un PDF en el detalle se recalcula el avance de cada mes. */
    #[On('customer-files-changed')]
    public function refreshAfterFilesChanged(): void
    {
        if ($this->customer) {
            $this->calculatePercentageAnnual();
        }
    }

    public function render()
    {
        return view('livewire.customer.annual-column');
    }
}

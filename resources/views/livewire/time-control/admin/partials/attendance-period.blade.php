{{-- Periodo (Reloj Checador y Gráficos Generales). Lo usan «Preparar informe» del administrador, el «Informe» y el «Historial» de los
     becarios y las gráficas de los becarios. En el historial ($periodFilter) no consulta al servidor: el botón filtra la tabla de
     cambios por la fecha de la jornada. Otra página puede dar su propia acción ($periodAction, el método de Livewire que consulta),
     su texto ($periodNote), el del botón ($periodButton) y si las fechas llevan el día de la semana ($periodWeekday). --}}
@php
    $periodFilter = $periodFilter ?? false;
    $periodAction = $periodAction ?? 'generateSelectionReport';
@endphp
<section aria-label="Periodo del informe" class="min-w-0 {{ $periodClass ?? '' }}">
    <div class="dash-head dash-head-stack">
        <div class="min-w-0">
            <h2 class="dash-h2">Periodo</h2>
            <p class="dash-muted">{{ $periodNote ?? ($periodFilter ? 'Elige las fechas y filtra los cambios.' : 'Elige las fechas y genera los resultados.') }}</p>
        </div>
    </div>
    <form @submit.prevent="{{ $periodFilter ? 'range = { from: $wire.from, to: $wire.to }' : ($ownMode ? '' : 'syncSelection(); ').'$wire.'.$periodAction.'()' }}" class="flex flex-col gap-[20px]">
        {{-- Fechas del informe en un cuadro: atajos arriba y, debajo, «Desde» y «Hasta» con el calendario de la app --}}
        <div class="dash-card attn-tile flex flex-col gap-[20px]" style="--d: 0" x-data="{
            iso(date) { return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0'); },
            range(key) {
                const now = new Date(), today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                if (key === 'week') { const from = new Date(today); from.setDate(today.getDate() - ((today.getDay() + 6) % 7)); return [from, today]; }
                if (key === 'fortnight') { const from = new Date(today); from.setDate(today.getDate() - 15); return [from, today]; }
                if (key === 'month') return [new Date(today.getFullYear(), today.getMonth(), 1), today];
                return [new Date(today.getFullYear(), today.getMonth() - 1, 1), new Date(today.getFullYear(), today.getMonth(), 0)];
            },
            apply(key) { const [from, to] = this.range(key); $wire.set('from', this.iso(from)); $wire.set('to', this.iso(to)); },
            isActive(key) { const [from, to] = this.range(key); return $wire.from === this.iso(from) && $wire.to === this.iso(to); },
        }">
            {{-- Atajos de periodo: cuatro cuadros en dos filas y dos columnas; el que coincide con las fechas elegidas queda marcado --}}
            <div class="grid grid-cols-2 gap-[20px]">
                <button type="button" @click="apply('week')" :aria-pressed="isActive('week')" :class="isActive('week') ? 'is-on' : ''" style="--i: 0" class="attn-range attn-turn focus:outline-none focus:ring-0">
                    <span class="attn-range-title">Esta semana</span>
                    <span class="attn-range-note">Del lunes a hoy</span>
                </button>
                <button type="button" @click="apply('fortnight')" :aria-pressed="isActive('fortnight')" :class="isActive('fortnight') ? 'is-on' : ''" style="--i: 1" class="attn-range attn-turn focus:outline-none focus:ring-0">
                    <span class="attn-range-title">Quincena</span>
                    <span class="attn-range-note">Los últimos 15 días</span>
                </button>
                <button type="button" @click="apply('month')" :aria-pressed="isActive('month')" :class="isActive('month') ? 'is-on' : ''" style="--i: 2" class="attn-range attn-turn focus:outline-none focus:ring-0">
                    <span class="attn-range-title">Este mes</span>
                    <span class="attn-range-note">Del día 1 a hoy</span>
                </button>
                <button type="button" @click="apply('last-month')" :aria-pressed="isActive('last-month')" :class="isActive('last-month') ? 'is-on' : ''" style="--i: 3" class="attn-range attn-turn focus:outline-none focus:ring-0">
                    <span class="attn-range-title">Mes pasado</span>
                    <span class="attn-range-note">El mes completo</span>
                </button>
            </div>
            <div class="flex flex-col gap-[20px]">
                <label for="attendance-report-from" class="dash-label">Desde</label>
                <x-date-picker input-id="attendance-report-from" model="from" min="2020-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" :weekday="$periodWeekday ?? $ownMode" />
            </div>
            <div class="flex flex-col gap-[20px]">
                <label for="attendance-report-to" class="dash-label">Hasta</label>
                <x-date-picker input-id="attendance-report-to" model="to" min="2020-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" :weekday="$periodWeekday ?? $ownMode" />
            </div>
            <button type="submit" wire:loading.attr="disabled" wire:target="{{ $periodAction }}" @unless ($ownMode) :disabled="selectedIds.length === 0" @endunless class="dash-primary focus:outline-none focus:ring-0">
                @unless ($periodFilter)
                    <svg wire:loading wire:target="{{ $periodAction }}" class="h-[15px] w-[15px] animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4Z"/></svg>
                @endunless
                {{ $periodButton ?? ($periodFilter ? 'Filtrar historial' : 'Generar informe') }}
            </button>
            @unless ($ownMode)
                <span class="dash-t dash-card-text !mt-0 text-center" x-show="selectedIds.length === 0">Marca al menos a una persona.</span>
            @endunless
        </div>

        {{-- Resumen dentro de su propio recuadro (como el de las fechas): personas y días, y abajo el último reporte a todo lo ancho; el fondo gris recorre los atajos y luego estos.
             Becarios: sin este recuadro, para que el periodo termine junto con las fechas y el botón. --}}
        @unless ($ownMode)
        @php
            $lastReportDate = preg_match('/^\d{2}\/\d{2}\/\d{4} \d{2}:\d{2}$/', (string) $lastReportGeneratedAt)
                ? \Carbon\Carbon::createFromFormat('d/m/Y H:i', $lastReportGeneratedAt) : null;
            $lastReportLong = $lastReportDate
                ? \Illuminate\Support\Str::ucfirst($lastReportDate->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY, HH:mm'))
                : ($lastReportGeneratedAt ?? 'Aún no generado');
        @endphp
        <div class="dash-card attn-tile" style="--d: 60">
        <div class="grid grid-cols-2 gap-[20px]" x-data="{
            parse(value) { const [y, m, d] = String(value || '').split('-').map(Number); return y ? new Date(y, m - 1, d) : null; },
            get days() { const from = this.parse($wire.from), to = this.parse($wire.to); return from && to && to >= from ? Math.round((to - from) / 86400000) + 1 : 0; },
            fmt(value) { const date = this.parse(value); return date ? String(date.getDate()).padStart(2, '0') + '/' + String(date.getMonth() + 1).padStart(2, '0') + '/' + date.getFullYear() : '—'; },
        }">
            <div class="dash-card attn-vcard attn-turn" style="--i: 4">
                <span class="attn-tile-label">Personas</span>
                <span class="attn-tile-value"><span x-text="selectedIds.length" x-effect="selectedIds.length; $el.animate([{ opacity: .2, transform: 'translateY(6px)' }, { opacity: 1, transform: 'none' }], { duration: 300, easing: 'cubic-bezier(.16, 1, .3, 1)' })">{{ count($selectedReportUserIds) }}</span><span class="attn-tile-of"> de {{ $reportUsers->count() }}</span></span>
            </div>
            <div class="dash-card attn-vcard attn-turn" style="--i: 5">
                <span class="attn-tile-label">Días</span>
                <span class="attn-tile-value" x-text="days" x-effect="days; $el.animate([{ opacity: .2, transform: 'translateY(6px)' }, { opacity: 1, transform: 'none' }], { duration: 300, easing: 'cubic-bezier(.16, 1, .3, 1)' })"></span>
            </div>
            <div class="dash-card attn-vcard attn-turn col-span-2" style="--i: 6">
                <span class="attn-tile-label">Último reporte</span>
                <span class="attn-tile-value">{{ $lastReportLong }}</span>
            </div>
            </div>
        </div>
        @endunless

    </form>
</section>

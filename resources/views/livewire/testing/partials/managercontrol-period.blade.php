{{-- Periodo del informe (Manager Control). Lo usan «Preparar informe» del administrador y el «Informe» de los becarios. --}}
<section aria-label="Periodo del informe" class="min-w-0 {{ $periodClass }}">
    <div class="dash-head dash-head-stack">
        <div class="min-w-0">
            <h2 class="dash-h2">Periodo</h2>
            <p class="dash-muted">Elige las fechas y genera los resultados.</p>
        </div>
    </div>
    <form @submit.prevent="$wire.generateReport({{ $ownMode ? '[]' : '[...selectedIds]' }})" class="flex flex-col gap-[20px]">
        <div class="dash-card attn-tile flex flex-col gap-[20px]" style="--d: 0" x-data="{
            iso(date) { return date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0'); },
            range(key) {
                const now = new Date(), today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
                if (key === 'week') { const from = new Date(today); from.setDate(today.getDate() - ((today.getDay() + 6) % 7)); return [from, today]; }
                if (key === 'fortnight') { const from = new Date(today); from.setDate(today.getDate() - 14); return [from, today]; }
                if (key === 'month') return [new Date(today.getFullYear(), today.getMonth(), 1), today];
                return [new Date(today.getFullYear(), today.getMonth() - 1, 1), new Date(today.getFullYear(), today.getMonth(), 0)];
            },
            apply(key) { const [from, to] = this.range(key); $wire.set('from', this.iso(from)); $wire.set('to', this.iso(to)); },
            isActive(key) { const [from, to] = this.range(key); return $wire.from === this.iso(from) && $wire.to === this.iso(to); },
        }">
            <div class="grid grid-cols-2 gap-[20px]">
                @foreach (['week' => ['Esta semana', 'Del lunes a hoy'], 'fortnight' => ['Quincena', 'Los últimos 15 días'], 'month' => ['Este mes', 'Del día 1 a hoy'], 'last-month' => ['Mes pasado', 'El mes completo']] as $rangeKey => [$rangeTitle, $rangeNote])
                    <button type="button" @click="apply('{{ $rangeKey }}')" :aria-pressed="isActive('{{ $rangeKey }}')" :class="isActive('{{ $rangeKey }}') ? 'is-on' : ''" style="--i: {{ $loop->index }}" class="attn-range attn-turn focus:outline-none focus:ring-0">
                        <span class="attn-range-title">{{ $rangeTitle }}</span>
                        <span class="attn-range-note">{{ $rangeNote }}</span>
                    </button>
                @endforeach
            </div>
            <div class="flex flex-col gap-[20px]">
                <label for="mc-from" class="dash-label">Desde</label>
                <x-date-picker input-id="mc-from" model="from" min="2000-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
            </div>
            <div class="flex flex-col gap-[20px]">
                <label for="mc-to" class="dash-label">Hasta</label>
                <x-date-picker input-id="mc-to" model="to" min="2000-01-01" :max="now()->addYear()->format('Y-m-d')" placeholder="Elige la fecha" />
            </div>
            <button type="submit" wire:loading.attr="disabled" wire:target="generateReport" @unless ($ownMode) :disabled="selectedIds.length === 0" @endunless class="dash-primary focus:outline-none focus:ring-0">Generar informe</button>
            @unless ($ownMode)
                <span class="dash-t dash-card-text !mt-0 text-center" x-cloak x-show="selectedIds.length === 0">Marca al menos a una persona.</span>
            @endunless
        </div>
        @unless ($ownMode)
        <div class="dash-card attn-tile" style="--d: 60">
            <div class="grid grid-cols-2 gap-[20px]" x-data="{
                parse(value) { const [y, m, d] = String(value || '').split('-').map(Number); return y ? new Date(y, m - 1, d) : null; },
                get days() { const from = this.parse($wire.from), to = this.parse($wire.to); return from && to && to >= from ? Math.round((to - from) / 86400000) + 1 : 0; },
            }">
                <div class="dash-card attn-vcard">
                    <span class="attn-tile-label">Personas</span>
                    <span class="attn-tile-value">@if ($ownMode) 1 @else <span x-text="selectedIds.length">{{ count($selectedEmployeeIds) }}</span><span class="attn-tile-of"> de {{ count($employees) }}</span> @endif</span>
                </div>
                <div class="dash-card attn-vcard">
                    <span class="attn-tile-label">Días</span>
                    <span class="attn-tile-value" x-text="days"></span>
                </div>
            </div>
        </div>
        @endunless
    </form>
</section>

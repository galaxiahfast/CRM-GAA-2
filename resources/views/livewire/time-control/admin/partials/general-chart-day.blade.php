{{-- «Detalle del día» de Gráficos Generales (becarios), debajo del periodo. Muestra el día elegido: al tocar una barra de
     «Por día», una semana o un recuadro de resumen, o con las flechas. En Cronómetro y Manager Control lista el tiempo por
     cliente y actividad; en Reloj Checador, la hora de cada chequeo. Al tocar un cliente o una actividad en su gráfica, filtra
     «Por día» por él. Necesita $section y $dayState, y los estados Alpine «tab» y «dayIso» de la sección. --}}
<section aria-label="Detalle del día" data-testid="gc-own-day" class="min-w-0" wire:key="gc-day-{{ $section }}-{{ md5(json_encode($dayState)) }}" x-data="{
    ...@js($dayState),
    index: 0,
    // Con muchas actividades se ven 4 y un renglón «Ver N más»; al cambiar de día se vuelve a recoger
    all: false,
    clock: @js($section === 'clock'),
    init() {
        const keep = this.dates.indexOf(dayIso);
        this.select(keep >= 0 ? keep : this.start);
    },
    select(index) {
        if (index < 0 || index >= this.dates.length) return;
        this.index = index;
        this.all = false;
        dayIso = this.dates[index];
        this.$nextTick(() => window.dispatchEvent(new CustomEvent('gc-select-day', { detail: { index } })));
    },
    // Va al siguiente día que cumple (y vuelve al primero al terminar)
    cycle(test) {
        const found = this.dates.map((date, i) => i).filter(i => test(i));
        if (! found.length) return;
        tab = 'day';
        this.select(found.find(i => i > this.index) ?? found[0]);
    },
    act(action) {
        if (action === 'max') { tab = 'day'; this.select(this.values.indexOf(Math.max(...this.values))); }
        if (action === 'worked') this.cycle(i => this.values[i] > 0);
        if (action === 'empty') this.cycle(i => this.values[i] === 0 && ! this.off?.[i]);
        if (action === 'review') this.cycle(i => this.review[i]);
    },
    pick(detail) {
        if (detail.kind === 'day') { this.select(detail.index); return; }
        if (detail.filter === 'week') { tab = 'day'; this.select(this.dates.indexOf(detail.key)); return; }
        if (detail.key !== null && ['Client', 'Activity'].includes(detail.filter)) { tab = 'day'; $wire.set('{{ $section }}' + detail.filter, detail.key); }
    },
    hms(seconds) { const s = Math.abs(seconds); const p = n => String(n).padStart(2, '0'); return p(Math.floor(s / 3600)) + 'h ' + p(Math.floor(s % 3600 / 60)) + 'm ' + p(s % 60) + 's'; },
    digits(text) { return String(text).replace(/[0-9]/g, digit => '<span class=prod-dg>' + digit + '</span>'); },
    get shown() { return this.all ? this.rows : this.rows.slice(0, 4); },
    get seconds() { return this.values[this.index] || 0; },
    get compare() {
        if (! this.seconds || ! this.average) return '—';
        const diff = this.seconds - this.average;
        return (diff >= 0 ? '+' : '−') + this.hms(diff);
    },
    get rows() {
        const day = this.details[this.dates[this.index]];
        if (this.clock) {
            const times = day?.times || [];
            // Dos chequeos: entrada y salida; uno, tres o cuatro: en el orden de una jornada con comida; más, numerados
            const names = times.length === 2 ? ['Entrada', 'Salida'] : times.length <= 4 ? ['Entrada', 'Salida a comer', 'Regreso de comer', 'Salida'] : [];
            return times.map((time, i) => ({ label: names[i] || 'Chequeo ' + (i + 1), title: '', value: time }));
        }
        return (day || []).map(row => ({ label: row.activity, title: row.client + ' · ' + row.activity, client: row.client, value: this.hms(row.seconds) }));
    },
}" @gc-pick.window="pick($event.detail)" @gc-day-action.window="act($event.detail.action)">
    <div class="dash-head">
        <div class="min-w-0">
            <h2 class="dash-h2">Detalle del día</h2>
            <p class="dash-muted">Toca una barra o usa las flechas.</p>
        </div>
        <div class="dash-meta gc-day-nav">
            <button type="button" @click="select(index - 1)" :disabled="index <= 0" aria-label="Día anterior" title="Día anterior" class="dash-chip gc-day-arrow focus:outline-none focus:ring-0">
                <svg class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m15 18-6-6 6-6"/></svg>
            </button>
            <button type="button" @click="select(index + 1)" :disabled="index >= dates.length - 1" aria-label="Día siguiente" title="Día siguiente" class="dash-chip gc-day-arrow focus:outline-none focus:ring-0">
                <svg class="h-[15px] w-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m9 18 6-6-6-6"/></svg>
            </button>
        </div>
    </div>
    <div class="dash-feed attn-own-stats gc-day-list" aria-live="polite">
        <div class="attn-own-stat gc-day-date" style="--i: 0">
            <span class="min-w-0" x-html="digits(labels[index])"></span>
            <span x-show="clock && review[index]" class="gc-day-flag">Por revisar</span>
        </div>
        <div class="attn-own-stat" style="--i: 1">
            <span>Tiempo del día</span>
            <span class="shrink-0" x-html="digits(hms(seconds))"></span>
        </div>
        <div class="attn-own-stat" style="--i: 2">
            <span>Frente al promedio</span>
            <span class="shrink-0" x-html="digits(compare)"></span>
        </div>
        <template x-for="(row, i) in shown" :key="index + '-' + i">
            <div class="attn-own-stat" :style="'--i: ' + (i + 3)">
                <span class="gc-day-label" :title="row.title">
                    <span class="truncate" x-text="row.label"></span>
                    <span x-show="row.client" class="gc-day-client truncate" x-text="row.client"></span>
                </span>
                <span class="shrink-0" x-html="digits(row.value)"></span>
            </div>
        </template>
        <button type="button" x-show="rows.length > 4" @click="all = ! all" class="attn-own-stat gc-day-more focus:outline-none focus:ring-0" style="--i: 7">
            <span x-text="all ? 'Ver menos' : 'Ver ' + (rows.length - 4) + ' más'"></span>
            <svg class="h-[15px] w-[15px] shrink-0 transition-transform" :class="all ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/></svg>
        </button>
        <div x-show="! rows.length" class="attn-own-stat gc-day-none" style="--i: 3">
            <span x-text="clock ? 'Sin marcas este día.' : 'Sin actividades este día.'"></span>
        </div>
    </div>
</section>

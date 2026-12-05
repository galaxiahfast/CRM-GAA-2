@props([
    // Cuánto avanza cada toque, como parte de la altura visible
    'step' => 0.8,
])

{{-- Flechas del Organigrama para un recuadro sin barra de desplazamiento: aparecen cuando hay contenido arriba o abajo.
     Va junto al recuadro que se desplaza (el que lleva «data-arrow-scroll»), dentro de un contenedor relativo. --}}
<div class="app-arrows"
     x-data="{
         up: false,
         down: false,
         {{-- Todo declarado aquí: lo que no se declara, Alpine lo guarda en el componente de afuera y las flechas se mezclan --}}
         box: null,
         onScroll: null,
         resize: null,
         mutation: null,
         scroller() { return this.box?.querySelector('[data-arrow-scroll]'); },
         {{-- Con «data-even-cut»: calcula cuánto falta para que, al llegar al final, arriba empiece un elemento completo --}}
         even(area) {
             const current = parseFloat(area.style.getPropertyValue('--even-extra')) || 0;
             const end = area.scrollHeight - current - area.clientHeight;
             let extra = 0;
             if (end > 2) {
                 const tops = [...area.querySelectorAll(':scope > *, .crono-box')].map((item) => item.offsetTop).filter((top) => top >= end - 1);
                 if (tops.length) extra = Math.max(0, Math.round(Math.min(...tops) - end));
             }
             if (Math.abs(extra - current) > 1) area.style.setProperty('--even-extra', extra + 'px');
         },
         check() {
             const area = this.scroller();
             if (! area) return;
             if (area.hasAttribute('data-even-cut')) this.even(area);
             this.up = area.scrollTop > 2;
             this.down = area.scrollHeight - area.clientHeight - area.scrollTop > 2;
             {{-- Marca el recuadro para desvanecer donde sigue (poner la clase que ya tiene no cambia nada) --}}
             area.classList.toggle('has-more-down', this.down);
         },
         init() {
             this.box = this.$el.parentElement;
             this.onScroll = (event) => { if (event.target === this.scroller()) this.check(); };
             this.box.addEventListener('scroll', this.onScroll, true);
             this.$nextTick(() => {
                 const area = this.scroller();
                 if (! area) return;
                 this.resize = new ResizeObserver(() => this.check());
                 this.resize.observe(area);
                 this.mutation = new MutationObserver(() => this.check());
                 this.mutation.observe(area, { childList: true, subtree: true, attributes: true });
                 this.check();
             });
         },
         destroy() {
             this.resize?.disconnect();
             this.mutation?.disconnect();
             this.box?.removeEventListener('scroll', this.onScroll, true);
         },
         move(direction) {
             const area = this.scroller();
             area?.scrollBy({ top: direction * area.clientHeight * {{ (float) $step }}, behavior: 'smooth' });
         },
     }">
    <button type="button" class="app-arrow is-up focus:outline-none focus:ring-0" :class="up && 'is-on'" :tabindex="up ? 0 : -1" :aria-hidden="! up" @click.stop="move(-1)" title="Hay más arriba" aria-label="Ver más arriba">
        <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 15 6-6 6 6" /></svg>
    </button>
    <button type="button" class="app-arrow is-down focus:outline-none focus:ring-0" :class="down && 'is-on'" :tabindex="down ? 0 : -1" :aria-hidden="! down" @click.stop="move(1)" title="Hay más abajo" aria-label="Ver más abajo">
        <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
    </button>
</div>

@once
    <style>
        [data-arrow-scroll] { scrollbar-width: none !important; }
        [data-arrow-scroll]::-webkit-scrollbar { display: none; }
        .app-arrow { position: absolute; left: 50%; z-index: 5; display: grid; height: 40px; width: 40px; place-items: center; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 9999px; background: var(--panel-surface, #fff); color: var(--panel-text, #18181b); box-shadow: 0 0 20px rgba(15, 23, 42, .15); transform: translateX(-50%); opacity: 0; visibility: hidden; pointer-events: none; transition: opacity 200ms ease, visibility 0s linear 200ms, background-color 150ms ease; }
        /* El rebote siempre va hacia dentro: ninguna flecha se pasa de sus 20px */
        .app-arrow.is-up { top: 20px; animation: app-arrow-down 1.6s ease-in-out infinite; }
        .app-arrow.is-down { bottom: 20px; animation: app-arrow-up 1.6s ease-in-out infinite; }
        .app-arrow.is-on { opacity: 1; visibility: visible; pointer-events: auto; transition: opacity 200ms ease, visibility 0s, background-color 150ms ease; }
        .app-arrow:hover { background: var(--panel-subtle, #f4f4f5); }
        @keyframes app-arrow-down { 0%, 100% { transform: translate(-50%, 0); } 50% { transform: translate(-50%, 5px); } }
        @keyframes app-arrow-up { 0%, 100% { transform: translate(-50%, 0); } 50% { transform: translate(-50%, -5px); } }
        @media (prefers-reduced-motion: reduce) { .app-arrow { animation: none !important; } }
    </style>
@endonce

@props([
    'model',
    'inputId',
    'label' => 'Elegir hora',
])

{{--
    Selector de hora de la app (en lugar del del navegador): hora, minutos y segundos con flechas o escribiéndolos, a. m. /
    p. m. y «Aplicar». Mismo diseño que el calendario: bordes de 18px, 20px entre todo y lo elegido en negritas.
    El valor se guarda en 24 horas («HH:MM:SS»).
--}}
<div
    class="relative"
    x-data="{
        value: $wire.entangle(@js($model)),
        open: false,
        style: '',
        hour: '09',
        minute: '00',
        second: '00',
        period: 'a. m.',
        get label() {
            if (! this.value) return '';
            const [h, m, s] = String(this.value).split(':').map(Number);
            return `${this.pad((h % 12) || 12)}:${this.pad(m || 0)}:${this.pad(s || 0)} ${h >= 12 ? 'p. m.' : 'a. m.'}`;
        },
        pad(number) { return String(number).padStart(2, '0'); },
        digits(text) { return String(text).replace(/\d/g, digit => '<span class=app-time-digit>' + digit + '</span>'); },
        sync() {
            if (! this.value) return;
            const [h, m, s] = String(this.value).split(':').map(Number);
            this.hour = this.pad((h % 12) || 12);
            this.minute = this.pad(m || 0);
            this.second = this.pad(s || 0);
            this.period = h >= 12 ? 'p. m.' : 'a. m.';
        },
        clamp(text, min, max) {
            const number = Number.parseInt(String(text).replace(/\D/g, ''), 10);
            return this.pad(Number.isFinite(number) ? Math.min(max, Math.max(min, number)) : min);
        },
        commit() {
            this.hour = this.clamp(this.hour, 1, 12);
            this.minute = this.clamp(this.minute, 0, 59);
            this.second = this.clamp(this.second, 0, 59);
            const h = (Number(this.hour) % 12) + (this.period === 'p. m.' ? 12 : 0);
            this.value = `${this.pad(h)}:${this.minute}:${this.second}`;
        },
        move(part, delta) {
            const [min, size] = part === 'hour' ? [1, 12] : [0, 60];
            const number = Number(this.clamp(this[part], min, min + size - 1));
            this[part] = this.pad(((number - min + delta + size) % size) + min);
            this.commit();
        },
        show() {
            this.sync();
            this.place();
            this.open = true;
        },
        place() {
            const rect = this.$refs.trigger.getBoundingClientRect();
            const height = this.$refs.panel.offsetHeight || 380, width = Math.min(340, window.innerWidth - 20);
            const below = window.innerHeight - rect.bottom - 10;
            const top = below < height && rect.top > below ? rect.top - 10 - height : rect.bottom + 10;
            const left = Math.min(rect.left, window.innerWidth - width - 10);
            this.style = `position: fixed; top: ${Math.max(10, Math.min(top, window.innerHeight - height - 10))}px; left: ${Math.max(10, left)}px; width: ${width}px; z-index: 200100;`;
        },
        hide() { this.open = false; },
        apply() { this.commit(); this.hide(); this.$refs.trigger.focus({ preventScroll: true }); },
    }"
    @scroll.window.capture="open && floatingScroll($event, $root, $refs.panel, () => hide(), () => place())"
    @resize.window="hide()"
    @pointerdown.document.capture="if (open && ! $refs.trigger.contains($event.target) && ! $refs.panel.contains($event.target)) hide()"
>
    <button type="button" id="{{ $inputId }}" x-ref="trigger" class="app-time-trigger focus:outline-none focus:ring-0" @click="open ? hide() : show()"
            @keydown.escape="if (open) { hide(); $event.stopPropagation(); }" :aria-expanded="open" aria-haspopup="dialog">
        <span class="whitespace-nowrap" :class="label ? '' : 'app-time-placeholder'" x-html="label ? digits(label) : '--:--:--'"></span>
        <svg class="h-[15px] w-[15px] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 7v5l3 2m6-2a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
    </button>

    <template x-teleport="body">
        <div x-ref="panel" x-cloak x-show="open" x-transition.opacity.duration.150ms data-panel data-app-time class="app-time-panel" :style="style" role="dialog" aria-label="{{ $label }}"
             @click.outside="if (! $refs.trigger.contains($event.target)) hide()" @keydown.escape.stop="hide()">
            <div class="app-time-columns">
                @foreach (['hour' => 'Hora', 'minute' => 'Min.', 'second' => 'Seg.'] as $part => $title)
                    <div class="app-time-column">
                        <span class="app-time-title">{{ $title }}</span>
                        <button type="button" class="app-time-step focus:outline-none focus:ring-0" @click="move('{{ $part }}', 1)" aria-label="{{ $title }}: sumar uno">
                            <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 15 6-6 6 6" /></svg>
                        </button>
                        <input type="text" inputmode="numeric" maxlength="2" x-model="{{ $part }}" class="app-time-value" aria-label="{{ $title }}"
                               @focus="$el.select()" @change="commit()" @keydown.enter.prevent="apply()"
                               @keydown.arrow-up.prevent="move('{{ $part }}', 1)" @keydown.arrow-down.prevent="move('{{ $part }}', -1)"
                               @wheel.prevent="move('{{ $part }}', $event.deltaY < 0 ? 1 : -1)">
                        <button type="button" class="app-time-step focus:outline-none focus:ring-0" @click="move('{{ $part }}', -1)" aria-label="{{ $title }}: restar uno">
                            <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" /></svg>
                        </button>
                    </div>
                @endforeach
            </div>
            <div class="app-time-periods">
                @foreach (['a. m.', 'p. m.'] as $half)
                    <button type="button" class="app-time-period focus:outline-none focus:ring-0" :class="period === '{{ $half }}' && 'is-selected'" :aria-pressed="period === '{{ $half }}'" @click="period = '{{ $half }}'; commit()">{{ $half }}</button>
                @endforeach
            </div>
            <button type="button" class="app-time-apply focus:outline-none focus:ring-0" @click="apply()">Aplicar</button>
        </div>
    </template>
</div>

@once
    <style>
        .app-time-trigger { display: flex; width: 100%; height: 47px; align-items: center; justify-content: space-between; gap: 20px; padding: 15px 20px; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #18181b); font-size: 15px; line-height: 15px; text-align: left; }
        .app-time-placeholder { color: color-mix(in srgb, var(--panel-text, #18181b) 58%, transparent); }
        .app-time-digit { display: inline-block; width: .64em; text-align: center; }
        .app-time-panel { display: flex; flex-direction: column; gap: 20px; padding: 20px; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-text, #18181b); box-shadow: 0 0 30px rgba(15, 23, 42, .12); font-size: 15px; line-height: 15px; }
        html.module-dark-theme .app-time-panel { box-shadow: 0 0 30px rgba(0, 0, 0, .6); }
        .app-time-panel[style*="display: none"] { display: none !important; }
        .app-time-columns { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; }
        .app-time-column { display: flex; min-width: 0; flex-direction: column; gap: 20px; }
        .app-time-title { text-align: center; color: color-mix(in srgb, var(--panel-text, #18181b) 58%, transparent); }
        .app-time-step { display: grid; height: 47px; place-items: center; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; transition: background-color 150ms ease; }
        .app-time-step:hover { background: var(--panel-subtle, #f4f4f5); }
        .app-time-panel input.app-time-value { box-sizing: border-box; width: 100%; height: 47px; padding: 15px 0; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; background: var(--panel-surface, #fff); color: var(--panel-accent, #1a3a6b); font-size: 15px; font-weight: 600; line-height: 15px; text-align: center; box-shadow: none; outline: none; }
        .app-time-panel input.app-time-value:focus { border-color: var(--panel-border, #a1a1aa); box-shadow: none; outline: none; }
        .app-time-periods { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
        .app-time-period { height: 47px; border: 1px solid var(--panel-border, #a1a1aa); border-radius: 18px; transition: background-color 150ms ease; }
        .app-time-period:hover { background: var(--panel-subtle, #f4f4f5); }
        .app-time-period.is-selected { font-weight: 600; color: var(--panel-accent, #1a3a6b); background: var(--panel-subtle, #f4f4f5); }
        .app-time-apply { height: 47px; border: 1px solid var(--panel-text, #18181b); border-radius: 18px; background: var(--panel-text, #18181b); color: var(--panel-surface, #fff); transition: opacity 150ms ease; }
        .app-time-apply:hover { opacity: .85; }
    </style>
@endonce

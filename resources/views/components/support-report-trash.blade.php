@props(['reports'])

@php
    $timezone = config('support.timezone', 'America/Mexico_City');
    $total = $reports->count();
    $iconView = 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Zm10 3a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z';
    $iconTrash = 'M5 7h14M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5';
    $iconRestore = 'M1 4v6h6M3.51 15a9 9 0 1 0 2.13-9.36L1 10';
@endphp

{{-- Papelera de reciclaje: reportes eliminados, con opción de restaurarlos o borrarlos para siempre.
     El botón es un icono; el panel entra por la derecha con las piezas de Organigrama (encabezado gris, pestañas de
     carpeta, hoja blanca y botones abajo). La pestaña «Eliminar» borra para siempre el reporte elegido en «Eliminados». --}}
<div
    x-data="{
        open: false,
        tab: 'list',
        purge: null,
        folioText: '',
        wordText: '',
        choose(report) {
            this.purge = report;
            this.folioText = '';
            this.wordText = '';
            this.tab = 'purge';
        },
        back() {
            this.tab = 'list';
            this.purge = null;
        },
        canPurge() {
            return this.purge !== null
                && this.folioText.trim().toUpperCase() === String(this.purge.folio).toUpperCase()
                && this.wordText.trim().toUpperCase() === 'ELIMINAR';
        }
    }"
    @keydown.escape.window="if (tab === 'purge') { back() } else { open = false }"
    {{ $attributes->class(['shrink-0']) }}
>
    <button type="button" @click="back(); open = true" class="dash-chip relative focus:outline-none focus:ring-0" style="width: 50px; padding: 0;" title="Papelera de reciclaje ({{ $total }})" aria-label="Papelera de reciclaje ({{ $total }})">
        <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconTrash }}"/></svg>
        @if ($total > 0)
            <span class="support-trash-count" aria-hidden="true">{{ $total }}</span>
        @endif
    </button>

    <x-support-drawer-styles />
    <style>
        .support-trash-count { position: absolute; right: -5px; top: -5px; display: grid; height: 20px; min-width: 20px; place-items: center; padding: 0 5px; border-radius: 9999px; background: var(--panel-text); color: var(--panel-surface); font-size: 11px; line-height: 1; }
    </style>

    <template x-teleport="body">
        <div data-support-modal data-administration-modal="support-trash" x-cloak x-show="open" x-transition.opacity.duration.240ms @click.self="open = false" class="fixed inset-0 bg-black/25" style="z-index: 200001;" role="dialog" aria-modal="true" aria-labelledby="support-trash-title">
            <div x-show="open"
                 x-transition:enter="support-drawer-move" x-transition:enter-start="support-drawer-out" x-transition:enter-end="support-drawer-in"
                 x-transition:leave="support-drawer-move" x-transition:leave-start="support-drawer-in" x-transition:leave-end="support-drawer-out"
                 class="support-drawer administration-form-panel absolute inset-y-0 right-0 flex flex-col overflow-hidden shadow-2xl">
                <header class="flex shrink-0 items-center justify-between gap-[20px] p-[20px]">
                    <div class="flex min-w-0 items-center gap-[20px]">
                        <span class="support-drawer-icon">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconTrash }}"/></svg>
                        </span>
                        <div class="flex min-w-0 flex-col" style="gap: 10px;">
                            <h1 id="support-trash-title" class="truncate font-semibold leading-[20px]">Papelera de reciclaje</h1>
                            <p class="truncate leading-[20px]" style="color: var(--adm-muted);" x-text="tab === 'list' ? 'Restaura un reporte o elimínalo para siempre' : 'Ya no podrás restaurar este reporte'">Restaura un reporte o elimínalo para siempre</p>
                        </div>
                    </div>
                    <button type="button" @click="open = false" aria-label="Cerrar" class="support-drawer-btn is-close shrink-0 focus:outline-none focus:ring-0">&times;</button>
                </header>

                <nav class="adm-tabs" aria-label="Papelera de reciclaje">
                    <button type="button" @click="back()" class="adm-tab focus:outline-none focus:ring-0" :class="tab === 'list' ? 'is-on' : ''" :aria-current="tab === 'list' ? 'page' : null">Eliminados</button>
                    <button type="button" @click="tab = 'purge'" class="adm-tab focus:outline-none focus:ring-0" :class="tab === 'purge' ? 'is-on' : ''" :aria-current="tab === 'purge' ? 'page' : null">Eliminar</button>
                </nav>

                <div x-data="backupOverlayScroll()" x-effect="open; tab; $nextTick(() => update())" class="adm-sheet relative min-h-0 flex-1">
                    <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar panel-scroll absolute inset-0 overflow-y-auto">
                        <div class="p-[20px]">
                            <div x-show="tab === 'list'" class="adm-stack">
                                <section class="adm-block">
                                    <h2 class="adm-box-title">Reportes eliminados <span>{{ $total }} {{ $total === 1 ? 'reporte' : 'reportes' }}</span></h2>
                                    @forelse ($reports as $report)
                                        <div class="adm-box"><div class="adm-item">
                                            <div class="adm-item-text">
                                                <span class="adm-item-name adm-clip" title="{{ $report->folio }}">{{ $report->folio }}</span>
                                                <span class="adm-item-desc adm-clip" title="{{ $report->service_recipient }}">{{ $report->service_recipient }}</span>
                                                <span class="adm-item-desc">Eliminado: {{ $report->deleted_at?->timezone($timezone)->locale('es')->translatedFormat('d M Y · H:i') }}</span>
                                            </div>
                                            <div class="support-trash-actions">
                                                <a href="{{ route('soporte.reportes-tecnicos.pdf', $report) }}" target="_blank" rel="noopener" class="adm-icon-btn focus:outline-none focus:ring-0" aria-label="Ver {{ $report->folio }}" title="Ver">
                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconView }}"/></svg>
                                                </a>
                                                <form method="POST" action="{{ route('soporte.reportes-tecnicos.restore', $report) }}">
                                                    @csrf
                                                    <button type="submit" class="adm-icon-btn focus:outline-none focus:ring-0" aria-label="Restaurar {{ $report->folio }}" title="Restaurar">
                                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconRestore }}"/></svg>
                                                    </button>
                                                </form>
                                                <button type="button" @click="choose({ folio: @js($report->folio), recipient: @js($report->service_recipient), url: @js(route('soporte.reportes-tecnicos.purge', $report)) })" class="adm-icon-btn focus:outline-none focus:ring-0" aria-label="Eliminar de forma permanente {{ $report->folio }}" title="Eliminar de forma permanente">
                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconTrash }}"/></svg>
                                                </button>
                                            </div>
                                        </div></div>
                                    @empty
                                        <p class="adm-empty-line">La papelera está vacía.</p>
                                    @endforelse
                                </section>
                            </div>

                            <div x-show="tab === 'purge'" x-cloak class="adm-stack">
                                <p x-show="purge === null" class="adm-empty-line">Primero elige un reporte en «Eliminados» con el icono del bote.</p>
                                <form id="support-purge-form" x-show="purge !== null" method="POST" :action="purge?.url" @submit="if (! canPurge()) $event.preventDefault()" class="adm-stack">
                                    @csrf
                                    @method('DELETE')
                                    <section class="adm-block">
                                        <h2 class="adm-title">Reporte seleccionado</h2>
                                        <div class="adm-box">
                                            <span class="adm-item-name adm-clip" x-text="purge?.folio"></span>
                                            <span class="adm-item-desc adm-clip" x-text="purge?.recipient"></span>
                                        </div>
                                    </section>
                                    <section class="adm-block">
                                        <h2 class="adm-title">Verificación</h2>
                                        <div class="adm-field">
                                            <label for="support-purge-folio" class="adm-label">Escribe el folio exacto del reporte</label>
                                            <input id="support-purge-folio" type="text" x-model="folioText" autocomplete="new-password" onpaste="return false" class="adm-input uppercase focus:ring-0">
                                        </div>
                                        <div class="adm-field">
                                            <label for="support-purge-word" class="adm-label">Escribe ELIMINAR</label>
                                            <input id="support-purge-word" type="text" x-model="wordText" autocomplete="new-password" onpaste="return false" class="adm-input uppercase focus:ring-0">
                                        </div>
                                    </section>
                                </form>
                            </div>
                        </div>
                    </div>
                    <span x-show="visible" x-cloak class="administration-form-thumb panel-scroll-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                </div>

                <footer class="flex shrink-0 justify-end gap-[20px] p-[20px]">
                    <button type="button" x-show="tab === 'list'" @click="open = false" class="support-drawer-btn focus:outline-none focus:ring-0">Cerrar</button>
                    <button type="button" x-show="tab === 'purge'" x-cloak @click="back()" class="support-drawer-btn focus:outline-none focus:ring-0">Cancelar</button>
                    <button type="submit" form="support-purge-form" x-show="tab === 'purge'" x-cloak :disabled="! canPurge()" class="support-drawer-btn is-danger focus:outline-none focus:ring-0">Eliminar</button>
                </footer>
            </div>
        </div>
    </template>
</div>

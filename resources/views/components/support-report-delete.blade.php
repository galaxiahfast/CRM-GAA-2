{{-- Mandar un reporte a la papelera: panel lateral que comparte confirmDelete, deleteFolioText, deleteWordText y
     canDelete() con la lista del Historial --}}
<x-support-drawer-styles />
<template x-teleport="body">
    <div data-support-modal data-administration-modal="support-delete" x-cloak x-show="confirmDelete" x-transition.opacity.duration.240ms @keydown.escape.window="confirmDelete = null" @click.self="confirmDelete = null" class="fixed inset-0 bg-black/25" style="z-index: 200001;" role="dialog" aria-modal="true" aria-labelledby="support-delete-title">
        <div x-show="confirmDelete"
             x-transition:enter="support-drawer-move" x-transition:enter-start="support-drawer-out" x-transition:enter-end="support-drawer-in"
             x-transition:leave="support-drawer-move" x-transition:leave-start="support-drawer-in" x-transition:leave-end="support-drawer-out"
             class="support-drawer administration-form-panel absolute inset-y-0 right-0 flex flex-col overflow-hidden shadow-2xl">
            <header class="flex shrink-0 items-center justify-between gap-[20px] p-[20px]">
                <div class="flex min-w-0 items-center gap-[20px]">
                    <span class="support-drawer-icon">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 7h14M9 7V4h6v3m-8 0 1 13h8l1-13M10 11v5m4-5v5"/></svg>
                    </span>
                    <div class="flex min-w-0 flex-col" style="gap: 10px;">
                        <h1 id="support-delete-title" class="truncate font-semibold leading-[20px]">Eliminar reporte</h1>
                        <p class="truncate leading-[20px]" style="color: var(--adm-muted);">Se enviará a la papelera de reciclaje</p>
                    </div>
                </div>
                <button type="button" @click="confirmDelete = null" aria-label="Cerrar" class="support-drawer-btn is-close shrink-0 focus:outline-none focus:ring-0">&times;</button>
            </header>

            <nav class="adm-tabs" aria-label="Eliminar reporte">
                <button type="button" class="adm-tab is-on focus:outline-none focus:ring-0" aria-current="page">Reporte</button>
            </nav>

            <div x-data="backupOverlayScroll()" x-effect="confirmDelete; $nextTick(() => update())" class="adm-sheet relative min-h-0 flex-1">
                <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar panel-scroll absolute inset-0 overflow-y-auto">
                    <div class="p-[20px]">
                        <form id="support-delete-form" method="POST" :action="confirmDelete?.url" @submit="if (! canDelete()) $event.preventDefault()" class="adm-stack" style="padding-top: 5px;">
                            @csrf
                            @method('DELETE')
                            <section class="adm-block">
                                <h2 class="adm-title">Reporte seleccionado</h2>
                                <div class="adm-box">
                                    <span class="adm-item-name adm-clip" x-text="confirmDelete?.folio"></span>
                                </div>
                            </section>
                            <section class="adm-block">
                                <h2 class="adm-title">Verificación</h2>
                                <div class="adm-field">
                                    <label for="support-delete-folio" class="adm-label">Escribe el folio exacto del reporte</label>
                                    <input id="support-delete-folio" type="text" x-model="deleteFolioText" autocomplete="new-password" onpaste="return false" class="adm-input uppercase focus:ring-0">
                                </div>
                                <div class="adm-field">
                                    <label for="support-delete-word" class="adm-label">Escribe ELIMINAR</label>
                                    <input id="support-delete-word" type="text" x-model="deleteWordText" autocomplete="new-password" onpaste="return false" class="adm-input uppercase focus:ring-0">
                                </div>
                            </section>
                        </form>
                    </div>
                </div>
                <span x-show="visible" x-cloak class="administration-form-thumb panel-scroll-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
            </div>

            <footer class="flex shrink-0 justify-end gap-[20px] p-[20px]">
                <button type="button" @click="confirmDelete = null" class="support-drawer-btn focus:outline-none focus:ring-0">Cancelar</button>
                <button type="submit" form="support-delete-form" :disabled="! canDelete()" class="support-drawer-btn is-danger focus:outline-none focus:ring-0">Eliminar</button>
            </footer>
        </div>
    </div>
</template>

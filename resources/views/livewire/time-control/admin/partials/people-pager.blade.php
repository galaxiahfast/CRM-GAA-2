{{-- Paginador (de personas o de cambios) como el de Panel General: Anterior, números (primera, última y las cercanas, con «…» entre ellas) y
     Siguiente. Se muestra siempre, aunque haya una sola página. Usa page, pages y pageList del componente Alpine que lo incluye. --}}
<nav class="attn-pages" aria-label="{{ $pagerLabel ?? 'Páginas de personas' }}">
    <div class="attn-pages-buttons">
        <button type="button" @click="page = Math.max(0, page - 1)" :disabled="page === 0" class="dash-chip attn-page-step shrink-0 focus:outline-none focus:ring-0" aria-label="Página anterior"><span class="attn-page-word">Anterior</span><span class="attn-page-arrow" aria-hidden="true">‹</span></button>
        <template x-for="item in pageList" :key="item">
            <span class="contents">
                <span x-show="item < 0" class="px-[5px] text-[var(--dash-muted)]" aria-hidden="true">…</span>
                <button type="button" x-show="item >= 0" @click="page = item" :class="page === item ? 'is-on' : ''" :aria-current="page === item ? 'page' : null"
                        class="dash-chip min-w-[50px] shrink-0 tabular-nums focus:outline-none focus:ring-0" :aria-label="'Página ' + (item + 1)" x-text="item + 1"></button>
            </span>
        </template>
        <button type="button" @click="page = Math.min(pages - 1, page + 1)" :disabled="page === pages - 1" class="dash-chip attn-page-step shrink-0 focus:outline-none focus:ring-0" aria-label="Página siguiente"><span class="attn-page-word">Siguiente</span><span class="attn-page-arrow" aria-hidden="true">›</span></button>
    </div>
</nav>

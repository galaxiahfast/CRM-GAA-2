{{-- Paginador como el de Reloj Checador (people-pager), con enlaces: Anterior, números (primera, última y las cercanas,
     con «…» entre ellas) y Siguiente. Recibe $paginator y, opcional, $pagerLabel. --}}
@if ($paginator->hasPages())
    @php
        $current = $paginator->currentPage();
        $last = $paginator->lastPage();
        $keep = [1, $last, $current - 1, $current, $current + 1];
        if ($current <= 3) {
            array_push($keep, 1, 2, 3);
        }
        if ($current >= $last - 2) {
            array_push($keep, $last - 2, $last - 1, $last);
        }
        $pageNumbers = collect($keep)->unique()->filter(fn ($number) => $number >= 1 && $number <= $last)->sort()->values();
        $previousNumber = 0;
    @endphp
    <nav class="attn-pages mt-[20px]" aria-label="{{ $pagerLabel ?? 'Páginas' }}">
        <div class="attn-pages-buttons">
            @if ($paginator->onFirstPage())
                <button type="button" disabled class="dash-chip attn-page-step shrink-0" aria-label="Página anterior"><span class="attn-page-word">Anterior</span><span class="attn-page-arrow" aria-hidden="true">‹</span></button>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="dash-chip attn-page-step shrink-0 focus:outline-none focus:ring-0" aria-label="Página anterior"><span class="attn-page-word">Anterior</span><span class="attn-page-arrow" aria-hidden="true">‹</span></a>
            @endif
            @foreach ($pageNumbers as $number)
                @if ($number > $previousNumber + 1)
                    <span class="text-[var(--dash-muted)]" aria-hidden="true">…</span>
                @endif
                <a href="{{ $paginator->url($number) }}" @if ($number === $current) aria-current="page" @endif class="dash-chip {{ $number === $current ? 'is-on' : '' }} min-w-[50px] shrink-0 tabular-nums focus:outline-none focus:ring-0" aria-label="Página {{ $number }}">{{ $number }}</a>
                @php $previousNumber = $number; @endphp
            @endforeach
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="dash-chip attn-page-step shrink-0 focus:outline-none focus:ring-0" aria-label="Página siguiente"><span class="attn-page-word">Siguiente</span><span class="attn-page-arrow" aria-hidden="true">›</span></a>
            @else
                <button type="button" disabled class="dash-chip attn-page-step shrink-0" aria-label="Página siguiente"><span class="attn-page-word">Siguiente</span><span class="attn-page-arrow" aria-hidden="true">›</span></button>
            @endif
        </div>
    </nav>
@endif

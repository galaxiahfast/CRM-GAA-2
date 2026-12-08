@props(['prompt' => null])

{{-- Seguro antes de aplicar un cambio que toca a varias personas. Lo pide el servidor (ConfirmsImpact). --}}
@if ($prompt)
    <div
        data-impact-confirm
        x-data
        x-init="$nextTick(() => $el.querySelector('[data-impact-review]')?.focus())"
        @keydown.escape.window.prevent="$wire.cancelImpact()"
        class="impact-confirm"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="impact-confirm-title"
        aria-describedby="impact-confirm-message"
        wire:key="impact-confirm-{{ md5(json_encode($prompt)) }}"
    >
        <div @class(['impact-confirm-card', 'is-danger' => $prompt['danger'] ?? false])>
            <span class="impact-confirm-icon" aria-hidden="true">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4.5 6v5.5c0 4.6 3.2 8.4 7.5 9.5 4.3-1.1 7.5-4.9 7.5-9.5V6L12 3Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M12 8.5v4M12 15.8v.2" /></svg>
            </span>
            <p id="impact-confirm-title" class="impact-confirm-title">{{ $prompt['title'] }}</p>
            <p id="impact-confirm-message" class="impact-confirm-text">{{ $prompt['message'] }}</p>
            @if (! empty($prompt['items']))
                <ul class="impact-confirm-list">
                    @foreach ($prompt['items'] as $item)
                        <li class="adm-clip">{{ $item }}</li>
                    @endforeach
                    @if (($prompt['more'] ?? 0) > 0)
                        <li class="impact-confirm-more">y {{ $prompt['more'] }} más</li>
                    @endif
                </ul>
            @endif
            <div class="impact-confirm-actions">
                <button type="button" data-impact-review wire:click="cancelImpact" class="admin-btn admin-btn-secondary impact-confirm-btn focus:outline-none focus:ring-0">Revisar</button>
                <button type="button" wire:click="confirmImpact" wire:loading.attr="disabled" wire:target="confirmImpact" @class(['impact-confirm-btn focus:outline-none focus:ring-0', 'impact-confirm-go is-danger' => $prompt['danger'] ?? false, 'admin-btn admin-btn-primary' => ! ($prompt['danger'] ?? false)])>
                    <span wire:loading.remove wire:target="confirmImpact">{{ $prompt['confirm'] }}</span>
                    <span wire:loading wire:target="confirmImpact">Aplicando…</span>
                </button>
            </div>
        </div>
    </div>
@endif

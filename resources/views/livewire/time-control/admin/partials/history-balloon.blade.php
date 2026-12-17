{{-- Globo de un cambio del historial del Reloj Checador: cuándo se hizo, el motivo y quién lo hizo --}}
<template x-teleport="body">
    <div x-show="open" x-cloak x-transition:enter="transition-opacity duration-100" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" @mouseenter="clearTimeout(timer)" @mouseleave="hide()" :style="style" :class="up ? 'is-up' : 'is-down'" class="attn-marks-balloon" role="tooltip">
        <span class="attn-marks-balloon-muted">{{ $change['changed_long'] }}</span>
        <span class="attn-balloon-comment">{{ $change['comment'] }}</span>
        <span class="attn-balloon-comment">Modificado por: {{ $change['admin_name'] }}</span>
        @if ($change['changed_time'])
            <span class="attn-balloon-comment">Hora: {!! $digits($change['changed_time']) !!}</span>
        @endif
    </div>
</template>

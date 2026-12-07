@props([
    'permission',
    'selected' => false,
    'editable' => false,
])

@php
    $key = (string) $permission->key;
    $configuredVisual = collect(config('access-permissions.catalog', []))->firstWhere('key', $key)['visual'] ?? null;
    $visual = $configuredVisual ?: match (true) {
        str_contains($key, 'organization') => 'organization',
        str_contains($key, 'users') => 'users',
        str_contains($key, 'roles') => 'roles',
        str_contains($key, 'permissions') => 'permissions',
        str_contains($key, 'assignments') => 'assignments',
        str_contains($key, 'customers') => 'customers',
        str_contains($key, 'activities') => 'activities',
        str_contains($key, 'clock') => 'clock',
        str_contains($key, 'productivity') || str_contains($key, 'supervision') => 'analytics',
        default => 'module',
    };
    $inputId = 'permission-access-'.$permission->id.'-'.($editable ? 'editable' : 'preview');
@endphp

<div
    {{ $attributes }}
    x-data="{
        previewId: @js($key.'-'.$permission->id),
        previewOpen: false,
        previewPinned: false,
        previewStyle: '',
        positionPreview() {
            const bounds = this.$refs.previewTrigger.getBoundingClientRect();
            const width = Math.min(320, window.innerWidth - 24);
            let left = bounds.right + 12;
            if (left + width > window.innerWidth - 12) left = Math.max(12, bounds.left - width - 12);
            const top = Math.min(Math.max(12, bounds.top), Math.max(12, window.innerHeight - 230));
            this.previewStyle = `left: ${left}px; top: ${top}px; width: ${width}px;`;
        },
        showPreview(pin = false) {
            this.previewPinned = pin || this.previewPinned;
            this.previewOpen = true;
            this.$dispatch('permission-preview-open', this.previewId);
            this.$nextTick(() => this.positionPreview());
        },
        togglePreview() {
            if (this.previewPinned) {
                this.previewPinned = false;
                this.previewOpen = false;
                return;
            }
            this.showPreview(true);
        },
    }"
    x-ref="previewTrigger"
    @mouseenter="showPreview(false)"
    @mouseleave="if (! previewPinned) previewOpen = false"
    @keydown.escape="previewPinned = false; previewOpen = false"
    @permission-preview-open.window="if ($event.detail !== previewId) { previewPinned = false; previewOpen = false }"
    @scroll.window="if (previewOpen) positionPreview()"
    @resize.window="if (previewOpen) positionPreview()"
    class="adm-item adm-perm"
>
    @if ($editable)
        <input id="{{ $inputId }}" type="checkbox" value="{{ $permission->id }}" wire:model="permissionIds" class="adm-check">
    @else
        <input id="{{ $inputId }}" type="checkbox" class="adm-check" @checked($selected) disabled aria-label="{{ $selected ? 'Incluido' : 'Sin acceso' }}">
    @endif

    <label for="{{ $inputId }}" class="adm-item-text">
        <span class="adm-item-name" title="{{ $permission->name }}">{{ $permission->name }}</span>
        <span class="adm-item-desc">{{ $permission->description ?: $permission->key }}</span>
    </label>

    <button type="button" @click.stop="togglePreview()" :aria-expanded="previewOpen" class="adm-icon-btn focus:outline-none focus-visible:ring-1" aria-label="Vista previa de {{ $permission->name }}">
        <svg class="h-[18px] w-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z" /><circle cx="12" cy="12" r="2.5" stroke-width="1.8" /></svg>
    </button>

    <template x-teleport="body">
    <div x-cloak x-show="previewOpen" :style="previewStyle" class="fixed z-[10050] rounded-[18px] border border-zinc-300 bg-white p-[20px] shadow-[0_0_30px_rgba(15,23,42,.12)] grayscale" aria-label="Miniatura de {{ $permission->name }}">
        <div class="mb-2 flex items-center justify-between gap-2"><span class="text-[9px] font-bold uppercase tracking-[.12em] text-[#1A3A6B]">Vista previa</span><span class="h-1.5 w-12 rounded-full bg-[#D6E4F4]"></span></div>

        @if (in_array($visual, ['users', 'customers', 'roles'], true))
            <div class="mb-2 h-5 rounded-md border border-[#D7E2F0] bg-white px-2 text-[8px] leading-5 text-[#7890AF]">Buscar {{ $visual === 'roles' ? 'rol' : 'persona' }}...</div>
            <div class="space-y-1.5">
                @foreach ([['AM', 'ADMINISTRADOR'], ['CO', 'COORDINADOR'], ['AU', 'AUXILIAR']] as [$initials, $label])
                    <div class="flex items-center gap-2"><span class="flex h-5 w-5 items-center justify-center rounded-full bg-[#DCE9F8] text-[7px] font-bold text-[#1A3A6B]">{{ $initials }}</span><span class="h-1.5 flex-1 rounded-full bg-[#D8E4F2]"></span><span class="text-[8px] font-semibold text-[#55749D]">{{ $label }}</span></div>
                @endforeach
            </div>
        @elseif ($visual === 'organization')
            <div class="flex flex-col items-center"><span class="rounded-md bg-[#1A3A6B] px-3 py-1 text-[8px] font-semibold text-white">DIRECCIÓN</span><span class="h-3 w-px bg-[#9DB8D8]"></span><div class="flex items-start gap-5"><span class="rounded-md bg-[#DCE9F8] px-2 py-1 text-[8px] text-[#1A3A6B]">ÁREA 01</span><span class="rounded-md bg-[#DCE9F8] px-2 py-1 text-[8px] text-[#1A3A6B]">ÁREA 02</span></div></div>
        @elseif ($visual === 'assignments')
            <div class="flex items-center"><span class="flex h-8 w-8 items-center justify-center rounded-full bg-[#1A3A6B] text-[9px] font-bold text-white">11</span><span class="h-px flex-1 bg-[#AFC7E3]"></span><span class="flex h-5 w-5 items-center justify-center rounded-full border border-[#AFC7E3] bg-white text-[10px] text-[#1A3A6B]">↔</span><span class="h-px flex-1 bg-[#AFC7E3]"></span><span class="flex h-8 w-8 items-center justify-center rounded-full bg-[#DCE9F8] text-[9px] font-bold text-[#1A3A6B]">4</span></div>
        @elseif ($visual === 'permissions')
            <div class="grid grid-cols-2 gap-1.5">@foreach (['USUARIOS', 'CLIENTES', 'HORAS', 'REPORTES'] as $label)<span class="flex items-center gap-1.5 rounded-md bg-white px-2 py-1.5 text-[8px] font-semibold text-[#55749D]"><span class="flex h-3 w-3 items-center justify-center rounded bg-[#1A3A6B] text-[7px] text-white">✓</span>{{ $label }}</span>@endforeach</div>
        @elseif ($visual === 'activities')
            <div class="space-y-1.5 border-l border-[#9DB8D8] pl-3">@foreach (['CONTABILIDAD', 'DECLARACIONES', 'AUDITORÍA'] as $label)<div class="relative text-[8px] font-semibold text-[#55749D] before:absolute before:-left-[15px] before:top-1 before:h-1.5 before:w-1.5 before:rounded-full before:bg-[#4C78B2]">{{ $label }}</div>@endforeach</div>
        @elseif ($visual === 'clock')
            <div class="flex items-center justify-center gap-3"><span class="flex h-11 w-11 items-center justify-center rounded-full border-4 border-[#DCE9F8] text-[10px] font-bold text-[#1A3A6B]">08:42</span><div class="space-y-1.5"><span class="block h-2 w-20 rounded-full bg-[#1A3A6B]"></span><span class="block h-1.5 w-14 rounded-full bg-[#D6E4F4]"></span></div></div>
        @else
            <div class="flex h-14 items-end gap-2">@foreach ([45, 75, 55, 90, 68] as $height)<span class="flex-1 rounded-t bg-[#4C78B2]" style="height: {{ $height }}%"></span>@endforeach</div>
        @endif
    </div>
    </template>
</div>

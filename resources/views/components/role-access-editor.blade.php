@props([
    'permissions',
    'groups',
    'disabled' => false,
])

@php
    // Un solo lugar para los accesos del rol: el grupo es solo un punto de partida y cada apartado se marca o quita aquí mismo.
    $modules = $permissions->groupBy(fn ($permission) => $permission->module ?: 'General');
    $groupIds = $groups->mapWithKeys(fn ($group) => [
        (int) $group->id => $group->permissions->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
    ])->all();
@endphp

<div {{ $attributes->class(['adm-stack role-access']) }} data-locked="{{ $disabled ? '1' : '0' }}" x-data="{
        ids: $wire.entangle('permissionIds'),
        group: $wire.entangle('permissionGroupId'),
        groups: @js($groupIds),
        get locked() { return this.$root.dataset.locked === '1'; },
        allOpen: false,
        list() { return (this.ids || []).map(Number); },
        has(id) { return this.list().includes(id); },
        count(items) { const on = this.list(); return items.filter(id => on.includes(id)).length; },
        toggle(id) {
            if (this.locked) return;
            const on = this.list();
            this.ids = on.includes(id) ? on.filter(item => item !== id) : [...on, id];
            this.group = null;
        },
        toggleModule(items) {
            if (this.locked) return;
            const on = this.list();
            const full = items.every(id => on.includes(id));
            this.ids = full ? on.filter(id => ! items.includes(id)) : [...new Set([...on, ...items])];
            this.group = null;
        },
        pick(groupId) {
            if (this.locked) return;
            this.group = groupId;
            this.ids = [...(this.groups[groupId] || [])];
        }
    }">
    <section class="adm-block">
        <div class="adm-head">
            <h2 class="adm-title">Grupo de permisos</h2>
            <span class="adm-muted" x-text="list().length + (list().length === 1 ? ' acceso' : ' accesos')"></span>
        </div>
        <div class="adm-grid2">
            @forelse ($groups as $group)
                <button type="button" wire:key="role-access-group-{{ $group->id }}" @click="pick({{ (int) $group->id }})" @disabled($disabled)
                    :aria-pressed="Number(group) === {{ (int) $group->id }} ? 'true' : 'false'"
                    class="role-choice focus:outline-none focus:ring-0">
                    <span class="min-w-0 truncate" title="{{ $group->name }}">{{ $group->name }}</span>
                    <span class="role-choice-count" aria-label="{{ $group->permissions_count }} apartados">{{ $group->permissions_count }}</span>
                </button>
            @empty
                <p class="adm-empty-line">Todavía no hay grupos: marca los apartados abajo.</p>
            @endforelse
        </div>
        <p class="adm-help-line" x-show="! group && list().length" x-cloak>Personalizado: si cambias un grupo, este rol no cambia.</p>
        <x-input-error for="permissionGroupId" class="text-[15px]" />
    </section>

    <section class="adm-block">
        <div class="adm-head">
            <h2 class="adm-title">Accesos del rol</h2>
            <button type="button" class="adm-link" @click="allOpen = ! allOpen" x-text="allOpen ? 'Cerrar todo' : 'Abrir todo'">Abrir todo</button>
        </div>
        @forelse ($modules as $module => $modulePermissions)
            @php($moduleIds = $modulePermissions->pluck('id')->map(fn ($id) => (int) $id)->values()->all())
            <div class="adm-box role-mod" wire:key="role-access-module-{{ md5($module) }}" x-data="{ open: false, items: @js($moduleIds) }" x-effect="open = allOpen" :class="{ 'is-open': open }">
                <div class="role-mod-head">
                    <input type="checkbox" class="adm-check" @disabled($disabled)
                        :checked="count(items) === items.length"
                        x-effect="$el.indeterminate = count(items) > 0 && count(items) < items.length"
                        @change="toggleModule(items)"
                        aria-label="Todos los apartados de {{ $module }}">
                    <button type="button" class="role-mod-toggle focus:outline-none focus:ring-0" @click="open = ! open" :aria-expanded="open ? 'true' : 'false'">
                        <span class="role-mod-name">{{ $module }}</span>
                        <span class="role-mod-count" x-text="count(items) + ' de ' + items.length">0 de {{ count($moduleIds) }}</span>
                        <svg class="role-mod-chev" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m19 9-7 7-7-7" /></svg>
                    </button>
                </div>
                <div x-show="open" x-cloak class="role-mod-items">
                    @foreach ($modulePermissions as $permission)
                        <label class="adm-item role-mod-item" wire:key="role-access-item-{{ $permission->id }}">
                            <input type="checkbox" class="adm-check" @disabled($disabled) :checked="has({{ (int) $permission->id }})" @change="toggle({{ (int) $permission->id }})">
                            <span class="adm-item-text">
                                <span class="adm-item-name">{{ $permission->name }}</span>
                                @if ($permission->description)
                                    <span class="adm-item-desc">{{ $permission->description }}</span>
                                @endif
                            </span>
                        </label>
                    @endforeach
                </div>
            </div>
        @empty
            <p class="adm-empty-line">No hay apartados activos en el catálogo.</p>
        @endforelse
        <x-input-error for="permissionIds" class="text-[15px]" />
    </section>
</div>

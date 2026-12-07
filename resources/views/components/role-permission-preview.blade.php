@props([
    'permissions',
    'selectedIds' => [],
])

{{-- Solo lectura: qué apartados incluye el rol. Una caja por módulo con renglones planos. --}}
<div class="role-access-list adm-stack">
    @forelse ($permissions->groupBy(fn ($permission) => $permission->module ?: 'General') as $module => $modulePermissions)
        @php($includedCount = $modulePermissions->filter(fn ($permission) => in_array((int) $permission->id, $selectedIds, true))->count())
        <div class="adm-box">
            <p class="adm-box-title">{{ $module }} <span>{{ $includedCount }} de {{ $modulePermissions->count() }}</span></p>
            @foreach ($modulePermissions as $permission)
                @php($included = in_array((int) $permission->id, $selectedIds, true))
                <div wire:key="role-access-{{ $permission->id }}" class="adm-item">
                    <span class="adm-item-text">
                        <span class="adm-item-name" title="{{ $permission->name }}">{{ $permission->name }}</span>
                        @if ($permission->description)
                            <span class="adm-item-desc">{{ $permission->description }}</span>
                        @endif
                    </span>
                    <span @class(['adm-state', 'is-on' => $included])>{{ $included ? 'Incluido' : 'Sin acceso' }}</span>
                </div>
            @endforeach
        </div>
    @empty
        <p class="adm-empty-line">No hay permisos activos en el catálogo.</p>
    @endforelse
</div>

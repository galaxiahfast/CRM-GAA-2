@php
    $fieldsDisabled = in_array($activeTab, ['editar', 'eliminar'], true) && ! $selectedGroupId;
    $title = match ($activeTab) { 'editar' => 'Editar grupo de permisos', 'eliminar' => 'Eliminar grupo de permisos', default => 'Crear grupo de permisos' };
    $groupOptions = $groups->map(fn ($group) => [
        'id' => $group->id,
        'label' => mb_strtoupper($group->name),
        'meta' => $group->permissions_count.' APARTADOS · '.$group->roles_count.' ROLES',
    ]);
    $selectedGroup = $selectedGroupId ? $groups->firstWhere('id', $selectedGroupId) : null;
    $input = 'mt-[10px] block h-11 w-full rounded-lg border border-[#B7CEEA] bg-transparent px-3 text-[15px] text-[#102A52] shadow-none focus:border-[#B7CEEA] focus:outline-none focus:ring-0 disabled:cursor-not-allowed disabled:border-[#D5DDE8] disabled:bg-[#E8EBF0] disabled:text-[#98A4B3]';
@endphp

<div @class(['col-span-3 grid h-full grid-cols-3' => $cardActions])>
    @if ($cardActions)
        @foreach (['crear' => 'Crear', 'editar' => 'Editar', 'eliminar' => 'Eliminar'] as $tab => $label)
            <button type="button" wire:click="openModal('{{ $tab }}')" wire:loading.attr="disabled" wire:target="openModal" class="inline-flex items-center justify-center gap-2 rounded-lg px-2 text-[13px] font-semibold text-white focus:outline-none disabled:opacity-60">
                @if ($tab === 'crear')<span class="text-lg">+</span>@elseif ($tab === 'editar')<svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m15 5 4 4L8 20H4v-4L15 5z" /></svg>@else<svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5 7h14M9 7V4h6v3m-8 0 1 13h8l1-13" /></svg>@endif
                {{ $label }}
            </button>
        @endforeach
    @endif

    @if ($showModal)
        @teleport('body')
        <div>
            <x-administration-form-modal :tabs="[ ['label' => 'Editar', 'click' => 'setActiveTab(\'editar\')', 'active' => $activeTab === 'editar'], ['label' => 'Agregar', 'click' => 'setActiveTab(\'crear\')', 'active' => $activeTab === 'crear'], ['label' => 'Eliminar', 'click' => 'setActiveTab(\'eliminar\')', 'active' => $activeTab === 'eliminar'], ]" submit="save" cancel-action="closeModal" modal-id="permission-catalog-management" :title="$title" subtitle="Define grupos reutilizables y asígnalos después a los roles." :carousel-style="true">
                <x-slot name="icon"><x-feathericon-shield class="h-6 w-6" /></x-slot>
                <x-slot name="form">
                    <div class="adm-stack">
                        @if ($notice)<p class="role-notice">{{ $notice }}</p>@endif

                        @if (in_array($activeTab, ['editar', 'eliminar'], true))
                            <section class="adm-block">
                                <h2 class="adm-title">Seleccionar grupo de permisos</h2>
                                <x-administration-search-picker input-id="permission-group-picker" model="selectedGroupId" :selected="$selectedGroupId" :disabled="$lockedRecordId !== null" :items="$groupOptions" placeholder="Buscar grupo por nombre..." empty-message="No se encontraron grupos." placement="bottom" />
                                <x-input-error for="selectedGroupId" class="text-[15px]" />
                            </section>
                        @endif

                        <fieldset @class(['adm-block', 'is-off' => $fieldsDisabled]) @disabled($fieldsDisabled || $activeTab === 'eliminar')>
                            <h2 class="adm-title">Información del grupo</h2>
                            <div class="adm-field">
                                <label for="permission-group-name" class="adm-label">Nombre</label>
                                <input id="permission-group-name" wire:model.defer="name" class="adm-input" autocomplete="off">
                                <x-input-error for="name" class="text-[15px]" />
                            </div>
                            <div class="adm-field">
                                <label for="permission-group-description" class="adm-label">Descripción</label>
                                <textarea id="permission-group-description" wire:model.defer="description" rows="3" maxlength="255" class="adm-input"></textarea>
                                <x-input-error for="description" class="text-[15px]" />
                            </div>
                            @if ($activeTab === 'eliminar' && $selectedGroup)
                                <p class="adm-muted">{{ $selectedGroup->permissions_count }} {{ (int) $selectedGroup->permissions_count === 1 ? 'apartado' : 'apartados' }} · {{ $selectedGroup->roles_count }} {{ (int) $selectedGroup->roles_count === 1 ? 'rol asignado' : 'roles asignados' }}</p>
                            @endif
                        </fieldset>

                        <fieldset @class(['adm-block', 'is-off' => $fieldsDisabled]) @disabled($fieldsDisabled || $activeTab === 'eliminar')>
                            <div class="adm-head">
                                <h2 class="adm-title">Apartados incluidos</h2>
                                <span class="adm-muted">{{ count($permissionIds) }} {{ count($permissionIds) === 1 ? 'seleccionado' : 'seleccionados' }}</span>
                            </div>
                            @foreach ($availablePermissions->groupBy(fn ($permission) => $permission->module ?: 'General') as $module => $modulePermissions)
                                <div class="adm-box" wire:key="permission-module-{{ \Illuminate\Support\Str::slug($module) }}">
                                    <p class="adm-box-title">{{ $module }} <span>{{ $modulePermissions->count() }} {{ $modulePermissions->count() === 1 ? 'apartado' : 'apartados' }}</span></p>
                                    @foreach ($modulePermissions as $permission)
                                        <x-permission-access-card wire:key="permission-catalog-access-{{ $permission->id }}" :permission="$permission" :selected="in_array((int) $permission->id, $permissionIds, true)" :editable="$activeTab !== 'eliminar'" />
                                    @endforeach
                                </div>
                            @endforeach
                            <x-input-error for="permissionIds" class="text-[15px]" />
                        </fieldset>

                        @if ($activeTab === 'eliminar')
                            <section @class(['adm-block', 'is-off' => $fieldsDisabled])>
                                <h2 class="adm-title">Confirmación</h2>
                                <div class="adm-field">
                                    <label for="permission-group-delete-confirmation" class="adm-label">Escribe el nombre del grupo</label>
                                    <input id="permission-group-delete-confirmation" wire:model.defer="deleteConfirmation" class="adm-input" autocomplete="off" onpaste="return false" @disabled($fieldsDisabled || $selectedGroup?->is_system || ($selectedGroup?->roles_count ?? 0) > 0)>
                                    @if ($selectedGroup?->is_system)<p class="role-notice is-warning">Este grupo base está protegido.</p>@elseif (($selectedGroup?->roles_count ?? 0) > 0)<p class="role-notice is-warning">Primero debes desasignarlo de sus roles.</p>@endif
                                    <x-input-error for="deleteConfirmation" class="text-[15px]" />
                                </div>
                            </section>
                        @endif
                    </div>
                </x-slot>
                <x-slot name="actions"><button type="button" wire:click="closeModal" class="admin-btn admin-btn-secondary inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px]">Cancelar</button><button type="submit" wire:loading.attr="disabled" wire:target="save" class="inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] disabled:opacity-50 {{ $activeTab === 'eliminar' ? 'border border-red-600 bg-red-600/10 text-red-600' : 'admin-btn admin-btn-primary' }}" @disabled($fieldsDisabled || ($activeTab === 'eliminar' && ($selectedGroup?->is_system || ($selectedGroup?->roles_count ?? 0) > 0)))>{{ $activeTab === 'eliminar' ? 'Eliminar' : ($activeTab === 'editar' ? 'Actualizar' : 'Guardar') }}</button></x-slot>
                <x-slot name="overlay"><x-admin-impact-confirm :prompt="$impactPrompt" /></x-slot>
            </x-administration-form-modal>
        </div>
        @endteleport
    @endif
</div>

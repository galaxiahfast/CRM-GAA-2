@php
    $isDelete = $activeTab === 'delete';
    $isSystemRole = $selectedRole && in_array($selectedRole->role, ['Administrador', 'Coordinador', 'Contador', 'Auxiliar'], true);
    $hasAssignedUsers = (int) ($selectedRole?->users_count ?? 0) > 0;
    $canDelete = $selectedRole && ! $isSystemRole && ! $hasAssignedUsers;
    $roleOptions = $roles->map(fn ($listedRole) => [
        'id' => $listedRole->id,
        'label' => mb_strtoupper($listedRole->role),
        'meta' => (int) $listedRole->users_count.' usuarios',
    ]);
    $drawerTabs = $embedded ? [
        ['label' => 'Editar', 'click' => "setActiveTab('edit')", 'active' => ! $isDelete],
        ['label' => 'Agregar', 'click' => "\$parent.openRoleManagement('crear')", 'active' => false],
        ['label' => 'Eliminar', 'click' => "setActiveTab('delete')", 'active' => $isDelete],
    ] : [];
@endphp

<x-administration-panel-modal
    subtitle="Define los accesos de cada rol y a quién se asigna."
    :tabs="$drawerTabs"
    :title="$isDelete ? 'Eliminar rol' : 'Editar rol y asignar permisos'"
    modal-id="roles-management"
    cancel-action="cancel"
    :carousel-style="true"
>
    <x-slot name="icon">
        <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 0 0-5.36-1.86M17 20H7m10 0v-2a5 5 0 0 0-10 0v2M15 7a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" /></svg>
    </x-slot>

    <x-slot name="content">
        <div class="adm-stack">
            @if (session()->has('success'))
                <p class="role-notice">{{ session('success') }}</p>
            @endif
            @if (session()->has('error'))
                <p class="role-notice is-error">{{ session('error') }}</p>
            @endif

            <section class="adm-block">
                <h2 class="adm-title">Seleccionar rol</h2>
                <x-administration-search-picker input-id="role-management-picker" model="editingRoleId" :selected="$editingRoleId" :disabled="$lockedRoleId !== null" :items="$roleOptions" placeholder="Buscar rol por nombre..." empty-message="No se encontraron roles." placement="bottom" />
                <x-input-error for="editingRoleId" class="text-[15px]" />
            </section>

            @if (! $isDelete)
                <section @class(['adm-block', 'is-off' => ! $editingRoleId])>
                    <h2 class="adm-title">Información del rol</h2>
                    <div class="adm-grid2">
                        <div class="adm-field">
                            <label for="editing-role-name" class="adm-label">Nombre</label>
                            <input id="editing-role-name" wire:model.defer="editingRoleName" class="adm-input" maxlength="255" @disabled(! $editingRoleId || $isSystemRole)>
                            <x-input-error for="editingRoleName" class="text-[15px]" />
                        </div>
                        <div class="adm-field">
                            <label for="editing-role-description" class="adm-label">Descripción</label>
                            <input id="editing-role-description" wire:model.defer="editingRoleDescription" class="adm-input" maxlength="255" @disabled(! $editingRoleId)>
                            <x-input-error for="editingRoleDescription" class="text-[15px]" />
                        </div>
                    </div>
                </section>

                <x-role-access-editor :permissions="$availablePermissions" :groups="$permissionGroups" :disabled="! $editingRoleId" :class="$editingRoleId ? '' : 'is-off'" />
            @else
                @if ($selectedRole && $hasAssignedUsers)
                    <p class="role-notice is-warning">Traslada los usuarios a otro rol para poder eliminar «{{ $selectedRole->role }}».</p>
                @endif
                <section @class(['adm-block', 'is-off' => ! $selectedRole])>
                    <h2 class="adm-title">Verificación</h2>
                    <div class="adm-field">
                        <label for="delete-role-confirmation" class="adm-label">Escribe el nombre exacto del rol</label>
                        <input id="delete-role-confirmation" type="text" wire:model.defer="deleteConfirmationName" autocomplete="new-password" onpaste="return false" @disabled(! $canDelete) class="adm-input uppercase">
                        <x-input-error for="deleteConfirmationName" class="text-[15px]" />
                    </div>
                    <div class="adm-field">
                        <label for="delete-role-word" class="adm-label">Escribe ELIMINAR</label>
                        <input id="delete-role-word" type="text" wire:model.defer="deleteConfirmationWord" autocomplete="new-password" onpaste="return false" @disabled(! $canDelete) class="adm-input uppercase">
                        <x-input-error for="deleteConfirmationWord" class="text-[15px]" />
                    </div>
                </section>
            @endif

            @if ($selectedRole)
                @php
                    $destinationOptions = $roles->where('id', '!=', $selectedRole->id)->map(fn ($otherRole) => [
                        'id' => $otherRole->id,
                        'label' => mb_strtoupper($otherRole->role),
                        'meta' => (int) $otherRole->users_count.' usuarios',
                    ])->values();
                @endphp
                {{-- Buscar a una persona en las dos listas a la vez: así es fácil ver quién tiene este rol y moverla o asignarla. --}}
                <section class="adm-block" x-data="{
                        q: '',
                        norm(value) { return String(value ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('es'); },
                        shows(text) { const term = this.norm(this.q).trim(); return term === '' || this.norm(text).includes(term); },
                        matching(list) { return [...this.$root.querySelectorAll(`[data-role-list='${list}'] [data-search]`)].filter(el => this.shows(el.dataset.search)); },
                        tally: { assigned: {{ $assignedUsers->count() }}, others: {{ $otherUsers->count() }} },
                        recount() { this.$nextTick(() => { this.tally = { assigned: this.matching('assigned').length, others: this.matching('others').length }; }); },
                        get allPicked() { const ids = this.matching('assigned').map(el => Number(el.dataset.id)); const picked = ($wire.selectedUserIds || []).map(Number); return ids.length > 0 && ids.every(id => picked.includes(id)); },
                        pickAll() { const ids = this.matching('assigned').map(el => Number(el.dataset.id)); const picked = ($wire.selectedUserIds || []).map(Number); $wire.selectedUserIds = this.allPicked ? picked.filter(id => ! ids.includes(id)) : [...new Set([...picked, ...ids])]; }
                    }" x-effect="q; recount()">
                    <div class="adm-head">
                        <h2 class="adm-title">Usuarios del rol</h2>
                        <span class="adm-muted">{{ $assignedUsers->count() }} {{ $assignedUsers->count() === 1 ? 'asignado' : 'asignados' }}</span>
                    </div>
                    <div class="adm-field">
                        <label for="role-people-search" class="sr-only">Buscar persona</label>
                        <input id="role-people-search" type="search" x-model="q" autocomplete="off" placeholder="Buscar persona por nombre o correo..." class="adm-input">
                    </div>

                    <div class="adm-box" data-role-list="assigned">
                        <p class="adm-box-title">Asignados
                            @if ($assignedUsers->isNotEmpty())
                                <button type="button" class="adm-link" @click="pickAll()" x-text="allPicked ? 'Quitar selección' : 'Elegir todos'">Elegir todos</button>
                            @else
                                <span>0</span>
                            @endif
                        </p>
                        @if ($assignedUsers->isEmpty())
                            <p class="adm-empty-line">Sin usuarios asignados.</p>
                        @else
                            <div class="adm-list" x-data="backupOverlayScroll()" x-effect="q; $nextTick(() => update())">
                                <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar adm-list-scroll">
                                    @foreach ($assignedUsers as $user)
                                        @php($userName = trim($user->name.' '.$user->last_name))
                                        <div class="adm-item" wire:key="role-assigned-{{ $user->id }}" data-id="{{ $user->id }}" data-search="{{ $userName }} {{ $user->email }}" x-show="shows($el.dataset.search)">
                                            <input id="role-assigned-{{ $user->id }}" type="checkbox" value="{{ $user->id }}" wire:model="selectedUserIds" class="adm-check">
                                            <label for="role-assigned-{{ $user->id }}" class="adm-item-text" title="{{ $userName }} · {{ $user->email }}">
                                                <span class="adm-item-name adm-clip">{{ $userName }}</span>
                                                <span class="adm-item-desc adm-clip">{{ mb_strtolower((string) $user->email) }}</span>
                                            </label>
                                        </div>
                                    @endforeach
                                    <p class="adm-empty-line" x-show="q && tally.assigned === 0" x-cloak>Nadie con este rol coincide con la búsqueda.</p>
                                </div>
                                <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                            </div>
                            <div class="adm-move">
                                <div>
                                    <label for="role-destination" class="sr-only">Mover los elegidos a otro rol</label>
                                    <x-administration-search-picker input-id="role-destination" model="destinationRoleId" :selected="$destinationRoleId" :items="$destinationOptions" placeholder="Mover los elegidos a..." empty-message="No se encontraron roles." />
                                </div>
                                <button type="button" wire:click="moveSelectedUsers" wire:loading.attr="disabled" wire:target="moveSelectedUsers" class="adm-btn focus:outline-none focus:ring-0">Mover</button>
                            </div>
                            <x-input-error for="destinationRoleId" class="text-[15px]" />
                            <x-input-error for="selectedUserIds" class="text-[15px]" />
                        @endif
                    </div>

                    <div class="adm-box" data-role-list="others">
                        <p class="adm-box-title">Sin este rol <span x-text="q ? tally.others + ' de {{ $otherUsers->count() }}' : '{{ $otherUsers->count() }}'">{{ $otherUsers->count() }}</span></p>
                        @if ($otherUsers->isEmpty())
                            <p class="adm-empty-line">Todos tienen este rol.</p>
                        @else
                            <div class="adm-list" x-data="backupOverlayScroll()" x-effect="q; $nextTick(() => update())">
                                <div x-ref="scroller" @scroll="update()" @mouseenter="update()" class="administration-form-scrollbar adm-list-scroll">
                                    @foreach ($otherUsers as $user)
                                        @php($userName = trim($user->name.' '.$user->last_name))
                                        <div class="adm-item" wire:key="role-other-{{ $user->id }}" data-id="{{ $user->id }}" data-search="{{ $userName }} {{ $user->email }} {{ $user->role?->role }}" x-show="shows($el.dataset.search)">
                                            <span class="adm-item-text" title="{{ $userName }} · {{ $user->email }}">
                                                <span class="adm-item-name adm-clip">{{ $userName }}</span>
                                                <span class="adm-item-desc adm-clip">{{ $user->role?->role ? $user->role->role.' · ' : '' }}{{ mb_strtolower((string) $user->email) }}</span>
                                            </span>
                                            <button type="button" wire:click="assignUser({{ $user->id }})" wire:loading.attr="disabled" wire:target="assignUser({{ $user->id }})" class="adm-link focus:outline-none focus-visible:ring-1">Asignar</button>
                                        </div>
                                    @endforeach
                                    <p class="adm-empty-line" x-show="q && tally.others === 0" x-cloak>Nadie más coincide con la búsqueda.</p>
                                </div>
                                <span x-show="visible" x-cloak class="administration-form-thumb" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                            </div>
                        @endif
                    </div>
                </section>
            @endif
        </div>
    </x-slot>

    <x-slot name="actions">
        <button type="button" wire:click="cancel" class="admin-btn admin-btn-secondary inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] focus:outline-none focus:ring-0">Cancelar</button>
        @if ($isDelete)
            <button type="button" wire:click="deleteRole({{ $editingRoleId ?: 0 }})" wire:confirm="¿Confirmas que deseas eliminar este rol?" wire:loading.attr="disabled" wire:target="deleteRole" @disabled(! $canDelete)
                class="inline-flex min-w-28 items-center justify-center rounded-xl border border-red-600 bg-red-600/10 px-[20px] py-[15px] text-[15px] text-red-600 disabled:cursor-not-allowed disabled:opacity-50">Eliminar</button>
        @else
            <button type="button" wire:click="saveEditedRole" wire:loading.attr="disabled" wire:target="saveEditedRole" @disabled(! $editingRoleId)
                class="admin-btn admin-btn-primary inline-flex min-w-28 items-center justify-center rounded-xl px-[20px] py-[15px] text-[15px] disabled:cursor-not-allowed disabled:opacity-50">Guardar cambios</button>
        @endif
    </x-slot>

    <x-slot name="overlay"><x-admin-impact-confirm :prompt="$impactPrompt" /></x-slot>
</x-administration-panel-modal>

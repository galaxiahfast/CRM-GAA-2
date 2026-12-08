@php
    $initialCatalog = array_key_first($organizationDirectory);
@endphp

<section
    wire:key="administration-organization-directory"
    x-data="{
        catalogs: @js($organizationDirectory),
        selectedCatalog: sessionStorage.getItem('administration-directory-catalog') || @js($initialCatalog),
        expandedItem: null,
        query: '',
        filter: 'all',
        page: 0,
        // Como en Panel General: columnas de 240px como mínimo y tres renglones por página
        columns: 4,
        get perPage() { return this.columns * 4; },
        nouns: { users: 'usuario', roles: 'rol', positions: 'puesto', areas: 'área', permissions: 'grupo de permisos', customers: 'cliente', assignments: 'asignación', activities: 'actividad' },
        plurals: { users: 'usuarios', roles: 'roles', positions: 'puestos', areas: 'áreas', permissions: 'grupos', customers: 'clientes', assignments: 'asignaciones', activities: 'actividades' },
        get countLabel() {
            const total = this.filteredItems.length;
            const one = this.selectedCatalog === 'permissions' ? 'grupo' : this.nouns[this.selectedCatalog];

            return total + ' ' + (total === 1 ? one : this.plurals[this.selectedCatalog]);
        },
        get pages() {
            return Math.max(1, Math.ceil(this.filteredItems.length / this.perPage));
        },
        get pageItems() {
            return this.filteredItems.slice(this.page * this.perPage, (this.page + 1) * this.perPage);
        },
        @include('livewire.time-control.admin.partials.people-page-list')
        value(item, source) {
            return item.details.find((detail) => detail.label === source)?.value || '—';
        },
        // «CONTABILIDAD MÉRIDA» → «Contabilidad Mérida»
        nice(text) {
            return String(text ?? '').toLocaleLowerCase('es').replace(/(^|\s|\()(\p{L})/gu, (all, before, letter) => before + letter.toLocaleUpperCase('es'));
        },
        plural(total, one, many) {
            return total + ' ' + (Number(total) === 1 ? one : many);
        },
        // Cuánto del registro está lleno (para el aro)
        completeness(values) {
            const missing = /^(SIN |—|0$|ACTIVIDAD OPERATIVA$)/;

            return Math.round(values.filter((value) => value && ! missing.test(value)).length * 100 / values.length);
        },
        // Qué parte del total representa un conteo
        share(count, total) {
            return total > 0 ? Math.min(100, Math.round(Number(count) * 100 / total)) : 0;
        },
        // Aro de la tarjeta (porcentaje y centro) y los datos que se recorren con las flechas
        card(item) {
            const v = (source) => this.value(item, source);
            const users = this.catalogs.users?.items.length ?? 0;
            const quality = (percent, center, texts) => ({ percent, center, color: percent < 30 ? 'red' : percent < 50 ? 'orange' : percent < 80 ? '#eab308' : percent < 100 ? '#32CD32' : 'green', texts });
            const count = (total, base, texts) => ({ percent: this.share(total, base), center: total, color: 'green', texts });

            switch (this.selectedCatalog) {
                case 'users': {
                    const percent = this.completeness([v('Rol'), v('Puesto'), v('Área'), v('Reloj')]);

                    return quality(percent, null, ['Perfil ' + percent + '% completo', 'Puesto: ' + this.nice(v('Puesto')), 'Área: ' + this.nice(v('Área')), 'Rol: ' + this.nice(v('Rol')), 'Reloj: ' + v('Reloj')]);
                }
                case 'customers': {
                    const percent = this.completeness([item.subtitle, v('RFC'), v('Teléfono'), v('Responsables'), v('Servicios')]);

                    return quality(percent, this.initials(item.title), ['Datos ' + percent + '% completos', this.plural(v('Servicios'), 'servicio', 'servicios'), 'Responsable: ' + this.nice(v('Responsables')), 'Teléfono: ' + this.nice(v('Teléfono'))]);
                }
                case 'assignments': {
                    const percent = this.completeness([v('Responsables'), v('Auxiliares'), v('Servicios')]);

                    return quality(percent, this.initials(item.title), ['Asignación ' + percent + '% completa', 'Responsable: ' + this.nice(v('Responsables')), 'Auxiliar: ' + this.nice(v('Auxiliares')), this.plural(v('Servicios'), 'servicio', 'servicios')]);
                }
                case 'activities': {
                    const percent = this.completeness([v('Categoría'), v('Clave'), item.subtitle]);

                    return quality(percent, this.initials(item.title), ['Datos ' + percent + '% completos', this.nice(v('Categoría')), 'Clave: ' + v('Clave')]);
                }
                case 'roles':
                    return count(v('Usuarios'), users, [this.plural(v('Usuarios'), 'usuario', 'usuarios'), 'Grupo: ' + this.nice(v('Grupo de permisos')), 'Perfil: ' + this.nice(v('Perfil'))]);
                case 'positions':
                    return count(v('Colaboradores activos'), users, [this.plural(v('Colaboradores activos'), 'colaborador', 'colaboradores'), this.nice(v('Modalidad'))]);
                case 'areas':
                    return count(v('Colaboradores activos'), users, [this.plural(v('Colaboradores activos'), 'colaborador', 'colaboradores'), this.plural(v('Relaciones'), 'relación', 'relaciones')]);
                default: {
                    const most = Math.max(...this.activeCatalog.items.map((other) => Number(this.value(other, 'Permisos')) || 0));

                    return count(v('Permisos'), most, [this.plural(v('Permisos'), 'permiso', 'permisos'), this.plural(v('Roles vinculados'), 'rol vinculado', 'roles vinculados'), this.nice(v('Tipo'))]);
                }
            }
        },
        cardSubtitle(item) {
            return this.selectedCatalog === 'customers' ? this.value(item, 'RFC') : item.subtitle;
        },
        openLabel() {
            const noun = this.selectedCatalog === 'permissions' ? 'grupo' : this.nouns[this.selectedCatalog];

            return (['users', 'customers'].includes(this.selectedCatalog) ? 'Ver ' : 'Editar ') + noun;
        },
        roleUserQuery: '',
        assignedRoleUserIds: [],
        availableRoleUserIds: [],
        destinationRoleId: null,
        roleAssignmentBusy: false,
        roleAssignmentStatus: '',
        roleAssignmentError: false,
        currentUserId: @js((int) auth()->id()),
        init() {
            if (!this.catalogs[this.selectedCatalog]) {
                this.selectedCatalog = @js($initialCatalog);
            }
            sessionStorage.setItem('administration-directory-catalog', this.selectedCatalog);
            this.$watch('query', () => this.page = 0);
            this.$watch('filter', () => this.page = 0);
        },
        normalize(value) {
            return String(value ?? '')
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLocaleLowerCase();
        },
        selectCatalog(catalog) {
            this.selectedCatalog = catalog;
            sessionStorage.setItem('administration-directory-catalog', catalog);
            this.expandedItem = null;
            this.query = '';
            this.filter = 'all';
            this.page = 0;
            this.resetRoleAssignment();
        },
        toggleItem(item) {
            if (this.selectedCatalog === 'users') {
                this.expandedItem = null;
                return;
            }
            this.expandedItem = this.expandedItem === item.id ? null : item.id;
            this.resetRoleAssignment();
        },
        resetRoleAssignment() {
            this.roleUserQuery = '';
            this.assignedRoleUserIds = [];
            this.availableRoleUserIds = [];
            this.destinationRoleId = null;
            this.roleAssignmentStatus = '';
            this.roleAssignmentError = false;
        },
        filteredRoleUsers(users) {
            const term = this.normalize(this.roleUserQuery.trim());
            if (!term) return users ?? [];
            return (users ?? []).filter((user) => this.normalize(`${user.title} ${user.email} ${user.current_role}`).includes(term));
        },
        otherRoles(item) {
            return (this.catalogs.roles?.items ?? []).filter((role) => role.id !== item.id);
        },
        async assignRoleUsers(item) {
            if (this.availableRoleUserIds.length === 0) {
                this.roleAssignmentError = true;
                this.roleAssignmentStatus = 'Selecciona al menos un usuario disponible.';
                return;
            }

            this.roleAssignmentBusy = true;
            this.roleAssignmentStatus = '';
            try {
                const catalog = await this.$wire.assignDirectoryRoleUsers(item.id, this.availableRoleUserIds);
                this.catalogs = { ...this.catalogs, roles: catalog };
                this.availableRoleUserIds = [];
                this.roleAssignmentError = false;
                this.roleAssignmentStatus = 'Usuarios asignados correctamente.';
                this.expandedItem = item.id;
            } catch (error) {
                this.roleAssignmentError = true;
                this.roleAssignmentStatus = 'No se pudieron asignar los usuarios seleccionados.';
            } finally {
                this.roleAssignmentBusy = false;
            }
        },
        async moveRoleUsers(item) {
            if (this.assignedRoleUserIds.length === 0 || !this.destinationRoleId) {
                this.roleAssignmentError = true;
                this.roleAssignmentStatus = 'Selecciona usuarios y el rol al que se moverán.';
                return;
            }

            this.roleAssignmentBusy = true;
            this.roleAssignmentStatus = '';
            try {
                const catalog = await this.$wire.moveDirectoryRoleUsers(item.id, this.assignedRoleUserIds, Number(this.destinationRoleId));
                this.catalogs = { ...this.catalogs, roles: catalog };
                this.assignedRoleUserIds = [];
                this.destinationRoleId = null;
                this.roleAssignmentError = false;
                this.roleAssignmentStatus = 'Usuarios cambiados de rol correctamente.';
                this.expandedItem = item.id;
            } catch (error) {
                this.roleAssignmentError = true;
                this.roleAssignmentStatus = 'No se pudieron cambiar los usuarios de rol.';
            } finally {
                this.roleAssignmentBusy = false;
            }
        },
        manage(action, item = null) {
            const recordId = item?.id ?? null;
            const methods = { users: 'openUserManagement', roles: 'openRoleManagement', positions: 'openJobPositionModal', areas: 'openPhysicalAreaModal', permissions: 'openPermissionsModal', customers: 'openCustomerManagement', assignments: 'openAssignmentModal', activities: 'openActivityManagement' };
            const method = methods[this.selectedCatalog];
            if (! method) return;
            this.openGhost();
            Promise.resolve(this.$wire[method](action, recordId)).finally(() => {
                requestAnimationFrame(() => requestAnimationFrame(() => { if (! this.drawerOpen()) this.closeGhost(); }));
            });
        },
        // Panel vacío que se desliza en cuanto se hace clic; el de verdad lo reemplaza sin volver a animarse
        ghost: false,
        ghostWatcher: null,
        drawerOpen() {
            return [...document.querySelectorAll('[data-administration-modal]')].some((modal) => modal.getClientRects().length > 0);
        },
        openGhost() {
            this.ghost = true;
            document.documentElement.dataset.admInstant = '1';
            document.documentElement.dataset.admOpening = '1';
            this.ghostWatcher?.disconnect();
            this.ghostWatcher = new MutationObserver(() => {
                if (this.ghost && this.drawerOpen()) {
                    this.ghost = false;
                    setTimeout(() => delete document.documentElement.dataset.admOpening, 400);
                }
                if (! this.ghost && ! document.querySelector('[data-administration-modal]')) this.closeGhost();
            });
            this.ghostWatcher.observe(document.body, { childList: true, subtree: true });
        },
        closeGhost() {
            this.ghost = false;
            this.ghostWatcher?.disconnect();
            this.ghostWatcher = null;
            delete document.documentElement.dataset.admInstant;
            delete document.documentElement.dataset.admOpening;
        },
        get activeCatalog() {
            return this.catalogs[this.selectedCatalog] ?? { label: '', description: '', items: [] };
        },
        // Filtro de la sección: completos o incompletos donde el aro mide qué tan lleno está el registro; con o sin gente donde cuenta personas
        get filterOptions() {
            if (['users', 'customers', 'assignments', 'activities'].includes(this.selectedCatalog)) {
                return [['all', 'Todos'], ['complete', 'Completos'], ['incomplete', 'Incompletos']];
            }
            const who = { roles: 'usuarios', permissions: 'permisos' }[this.selectedCatalog] ?? 'colaboradores';

            return [['all', 'Todos'], ['with', 'Con ' + who], ['without', 'Sin ' + who]];
        },
        get filterLabel() {
            return (this.filterOptions.find((option) => option[0] === this.filter) ?? this.filterOptions[0])[1];
        },
        matchesFilter(item) {
            if (this.filter === 'all') return true;
            const info = this.card(item);
            if (this.filter === 'complete') return info.percent >= 100;
            if (this.filter === 'incomplete') return info.percent < 100;

            return this.filter === 'with' ? Number(info.center) > 0 : ! (Number(info.center) > 0);
        },
        get filteredItems() {
            const term = this.normalize(this.query.trim());
            const items = this.filter === 'all' ? this.activeCatalog.items : this.activeCatalog.items.filter((item) => this.matchesFilter(item));
            if (!term) return items;

            return items.filter((item) => this.normalize([
                item.title,
                item.subtitle,
                ...item.details.map((detail) => `${detail.label} ${detail.value}`),
            ].join(' ')).includes(term));
        },
        initials(name) {
            const words = String(name ?? '').trim().split(/\s+/).filter(Boolean);
            return words.slice(0, 2).map((word) => word.charAt(0)).join('') || '?';
        },
    }"
    data-attendance-admin
    data-admin-directory
    class="flex w-full min-w-0 flex-col gap-[50px]"
    aria-label="Directorio de administración"
>
    {{-- Título y secciones --}}
    <section class="dash-hero">
        <div class="min-w-0">
            <h1 class="dash-title">Administración</h1>
            <p class="dash-sub">Colaboradores, roles, permisos y estructura organizacional · <a href="{{ route('section.guide', 'administracion') }}" title="Descargar la guía de Administración en PDF" class="dash-link focus:outline-none focus:ring-0">Descargar guía PDF</a></p>
        </div>
        <div class="adm-hero-actions">
            <nav class="adm-sections" aria-label="Secciones administrativas" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                <button type="button" @click="open = ! open" :aria-expanded="open" aria-haspopup="listbox" class="dash-chip adm-section-btn focus:outline-none focus:ring-0">
                    <span class="adm-clip" x-text="activeCatalog.label">{{ $organizationDirectory[$initialCatalog]['label'] ?? '' }}</span>
                    <svg class="h-[15px] w-[15px] shrink-0 transition-transform duration-150" :class="{ 'rotate-180': open }" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6" /></svg>
                </button>
                <div x-show="open" x-cloak x-transition.opacity.duration.150ms class="attn-filter-menu adm-section-menu" role="listbox" aria-label="Sección">
                    @foreach ($organizationDirectory as $catalogKey => $catalog)
                        <button type="button" role="option" :aria-selected="selectedCatalog === @js($catalogKey)" @click="selectCatalog(@js($catalogKey)); open = false" class="attn-filter-option focus:outline-none focus:ring-0">
                            <span>{{ $catalog['label'] }}</span>
                            <svg x-show="selectedCatalog === @js($catalogKey)" x-cloak class="h-[15px] w-[15px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg>
                        </button>
                    @endforeach
                </div>
            </nav>
        </div>
    </section>

    <div class="adm-layout">
    <section class="min-w-0">
        <div class="dash-head dash-head-wrap">
            <div class="min-w-0">
                <h2 class="dash-h2" x-text="activeCatalog.label"></h2>
                <p class="dash-muted" x-text="activeCatalog.description"></p>
            </div>
            <div class="dash-meta">
                <span class="dash-chip adm-count" aria-live="polite" x-text="countLabel"></span>
                <button type="button" @click="manage('crear')" class="dash-chip is-on adm-add focus:outline-none focus:ring-0">
                    <x-hugeicons-add-01 class="h-[15px] w-[15px]" aria-hidden="true" />
                    <span x-text="'Agregar ' + (nouns[selectedCatalog] ?? '')"></span>
                </button>
            </div>
        </div>

        <div class="flex flex-col gap-[20px]">
            {{-- Buscador y filtro (el total y Agregar van junto al título de la sección) --}}
            <div class="dash-meta adm-tools" :style="'--cols:' + columns" aria-label="Acciones de la sección">
                <label class="adm-search relative block">
                    <span class="sr-only">Buscar en la sección</span>
                    <svg class="pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2 text-[var(--dash-muted)]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                    <input type="search" x-model.debounce.120ms="query" autocomplete="off" placeholder="Buscar..." :aria-label="'Buscar en ' + activeCatalog.label.toLocaleLowerCase()" class="dash-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                </label>
                <div class="adm-filter" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <button type="button" @click="open = ! open" :aria-expanded="open" aria-haspopup="listbox" :class="{ 'is-filtered': filter !== 'all' }" class="dash-chip adm-filter-btn focus:outline-none focus:ring-0">
                        <svg class="h-[15px] w-[15px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6h16M7 12h10m-7 6h4" /></svg>
                        <span class="adm-clip" x-text="filterLabel">Todos</span>
                        <svg class="ml-auto h-[15px] w-[15px] shrink-0 transition-transform duration-150" :class="{ 'rotate-180': open }" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6" /></svg>
                    </button>
                    <div x-show="open" x-cloak x-transition.opacity.duration.150ms class="attn-filter-menu adm-filter-menu" role="listbox" aria-label="Filtro">
                        <template x-for="option in filterOptions" :key="selectedCatalog + option[0]">
                            <button type="button" role="option" :aria-selected="filter === option[0]" @click="filter = option[0]; open = false" class="attn-filter-option focus:outline-none focus:ring-0">
                                <span x-text="option[1]"></span>
                                <svg x-show="filter === option[0]" x-cloak class="h-[15px] w-[15px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            {{-- Tarjetas como las de clientes de Panel General: aro que se llena, flechas para recorrer los datos, nombre y enlace verde --}}
            <div class="adm-cards-box" x-init="new ResizeObserver(() => { columns = Math.max(1, Math.floor(($el.clientWidth + 20) / 240)); if (page > pages - 1) page = pages - 1; }).observe($el)">
                <ul class="adm-cards" :style="'--cols:' + columns" :aria-label="activeCatalog.label">
                    <template x-for="(item, index) in pageItems" :key="selectedCatalog + '-' + item.id">
                        <li class="adm-card" :style="'--d:' + (index * 40)" x-data="{
                            slide: 0,
                            grow: 0,
                            frame: null,
                            get info() { return this.card(this.item) },
                            // Como el aro de Panel General: se llena poco a poco y el número sube al mismo tiempo
                            init() {
                                const percent = this.info.percent;
                                if (! percent) { this.grow = 1; return; }
                                const duration = 800 + percent * 16;
                                const begin = performance.now() + 150 + index * 40;
                                const step = (now) => {
                                    const progress = Math.max(0, Math.min(1, (now - begin) / duration));
                                    this.grow = 1 - Math.pow(1 - progress, 3);
                                    this.frame = progress < 1 ? requestAnimationFrame(step) : null;
                                };
                                this.frame = requestAnimationFrame(step);
                            },
                            destroy() { if (this.frame) cancelAnimationFrame(this.frame); },
                            get center() { return typeof this.info.center === 'number' || /^\d+$/.test(String(this.info.center ?? '')) ? Math.round(Number(this.info.center) * this.grow) : this.info.center; },
                            get slideText() {
                                const text = this.info.texts[this.slide];
                                if (this.slide !== 0) return text;
                                const percent = this.info.percent;
                                return text.includes(percent + '%') ? text.replace(percent + '%', Math.round(percent * this.grow) + '%') : text.replace(/^\d+/, (n) => Math.round(Number(n) * this.grow));
                            },
                        }" @click="manage('editar', item)">
                            <div class="adm-visual">
                                <div class="adm-ring" :class="{ 'is-zero': info.percent === 0 }">
                                    <svg viewBox="0 0 100 100" aria-hidden="true">
                                        <circle class="adm-ring-track" cx="50" cy="50" r="46" />
                                        <circle class="adm-ring-fill" cx="50" cy="50" r="46" :stroke="info.color" :style="'stroke-dashoffset:' + (289 * (1 - info.percent * grow / 100)) + '; opacity:' + (info.percent * grow > 0.5 ? 1 : 0)" />
                                    </svg>
                                    <template x-if="item.avatar">
                                        <img :src="item.avatar" alt="" class="adm-ring-photo" loading="lazy">
                                    </template>
                                    <template x-if="! item.avatar">
                                        <span class="adm-ring-text" x-text="center"></span>
                                    </template>
                                </div>
                                <span class="adm-clip adm-sub adm-slide" :title="info.texts[slide]" x-text="slideText"></span>
                                <button type="button" @click.stop="slide = (slide + info.texts.length - 1) % info.texts.length" :aria-label="'Dato anterior de ' + item.title" class="adm-arrow is-prev focus:outline-none focus-visible:ring-1">
                                    <svg width="9" height="16" viewBox="0 0 9 16" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 1 1 8l7 7" /></svg>
                                </button>
                                <button type="button" @click.stop="slide = (slide + 1) % info.texts.length" :aria-label="'Dato siguiente de ' + item.title" class="adm-arrow is-next focus:outline-none focus-visible:ring-1">
                                    <svg width="9" height="16" viewBox="0 0 9 16" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m1 1 7 7-7 7" /></svg>
                                </button>
                            </div>
                            <div class="adm-card-text">
                                <span class="adm-clip adm-name" :title="item.title" x-text="item.title"></span>
                                <span class="adm-clip adm-sub" :title="cardSubtitle(item)" x-text="cardSubtitle(item)"></span>
                            </div>
                            <div class="adm-card-foot">
                                <button type="button" @click.stop="manage('editar', item)" :aria-label="'Editar ' + item.title" class="adm-open focus:outline-none focus-visible:ring-1" x-text="openLabel()"></button>
                            </div>
                        </li>
                    </template>
                </ul>
                <p x-show="filteredItems.length === 0" x-cloak class="adm-empty">No encontramos registros. Prueba con otro nombre o dato.</p>
            </div>

            @include('livewire.time-control.admin.partials.people-pager', ['pagerLabel' => 'Páginas de la sección'])
        </div>
    </section>
    {{-- Los apartados a la derecha, como «En línea ahora» de Inicio (en pantallas angostas se usa la lista de arriba) --}}
    @php($sectionIcons = ['users' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m7-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8m13 10v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75', 'roles' => 'M12 3 5 6v5c0 4.4 2.8 8.3 7 10 4.2-1.7 7-5.6 7-10V6l-7-3Zm-3 8 2 2 4-4', 'positions' => 'M9 7V5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2m-11 0h16a1 1 0 0 1 1 1v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a1 1 0 0 1 1-1Zm-1 6h18', 'areas' => 'M4 21V8l8-4 8 4v13M8 12h.01M12 12h.01M16 12h.01M8 16h.01M12 16h.01M16 16h.01', 'permissions' => 'M7 11V8a5 5 0 0 1 10 0v3m-9 0h8a2 2 0 0 1 2 2v7H6v-7a2 2 0 0 1 2-2Z', 'customers' => 'M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2m7.5-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8M18 8v6m3-3h-6', 'assignments' => 'M7 7h10M7 17h10M5 5a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm14 10a2 2 0 1 0 0 4 2 2 0 0 0 0-4', 'activities' => 'M9 5h6m-7-2h8a2 2 0 0 1 2 2v16H6V5a2 2 0 0 1 2-2Zm1 7h6m-6 4h6m-6 4h4'])
    <aside class="adm-side" aria-label="Apartados de administración">
        <div class="dash-head adm-side-head">
            <div class="min-w-0">
                <h2 class="dash-h2">Apartados</h2>
                <p class="dash-muted">Elige qué quieres administrar.</p>
            </div>
            <div class="dash-meta">
                <span class="dash-chip adm-count">{{ count($organizationDirectory) }} apartados</span>
            </div>
        </div>
        <nav class="adm-side-list">
            @foreach ($organizationDirectory as $catalogKey => $catalog)
                <button type="button" @click="selectCatalog(@js($catalogKey))" :class="{ 'is-on': selectedCatalog === @js($catalogKey) }" :aria-current="selectedCatalog === @js($catalogKey) ? 'page' : null" class="adm-side-row focus:outline-none focus-visible:ring-1" style="--i: {{ $loop->index }}">
                    <span class="adm-side-icon" aria-hidden="true">
                        <svg class="h-[20px] w-[20px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="{{ $sectionIcons[$catalogKey] ?? 'M4 4h6v6H4V4Zm10 0h6v6h-6V4ZM4 14h6v6H4v-6Zm10 0h6v6h-6v-6Z' }}" /></svg>
                    </span>
                    <span class="adm-side-text">
                        <span class="adm-side-name">{{ $catalog['label'] }}</span>
                        <span class="adm-side-meta adm-side-clip" title="{{ $catalog['description'] ?? '' }}">{{ $catalog['description'] ?? '' }}</span>
                        <span class="adm-side-meta" x-text="plural(catalogs[@js($catalogKey)]?.items.length ?? 0, @js($catalogKey) === 'permissions' ? 'grupo' : nouns[@js($catalogKey)], plurals[@js($catalogKey)])"></span>
                    </span>
                </button>
            @endforeach
        </nav>
    </aside>
    </div>

    {{-- Mientras llega el panel de verdad, este ya está a la vista: no se siente la espera --}}
    <template x-teleport="body">
        <div x-show="ghost" x-cloak class="adm-ghost" aria-hidden="true">
            <div class="adm-ghost-panel">
                <div class="adm-ghost-head"><span style="width: 45%"></span><span class="is-soft" style="width: 70%"></span></div>
                <div class="adm-ghost-tabs"><span></span><span></span><span></span></div>
                <div class="adm-ghost-sheet">
                    <span style="width: 35%"></span><span class="is-field"></span>
                    <span style="width: 30%"></span><span class="is-field"></span>
                    <span style="width: 40%"></span><span class="is-field"></span>
                </div>
            </div>
        </div>
    </template>
</section>

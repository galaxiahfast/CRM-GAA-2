{{-- Chat general de soporte con el diseño de Administración: título de 30px, dos columnas (foro + «En línea ahora»), cajas
     blancas con borde gris de 1px y esquinas de 18px, 50px entre bloques y 20px dentro. Funciona como foro: los mensajes se
     quedan guardados (nadie los borra) y solo hay «Me gusta» y «No me gusta». --}}
<div
    data-panel
    data-productivity
    data-support-chat
    class="relative isolate flex min-h-[calc(var(--app-dvh)-123px)] w-full min-w-0 flex-col text-[15px]"
    x-data="{
        profilePhotoOpen: false,
        profilePhotoUrl: '',
        profilePhotoName: '',
        tip: { show: false, x: 0, y: 0, below: false, title: '', names: [], extra: 0 },
        showTip(event, title, names) {
            const zoom = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--app-zoom')) || 1;
            const rect = event.currentTarget.getBoundingClientRect();
            const half = 150 * zoom;
            const centre = Math.min(Math.max(rect.left + rect.width / 2, half + 20), window.innerWidth - half - 20);
            this.tip.title = title + ' · ' + names.length;
            this.tip.names = names.slice(0, 10);
            this.tip.extra = Math.max(0, names.length - 10);
            this.tip.below = rect.top < 260 * zoom;
            this.tip.x = centre / zoom;
            this.tip.y = (this.tip.below ? rect.bottom : rect.top) / zoom;
            this.tip.arrow = (rect.left + rect.width / 2 - centre) / zoom;
            this.tip.show = true;
        },
        hideTip() { this.tip.show = false; },
        showProfilePhoto(url, name) {
            if (!url) return;
            this.profilePhotoUrl = url;
            this.profilePhotoName = name;
            this.profilePhotoOpen = true;
        }
    }"
    @keydown.escape.window="profilePhotoOpen = false"
>
    <x-panel-styles />

    <div class="relative z-10 flex min-h-0 w-full min-w-0 flex-1 flex-col">
    <main class="relative z-10 mx-auto flex min-h-0 w-full min-w-0 flex-1 flex-col gap-[50px] p-[20px] sm:p-[30px] xl:px-[50px] xl:py-[50px]">
        {{-- Título como en Administración: 30px, subtítulo gris y la guía como enlace verde dentro del subtítulo --}}
        <section class="sc-hero sc-rise shrink-0">
            <h1 class="sc-title">Chat general de soporte</h1>
            <p class="sc-sub">Pregunta, responde y consulta lo que ya se habló · <a href="{{ route('section.guide', 'chat-soporte') }}" title="Descargar la guía del Chat general de soporte en PDF" class="sc-link focus:outline-none focus:ring-0">Descargar guía PDF</a></p>
        </section>
        {{-- Dos columnas como Administración: la conversación a la izquierda y «En línea ahora» a la derecha (400px) --}}
        <div data-support-chat-panel class="min-h-0 min-w-0 flex-1">
            <section
                data-support-chat-main
                class="flex min-h-0 min-w-0 flex-col gap-[20px]"
                wire:poll.2s.visible="refreshMessages"
                x-data="{
                    stayAtBottom: true,
                    {{-- Reacciones como WhatsApp: se abren al mantener presionado un mensaje (o clic derecho / botón al pasar el cursor) --}}
                    reactFor: null,
                    reactBelow: false,
                    reactOpenedAt: 0,
                    pressTimer: null,
                    pressX: 0,
                    pressY: 0,
                    openReact(event, el) {
                        if (!el) return;
                        if (event && event.type === 'contextmenu') {
                            if (String(window.getSelection() || '').trim() !== '' || event.target.closest('a[href]')) return;
                            event.preventDefault();
                        }
                        const box = this.messageBox();
                        const bubble = el.querySelector('.sc-bubble') || el;
                        this.reactBelow = !!box && bubble.getBoundingClientRect().top - box.getBoundingClientRect().top < 70;
                        this.reactFor = Number(el.dataset.chatMessageId);
                        this.reactOpenedAt = Date.now();
                    },
                    closeReact() { this.reactFor = null },
                    maybeCloseReact(event) {
                        if (this.reactFor === null || Date.now() - this.reactOpenedAt < 400) return;
                        if (event.target.closest('[data-react-picker]')) return;
                        this.closeReact();
                    },
                    pressStart(event, el) {
                        if (event.pointerType === 'mouse' && event.button !== 0) return;
                        if (event.target.closest('a, button, [data-react-picker]')) return;
                        this.pressEnd();
                        this.pressX = event.clientX;
                        this.pressY = event.clientY;
                        this.pressTimer = setTimeout(() => {
                            this.pressTimer = null;
                            this.openReact(null, el);
                            if (navigator.vibrate) navigator.vibrate(15);
                        }, 450);
                    },
                    pressMove(event) {
                        if (this.pressTimer && Math.hypot(event.clientX - this.pressX, event.clientY - this.pressY) > 10) this.pressEnd();
                    },
                    pressEnd() { clearTimeout(this.pressTimer); this.pressTimer = null },
                    searchQuery: '',
                    emojiOpen: false,
                    stickerOpen: false,
                    currentDayLabel: @js(data_get(collect($messages)->last(), 'date_label', 'Hoy')),
                    messageCount: {{ count($messages) }},
                    readingPositionKey: 'support-ticket-last-message-{{ auth()->id() }}',
                    messageBox() { return document.getElementById('chat-messages') },
                    scrollToBottom() { const box = this.messageBox(); if (box) box.scrollTop = box.scrollHeight },
                    restoreReadingPosition() {
                        const box = this.messageBox();
                        if (!box) return;
                        const savedId = localStorage.getItem(this.readingPositionKey);
                        const savedMessage = savedId
                            ? box.querySelector(`[data-chat-message-id=&quot;${savedId}&quot;]`)
                            : null;

                        if (savedMessage) {
                            box.scrollTop = Math.max(0, savedMessage.offsetTop - (box.clientHeight / 2) + (savedMessage.offsetHeight / 2));
                            this.stayAtBottom = false;
                        } else {
                            this.scrollToBottom();
                        }

                        this.updateReadingPosition();
                    },
                    updateReadingPosition() {
                        const box = this.messageBox();
                        if (!box) return;
                        const boxRect = box.getBoundingClientRect();
                        const visibleMessages = [...box.querySelectorAll('[data-chat-message-id]')]
                            .filter(message => {
                                const rect = message.getBoundingClientRect();
                                return rect.bottom > boxRect.top + 20 && rect.top < boxRect.bottom - 20;
                            });
                        const reference = visibleMessages[visibleMessages.length - 1];
                        const dayReference = visibleMessages[0];

                        if (reference) {
                            localStorage.setItem(this.readingPositionKey, reference.dataset.chatMessageId);
                        }
                        if (dayReference) {
                            this.currentDayLabel = dayReference.dataset.dayLabel || '';
                        }
                        this.messageCount = box.querySelectorAll('[data-chat-message-id]').length;
                    },
                    conversationSummary() {
                        const label = this.currentDayLabel || 'Hoy';
                        return `${label} · ${this.messageCount} ${this.messageCount === 1 ? 'mensaje' : 'mensajes'}`;
                    },
                    normalizedSearch() { return this.searchQuery.trim().toLocaleLowerCase('es-MX') },
                    filter: 'all',
                    filterOpen: false,
                    filterOptions: [['all', 'Todos los mensajes'], ['mine', 'Mis mensajes'], ['mentions', 'Me mencionan'], ['files', 'Con archivos'], ['liked', 'Con Me gusta']],
                    filterLabel() { return (this.filterOptions.find((option) => option[0] === this.filter) || this.filterOptions[0])[1] },
                    isFiltering() { return this.normalizedSearch() !== '' || this.filter !== 'all' },
                    matches(message) {
                        const query = this.normalizedSearch();
                        if (query && !(message.dataset.search || '').includes(query)) return false;
                        if (this.filter === 'mine') return message.dataset.mine === '1';
                        if (this.filter === 'mentions') return message.dataset.mentions === '1';
                        if (this.filter === 'files') return message.dataset.files === '1';
                        if (this.filter === 'liked') return Number(message.dataset.likes || 0) > 0;
                        return true;
                    },
                    dayVisible(day) {
                        if (!this.isFiltering()) return true;
                        const box = this.messageBox();
                        return !box || [...box.querySelectorAll(`[data-chat-message][data-day=&quot;${day}&quot;]`)].some((message) => this.matches(message));
                    },
                    hasSearchResults() {
                        const box = this.messageBox();
                        return !this.isFiltering() || !box || [...box.querySelectorAll('[data-chat-message]')]
                            .some((message) => this.matches(message));
                    },
                    trackPosition() {
                        const box = this.messageBox();
                        if (!box) return;
                        this.stayAtBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 140;
                        this.updateReadingPosition();
                    }
                }"
                x-init="$nextTick(() => restoreReadingPosition())"
                @click="maybeCloseReact($event)"
                @keydown.escape.window="closeReact()"
                @support-message-sent.window="$nextTick(() => { stayAtBottom = true; scrollToBottom(); updateReadingPosition() })"
                @support-messages-refreshed.window="$nextTick(() => trackPosition())"
            >
                <div data-support-chat-header class="sc-head sc-rise" style="--d: 1">
                    <div class="min-w-0">
                        <h2 class="sc-h2">Conversación general</h2>
                        <p class="sc-muted">Todo queda guardado, como un foro.</p>
                    </div>
                    <div class="sc-meta">
                        <span class="sc-chip sc-count" aria-live="polite">{{ number_format($totalMessages) }} {{ $totalMessages === 1 ? 'mensaje' : 'mensajes' }}</span>
                    </div>
                </div>

                <div class="sc-tools sc-rise" style="--d: 2">
                    <label id="chat-search" class="sc-search relative block">
                        <span class="sr-only">Buscar en la conversación</span>
                        <svg class="sc-muted-icon pointer-events-none absolute left-[20px] top-1/2 h-[15px] w-[15px] -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z" /></svg>
                        <input x-ref="searchInput" x-model.debounce.150ms="searchQuery" @keydown.escape.stop="searchQuery = ''" type="search" autocomplete="off" placeholder="Buscar por nombre, correo o contenido…" class="sc-field w-full pl-[50px] pr-[20px] leading-none focus:ring-0">
                    </label>
                    <div class="sc-filter" @click.outside="filterOpen = false" @keydown.escape="filterOpen = false">
                        <button type="button" @click="filterOpen = ! filterOpen" :aria-expanded="filterOpen" aria-haspopup="listbox" :class="{ 'is-filtered': filter !== 'all' }" class="sc-chip sc-filter-btn focus:outline-none focus:ring-0">
                            <svg class="h-[15px] w-[15px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 6h16M7 12h10m-7 6h4" /></svg>
                            <span class="sc-clip" x-text="filterLabel()">Todos los mensajes</span>
                            <svg class="ml-auto h-[15px] w-[15px] shrink-0 transition-transform duration-150" :class="{ 'rotate-180': filterOpen }" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 9 6 6 6-6" /></svg>
                        </button>
                        <div x-show="filterOpen" x-cloak x-transition.opacity.duration.150ms class="sc-menu" role="listbox" aria-label="Filtrar mensajes">
                            <template x-for="option in filterOptions" :key="option[0]">
                                <button type="button" role="option" :aria-selected="filter === option[0]" @click="filter = option[0]; filterOpen = false" class="sc-menu-option focus:outline-none focus:ring-0">
                                    <span x-text="option[1]"></span>
                                    <svg x-show="filter === option[0]" x-cloak class="h-[15px] w-[15px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7" /></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- Caja de la conversación: blanca, borde gris de 1px y esquinas de 18px, sin franja de cabecera --}}
                <div class="sc-box sc-rise" style="--d: 3">

                <div data-scroll-on-hover x-data="backupOverlayScroll()" x-init="$nextTick(() => update())" class="relative min-h-0 flex-1">
                <div id="chat-messages" x-ref="scroller" @scroll="update(); trackPosition(); pressEnd(); closeReact()" @mouseenter="update()" :class="{ 'is-filtering': isFiltering() }" class="sc-feed panel-scroll absolute inset-0 overflow-y-auto {{ $typingUsers !== [] ? 'is-typing' : '' }}">
                    <div x-show="isFiltering() && !hasSearchResults()" class="sc-empty" style="display: none;">
                        <span class="sc-empty-icon" aria-hidden="true"><svg class="h-[20px] w-[20px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="m21 21-4.35-4.35m2.35-5.65a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z" /></svg></span>
                        <p class="sc-h2">Sin resultados</p>
                        <p class="sc-muted">Prueba con otra palabra o elige «Todos los mensajes».</p>
                    </div>
                    @if ($hasOlderMessages)
                        <div class="flex w-full justify-center">
                            <button type="button" wire:click="loadOlderMessages" wire:loading.attr="disabled" wire:target="loadOlderMessages" class="sc-chip focus:outline-none focus:ring-0">
                                <svg class="h-[15px] w-[15px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m6 15 6-6 6 6" /></svg>
                                <span>Cargar mensajes anteriores</span>
                            </button>
                        </div>
                    @endif
                    @php
                        $previousDay = null;
                        $previousUserId = null;
                    @endphp
                    @forelse ($messages as $chatMessage)
                        @php
                            $nameParts = array_values(array_filter(preg_split('/\s+/', trim($chatMessage['name']))));
                            $initials = collect($nameParts)->take(1)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
                            $newDay = $chatMessage['date_key'] !== $previousDay;
                            // Como WhatsApp: los mensajes seguidos de la misma persona se agrupan (nombre y foto solo en el primero)
                            $isFirst = $newDay || $previousUserId !== $chatMessage['user_id'];
                            $previousDay = $chatMessage['date_key'];
                            $previousUserId = $chatMessage['user_id'];
                            $profileUrl = $chatMessage['is_mine'] ? route('profile.show') : route('profiles.show', $chatMessage['user_id']);
                            $reactionCount = $chatMessage['reactions']['like'] + $chatMessage['reactions']['dislike'];
                            $reactionNames = collect($chatMessage['reaction_users']['like'])->map(fn ($name) => '👍 '.$name)
                                ->merge(collect($chatMessage['reaction_users']['dislike'])->map(fn ($name) => '👎 '.$name))
                                ->values()->all();
                            $images = array_values(array_filter($chatMessage['attachments'], fn ($file) => $file['is_image']));
                            $documents = array_values(array_filter($chatMessage['attachments'], fn ($file) => ! $file['is_image']));
                            $stickerOnly = ! $chatMessage['is_deleted'] && $chatMessage['sticker_url'] && $chatMessage['message_html'] === '' && $chatMessage['attachments'] === [];
                        @endphp
                        @if ($newDay)
                            <div wire:key="support-day-{{ $chatMessage['date_key'] }}" class="sc-day" x-show="dayVisible(@js($chatMessage['date_key']))"><span>{{ $chatMessage['date_label'] }}</span></div>
                        @endif
                        <article
                            wire:key="support-message-{{ $chatMessage['id'] }}"
                            data-chat-message
                            data-chat-message-id="{{ $chatMessage['id'] }}"
                            data-day="{{ $chatMessage['date_key'] }}"
                            data-day-label="{{ $chatMessage['date_label'] }}"
                            data-search="{{ mb_strtolower($chatMessage['name'].' '.$chatMessage['email'].' '.($chatMessage['is_deleted'] ? 'Mensaje eliminado' : $chatMessage['message'])) }}"
                            data-mine="{{ $chatMessage['is_mine'] ? 1 : 0 }}"
                            data-mentions="{{ $chatMessage['mentions_me'] ? 1 : 0 }}"
                            data-files="{{ $chatMessage['has_files'] ? 1 : 0 }}"
                            data-likes="{{ $chatMessage['reactions']['like'] }}"
                            x-show="matches($el)"
                            @contextmenu="openReact($event, $el)"
                            @pointerdown="pressStart($event, $el)" @pointermove="pressMove($event)" @pointerup="pressEnd()" @pointercancel="pressEnd()" @pointerleave="pressEnd()"
                            style="--name-h: {{ [212, 338, 165, 24, 268, 192, 4, 128][$chatMessage['user_id'] % 8] }}"
                            :class="{ 'is-reacting': reactFor === {{ $chatMessage['id'] }} }"
                            class="sc-msg {{ $chatMessage['is_mine'] ? 'is-mine' : '' }} {{ $isFirst ? 'is-first' : 'is-cont' }} {{ $chatMessage['mentions_me'] ? 'is-mention' : '' }} {{ $reactionCount > 0 ? 'has-reactions' : '' }}"
                        >
                            {{-- Foto solo en los mensajes de los demás (como en un grupo de WhatsApp) --}}
                            @unless ($chatMessage['is_mine'])
                                <div class="sc-msg-avatar">
                                    @if ($chatMessage['photo_url'])
                                        <button type="button" @click="showProfilePhoto(@js($chatMessage['photo_url']), @js($chatMessage['name']))" class="sc-avatar outline-none focus:outline-none focus:ring-0" title="Ampliar foto de {{ $chatMessage['name'] }}" aria-label="Ampliar foto de {{ $chatMessage['name'] }}">
                                            <img src="{{ $chatMessage['photo_url'] }}" alt="Foto de {{ $chatMessage['name'] }}" class="h-full w-full rounded-full object-cover">
                                        </button>
                                    @else
                                        <span class="sc-avatar" title="{{ $chatMessage['name'] }}">{{ $initials ?: '?' }}</span>
                                    @endif
                                </div>
                            @endunless

                            <div class="sc-bubble-wrap">
                                <div class="sc-bubble {{ $stickerOnly ? 'is-sticker' : '' }}">
                                    @unless ($chatMessage['is_mine'])
                                        <div class="sc-bname-row">
                                            <a href="{{ $profileUrl }}" class="sc-bname sc-clip" title="{{ $chatMessage['name'] }} · {{ $chatMessage['email'] }}">{{ $chatMessage['name'] }}</a>
                                            @if ($chatMessage['mentions_me'])
                                                <span class="sc-tag is-mention">Te menciona</span>
                                            @endif
                                        </div>
                                    @endunless

                                    @if ($chatMessage['is_deleted'])
                                        <div class="sc-bline has-text">
                                            <p class="sc-btext is-deleted">Mensaje eliminado<span class="sc-btime-space" aria-hidden="true">{{ $chatMessage['time'] }}</span></p>
                                            <span class="sc-btime">{{ $chatMessage['time'] }}</span>
                                        </div>
                                    @else
                                        @if ($chatMessage['sticker_url'])
                                            <img src="{{ $chatMessage['sticker_url'] }}" alt="Sticker enviado por {{ $chatMessage['name'] }}" class="sc-sticker" draggable="false">
                                        @endif
                                        @if ($images !== [])
                                            <div class="sc-bimgs {{ count($images) === 1 ? 'is-single' : '' }}">
                                                @foreach ($images as $file)
                                                    <a href="{{ $file['url'] }}" target="_blank" rel="noopener noreferrer" class="sc-bimg" title="{{ $file['name'] }}">
                                                        <img src="{{ $file['url'] }}" alt="{{ $file['name'] }}" draggable="false">
                                                    </a>
                                                @endforeach
                                            </div>
                                        @endif
                                        @foreach ($documents as $file)
                                            @php
                                                $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                                                $fileKind = match (true) {
                                                    $extension === 'pdf' => 'is-pdf',
                                                    in_array($extension, ['xls', 'xlsx', 'csv'], true) => 'is-sheet',
                                                    in_array($extension, ['doc', 'docx', 'txt', 'rtf'], true) => 'is-doc',
                                                    in_array($extension, ['zip', 'rar', '7z'], true) => 'is-zip',
                                                    default => '',
                                                };
                                            @endphp
                                            <a href="{{ $file['url'] }}" target="_blank" rel="noopener noreferrer" download class="sc-bfile {{ $fileKind }}" title="{{ $file['name'] }}">
                                                <span class="sc-bfile-icon" aria-hidden="true"><svg class="h-[20px] w-[20px]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Zm0 0v6h6M8 13h8M8 17h5"/></svg></span>
                                                <span class="sc-bfile-text">
                                                    <span class="sc-bfile-name sc-clip">{{ $file['name'] }}</span>
                                                    <span class="sc-bfile-meta">{{ strtoupper($extension) ?: 'ARCHIVO' }}@if ($file['size'] >= 1048576) · {{ number_format($file['size'] / 1048576, 1) }} MB @elseif ($file['size'] > 0) · {{ number_format($file['size'] / 1024, 0) }} KB @endif</span>
                                                </span>
                                            </a>
                                        @endforeach
                                        {{-- Como WhatsApp: la hora queda en el último renglón si cabe; el espacio invisible le aparta su lugar --}}
                                        <div class="sc-bline {{ $chatMessage['message_html'] !== '' ? 'has-text' : '' }}">
                                            @if ($chatMessage['message_html'] !== '')
                                                <p class="sc-btext">{!! $chatMessage['message_html'] !!}<span class="sc-btime-space" aria-hidden="true">{{ $chatMessage['time'] }}</span></p>
                                            @endif
                                            <span class="sc-btime">{{ $chatMessage['time'] }}</span>
                                        </div>
                                    @endif
                                </div>

                                @unless ($chatMessage['is_deleted'])
                                    {{-- Reacciones que ya tiene el mensaje: chip pegado al globo, como WhatsApp --}}
                                    @if ($reactionCount > 0)
                                        <button type="button"
                                            @click.stop="openReact($event, $el.closest('[data-chat-message]'))"
                                            @mouseenter="showTip($event, 'Reacciones', @js($reactionNames))" @mouseleave="hideTip()"
                                            class="sc-reactions no-print {{ $chatMessage['my_reaction'] ? 'is-mine-reacted' : '' }} focus:outline-none focus:ring-0"
                                            aria-label="Reacciones: {{ $chatMessage['reactions']['like'] }} Me gusta, {{ $chatMessage['reactions']['dislike'] }} No me gusta">
                                            @if ($chatMessage['reactions']['like'] > 0)<span aria-hidden="true">👍</span>@endif
                                            @if ($chatMessage['reactions']['dislike'] > 0)<span aria-hidden="true">👎</span>@endif
                                            <span class="sc-reactions-count">{{ $reactionCount }}</span>
                                        </button>
                                    @endif

                                    {{-- Botón discreto al pasar el cursor (computadora), igual que WhatsApp Web --}}
                                    <button type="button" @click.stop="openReact($event, $el.closest('[data-chat-message]'))" class="sc-react-trigger no-print focus:outline-none focus:ring-0" title="Reaccionar" aria-label="Reaccionar al mensaje">
                                        <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm-3.5-7a4 4 0 0 0 7 0M9 9.5h.01M15 9.5h.01" /></svg>
                                    </button>

                                    {{-- Menú de reacciones: aparece al mantener presionado, clic derecho o el botón de la carita --}}
                                    <div data-react-picker x-show="reactFor === {{ $chatMessage['id'] }}" x-cloak x-transition.opacity.scale.90.duration.150ms
                                        class="sc-picker no-print" :class="{ 'is-below': reactBelow }" role="menu" aria-label="Reaccionar al mensaje">
                                        @foreach (['like' => ['👍', 'Me gusta'], 'dislike' => ['👎', 'No me gusta']] as $reactionKey => [$reactionEmoji, $reactionLabel])
                                            <button type="button" role="menuitem"
                                                wire:click="toggleReaction({{ $chatMessage['id'] }}, '{{ $reactionKey }}')"
                                                @click="closeReact()"
                                                class="sc-picker-btn {{ $chatMessage['my_reaction'] === $reactionKey ? 'is-on' : '' }} focus:outline-none focus:ring-0"
                                                aria-pressed="{{ $chatMessage['my_reaction'] === $reactionKey ? 'true' : 'false' }}"
                                                title="{{ $chatMessage['my_reaction'] === $reactionKey ? 'Quitar '.mb_strtolower($reactionLabel) : $reactionLabel }}"
                                                aria-label="{{ $reactionLabel }}">{{ $reactionEmoji }}</button>
                                        @endforeach
                                    </div>
                                @endunless
                            </div>
                        </article>
                    @empty
                        <div class="sc-empty">
                            <span class="sc-empty-icon" aria-hidden="true"><svg class="h-[20px] w-[20px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M8 10h8m-8 4h5m8-2a9 9 0 01-9 9 9.8 9.8 0 01-4-.84L3 21l.84-5A9 9 0 1121 12z" /></svg></span>
                            <p class="sc-h2">Inicia la conversación</p>
                            <p class="sc-muted">Escribe el primer mensaje para pedir ayuda o conversar con los demás colaboradores.</p>
                        </div>
                    @endforelse
                </div>
                <span :class="visible ? '' : 'hidden'" class="panel-scroll-thumb" style="right: 5px;" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>

                {{-- Quién está escribiendo: va encima del final de la lista (no empuja nada) y deja libre ese espacio con el relleno de abajo --}}
                @if ($typingUsers !== [])
                    @php
                        $typist = $typingUsers[0];
                        $typingNames = collect($typingUsers)->pluck('name')->map(fn ($name) => \Illuminate\Support\Str::before($name, ' '));
                        $typingText = count($typingUsers) === 1
                            ? $typingNames[0].' está escribiendo'
                            : (count($typingUsers) === 2 ? $typingNames[0].' y '.$typingNames[1].' están escribiendo' : 'Varias personas están escribiendo');
                    @endphp
                    <div class="panel-surface pointer-events-none absolute bottom-0 left-0 right-0 z-10 flex h-[50px] items-center gap-[20px] px-[20px]" role="status" aria-live="polite" data-typing-indicator>
                        @if ($typist['photo_url'])
                            <img src="{{ $typist['photo_url'] }}" alt="{{ $typist['name'] }}" class="h-9 w-9 shrink-0 rounded-full border border-zinc-200 object-cover">
                        @else
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-zinc-200 bg-zinc-100 text-black">{{ $typist['initials'] }}</span>
                        @endif
                        <span class="flex min-w-0 items-end gap-[10px]">
                            <span class="truncate leading-[30px]">{{ $typingText }}</span>
                            <span class="mb-[13px] flex items-center gap-[6px]" aria-hidden="true">
                                <span class="chat-typing-dot"></span>
                                <span class="chat-typing-dot"></span>
                                <span class="chat-typing-dot"></span>
                            </span>
                        </span>
                    </div>
                @endif
                </div>

                <form id="chat-composer" wire:submit="sendMessage" class="sc-composer no-print" x-data="{ menu: null }" @click.outside="menu = null" @keydown.escape.window="menu = null">
                    @if ($files !== [])
                        <div class="mb-[15px] flex flex-wrap items-center gap-[10px]">
                            @foreach ($files as $index => $file)
                                @php($isImage = in_array(strtolower($file->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp'], true))
                                <div wire:key="chat-file-{{ $index }}-{{ $file->getFilename() }}" class="flex h-[50px] w-[220px] items-center gap-[10px] rounded-xl border border-zinc-200 bg-zinc-50 px-[10px]">
                                    @if ($isImage)
                                        <img src="{{ $file->temporaryUrl() }}" alt="" class="h-[30px] w-[30px] shrink-0 rounded-lg object-cover">
                                    @else
                                        <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Zm0 0v6h6M8 13h8M8 17h5"/></svg>
                                    @endif
                                    <span class="min-w-0 flex-1 truncate leading-none" title="{{ $file->getClientOriginalName() }}">{{ $file->getClientOriginalName() }}</span>
                                    <button type="button" wire:click="removeFile({{ $index }})" class="inline-flex shrink-0 items-center justify-center rounded-lg p-[5px] text-red-700 transition-colors hover:bg-red-50" aria-label="Quitar archivo" title="Quitar archivo">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 6l12 12M18 6 6 18"/></svg>
                                    </button>
                                </div>
                            @endforeach
                            <span class="leading-none">{{ count($files) }}/10</span>
                            <span wire:loading wire:target="newFiles" class="leading-none">Preparando archivos...</span>
                        </div>
                    @endif
                    <div class="grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-[20px]">
                        <div class="relative min-w-0">
                            <textarea
                                wire:model.live.debounce.180ms="message"
                                @keydown.enter.prevent.stop="
                                    const value = $event.target.value;
                                    if (value.trim()) {
                                        $wire.set('message', value).then(() => $wire.sendMessage());
                                    }
                                "
                                rows="1"
                                maxlength="1000"
                                placeholder="Escribe un mensaje…"
                                class="support-message-input block max-h-32 w-full resize-none overflow-y-auto rounded-xl border border-zinc-200 bg-white/75 py-[12px] pl-[20px] pr-[60px] text-[15px] leading-6 text-zinc-700 outline-none transition focus:border-zinc-300 focus:outline-none focus:ring-0"
                            ></textarea>

                            <button type="button" @click="menu = menu ? null : 'main'" :aria-expanded="menu !== null" class="absolute right-[10px] top-[10px] inline-flex h-[30px] w-[30px] items-center justify-center rounded-lg transition-colors hover:bg-zinc-100 focus:outline-none focus:ring-0" aria-label="Más opciones" title="Adjuntar, emojis y stickers">
                                <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="12" cy="19" r="1.8"/></svg>
                            </button>

                            <div x-show="menu" x-transition style="display: none;" class="absolute bottom-[calc(100%+10px)] right-0 z-40 w-[280px] rounded-xl border border-zinc-200 bg-white p-[10px] shadow-[0_18px_45px_rgba(0,0,0,0.12)]">
                                <div x-show="menu === 'main'" class="flex flex-col">
                                    <label for="support-chat-images" @click="menu = null" class="flex h-[50px] cursor-pointer items-center gap-[15px] rounded-xl px-[15px] transition-colors hover:bg-zinc-100">
                                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.82-2.83l8.48-8.48"/></svg>
                                        Adjuntar imagen
                                    </label>
                                    <label for="support-chat-docs" @click="menu = null" class="flex h-[50px] cursor-pointer items-center gap-[15px] rounded-xl px-[15px] transition-colors hover:bg-zinc-100">
                                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Zm0 0v6h6"/></svg>
                                        Adjuntar archivo
                                    </label>
                                    <button type="button" @click="menu = 'emoji'" class="flex h-[50px] items-center gap-[15px] rounded-xl px-[15px] text-left transition-colors hover:bg-zinc-100">
                                        <span class="w-4 shrink-0 text-center text-[15px] leading-none">😊</span>
                                        Emojis
                                    </button>
                                    <button type="button" @click="menu = 'sticker'" class="flex h-[50px] items-center gap-[15px] rounded-xl px-[15px] text-left transition-colors hover:bg-zinc-100">
                                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 12a8 8 0 1 1-8-8h4a4 4 0 0 1 4 4v4Zm0 0a4 4 0 0 1-4 4h-4v4"/></svg>
                                        Stickers
                                    </button>
                                </div>
                                <div x-show="menu === 'emoji'" class="p-[5px]">
                                    <button type="button" @click="menu = 'main'" class="clock-link mb-[10px] leading-none">← Volver</button>
                                    <div class="grid grid-cols-4 gap-[5px]">
                                        @foreach (['😀', '😂', '😊', '😍', '👍', '👏', '🙏', '🎉', '❤️', '✅', '👀', '🤝'] as $emoji)
                                            <button type="button" wire:click="appendEmoji('{{ $emoji }}')" @click="menu = null" class="flex h-10 w-10 items-center justify-center rounded-lg text-[20px] transition-colors hover:bg-zinc-100" aria-label="Agregar emoji {{ $emoji }}">{{ $emoji }}</button>
                                        @endforeach
                                    </div>
                                </div>
                                <div x-show="menu === 'sticker'" class="p-[5px]">
                                    <button type="button" @click="menu = 'main'" class="clock-link mb-[10px] leading-none">← Volver</button>
                                    <div class="grid grid-cols-3 gap-[10px]">
                                        @foreach ([
                                            'fry-sospecha' => 'img/support/stickers/fry-sospecha.jpg',
                                            'avestruz-genial' => 'img/support/stickers/avestruz-genial.jpg',
                                            'ternura' => 'img/support/stickers/ternura.jpg',
                                        ] as $stickerKey => $stickerPath)
                                            <button type="button" wire:click="sendSticker('{{ $stickerKey }}')" @click="menu = null" class="overflow-hidden rounded-xl border border-zinc-200 bg-zinc-50 p-[5px] outline-none transition-colors hover:border-zinc-300 hover:bg-zinc-100 focus:outline-none focus:ring-0" aria-label="Enviar sticker">
                                                <img src="{{ asset($stickerPath) }}" alt="Sticker" class="aspect-square w-full rounded-lg object-cover">
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <input id="support-chat-images" type="file" multiple wire:model="newFiles" accept="image/jpeg,image/png,image/webp" class="sr-only">
                            <input id="support-chat-docs" type="file" multiple wire:model="newFiles" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.zip" class="sr-only">

                            @if ($mentionSuggestions !== [])
                                <div data-mention-suggestions class="absolute bottom-[calc(100%+10px)] left-0 z-30 w-full max-w-[440px] overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-[0_18px_45px_rgba(0,0,0,0.12)]">
                                    <div class="border-b border-zinc-200 p-[20px]">
                                        <p class="text-[15px] font-normal text-black">Mencionar en el mensaje</p>
                                        <p class="mt-[5px] text-[15px] text-zinc-500">Selecciona una persona o notifica a todos.</p>
                                    </div>
                                    <div class="support-chat-scrollbar max-h-[300px] overflow-y-auto p-2">
                                        @foreach ($mentionSuggestions as $suggestion)
                                            <button
                                                wire:key="mention-suggestion-{{ $suggestion['type'] }}-{{ $suggestion['id'] }}"
                                                wire:click="selectMention({{ $suggestion['id'] }})"
                                                type="button"
                                                class="group flex w-full items-center gap-[15px] rounded-xl p-[15px] text-left transition hover:bg-zinc-100 focus:bg-zinc-100 focus:outline-none"
                                            >
                                                @if ($suggestion['type'] === 'everyone')
                                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-black text-white">
                                                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m7-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm13 10v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" /></svg>
                                                    </span>
                                                @else
                                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full border border-zinc-200 bg-zinc-100 text-[15px] font-normal text-black transition group-hover:bg-white">
                                                        @if ($suggestion['photo_url'])
                                                            <img src="{{ $suggestion['photo_url'] }}" alt="Foto de {{ $suggestion['name'] }}" class="h-full w-full object-cover">
                                                        @else
                                                            {{ $suggestion['initials'] }}
                                                        @endif
                                                    </span>
                                                @endif
                                                <span class="min-w-0 flex-1">
                                                    <span class="block truncate text-[15px] font-normal text-gray-700">{{ $suggestion['name'] }}</span>
                                                    <span class="mt-[5px] block truncate text-[15px] text-zinc-500">{{ $suggestion['email'] }}</span>
                                                </span>
                                                <svg class="h-4 w-4 shrink-0 text-zinc-300 transition group-hover:translate-x-0.5 group-hover:text-black" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <x-error-toast :wire:key="'chat-error-'.$errorSeq.'-'.md5((string) $errors->first())" title="No se pudo enviar" :message="$errors->first()" />
                        </div>
                        <button id="chat-send" type="submit" aria-label="Enviar mensaje" wire:loading.attr="disabled" wire:target="sendMessage"
                            class="chat-primary inline-flex shrink-0 items-center justify-center gap-[10px] self-start rounded-xl px-[20px] py-[15px] font-normal disabled:cursor-wait disabled:opacity-60">
                            <svg wire:loading.remove wire:target="sendMessage" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12l14-7-4 14-3-6-7-1zm7 1l7-8" /></svg>
                            <svg wire:loading wire:target="sendMessage" class="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
                            <span class="sc-send-label">Enviar</span>
                        </button>
                    </div>
                </form>
                </div>
            </section>

            <aside data-support-chat-side class="flex min-h-0 min-w-0 flex-col gap-[20px] sc-rise" style="--d: 2">
                <div class="sc-head sc-side-head">
                    <div class="min-w-0">
                        <h2 class="sc-h2">En línea ahora</h2>
                        <p class="sc-muted">Personas conectadas al chat en este momento.</p>
                    </div>
                    <div class="sc-meta">
                        <span class="sc-chip sc-count"><span class="sc-live-dot" aria-hidden="true"></span>{{ count($onlineUsers) }} {{ count($onlineUsers) === 1 ? 'conectado' : 'conectados' }}</span>
                    </div>
                </div>
                <div id="chat-online" data-scroll-on-hover x-data="backupOverlayScroll()" x-init="$nextTick(() => update())" class="sc-side-list relative min-h-0 flex-1">
                    <div x-ref="scroller" @scroll="update()" @mouseenter="update()" data-support-online-users class="panel-scroll h-full overflow-y-auto">
                        @forelse ($onlineUsers as $onlineUser)
                            <div wire:key="online-user-{{ $onlineUser['id'] }}" data-online-row class="sc-side-row" style="--i: {{ min($loop->index, 12) }}">
                                @if ($onlineUser['photo_url'])
                                    <button type="button" @click="showProfilePhoto(@js($onlineUser['photo_url']), @js($onlineUser['name']))" class="sc-avatar outline-none focus:outline-none focus:ring-0" aria-label="Ampliar foto de {{ $onlineUser['name'] }}">
                                        <img src="{{ $onlineUser['photo_url'] }}" alt="Foto de {{ $onlineUser['name'] }}" class="h-full w-full rounded-full object-cover">
                                        <span class="sc-online-dot" aria-label="En línea"></span>
                                    </button>
                                @else
                                    <span class="sc-avatar">
                                        {{ $onlineUser['initials'] }}
                                        <span class="sc-online-dot" aria-label="En línea"></span>
                                    </span>
                                @endif
                                <div class="sc-side-text">
                                    <a href="{{ $onlineUser['is_current'] ? route('profile.show') : route('profiles.show', $onlineUser['id']) }}" class="sc-side-name sc-clip">{{ $onlineUser['name'] }}@if ($onlineUser['is_current']) <span class="sc-you">(Tú)</span>@endif</a>
                                    <span class="sc-side-meta sc-clip">{{ $onlineUser['email'] }}</span>
                                </div>
                            </div>
                        @empty
                            <p class="sc-side-empty">No hay personas activas ahora.</p>
                        @endforelse
                    </div>
                    <span :class="visible ? '' : 'hidden'" class="panel-scroll-thumb" style="right: 5px;" :style="`height:${height}px; transform:translateY(${top}px)`" aria-hidden="true"></span>
                </div>
            </aside>
        </div>

    </main>

    </div>

    {{-- Globo de quiénes reaccionaron: mismo diseño que los demás globos (caja con flecha, 20px de relleno y títulos en azul) --}}
    <template x-teleport="body">
        <div data-panel data-productivity data-support-chat x-cloak x-show="tip.show" role="tooltip" style="min-height:0"
            class="app-zoom-overlay panel-surface panel-border panel-text pointer-events-none fixed z-[200001] w-max min-w-[180px] max-w-[380px] rounded-xl border p-[20px] shadow-[0_18px_55px_rgba(0,0,0,0.30)]"
            :style="`min-height:0;left:${tip.x}px;top:${tip.y}px;transform:translate(-50%, ${tip.below ? '20px' : 'calc(-100% - 20px)'})`">
            <span class="panel-accent block leading-[30px]" x-text="tip.title"></span>
            <template x-for="(name, i) in tip.names" :key="i"><span class="block truncate leading-[30px]" x-text="name"></span></template>
            <span x-show="tip.extra > 0" class="block leading-[30px]" x-text="'y ' + tip.extra + ' más'"></span>
            <span x-show="tip.names.length === 0" class="block leading-[30px]">Nadie ha reaccionado todavía</span>
            <span class="panel-surface panel-border absolute h-[11px] w-[11px] rotate-45" :class="tip.below ? '-top-[6px] border-l border-t' : '-bottom-[6px] border-b border-r'" :style="`left:calc(50% + ${tip.arrow || 0}px - 5.5px)`"></span>
        </div>
    </template>

    <template x-teleport="body">
        <div
            x-show="profilePhotoOpen"
            x-cloak
            x-transition.opacity
            class="no-print fixed inset-0 z-[9999] flex items-center justify-center bg-black/60 p-[20px] backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            :aria-label="'Foto de perfil de ' + profilePhotoName"
            @click.self="profilePhotoOpen = false"
        >
            <button type="button" @click="profilePhotoOpen = false" class="absolute right-[20px] top-[20px] inline-flex h-11 w-11 items-center justify-center rounded-full bg-white text-black shadow-lg outline-none transition-colors hover:bg-zinc-100 focus:outline-none focus:ring-0" aria-label="Cerrar foto ampliada" title="Cerrar">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 6l12 12M18 6 6 18" /></svg>
            </button>
            <div class="flex max-h-[90vh] max-w-[90vw] flex-col items-center gap-[20px]" @click.stop>
                <img :src="profilePhotoUrl" :alt="'Foto ampliada de ' + profilePhotoName" class="max-h-[78vh] max-w-[82vw] rounded-full border-[6px] border-white object-contain shadow-2xl">
                <p class="rounded-full bg-white px-[20px] py-[10px] text-[15px] font-normal text-black" x-text="profilePhotoName"></p>
            </div>
        </div>
    </template>

    <style>
        /* Mismo diseño que Administración: dos columnas (conversación + 400px), 50px entre bloques y 20px dentro */
        [data-support-chat-panel] { display: grid; grid-template-columns: minmax(0, 1fr); grid-template-rows: auto auto; align-items: stretch; gap: 50px; }
        @media (min-width: 1280px) {
            [data-support-chat-panel] { grid-template-columns: minmax(0, 1fr) 400px; grid-template-rows: minmax(0, 1fr); flex: none; height: max(720px, calc(var(--app-dvh) - 83px)); }
        }
        [data-support-chat] {
            --chat-green: #15803d;
            --panel-border: #a1a1aa;
            --panel-hover: #f1f1f4;
            --panel-muted: #6b6b6b;
            --sc-soft: color-mix(in srgb, var(--panel-accent) 6%, var(--panel-surface));
            --sc-blue: #1d4ed8;
            --sc-blue-strong: #1e3a8a;
            --sc-blue-soft: color-mix(in srgb, var(--sc-blue) 11%, var(--panel-surface));
            /* Conversación tipo WhatsApp: fondo gris claro, globos blancos (los demás) y azules (los tuyos) */
            --sc-chat-bg: var(--panel-surface);
            --sc-other-bg: #f0f2f5;
            --sc-mine-bg: #dde7fb;
            --sc-name-l: 38%;
        }
        html.module-dark-theme [data-support-chat] { --chat-green: #4ade80; --panel-border: #52525b; --panel-hover: #131316; --panel-muted: #949494; --sc-soft: #111116; --sc-blue: #60a5fa; --sc-blue-strong: #93c5fd; --sc-blue-soft: color-mix(in srgb, var(--sc-blue) 16%, var(--panel-surface)); --sc-chat-bg: var(--panel-surface); --sc-other-bg: #1c1c21; --sc-mine-bg: #1b2a4a; --sc-name-l: 72%; }
        [data-support-chat] * { font-weight: 400; }
        /* Títulos con 20px visibles entre renglones (se recorta el aire de arriba y abajo de cada línea) */
        [data-support-chat] :is(.sc-title, .sc-sub, .sc-h2, .sc-muted) { margin: 0; line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; }
        [data-support-chat] .sc-title { font-size: 30px; font-weight: 600; letter-spacing: -.02em; color: var(--panel-text); }
        [data-support-chat] .sc-sub { margin-top: 20px; font-size: 15px; color: var(--panel-muted); }
        [data-support-chat] .sc-link { color: var(--chat-green); font-weight: 500; transition: opacity 150ms ease; }
        [data-support-chat] .sc-link:hover { opacity: .75; }
        [data-support-chat] .sc-h2 { font-size: 18px; font-weight: 600; letter-spacing: -.01em; color: var(--panel-text); }
        [data-support-chat] p.sc-muted { margin-top: 20px; margin-bottom: 0; font-size: 15px; color: var(--panel-muted); }
        [data-support-chat] .sc-muted-icon { color: var(--panel-muted); }
        [data-support-chat] .sc-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 20px; }
        /* El bloque del título mide lo mismo (50px) en las dos columnas: así la búsqueda, el total y las dos cajas quedan alineados */
        [data-support-chat] .sc-head > .min-w-0 { display: flex; min-height: 50px; flex: 1 1 240px; flex-direction: column; justify-content: center; }
        [data-support-chat] .sc-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 15px; }
        [data-support-chat] .sc-chip { display: inline-flex; align-items: center; justify-content: center; gap: 15px; min-height: 50px; padding: 0 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); font-size: 15px; line-height: 1; color: var(--panel-text); white-space: nowrap; transition: background-color 150ms ease, opacity 150ms ease; }
        [data-support-chat] .sc-chip.is-on { border-color: var(--panel-text); background: var(--panel-text); color: var(--panel-surface); cursor: pointer; }
        [data-support-chat] .sc-chip.is-on:hover { opacity: .85; }
        [data-support-chat] .sc-count { cursor: default; }
        [data-support-chat] .sc-live-dot { height: 8px; width: 8px; flex: none; border-radius: 9999px; background: #10b981; animation: sc-pulse 2.4s ease-out infinite; }
        [data-support-chat] .sc-field { min-height: 50px; border: 1px solid var(--panel-border) !important; border-radius: 18px !important; background: var(--panel-surface) !important; color: var(--panel-text); font-size: 15px; box-shadow: none !important; transition: background-color 150ms ease; }
        [data-support-chat] .sc-field:hover, [data-support-chat] .sc-field:focus { background: var(--panel-hover) !important; }
        [data-support-chat] .sc-field::placeholder { color: var(--panel-muted); }
        [data-support-chat] .sc-field::-webkit-search-cancel-button { display: none; }
        /* Caja de la conversación y escritura de mensajes */
        [data-support-chat] .sc-box { display: flex; min-height: 0; flex: 1 1 auto; flex-direction: column; overflow: hidden; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); }
        [data-support-chat] .sc-composer { border-top: 1px solid var(--panel-border); background: var(--panel-surface); padding: 20px; }
        [data-support-chat] .sc-composer .support-message-input { min-height: 50px; border-color: var(--panel-border) !important; border-radius: 18px; background: var(--panel-surface) !important; transition: background-color 150ms ease; }
        [data-support-chat] .sc-composer .support-message-input:hover,
        [data-support-chat] .sc-composer .support-message-input:focus { background: var(--panel-hover) !important; }
        [data-support-chat] .sc-composer #chat-send { height: 50px; min-height: 50px; padding-block: 0; border-radius: 18px; }
        [data-support-chat] .sc-composer #chat-send svg { transition: transform 200ms cubic-bezier(.16, 1, .3, 1); }
        [data-support-chat] .sc-composer #chat-send:hover:not(:disabled) svg { transform: translate(3px, -2px); }
        [data-support-chat] button.sc-chip { cursor: pointer; }
        [data-support-chat] button.sc-chip:not(.is-on):hover { background: var(--panel-hover); }
        [data-support-chat] button.sc-chip:disabled { opacity: .6; cursor: wait; }
        /* Búsqueda y filtro en un renglón, como en Administración */
        [data-support-chat] .sc-tools { display: flex; flex-wrap: wrap; align-items: center; gap: 20px; }
        [data-support-chat] .sc-search { flex: 1 1 260px; min-width: 0; }
        [data-support-chat] .sc-filter { position: relative; flex: 0 0 240px; min-width: 0; }
        [data-support-chat] .sc-filter-btn { width: 100%; justify-content: flex-start; }
        [data-support-chat] .sc-filter-btn.is-filtered { background: var(--panel-hover); }
        [data-support-chat] .sc-menu { position: absolute; left: 0; right: 0; top: calc(100% + 10px); z-index: 40; overflow: hidden; padding: 5px 0; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); box-shadow: 0 0 30px rgba(15, 23, 42, .12); }
        [data-support-chat] .sc-menu-option { display: flex; width: 100%; align-items: center; justify-content: space-between; gap: 20px; padding: 15px 20px; text-align: left; font-size: 15px; line-height: 15px; color: var(--panel-text); transition: background-color 150ms ease, color 150ms ease; }
        [data-support-chat] .sc-menu-option:hover { background: var(--panel-hover); }
        /* Opción elegida: todo el renglón remarcado en azul y el texto en negritas azul fuerte (la regla general de peso 400
           se aplica directo al <span>, por eso se le da la negrita a él) */
        [data-support-chat] .sc-menu-option[aria-selected="true"],
        [data-support-chat] .sc-menu-option[aria-selected="true"]:hover { background: var(--sc-blue-soft); color: var(--sc-blue-strong); }
        [data-support-chat] .sc-menu-option[aria-selected="true"] span { font-weight: 700; color: var(--sc-blue-strong); }
        [data-support-chat] .sc-menu-option[aria-selected="true"] svg { color: var(--sc-blue-strong); }
        /* Lista de conectados: como el panel lateral derecho de Administración, el contenido se desvanece 40px arriba y
           abajo siguiendo el desplazamiento (al llegar al principio o al final el borde queda nítido). */
        @@property --sc-fade-top { syntax: '<length>'; inherits: false; initial-value: 0px; }
        @@property --sc-fade-bottom { syntax: '<length>'; inherits: false; initial-value: 0px; }
        @keyframes sc-fade-top { from { --sc-fade-top: 0px; } to { --sc-fade-top: 40px; } }
        @keyframes sc-fade-bottom { from { --sc-fade-bottom: 40px; } to { --sc-fade-bottom: 0px; } }
        @supports (animation-timeline: scroll()) {
            [data-support-chat] [data-support-online-users] {
                -webkit-mask-image: linear-gradient(to bottom, transparent 0, #000 var(--sc-fade-top), #000 calc(100% - var(--sc-fade-bottom)), transparent 100%);
                mask-image: linear-gradient(to bottom, transparent 0, #000 var(--sc-fade-top), #000 calc(100% - var(--sc-fade-bottom)), transparent 100%);
                animation: sc-fade-top linear both, sc-fade-bottom linear both;
                animation-timeline: scroll(self), scroll(self);
                animation-range: 0px 40px, calc(100% - 40px) 100%;
            }
        }
        /* Foro: un separador por día y cada mensaje en su tarjeta */
        /* El área que se desplaza queda 20px separada del borde de arriba y de abajo de la caja: ahí se cortan los mensajes
           en seco, sin desvanecido, y nunca tocan el borde. Mientras se muestra el aviso de quién escribe, abajo se deja
           lugar para él. */
        [data-support-chat] #chat-messages { top: 20px; bottom: 20px; }
        [data-support-chat] .sc-feed { display: flex; flex-direction: column; align-items: stretch; gap: 20px; padding: 0 20px; }
        [data-support-chat] .sc-feed.is-typing { padding-bottom: 50px; }
        [data-support-chat] .sc-feed > * { flex-shrink: 0; }
        [data-support-chat] .sc-day { align-self: stretch; display: flex; align-items: center; gap: 15px; color: var(--panel-muted); }
        [data-support-chat] .sc-day::before, [data-support-chat] .sc-day::after { content: ''; height: 1px; flex: 1 1 0; background: var(--panel-border); opacity: .6; }
        [data-support-chat] .sc-day > span { display: inline-flex; min-height: 36px; align-items: center; padding: 0 20px; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); line-height: 1; white-space: nowrap; }
        /* Mensajes como WhatsApp, con las medidas del sistema: 20px de relleno y de separación, letra de 15px y foto de 50px.
           Los tuyos van a la derecha en azul; los de los demás a la izquierda en blanco con su foto. Los seguidos de la misma
           persona se agrupan: solo el primero lleva nombre, foto y "pico", y la foto queda pegada a la altura del pico. */
        [data-support-chat] .sc-msg { position: relative; display: flex; width: 100%; align-items: flex-start; gap: 20px; animation: sc-post-in 420ms cubic-bezier(.16, 1, .3, 1) backwards; }
        [data-support-chat] .sc-msg:hover { z-index: 5; }
        [data-support-chat] .sc-msg.is-reacting { z-index: 30; }
        [data-support-chat] .sc-msg.is-reacting .sc-bubble { filter: brightness(.96); }
        [data-support-chat] .sc-msg.is-mine { justify-content: flex-end; }
        /* El chip de reacciones sobresale 15px del globo: se suma ese espacio para que debajo sigan quedando 20px libres */
        [data-support-chat] .sc-msg.has-reactions { margin-bottom: 15px; }
        [data-support-chat] .sc-msg-avatar { width: 50px; flex: none; }
        [data-support-chat] .sc-msg-avatar .sc-avatar { height: 50px; width: 50px; }
        [data-support-chat] .sc-msg.is-cont .sc-msg-avatar > * { visibility: hidden; }
        [data-support-chat] .sc-bubble-wrap { position: relative; display: flex; min-width: 0; max-width: min(620px, 75%); flex-direction: column; align-items: flex-start; }
        [data-support-chat] .sc-msg.is-mine .sc-bubble-wrap { align-items: flex-end; }
        [data-support-chat] .sc-bubble { position: relative; display: flex; min-width: 0; max-width: 100%; flex-direction: column; gap: 20px; padding: 20px; border-radius: 18px; background: var(--sc-other-bg); color: var(--panel-text); transition: filter 150ms ease; }
        [data-support-chat] .sc-msg.is-mine .sc-bubble { background: var(--sc-mine-bg); }
        [data-support-chat] .sc-msg.is-mention:not(.is-mine) .sc-bubble { box-shadow: inset 4px 0 0 var(--chat-green); }
        /* Pico: sale de la esquina de arriba, a la misma altura que el borde de arriba de la foto */
        [data-support-chat] .sc-msg.is-first:not(.is-mine) .sc-bubble:not(.is-sticker) { border-top-left-radius: 0; }
        [data-support-chat] .sc-msg.is-first.is-mine .sc-bubble:not(.is-sticker) { border-top-right-radius: 0; }
        [data-support-chat] .sc-msg.is-first .sc-bubble:not(.is-sticker)::before { content: ''; position: absolute; top: 0; left: -10px; height: 15px; width: 11px; background: inherit; clip-path: polygon(0 0, 100% 0, 100% 100%); }
        [data-support-chat] .sc-msg.is-first.is-mine .sc-bubble:not(.is-sticker)::before { left: auto; right: -10px; clip-path: polygon(0 0, 100% 0, 0 100%); }
        [data-support-chat] .sc-bname-row { display: flex; min-width: 0; align-items: center; gap: 15px; }
        [data-support-chat] .sc-msg.is-cont .sc-bname-row { display: none; }
        [data-support-chat] .sc-bname { min-width: 0; font-size: 15px; font-weight: 600; line-height: 1.3; color: hsl(var(--name-h, 220) 62% var(--sc-name-l)); transition: opacity 150ms ease; }
        [data-support-chat] .sc-bname:hover { opacity: .75; }
        /* Al buscar o filtrar se muestran nombre y foto en todos, porque los mensajes de en medio pueden quedar ocultos */
        [data-support-chat] #chat-messages.is-filtering .sc-msg.is-cont .sc-bname-row { display: flex; }
        [data-support-chat] #chat-messages.is-filtering .sc-msg.is-cont .sc-msg-avatar > * { visibility: visible; }
        /* Texto y hora en la misma línea (la hora se alinea con el último renglón); si no cabe, la hora baja a la derecha */
        [data-support-chat] .sc-bline { position: relative; display: flex; min-width: 0; justify-content: flex-end; }
        [data-support-chat] .sc-bline.has-text { display: block; }
        [data-support-chat] .sc-bline.has-text .sc-btime { position: absolute; right: 0; bottom: 0; }
        [data-support-chat] .sc-btime-space { display: inline-block; height: 0; overflow: hidden; margin-left: 20px; visibility: hidden; font-size: 15px; white-space: nowrap; vertical-align: baseline; }
        [data-support-chat] .sc-btext { min-width: 0; margin: 0; font-size: 15px; line-height: 1.45; color: var(--panel-text); white-space: pre-wrap; overflow-wrap: anywhere; }
        [data-support-chat] .sc-btext.is-deleted { font-style: italic; color: var(--panel-muted); }
        [data-support-chat] .sc-btime { flex: none; font-size: 15px; line-height: 1.3; color: var(--panel-muted); white-space: nowrap; }
        [data-support-chat] .sc-tag { display: inline-flex; flex: none; min-height: 30px; align-items: center; margin-block: -8px; padding: 0 10px; border-radius: 9999px; background: var(--panel-hover); font-size: 15px; line-height: 1; color: var(--panel-text); }
        [data-support-chat] .sc-tag.is-mention { background: color-mix(in srgb, var(--chat-green) 14%, var(--panel-surface)); color: var(--chat-green); }
        /* Sticker solo: sin globo, como en WhatsApp, con la hora encima de la imagen */
        [data-support-chat] .sc-sticker { display: block; height: 180px; width: 180px; border-radius: 18px; object-fit: cover; }
        [data-support-chat] .sc-bubble.is-sticker { padding: 0; background: transparent; box-shadow: none; }
        [data-support-chat] .sc-bubble.is-sticker .sc-bline { position: absolute; right: 10px; bottom: 10px; }
        [data-support-chat] .sc-bubble.is-sticker .sc-btime { display: inline-flex; height: 30px; align-items: center; padding: 0 10px; border-radius: 9999px; background: rgba(0, 0, 0, .55); line-height: 1; color: #fff; }
        /* Fotos dentro del globo: una grande o varias en cuadrícula */
        [data-support-chat] .sc-bimgs { display: grid; grid-template-columns: repeat(2, 140px); gap: 15px; }
        [data-support-chat] .sc-bimgs.is-single { grid-template-columns: minmax(0, 300px); }
        [data-support-chat] .sc-bimg { display: block; overflow: hidden; border-radius: 18px; transition: opacity 150ms ease; }
        [data-support-chat] .sc-bimg:hover { opacity: .9; }
        [data-support-chat] .sc-bimg img { display: block; height: 140px; width: 100%; object-fit: cover; }
        [data-support-chat] .sc-bimgs.is-single .sc-bimg img { height: auto; max-height: 320px; }
        /* Documentos: tarjeta dentro del globo con ícono, nombre y tipo/tamaño */
        [data-support-chat] .sc-bfile { display: flex; width: 300px; max-width: 100%; align-items: center; gap: 15px; padding: 20px; border-radius: 18px; background: color-mix(in srgb, var(--panel-text) 6%, transparent); color: var(--panel-text); transition: background-color 150ms ease; }
        [data-support-chat] .sc-bfile:hover { background: color-mix(in srgb, var(--panel-text) 10%, transparent); }
        [data-support-chat] .sc-bfile-icon { display: grid; height: 50px; width: 50px; flex: none; place-items: center; border-radius: 18px; background: var(--sc-blue); color: #fff; }
        [data-support-chat] .sc-bfile.is-pdf .sc-bfile-icon { background: #dc2626; }
        [data-support-chat] .sc-bfile.is-sheet .sc-bfile-icon { background: #16a34a; }
        [data-support-chat] .sc-bfile.is-zip .sc-bfile-icon { background: #b45309; }
        [data-support-chat] .sc-bfile-text { display: flex; min-width: 0; flex: 1 1 auto; flex-direction: column; gap: 15px; }
        [data-support-chat] .sc-bfile-name { font-size: 15px; line-height: 1.3; }
        [data-support-chat] .sc-bfile-meta { font-size: 15px; line-height: 1.3; color: var(--panel-muted); }
        /* Reacciones ya puestas: chip pegado a la parte de abajo del globo, alineado con el texto (20px) */
        [data-support-chat] .sc-reactions { position: absolute; bottom: -15px; left: 20px; z-index: 2; display: inline-flex; height: 30px; align-items: center; gap: 5px; padding: 0 10px; border: 1px solid color-mix(in srgb, var(--panel-border) 45%, transparent); border-radius: 9999px; background: var(--panel-surface); box-shadow: 0 1px 3px rgba(15, 23, 42, .14); font-size: 15px; line-height: 1; color: var(--panel-text); cursor: pointer; transition: transform 150ms ease; }
        [data-support-chat] .sc-reactions:hover { transform: scale(1.06); }
        [data-support-chat] .sc-reactions.is-mine-reacted { border-color: color-mix(in srgb, var(--sc-blue) 45%, transparent); }
        [data-support-chat] .sc-reactions-count { font-size: 15px; color: var(--panel-muted); }
        /* Carita para reaccionar: oculta, solo aparece al pasar el cursor por el mensaje (en celular se usa mantener presionado) */
        [data-support-chat] .sc-react-trigger { position: absolute; top: 50%; right: -56px; display: grid; height: 36px; width: 36px; place-items: center; border: 1px solid var(--panel-border); border-radius: 9999px; background: var(--panel-surface); color: var(--panel-muted); box-shadow: 0 2px 6px rgba(15, 23, 42, .12); opacity: 0; pointer-events: none; translate: 0 -50%; transition: opacity 150ms ease, color 150ms ease; }
        [data-support-chat] .sc-react-trigger:hover { color: var(--panel-text); }
        [data-support-chat] .sc-msg.is-mine .sc-react-trigger { right: auto; left: -56px; }
        @media (hover: hover) and (pointer: fine) {
            [data-support-chat] .sc-msg:hover .sc-react-trigger { opacity: 1; pointer-events: auto; }
        }
        /* Menú de reacciones flotante sobre el globo */
        [data-support-chat] .sc-picker { position: absolute; bottom: calc(100% + 10px); left: 0; z-index: 25; display: flex; gap: 5px; padding: 5px; border-radius: 9999px; background: var(--panel-surface); box-shadow: 0 10px 30px rgba(15, 23, 42, .2), 0 0 0 1px rgba(15, 23, 42, .06); transform-origin: bottom left; }
        [data-support-chat] .sc-picker.is-below { bottom: auto; top: calc(100% + 10px); transform-origin: top left; }
        [data-support-chat] .sc-msg.is-mine .sc-picker { left: auto; right: 0; transform-origin: bottom right; }
        [data-support-chat] .sc-msg.is-mine .sc-picker.is-below { transform-origin: top right; }
        [data-support-chat] .sc-picker-btn { display: grid; height: 50px; width: 50px; place-items: center; border-radius: 9999px; font-size: 26px; line-height: 1; cursor: pointer; transition: transform 150ms cubic-bezier(.16, 1, .3, 1), background-color 150ms ease; }
        [data-support-chat] .sc-picker-btn:hover { background: var(--panel-hover); transform: scale(1.15); }
        [data-support-chat] .sc-picker-btn.is-on { background: var(--sc-blue-soft); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--sc-blue) 35%, transparent); }
        /* Con recorte de texto los 20px se miden de letra a letra (sin el aire extra de la línea), igual que en el resto del sistema;
           entre renglones de un mismo mensaje también quedan 20px */
        @supports (text-box: trim-both cap alphabetic) {
            [data-support-chat] :is(.sc-bname, .sc-btext, .sc-btime, .sc-bfile-name, .sc-bfile-meta):not(#_) { line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; }
            [data-support-chat] .sc-bubble.is-sticker .sc-btime:not(#_) { line-height: 1; text-box: normal; }
        }
        /* En pantallas táctiles, mantener presionado abre las reacciones (sin seleccionar texto ni abrir el menú del sistema) */
        @media (pointer: coarse) {
            [data-support-chat] .sc-bubble { -webkit-user-select: none; user-select: none; -webkit-touch-callout: none; }
        }
        [data-support-chat] .sc-empty { align-self: stretch; display: flex; flex-direction: column; align-items: center; gap: 20px; padding: 50px 20px; text-align: center; }
        [data-support-chat] .sc-empty p.sc-muted { margin-top: 0; }
        [data-support-chat] .sc-empty-icon { display: grid; height: 50px; width: 50px; place-items: center; border: 1px solid var(--panel-border); border-radius: 9999px; color: var(--panel-muted); animation: sc-breathe 2.4s ease-in-out infinite; }
        /* Vida: los bloques entran con un deslizamiento corto y las fotos de «En línea ahora» tienen un aro que gira, como en Administración */
        [data-support-chat] .sc-rise { animation: sc-rise 560ms cubic-bezier(.16, 1, .3, 1) backwards; animation-delay: calc(var(--d, 0) * 80ms); }
        [data-support-chat] .sc-side-row .sc-avatar::after { content: ''; position: absolute; inset: -1px; border-radius: 9999px; background: conic-gradient(from 0deg, transparent 0 60%, rgba(0, 0, 0, .5) 96%, transparent 100%); -webkit-mask: radial-gradient(farthest-side, transparent calc(100% - 2.5px), #000 calc(100% - 1.5px), #000 calc(100% - .75px), transparent 100%); mask: radial-gradient(farthest-side, transparent calc(100% - 2.5px), #000 calc(100% - 1.5px), #000 calc(100% - .75px), transparent 100%); will-change: rotate; animation: sc-ring 2.8s linear infinite; animation-delay: calc(var(--i, 0) * -350ms); pointer-events: none; }
        html.module-dark-theme [data-support-chat] .sc-side-row .sc-avatar::after { background: conic-gradient(from 0deg, transparent 0 60%, rgba(255, 255, 255, .6) 96%, transparent 100%); }
        [data-support-chat] .sc-online-dot { z-index: 1; animation: sc-pulse 2.4s ease-out infinite; animation-delay: calc(var(--i, 0) * -400ms); }
        @keyframes sc-rise { from { opacity: 0; translate: 0 12px; } }
        @keyframes sc-post-in { from { opacity: 0; translate: 0 8px; } }
        @keyframes sc-ring { to { rotate: 360deg; } }
        @keyframes sc-pulse { 0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, .45); } 70%, 100% { box-shadow: 0 0 0 7px rgba(16, 185, 129, 0); } }
        @keyframes sc-breathe { 0%, 100% { opacity: 1; } 50% { opacity: .5; } }
        @media (prefers-reduced-motion: reduce) {
            [data-support-chat] :is(.sc-rise, .sc-msg, .sc-online-dot, .sc-empty-icon), [data-support-chat] .sc-side-row .sc-avatar::after { animation: none; }
        }
        /* «En línea ahora»: lista como «Apartados» de Administración (círculos de 50px, nombre y correo con 20px entre ellos) */
        [data-support-chat] .sc-side-list { overflow: hidden; border: 1px solid var(--panel-border); border-radius: 18px; background: var(--panel-surface); }
        [data-support-chat] .sc-side-row { display: flex; width: 100%; min-width: 0; align-items: center; gap: 15px; padding: 20px; color: var(--panel-text); transition: background-color 150ms ease; animation: sc-side-drop 450ms cubic-bezier(.16, 1, .3, 1) both; animation-delay: calc(var(--i, 0) * 60ms); }
        [data-support-chat] .sc-side-row:hover { background: var(--panel-hover); }
        [data-support-chat] .sc-avatar { position: relative; display: grid; height: 50px; width: 50px; flex: none; place-items: center; border: 1px solid var(--panel-border); border-radius: 9999px; background: var(--sc-soft); font-size: 15px; font-weight: 600; color: var(--panel-text); }
        [data-support-chat] .sc-online-dot { position: absolute; right: 0; bottom: 0; height: 12px; width: 12px; border: 2px solid var(--panel-surface); border-radius: 9999px; background: #10b981; }
        [data-support-chat] .sc-side-text { display: flex; min-width: 0; flex: 1 1 auto; flex-direction: column; gap: 15px; }
        [data-support-chat] .sc-side-name { display: block; font-weight: 600; line-height: 15px; color: var(--panel-text); transition: opacity 150ms ease; }
        [data-support-chat] .sc-side-name:hover { opacity: .7; }
        [data-support-chat] .sc-side-name .sc-you { font-weight: 400; color: var(--panel-muted); }
        [data-support-chat] .sc-side-meta { display: block; line-height: 15px; color: var(--panel-muted); }
        [data-support-chat] .sc-clip { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
        [data-support-chat] .sc-side-empty { padding: 20px; color: var(--panel-muted); }
        @supports (text-box: trim-both cap alphabetic) {
            [data-support-chat] .sc-side-text:not(#_) { gap: 20px; }
            [data-support-chat] :is(.sc-side-name, .sc-side-meta):not(#_) { line-height: calc(.7em + 20px); text-box: trim-both cap alphabetic; }
            [data-support-chat] .sc-clip:not(#_) { overflow: clip; overflow-clip-margin: 6px; }
        }
        @keyframes sc-side-drop { from { opacity: 0; transform: translateY(-8px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) { [data-support-chat] .sc-side-row { animation: none; } }
        /* Botón principal en negro (blanco en oscuro), como «Agregar» de Administración */
        [data-support-chat] .chat-primary {
            border: 1px solid var(--panel-text);
            background-color: var(--panel-text);
            color: var(--panel-surface);
            transition: opacity 150ms ease;
        }
        [data-support-chat] .chat-primary:hover:not(:disabled) { opacity: .85; }
        /* Puntitos de «escribiendo» (mismos que en Preguntas) */
        .chat-typing-dot { width: 4px; height: 4px; border-radius: 9999px; background: currentColor; animation: chat-typing 1.2s infinite ease-in-out; }
        .chat-typing-dot:nth-child(2) { animation-delay: 0.18s; }
        .chat-typing-dot:nth-child(3) { animation-delay: 0.36s; }
        @keyframes chat-typing { 0%, 60%, 100% { transform: translateY(0); opacity: 0.35; } 30% { transform: translateY(-5px); opacity: 1; } }
        @media (prefers-reduced-motion: reduce) { .chat-typing-dot { animation-duration: 2.4s; } }
        [data-support-chat] .clock-link { color: var(--chat-green); transition: opacity 150ms ease; }
        [data-support-chat] .clock-link:hover { opacity: .75; }
        [data-support-chat] [class~="text-black"],
        [data-support-chat] [class~="text-zinc-700"],
        [data-support-chat] [class~="text-gray-700"] { color: var(--panel-text) !important; }
        [data-support-chat] [class~="text-zinc-500"],
        [data-support-chat] [class~="text-zinc-600"],
        [data-support-chat] [class~="text-zinc-400"],
        [data-support-chat] [class~="text-gray-500"],
        [data-support-chat] [class~="text-gray-400"],
        [data-support-chat] [class~="text-gray-300"] { color: var(--panel-muted) !important; }
        [data-support-chat] [class~="bg-white"],
        [data-support-chat] [class~="bg-white/95"],
        [data-support-chat] [class~="bg-white/90"],
        [data-support-chat] [class~="bg-white/75"],
        [data-support-chat] [class~="bg-white/70"],
        [data-support-chat] [class~="bg-white/65"],
        [data-support-chat] [class~="bg-white/60"],
        [data-support-chat] [class~="bg-white/55"],
        [data-support-chat] [class~="bg-white/35"] { background-color: var(--panel-surface) !important; }
        [data-support-chat] [class~="bg-zinc-50"],
        [data-support-chat] [class~="bg-zinc-100"] { background-color: var(--panel-subtle) !important; }
        [data-support-chat] [class~="bg-black"] { background-color: var(--panel-button) !important; }
        [data-support-chat] [class~="text-white"] { color: var(--panel-button-text) !important; }
        [data-support-chat] [class~="border-zinc-200"],
        [data-support-chat] [class~="border-zinc-300"] { border-color: var(--panel-border) !important; }
        [data-support-chat] [class~="ring-zinc-200"] { --tw-ring-color: var(--panel-border) !important; }
        [data-support-chat] [class~="hover:bg-zinc-100"]:hover,
        [data-support-chat] [class~="focus:bg-zinc-100"]:focus { background-color: var(--panel-hover) !important; }
        [data-support-chat] :is(input, textarea, select):focus,
        [data-support-chat] :is(input, textarea, select):focus-visible {
            border-color: var(--panel-border) !important;
            box-shadow: none !important;
            outline: none !important;
        }
        [data-support-chat] :is(input, textarea, select) { color-scheme: inherit; }
        [data-support-chat] p { line-height: 30px; }
        /* Texto que puede partirse en varias líneas: 20px de espacio entre una línea y la siguiente (igual que el Cronómetro) */
        [data-support-chat] p.chat-sub { line-height: 35px; margin-bottom: -10px; }
        /* El scroll solo aparece con el puntero encima (igual que en los demás módulos) */
        [data-support-chat] .support-chat-scrollbar {
            scrollbar-width: thin;
            scrollbar-color: transparent transparent;
            scrollbar-gutter: auto;
            overscroll-behavior: contain;
        }
        [data-support-chat] .support-chat-scrollbar:hover {
            scrollbar-color: var(--panel-accent) transparent;
        }
        [data-support-chat] .support-chat-scrollbar::-webkit-scrollbar {
            width: 4px;
            height: 4px;
        }
        [data-support-chat] .support-chat-scrollbar::-webkit-scrollbar-track {
            background: transparent;
        }
        [data-support-chat] .support-chat-scrollbar::-webkit-scrollbar-button {
            display: none;
            width: 0;
            height: 0;
        }
        [data-support-chat] .support-chat-scrollbar::-webkit-scrollbar-thumb {
            background: transparent;
            border-radius: 9999px;
            border: 0;
            background-clip: border-box;
        }
        [data-support-chat] .support-chat-scrollbar:hover::-webkit-scrollbar-thumb {
            background: var(--panel-accent);
        }
        .support-message-input {
            scrollbar-width: none;
            -ms-overflow-style: none;
        }
        [data-support-chat] .support-message-input:focus,
        [data-support-chat] .support-message-input:focus-visible {
            border-color: var(--panel-border) !important;
            box-shadow: none !important;
            outline: none !important;
            --tw-ring-color: transparent !important;
        }
        .support-message-input::-webkit-scrollbar {
            display: none;
            width: 0;
            height: 0;
        }
        @media print {
            #main-nav, #logo-sidebar, .no-print { display: none !important; }
            #main-content { margin-left: 0 !important; padding-top: 0 !important; }
            [data-support-chat] { overflow: visible !important; }
            [data-support-chat] > div { min-width: 0 !important; zoom: 1 !important; }
        }

        @media (max-width: 1279px) {
            [data-support-chat] main { min-height: 0; }
            [data-support-chat] .sc-box { flex: none; height: max(560px, calc(var(--app-dvh) - 183px)); }
            [data-support-chat] [data-support-online-users] { max-height: 362px; }
        }
        /* En celular el botón de enviar queda solo con su ícono para que el campo de escribir tenga espacio */
        @media (max-width: 639px) {
            [data-support-chat] .sc-composer #chat-send { width: 50px; padding-inline: 0; }
            [data-support-chat] .sc-composer .sc-send-label { display: none; }
            [data-support-chat] .sc-composer > .grid { column-gap: 15px; }
            [data-support-chat] .sc-composer .support-message-input { padding-right: 50px; }
            [data-support-chat] .sc-filter { flex-basis: 100%; }
            /* En celular se usan las mismas medidas que ya tenía el chat: 15px de relleno y foto de 40px */
            [data-support-chat] .sc-feed { padding-inline: 15px; }
            [data-support-chat] .sc-msg { gap: 15px; }
            [data-support-chat] .sc-bubble-wrap { max-width: calc(100% - 55px); }
            [data-support-chat] .sc-msg.is-mine .sc-bubble-wrap { max-width: 85%; }
            [data-support-chat] .sc-bubble { padding: 15px; }
            [data-support-chat] .sc-msg-avatar { width: 40px; }
            [data-support-chat] .sc-msg-avatar .sc-avatar { height: 40px; width: 40px; }
            [data-support-chat] .sc-reactions { left: 15px; }
            [data-support-chat] .sc-bimgs { grid-template-columns: repeat(2, minmax(0, 120px)); gap: 10px; }
            [data-support-chat] .sc-bimgs .sc-bimg img { height: 120px; }
            [data-support-chat] .sc-bimgs.is-single .sc-bimg img { height: auto; }
            [data-support-chat] .sc-bfile { width: 260px; padding: 15px; }
            [data-support-chat] .sc-sticker { height: 150px; width: 150px; }
        }
    </style>
</div>

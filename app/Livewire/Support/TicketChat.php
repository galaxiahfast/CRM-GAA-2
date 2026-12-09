<?php

namespace App\Livewire\Support;

use App\Models\Role;
use App\Models\SupportChatMessage;
use App\Models\SupportChatMessageReaction;
use App\Models\User;
use App\Services\Notifications\SystemNotificationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class TicketChat extends Component
{
    use WithFileUploads;

    public string $message = '';

    /** Archivos listos para enviar (hasta MAX_FILES por mensaje). */
    public array $files = [];

    /** Selección nueva del selector de archivos: se suma a $files. */
    public $newFiles = [];

    /** Cuántos mensajes se cargan (los más recientes); «Cargar anteriores» suma otros tantos. */
    public int $messageLimit = 150;

    public bool $hasOlderMessages = false;

    /** Total de mensajes guardados (el foro no se borra: se muestran los más recientes y «Cargar anteriores» trae más). */
    public int $totalMessages = 0;

    private const MAX_FILES = 10;

    private const FILE_MIMES = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'zip'];

    private const IMAGE_MIMES = ['jpg', 'jpeg', 'png', 'webp'];

    private const STICKERS = [
        'fry-sospecha' => 'img/support/stickers/fry-sospecha.jpg',
        'avestruz-genial' => 'img/support/stickers/avestruz-genial.jpg',
        'ternura' => 'img/support/stickers/ternura.jpg',
    ];

    /** @var array<int, array<string, mixed>> */
    public array $messages = [];

    /** @var array<int, array{id: int, type: string, name: string, email: string, handle: string, initials: string, photo_url: ?string}> */
    public array $mentionSuggestions = [];

    /** @var array<int, array{id: int, name: string, email: string, initials: string, photo_url: ?string, is_current: bool}> */
    public array $onlineUsers = [];

    /** Personas que están escribiendo ahora (sin contarte a ti). @var array<int, array{id: int, name: string, initials: string, photo_url: ?string}> */
    public array $typingUsers = [];

    public string $todayLabel = '';

    public ?int $automatedUserId = null;

    /** @var array<int, int> */
    public array $alwaysOnlineUserIds = [];

    /** Cambia con cada intento de envío para que el aviso emergente de error vuelva a mostrarse. */
    public int $errorSeq = 0;

    public function mount(): void
    {
        abort_unless(auth()->check(), 403);

        $now = Carbon::now($this->timezone());
        $this->todayLabel = $now->locale('es')->translatedFormat('d M Y');
        $this->automatedUserId = (int) $this->automatedUser()->id;
        $this->alwaysOnlineUserIds = User::query()
            ->whereIn('email', (array) config('support.always_online_emails', []))
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $this->refreshMessages();
    }

    public function updatedMessage(string $value): void
    {
        $this->announceTyping($value);

        if (! preg_match('/(?:^|\s)@([\pL\pN._-]*)$/u', $value, $matches)) {
            $this->mentionSuggestions = [];

            return;
        }

        $this->mentionSuggestions = $this->findMentionSuggestions($matches[1] ?? '');
    }

    public function selectMention(int $userId): void
    {
        if ($userId === 0 && preg_match('/(?:^|\s)@[\pL\pN._-]*$/u', $this->message)) {
            $this->message = preg_replace('/@([\pL\pN._-]*)$/u', '@todos ', $this->message, 1) ?? $this->message;
            $this->mentionSuggestions = [];

            return;
        }

        $user = User::query()
            ->select(['id', 'name', 'last_name', 'email', 'profile_photo_path'])
            ->whereKey($userId)
            ->whereKeyNot(auth()->id())
            ->first();

        if (! $user || ! preg_match('/(?:^|\s)@[\pL\pN._-]*$/u', $this->message)) {
            $this->mentionSuggestions = [];

            return;
        }

        $this->message = preg_replace(
            '/@([\pL\pN._-]*)$/u',
            '@'.$this->mentionHandle($user).' ',
            $this->message,
            1
        ) ?? $this->message;
        $this->mentionSuggestions = [];
    }

    public function appendEmoji(string $emoji): void
    {
        $allowed = ['😀', '😂', '😊', '😍', '👍', '👏', '🙏', '🎉', '❤️', '✅', '👀', '🤝'];

        if (! in_array($emoji, $allowed, true) || mb_strlen($this->message.$emoji) > 1000) {
            return;
        }

        $this->message .= $emoji;
        $this->updatedMessage($this->message);
    }

    /** Suma los archivos elegidos a los que ya estaban (máximo 10); los que no cumplan se descartan y se avisa. */
    public function updatedNewFiles(): void
    {
        $this->errorSeq++;
        $incoming = is_array($this->newFiles) ? $this->newFiles : [$this->newFiles];
        $this->newFiles = [];
        $this->resetValidation('newFiles');

        foreach ($incoming as $file) {
            if (! $file) {
                continue;
            }
            if (count($this->files) >= self::MAX_FILES) {
                $this->addError('newFiles', 'Puedes adjuntar hasta '.self::MAX_FILES.' archivos por mensaje.');
                break;
            }
            $name = $file->getClientOriginalName();
            $extension = strtolower($file->getClientOriginalExtension());
            if (! in_array($extension, self::FILE_MIMES, true)) {
                $this->addError('newFiles', "«{$name}» no se puede adjuntar: usa imágenes JPG, PNG o WebP, o archivos PDF, Word, Excel, CSV, TXT o ZIP.");

                continue;
            }
            if (in_array($extension, self::IMAGE_MIMES, true) && $file->getSize() > 5 * 1024 * 1024) {
                $this->addError('newFiles', "La imagen «{$name}» supera los 5 MB.");

                continue;
            }
            if ($file->getSize() > 10 * 1024 * 1024) {
                $this->addError('newFiles', "El archivo «{$name}» supera los 10 MB.");

                continue;
            }
            $this->files[] = $file;
        }
    }

    public function removeFile(int $index): void
    {
        unset($this->files[$index]);
        $this->files = array_values($this->files);
        $this->resetValidation('newFiles');
    }

    public function loadOlderMessages(): void
    {
        $this->messageLimit += 150;
        $this->refreshMessages();
    }

    public function sendSticker(string $stickerKey): void
    {
        $this->errorSeq++;
        $user = auth()->user();
        abort_unless($user, 403);

        if (! array_key_exists($stickerKey, self::STICKERS)) {
            return;
        }

        $rateKey = 'support-chat:'.$user->getAuthIdentifier();
        if (RateLimiter::tooManyAttempts($rateKey, 12)) {
            $this->addError('message', 'Espera unos segundos antes de enviar más mensajes.');

            return;
        }

        RateLimiter::hit($rateKey, 60);
        SupportChatMessage::create([
            'user_id' => $user->getAuthIdentifier(),
            'message' => '',
            'sticker_key' => $stickerKey,
        ]);

        $this->refreshMessages();
        $this->dispatch('support-message-sent');
    }

    public function sendMessage(): void
    {
        $this->errorSeq++;
        $user = auth()->user();
        abort_unless($user, 403);

        $validated = $this->validate([
            'message' => ['nullable', 'string', 'max:1000'],
        ], [
            'message.max' => 'El mensaje no puede superar los 1000 caracteres.',
        ]);

        if (trim((string) ($validated['message'] ?? '')) === '' && $this->files === []) {
            $this->addError('message', 'Escribe un mensaje o adjunta un archivo antes de enviar.');

            return;
        }

        $rateKey = 'support-chat:'.$user->getAuthIdentifier();
        if (RateLimiter::tooManyAttempts($rateKey, 12)) {
            $this->addError('message', 'Espera unos segundos antes de enviar más mensajes.');

            return;
        }

        RateLimiter::hit($rateKey, 60);

        $stored = [];
        try {
            foreach ($this->files as $file) {
                $isImage = in_array(strtolower($file->getClientOriginalExtension()), self::IMAGE_MIMES, true);
                $stored[] = [
                    'path' => $file->storePublicly($isImage ? 'support-chat-images' : 'support-chat-files', 'public'),
                    'name' => $file->getClientOriginalName(),
                    'mime' => $file->getMimeType(),
                    'size' => $file->getSize(),
                    'kind' => $isImage ? 'image' : 'file',
                ];
            }

            $message = SupportChatMessage::create([
                'user_id' => $user->getAuthIdentifier(),
                'message' => trim((string) ($validated['message'] ?? '')),
                'attachments' => $stored === [] ? null : $stored,
            ]);
        } catch (Throwable $exception) {
            foreach ($stored as $file) {
                Storage::disk('public')->delete($file['path']);
            }

            throw $exception;
        }

        $this->notifyMentionedUsers($message, $user);
        $this->respondAsAutomatedUser($message, $user);

        Cache::forget($this->typingKey((int) $user->getAuthIdentifier()));
        $this->reset(['message', 'files', 'newFiles']);
        $this->mentionSuggestions = [];
        $this->refreshMessages();
        $this->dispatch('support-message-sent');
    }

    public function refreshMessages(): void
    {
        $this->ensureCurrentGreeting();
        $this->messages = $this->recentMessages();
        $this->markChatSeen();
        $this->refreshOnlineUsers();
        $this->typingUsers = $this->typingNow();
        $this->dispatch('support-messages-refreshed');
    }

    private function typingKey(int $userId): string
    {
        return 'support-chat-typing:'.$userId;
    }

    /** Avisa a los demás que estás escribiendo (dura unos segundos y se renueva con cada tecla). */
    private function announceTyping(string $value): void
    {
        $key = $this->typingKey((int) auth()->id());

        if (trim($value) === '') {
            Cache::forget($key);

            return;
        }

        Cache::put($key, true, now()->addSeconds(6));
    }

    /** @return array<int, array{id: int, name: string, initials: string, photo_url: ?string}> */
    private function typingNow(): array
    {
        $me = (int) auth()->id();

        return collect($this->onlineUsers)
            ->filter(fn (array $user): bool => $user['id'] !== $me && $user['id'] !== (int) $this->automatedUserId && Cache::has($this->typingKey($user['id'])))
            ->map(fn (array $user): array => ['id' => $user['id'], 'name' => $user['name'], 'initials' => $user['initials'], 'photo_url' => $user['photo_url']])
            ->values()
            ->all();
    }

    /** Marca el chat como leído para el globo de mensajes pendientes del menú superior. */
    private function markChatSeen(): void
    {
        DB::table('users')->where('id', auth()->id())->update(['support_chat_seen_at' => now()]);
        $this->dispatch('support-chat-seen');
    }

    public function toggleReaction(int $messageId, string $reaction): void
    {
        // Solo «Me gusta» y «No me gusta». Un «Me encanta» de antes cuenta como «Me gusta».
        abort_unless(in_array($reaction, ['like', 'dislike'], true), 422);

        $message = SupportChatMessage::query()->findOrFail($messageId);
        $userId = (int) auth()->id();
        abort_unless($userId > 0, 403);

        $existing = SupportChatMessageReaction::query()
            ->where('support_chat_message_id', $message->id)
            ->where('user_id', $userId)
            ->first();

        if ($existing && $this->normalizedReaction($existing->reaction) === $reaction) {
            $existing->delete();
        } elseif ($existing) {
            $existing->update(['reaction' => $reaction]);
        } else {
            SupportChatMessageReaction::create([
                'support_chat_message_id' => $message->id,
                'user_id' => $userId,
                'reaction' => $reaction,
            ]);
        }

        $this->refreshMessages();
    }

    public function downloadPdf(): StreamedResponse
    {
        abort_unless(auth()->check(), 403);

        $messages = $this->recentMessages(includePdfPhotos: true);
        $date = Carbon::now($this->timezone());
        $pdf = Pdf::loadView('pdf.support-ticket-conversation', [
            'messages' => $messages,
            'dateLabel' => $date->locale('es')->translatedFormat('l d \d\e F \d\e Y'),
            'generatedAt' => $date->format('d/m/Y H:i'),
            'generatedBy' => trim((auth()->user()->name ?? '').' '.(auth()->user()->last_name ?? '')),
        ])->setPaper('a4');

        return response()->streamDownload(
            static fn () => print $pdf->output(),
            'conversacion-soporte-'.$date->format('Y-m-d').'.pdf',
            ['Content-Type' => 'application/pdf']
        );
    }

    /** @return array<int, array<string, mixed>> */
    private function recentMessages(bool $includePdfPhotos = false): array
    {
        $currentUserId = (int) auth()->id();

        // Los mensajes se conservan: se cargan los más recientes y «Cargar anteriores» trae más
        $this->totalMessages = SupportChatMessage::query()->withTrashed()->count();
        $this->hasOlderMessages = $this->totalMessages > $this->messageLimit;
        $mentionPattern = '/(?:^|\s)@todos\b|@[\pL\pN._-]+-'.$currentUserId.'\b/ui';

        return SupportChatMessage::query()
            ->withTrashed()
            ->with([
                'user:id,name,last_name,email,profile_photo_path',
                'reactions:id,support_chat_message_id,user_id,reaction',
                'reactions.user:id,name,last_name',
            ])
            ->latest('created_at')
            ->latest('id')
            ->limit($this->messageLimit)
            ->get()
            ->reverse()
            ->values()
            ->map(function (SupportChatMessage $message) use ($currentUserId, $includePdfPhotos, $mentionPattern): array {
                $createdAt = $message->created_at->timezone($this->timezone());
                $isToday = $createdAt->isSameDay(Carbon::now($this->timezone()));
                $reactions = $message->reactions->map(function ($reaction) {
                    $reaction->reaction = $this->normalizedReaction($reaction->reaction);

                    return $reaction;
                });
                $attachments = $message->trashed() ? [] : $this->attachmentsOf($message);

                return [
                    'id' => $message->id,
                    'user_id' => (int) $message->user_id,
                    'name' => trim(($message->user?->name ?? 'Usuario').' '.($message->user?->last_name ?? '')),
                    'email' => $message->user?->email ?? 'Correo no disponible',
                    'message' => $message->trashed() ? '' : $message->message,
                    'message_html' => $message->trashed() ? '' : $this->highlightMentions($message->message),
                    'attachments' => $attachments,
                    'sticker_url' => ! $message->trashed() && isset(self::STICKERS[$message->sticker_key])
                        ? url('/'.self::STICKERS[$message->sticker_key])
                        : null,
                    'automatic_key' => $message->automatic_key,
                    'photo_url' => $message->user ? $this->profilePhotoUrl($message->user) : null,
                    'pdf_photo_data' => $includePdfPhotos && $message->user ? $this->profilePhotoDataUri($message->user) : null,
                    'time' => $createdAt->format('H:i'),
                    'date_key' => $createdAt->toDateString(),
                    'date_label' => ($isToday ? 'Hoy · ' : '').$createdAt->locale('es')->translatedFormat('D d M'),
                    'is_mine' => (int) $message->user_id === $currentUserId,
                    'is_deleted' => $message->trashed(),
                    // Para el filtro del foro: tus mensajes, los que te mencionan y los que traen archivos
                    'has_files' => $attachments !== [] || (! $message->trashed() && isset(self::STICKERS[$message->sticker_key])),
                    'mentions_me' => ! $message->trashed() && preg_match($mentionPattern, (string) $message->message) === 1,
                    'reactions' => [
                        'like' => $reactions->where('reaction', 'like')->count(),
                        'dislike' => $reactions->where('reaction', 'dislike')->count(),
                    ],
                    'my_reaction' => $reactions->firstWhere('user_id', $currentUserId)?->reaction,
                    // Quiénes reaccionaron con cada una (para el globo al pasar el cursor)
                    'reaction_users' => collect(['like', 'dislike'])->mapWithKeys(fn (string $type): array => [
                        $type => $reactions->where('reaction', $type)
                            ->map(fn ($reaction): string => (int) $reaction->user_id === $currentUserId
                                ? 'Tú'
                                : trim(($reaction->user?->name ?? 'Usuario').' '.($reaction->user?->last_name ?? '')))
                            ->values()->all(),
                    ])->all(),
                ];
            })
            ->all();
    }

    /** @return array<int, array{id: int, type: string, name: string, email: string, handle: string, initials: string, photo_url: ?string}> */
    private function findMentionSuggestions(string $query): array
    {
        $needle = Str::lower(trim($query));
        $searchTerm = collect(preg_split('/[-._\s]+/', $needle))
            ->filter()
            ->first();

        $people = User::query()
            ->select(['id', 'name', 'last_name', 'email', 'profile_photo_path'])
            ->whereKeyNot((int) auth()->id())
            ->when($searchTerm, function ($builder) use ($searchTerm): void {
                $like = '%'.$searchTerm.'%';
                $builder->where(function ($query) use ($like): void {
                    $query->where('name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->orderBy('name')
            ->orderBy('last_name')
            ->limit(25)
            ->get()
            ->map(function (User $user): array {
                $name = $this->userName($user);

                return [
                    'id' => (int) $user->id,
                    'type' => 'user',
                    'name' => $name,
                    'email' => $user->email,
                    'handle' => $this->mentionHandle($user),
                    'initials' => $this->initials($name),
                    'photo_url' => $this->profilePhotoUrl($user),
                ];
            })
            ->filter(function (array $user) use ($needle): bool {
                if ($needle === '') {
                    return true;
                }

                return Str::contains(Str::lower($user['handle'].' '.$user['name'].' '.$user['email']), $needle);
            })
            ->take(6)
            ->values()
            ->all();

        $everyone = ($needle === '' || Str::contains('todos', $needle)) ? [[
            'id' => 0,
            'type' => 'everyone',
            'name' => 'Todos',
            'email' => 'Notificar a todos los colaboradores',
            'handle' => 'todos',
            'initials' => '@',
            'photo_url' => null,
        ]] : [];

        return [...$everyone, ...$people];
    }

    private function notifyMentionedUsers(SupportChatMessage $message, User $sender): void
    {
        $mentionsEveryone = preg_match('/(?:^|\s)@todos\b/ui', $message->message) === 1;
        preg_match_all('/@([\pL\pN._-]+-(\d+))\b/u', $message->message, $matches, PREG_SET_ORDER);

        if (! $mentionsEveryone && $matches === []) {
            return;
        }

        $handlesById = collect($matches)
            ->mapWithKeys(fn (array $match): array => [(int) $match[2] => $match[1]])
            ->except([(int) $sender->id]);

        if (! $mentionsEveryone && $handlesById->isEmpty()) {
            return;
        }

        $recipients = User::query()
            ->select(['id', 'name', 'last_name', 'email'])
            ->whereNotIn('id', array_filter([(int) $sender->id, $this->automatedUserId]))
            ->when(! $mentionsEveryone, fn ($query) => $query->whereKey($handlesById->keys()))
            ->get()
            ->filter(fn (User $user): bool => $mentionsEveryone || $handlesById->get((int) $user->id) === $this->mentionHandle($user));

        $senderName = $this->userName($sender);
        $notificationService = app(SystemNotificationService::class);

        foreach ($recipients as $recipient) {
            $notificationService->sendToUser($recipient, [
                'category' => 'support',
                'severity' => 'info',
                'title' => $mentionsEveryone ? 'Mensaje para todos en Soporte' : 'Te mencionaron en Soporte',
                'message' => $senderName.($mentionsEveryone ? ' envió un mensaje para todos: ' : ' te mencionó: ').Str::limit($message->message, 180),
                'action_url' => route('soporte.ticket'),
                'context' => [
                    'support_message_id' => $message->id,
                    'sender_id' => $sender->id,
                ],
            ]);
        }
    }

    private function refreshOnlineUsers(): void
    {
        $currentUserId = (int) auth()->id();

        try {
            // Misma regla que en todo el sistema: los agentes siempre; los demás si tienen la web abierta
            $onlineIds = User::query()->online()->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->push($currentUserId)
                ->push($this->automatedUserId)
                ->merge($this->alwaysOnlineUserIds)
                ->filter()
                ->unique()
                ->values();

            $previewCount = app()->isLocal()
                ? (int) config('support.online_preview_count', 0)
                : 0;
            if ($previewCount > 0) {
                $onlineIds = $onlineIds
                    ->merge(User::query()->orderBy('name')->orderBy('last_name')->limit($previewCount)->pluck('id'))
                    ->unique()
                    ->values();
            }

            $this->onlineUsers = User::query()
                ->select(['id', 'name', 'last_name', 'email', 'profile_photo_path'])
                ->whereKey($onlineIds)
                ->orderBy('name')
                ->orderBy('last_name')
                ->limit(20)
                ->get()
                ->map(function (User $user) use ($currentUserId): array {
                    $name = $this->userName($user);

                    return [
                        'id' => (int) $user->id,
                        'name' => $name,
                        'email' => $user->email,
                        'initials' => $this->initials($name),
                        'photo_url' => $this->profilePhotoUrl($user),
                        'is_current' => (int) $user->id === $currentUserId,
                    ];
                })
                ->sortByDesc('is_current')
                ->values()
                ->all();
        } catch (Throwable) {
            $this->onlineUsers = User::query()
                ->select(['id', 'name', 'last_name', 'email', 'profile_photo_path'])
                ->whereKey(array_filter([$currentUserId, $this->automatedUserId, ...$this->alwaysOnlineUserIds]))
                ->get()
                ->map(function (User $user) use ($currentUserId): array {
                    $name = $this->userName($user);

                    return [
                        'id' => (int) $user->id,
                        'name' => $name,
                        'email' => $user->email,
                        'initials' => $this->initials($name),
                        'photo_url' => $this->profilePhotoUrl($user),
                        'is_current' => (int) $user->id === $currentUserId,
                    ];
                })
                ->sortByDesc('is_current')
                ->values()
                ->all();
        }
    }

    private function mentionHandle(User $user): string
    {
        $slug = Str::slug($this->userName($user));

        return ($slug !== '' ? $slug : 'usuario').'-'.$user->id;
    }

    private function highlightMentions(string $message): string
    {
        $escapedMessage = e($message);

        return preg_replace(
            '/(@todos\b|@[\pL\pN._-]+-\d+\b)/ui',
            '<span class="font-semibold text-blue-600">$1</span>',
            $escapedMessage
        ) ?? $escapedMessage;
    }

    /**
     * Archivos de un mensaje con el mismo formato, vengan de la lista nueva o de las columnas anteriores.
     *
     * @return list<array{url: string, name: string, size: int, is_image: bool}>
     */
    private function attachmentsOf(SupportChatMessage $message): array
    {
        $files = (array) $message->attachments;
        if ($files === []) {
            // Mensajes anteriores: una imagen y/o un archivo en sus propias columnas
            if ($message->image_path) {
                $files[] = ['path' => $message->image_path, 'name' => $message->image_original_name, 'size' => 0, 'kind' => 'image'];
            }
            if ($message->attachment_path) {
                $files[] = ['path' => $message->attachment_path, 'name' => $message->attachment_original_name, 'size' => (int) $message->attachment_size, 'kind' => 'file'];
            }
        }

        return collect($files)->map(fn (array $file): array => [
            'url' => $this->supportImageUrl((string) $file['path']),
            'name' => (string) ($file['name'] ?? basename((string) $file['path'])),
            'size' => (int) ($file['size'] ?? 0),
            'is_image' => ($file['kind'] ?? 'file') === 'image',
        ])->all();
    }

    private function supportImageUrl(string $path): string
    {
        if (config('filesystems.disks.public.driver') === 'local') {
            return url('/storage/'.ltrim($path, '/'));
        }

        return Storage::disk('public')->url($path);
    }

    private function userName(User $user): string
    {
        return trim($user->name.' '.($user->last_name ?? '')) ?: 'Usuario';
    }

    private function initials(string $name): string
    {
        return collect(preg_split('/\s+/', trim($name)))
            ->filter()
            ->take(1)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('') ?: '?';
    }

    private function profilePhotoUrl(User $user): ?string
    {
        $automatedUser = (array) config('support.automated_user', []);

        if ($user->email === ($automatedUser['email'] ?? 'lucia.soporte@sistema.local')) {
            return url('/'.ltrim((string) ($automatedUser['avatar'] ?? 'img/bots/lucia-soporte.png'), '/'));
        }

        if (! $user->profile_photo_path) {
            return null;
        }

        if (config('filesystems.disks.public.driver') === 'local') {
            // Si la foto ya no está en el disco se muestran las iniciales (no una imagen rota con su texto alternativo)
            if (! \Illuminate\Support\Facades\Storage::disk('public')->exists(ltrim($user->profile_photo_path, '/'))) {
                return null;
            }

            return url('/storage/'.ltrim($user->profile_photo_path, '/'));
        }

        return $user->profile_photo_url;
    }

    private function profilePhotoDataUri(User $user): ?string
    {
        $automatedUser = (array) config('support.automated_user', []);

        if ($user->email === ($automatedUser['email'] ?? 'lucia.soporte@sistema.local')) {
            $path = realpath(public_path(ltrim((string) ($automatedUser['avatar'] ?? 'img/bots/lucia-soporte.png'), '/')));
        } elseif ($user->profile_photo_path && config('filesystems.disks.public.driver') === 'local') {
            $storageRoot = realpath(storage_path('app/public'));
            $path = realpath(storage_path('app/public/'.ltrim($user->profile_photo_path, '/')));

            if (! $storageRoot || ! $path || ! str_starts_with($path, $storageRoot.DIRECTORY_SEPARATOR)) {
                return null;
            }
        } else {
            return null;
        }

        if (! $path || ! is_file($path) || filesize($path) > 5 * 1024 * 1024) {
            return null;
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            return null;
        }

        $mime = mime_content_type($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }

    private function greetingForHour(int $hour): string
    {
        if ($hour < 12) {
            return 'Buenos días';
        }

        if ($hour < 19) {
            return 'Buenas tardes';
        }

        return 'Buenas noches';
    }

    private function respondAsAutomatedUser(SupportChatMessage $message, User $sender): void
    {
        if ((int) $sender->id === (int) $this->automatedUserId || ! $this->messageAddressesAutomatedUser($message->message)) {
            return;
        }

        $automaticKey = 'bot-reply:'.$message->id;

        $reply = $this->automatedReplyFor($message->message, $sender);
        $helpRecipient = $this->messageNeedsHumanAttention($message->message)
            ? $this->helpRecipient()
            : null;

        if ($helpRecipient) {
            $reply .= "\n\n@".$this->mentionHandle($helpRecipient).' ¿puedes revisar esta solicitud de ayuda?';
        }

        SupportChatMessage::query()->insertOrIgnore([
            'user_id' => $this->automatedUserId ?: $this->automatedUser()->id,
            'message' => $reply,
            'automatic_key' => $automaticKey,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $botReply = SupportChatMessage::query()->where('automatic_key', $automaticKey)->first();
        $botUser = User::query()->find($this->automatedUserId);

        if ($botReply && $botUser && $helpRecipient) {
            $this->notifyMentionedUsers($botReply, $botUser);
        }
    }

    private function messageNeedsHumanAttention(string $message): bool
    {
        $text = Str::lower(Str::ascii($message));

        return Str::contains($text, [
            'ayuda', 'soporte', 'problema', 'error', 'falla', 'no funciona',
            'no puedo', 'urgente', 'incidente', 'reportar',
        ]);
    }

    private function helpRecipient(): ?User
    {
        $recipient = User::query()
            ->where('is_support_help_recipient', true)
            ->oldest('id')
            ->first();

        if ($recipient) {
            return $recipient;
        }

        $email = trim((string) config('support.help_recipient_email'));

        $recipient = $email !== ''
            ? User::query()->where('email', $email)->first()
            : null;

        if ($recipient) {
            $recipient->forceFill(['is_support_help_recipient' => true])->saveQuietly();
        }

        return $recipient;
    }

    private function messageAddressesAutomatedUser(string $message): bool
    {
        $normalized = Str::lower(Str::ascii(trim($message)));

        if ($normalized === '') {
            return false;
        }

        $mentionsBotById = preg_match(
            '/@[\pL\pN._-]+-'.preg_quote((string) $this->automatedUserId, '/').'\b/ui',
            $message
        ) === 1;

        // Se le habla por su nombre («Lucía, …» o «@lucia»), sin importar acentos ni mayúsculas
        $botName = preg_quote(Str::lower(Str::ascii((string) config('support.automated_user.name', 'Lucía'))), '/');

        return $mentionsBotById
            || preg_match('/(?:^|\s)@'.$botName.'\b/u', $normalized) === 1
            || preg_match('/^'.$botName.'(?:\s|[,.:;!?])/u', $normalized) === 1;
    }

    private function automatedReplyFor(string $message, User $sender): string
    {
        $text = Str::lower(Str::ascii($message));
        $firstName = trim((string) $sender->name) ?: 'colaborador';

        if (Str::contains($text, ['contrasena', 'password', 'clave', 'no puedo entrar', 'iniciar sesion'])) {
            return 'Para cambiar tu contraseña, abre Mi cuenta, entra a Mi perfil y busca la sección Cambiar contraseña. Si olvidaste la actual, utiliza “¿Olvidaste tu contraseña?” en el inicio de sesión.';
        }

        if (Str::contains($text, ['cronometro', 'temporizador', 'actividad', 'control de horas', 'registrar tiempo'])) {
            return 'Entra a Monitoreo > Control de Actividades > Cronómetro. Selecciona el cliente y la actividad, y después pulsa Iniciar actividad. Solo puede existir un cronómetro activo a la vez.';
        }

        if (Str::contains($text, ['reloj checador', 'entrada', 'salida', 'marcar hora', 'asistencia'])) {
            return 'Puedes consultar tus registros en Monitoreo > Control de Horas > Reloj checador. Ahí encontrarás entradas, salidas y el resumen del periodo seleccionado.';
        }

        if (Str::contains($text, ['perfil', 'foto', 'correo', 'nombre', 'apellido', 'cuenta'])) {
            return 'Abre Mi cuenta y selecciona Mi perfil. Desde Editar perfil puedes actualizar nombres, apellidos, correo, descripción, fotografía y opciones de seguridad.';
        }

        if (Str::contains($text, ['ticket', 'soporte', 'problema', 'error', 'falla', 'ayuda'])) {
            return 'Cuéntame brevemente qué apartado presenta el problema y qué estabas intentando hacer. También puedes adjuntar una imagen o un archivo para que el equipo de soporte tenga más contexto.';
        }

        if (Str::contains($text, ['archivo', 'adjuntar', 'imagen', 'documento', 'sticker', 'emoji'])) {
            return 'Debajo del campo de mensaje encontrarás opciones para adjuntar imágenes, archivos, emojis y stickers. Selecciona el contenido y después pulsa Enviar.';
        }

        if (Str::contains($text, ['gracias', 'muchas gracias', 'te agradezco'])) {
            return 'Con gusto, '.$firstName.'. Si necesitas otra cosa, mencióname nuevamente.';
        }

        if (Str::contains($text, ['adios', 'hasta luego', 'nos vemos'])) {
            return 'Hasta luego, '.$firstName.'. Estaré disponible cuando vuelvas a necesitar ayuda.';
        }

        if (Str::contains($text, ['hola', 'buenos dias', 'buenas tardes', 'buenas noches', 'que tal'])) {
            return 'Hola, '.$firstName.'. Puedo ayudarte con tu perfil, contraseña, control de horas, cronómetro, archivos y soporte. ¿Qué necesitas consultar?';
        }

        return 'No identifiqué con claridad la consulta. Puedo ayudarte con perfil, contraseña, control de horas, cronómetro, archivos o soporte. Escríbeme uno de esos temas para orientarte.';
    }

    private function ensureCurrentGreeting(): void
    {
        $now = Carbon::now($this->timezone());
        $period = match (true) {
            $now->hour < 12 => 'morning',
            $now->hour < 19 => 'afternoon',
            default => 'night',
        };
        $automaticKey = 'daily-greeting:'.$now->toDateString().':'.$period;

        $loadedGreeting = collect($this->messages)->firstWhere('automatic_key', $automaticKey);
        if ($loadedGreeting && $this->hourMatchesGreetingPeriod((int) substr($loadedGreeting['time'], 0, 2), $period)) {
            return;
        }

        $existingGreeting = SupportChatMessage::withTrashed()
            ->where('automatic_key', $automaticKey)
            ->first();

        if ($existingGreeting) {
            $this->repairAutomaticMessageTimezone($existingGreeting, $period);

            return;
        }

        SupportChatMessage::query()->insertOrIgnore([
            'user_id' => $this->automatedUserId ?: $this->automatedUser()->id,
            'message' => $this->greetingForHour($now->hour),
            'automatic_key' => $automaticKey,
            'created_at' => $now->copy()->timezone($this->applicationTimezone()),
            'updated_at' => $now->copy()->timezone($this->applicationTimezone()),
        ]);
    }

    private function repairAutomaticMessageTimezone(SupportChatMessage $message, string $period): void
    {
        if ($message->trashed() || $this->hourMatchesGreetingPeriod(
            $message->created_at->timezone($this->timezone())->hour,
            $period
        )) {
            return;
        }

        $corrected = Carbon::parse((string) $message->getRawOriginal('created_at'), 'UTC')
            ->timezone($this->applicationTimezone());

        if (! $this->hourMatchesGreetingPeriod($corrected->copy()->timezone($this->timezone())->hour, $period)) {
            return;
        }

        DB::table('support_chat_messages')
            ->where('id', $message->id)
            ->update([
                'created_at' => $corrected,
                'updated_at' => $corrected,
            ]);
    }

    private function hourMatchesGreetingPeriod(int $hour, string $period): bool
    {
        return match ($period) {
            'morning' => $hour < 12,
            'afternoon' => $hour >= 12 && $hour < 19,
            'night' => $hour >= 19,
            default => false,
        };
    }

    private function automatedUser(): User
    {
        // El agente de soporte es una cuenta con rol de Administrador (igual que los demás agentes). Si todavía no existe
        // ese rol, se usa el rol operativo de siempre (no se crean roles nuevos desde aquí).
        $role = Role::query()->where('permission_profile', Role::PROFILE_ADMINISTRATOR)->orderBy('id')->first()
            ?? Role::query()->firstOrCreate(
                ['role' => 'Auxiliar'],
                ['description' => 'Rol operativo predeterminado', 'permission_profile' => Role::PROFILE_AUXILIARY]
            );
        $settings = (array) config('support.automated_user', []);

        $user = User::query()->firstOrCreate(
            ['email' => $settings['email'] ?? 'lucia.soporte@sistema.local'],
            [
                'name' => $settings['name'] ?? 'Lucía',
                'last_name' => $settings['last_name'] ?? 'Soporte del CRM (bot)',
                'email_verified_at' => now(),
                'password' => Str::random(64),
                'role_id' => $role->id,
            ]
        );

        $expectedIdentity = [
            'name' => $settings['name'] ?? 'Lucía',
            'last_name' => $settings['last_name'] ?? 'Soporte del CRM (bot)',
        ];

        if ($user->only(array_keys($expectedIdentity)) !== $expectedIdentity) {
            $user->updateQuietly($expectedIdentity);
        }

        return $user;
    }

    public function render(): View
    {
        return view('livewire.support.ticket-chat')->layout('layouts.app');
    }

    private function applicationTimezone(): string
    {
        return (string) config('app.timezone', 'UTC');
    }

    private function normalizedReaction(?string $reaction): ?string
    {
        return $reaction === 'heart' ? 'like' : $reaction;
    }

    private function timezone(): string
    {
        return (string) config('support.timezone', 'America/Mexico_City');
    }
}

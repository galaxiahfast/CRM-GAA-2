<?php

namespace Tests\Feature;

use App\Livewire\Support\QuestionsBot;
use App\Livewire\Support\TicketChat;
use App\Models\Role;
use App\Models\SupportChatMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SupportModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_pages_require_an_authenticated_user(): void
    {
        $this->get(route('soporte.ticket'))->assertRedirect(route('login'));
        $this->get(route('soporte.preguntas'))->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_open_both_support_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('soporte.ticket'))
            ->assertOk()
            ->assertSee('Chat general de soporte')
            ->assertSeeText('Soporte')
            ->assertSeeText('Centro de ayuda')
            ->assertSeeText('Descargar guía PDF')
            ->assertSee('Buscar por nombre, correo o contenido', false)
            ->assertSee('data-support-chat-panel', false)
            ->assertSee('grid-template-columns: minmax(0, 1fr) 400px', false)
            ->assertSee('panel-scroll-thumb', false)
            ->assertSee('xl:px-[50px]', false)
            ->assertSee('support-message-input', false);

        $this->actingAs($user)
            ->get(route('soporte.preguntas'))
            ->assertOk()
            ->assertSee('Asistente de preguntas')
            ->assertSeeText('Soporte')
            ->assertSeeText('Centro de ayuda')
            ->assertSeeText('Preguntas')
            ->assertSee('xl:px-[50px]', false)
            ->assertSee('support-questions-card', false)
            ->assertSee('support-questions-grid', false)
            ->assertSee('grid-template-columns: 260px 390px minmax(440px, 1fr)', false)
            ->assertSee('panel-scroll-thumb', false)
            ->assertSeeText('Descargar guía PDF')
            ->assertSeeText('Tutorial rápido');
    }

    public function test_authenticated_user_can_download_the_daily_conversation_as_pdf(): void
    {
        $user = User::factory()->create([
            'name' => 'Laura',
            'last_name' => 'Méndez',
            'email' => 'laura@example.test',
        ]);

        SupportChatMessage::create([
            'user_id' => $user->id,
            'message' => 'Conversación incluida en el documento PDF.',
        ]);

        Livewire::actingAs($user)
            ->test(TicketChat::class)
            ->call('downloadPdf')
            ->assertFileDownloaded('conversacion-soporte-'.now(config('support.timezone'))->format('Y-m-d').'.pdf');
    }

    public function test_authenticated_user_can_download_the_questions_conversation_as_pdf(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:15', config('support.timezone')));
        $user = User::factory()->create([
            'name' => 'Marina',
            'last_name' => 'Manrique',
        ]);

        Livewire::actingAs($user)
            ->test(QuestionsBot::class)
            ->call('ask', 'inicio', 'que_es')
            ->call('downloadPdf')
            ->assertFileDownloaded('conversacion-asistente-2026-08-20-143015.pdf');

        Carbon::setTestNow();
    }

    public function test_chat_stores_the_message_with_its_authenticated_author(): void
    {
        $user = User::factory()->create([
            'name' => 'Ana',
            'last_name' => 'Pérez',
            'email' => 'ana@example.test',
        ]);
        RateLimiter::clear('support-chat:'.$user->id);

        Livewire::actingAs($user)
            ->test(TicketChat::class)
            ->set('message', 'Necesito ayuda con un reporte.')
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSet('message', '')
            ->assertSee('ANA PÉREZ')
            ->assertSee('ana@example.test')
            ->assertSee('Necesito ayuda con un reporte.');

        $this->assertDatabaseHas('support_chat_messages', [
            'user_id' => $user->id,
            'message' => 'Necesito ayuda con un reporte.',
        ]);
    }

    public function test_user_can_send_an_image_and_add_an_emoji(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        RateLimiter::clear('support-chat:'.$user->id);
        $image = UploadedFile::fake()->image('captura.png', 640, 480);

        $component = Livewire::actingAs($user)
            ->test(TicketChat::class)
            ->call('appendEmoji', '😊')
            ->assertSet('message', '😊')
            ->set('newFiles', [$image])
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSee('captura.png');

        $storedMessage = SupportChatMessage::query()
            ->where('user_id', $user->id)
            ->where('message', '😊')
            ->firstOrFail();

        $stored = $storedMessage->attachments[0];
        $this->assertSame('captura.png', $stored['name']);
        $this->assertSame('image', $stored['kind']);
        Storage::disk('public')->assertExists($stored['path']);
        $component->assertSee('/storage/'.$stored['path'], false);
    }

    public function test_user_can_send_an_allowed_file_and_one_of_the_available_stickers(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        RateLimiter::clear('support-chat:'.$user->id);
        $attachment = UploadedFile::fake()->create('informe.txt', 24, 'text/plain');

        $component = Livewire::actingAs($user)
            ->test(TicketChat::class)
            ->set('newFiles', [$attachment])
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSee('informe.txt')
            ->call('sendSticker', 'ternura')
            ->assertSee('img/support/stickers/ternura.jpg', false)
            ->call('sendSticker', 'sticker-no-permitido');

        $storedFile = SupportChatMessage::query()
            ->where('user_id', $user->id)
            ->whereNotNull('attachments')
            ->firstOrFail();

        Storage::disk('public')->assertExists($storedFile->attachments[0]['path']);
        $this->assertSame('informe.txt', $storedFile->attachments[0]['name']);
        $this->assertSame(1, SupportChatMessage::query()->where('sticker_key', 'ternura')->count());
        $this->assertSame(0, SupportChatMessage::query()->where('sticker_key', 'sticker-no-permitido')->count());
        $component->assertSee('/storage/'.$storedFile->attachments[0]['path'], false);
    }

    public function test_the_chat_shows_who_is_typing_without_counting_yourself(): void
    {
        $writer = User::factory()->create(['name' => 'Aaron', 'last_name' => 'Yama']);
        $reader = User::factory()->create(['name' => 'Marina', 'last_name' => 'Manrique']);
        foreach ([$writer, $reader] as $person) {
            $person->forceFill(['last_seen_at' => now()])->save();
        }

        // Aaron escribe: en su propio chat no aparece, en el de Marina sí
        $writerChat = Livewire::actingAs($writer)->test(TicketChat::class)->set('message', 'Hola, una duda');
        $writerChat->call('refreshMessages')->assertSet('typingUsers', []);

        Livewire::actingAs($reader)->test(TicketChat::class)
            ->call('refreshMessages')
            ->assertSee('AARON está escribiendo')
            ->assertSeeHtml('data-typing-indicator');

        // Al borrar el texto o enviarlo, deja de aparecer
        $this->actingAs($writer);
        $writerChat->set('message', '');
        Livewire::actingAs($reader)->test(TicketChat::class)->call('refreshMessages')->assertDontSee('está escribiendo');
    }

    public function test_a_message_accepts_up_to_ten_files_and_rejects_the_rest(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        RateLimiter::clear('support-chat:'.$user->id);

        $files = array_map(fn (int $n) => UploadedFile::fake()->create("doc{$n}.txt", 5, 'text/plain'), range(1, 12));

        $component = Livewire::actingAs($user)
            ->test(TicketChat::class)
            ->set('newFiles', $files)
            ->assertHasErrors('newFiles');

        $this->assertCount(10, $component->get('files'));

        $component->call('removeFile', 0)->assertCount('files', 9);
        $component->call('sendMessage')->assertHasNoErrors()->assertSet('files', []);

        $this->assertCount(9, SupportChatMessage::query()->where('user_id', $user->id)->firstOrFail()->attachments);
    }

    public function test_users_can_react_to_messages_and_change_or_remove_their_reaction(): void
    {
        $author = User::factory()->create();
        $reactingUser = User::factory()->create();
        $message = SupportChatMessage::create([
            'user_id' => $author->id,
            'message' => 'Mensaje para reaccionar.',
        ]);

        $component = Livewire::actingAs($reactingUser)
            ->test(TicketChat::class)
            ->call('toggleReaction', $message->id, 'like')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('support_chat_message_reactions', [
            'support_chat_message_id' => $message->id,
            'user_id' => $reactingUser->id,
            'reaction' => 'like',
        ]);

        $component->call('toggleReaction', $message->id, 'dislike');

        $this->assertDatabaseMissing('support_chat_message_reactions', [
            'support_chat_message_id' => $message->id,
            'user_id' => $reactingUser->id,
            'reaction' => 'like',
        ]);
        $this->assertDatabaseHas('support_chat_message_reactions', [
            'support_chat_message_id' => $message->id,
            'user_id' => $reactingUser->id,
            'reaction' => 'dislike',
        ]);

        $component->call('toggleReaction', $message->id, 'dislike');

        $this->assertDatabaseMissing('support_chat_message_reactions', [
            'support_chat_message_id' => $message->id,
            'user_id' => $reactingUser->id,
        ]);
    }

    public function test_only_like_and_dislike_exist_and_an_old_heart_counts_as_like(): void
    {
        $author = User::factory()->create();
        $reactingUser = User::factory()->create();
        $message = SupportChatMessage::create([
            'user_id' => $author->id,
            'message' => 'Mensaje con una reacción anterior.',
        ]);
        DB::table('support_chat_message_reactions')->insert([
            'support_chat_message_id' => $message->id,
            'user_id' => $reactingUser->id,
            'reaction' => 'heart',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $component = Livewire::actingAs($reactingUser)->test(TicketChat::class);
        $shown = collect($component->get('messages'))->firstWhere('id', $message->id);

        $this->assertSame(['like' => 1, 'dislike' => 0], $shown['reactions']);
        $this->assertSame('like', $shown['my_reaction']);
        $component->assertDontSee('Me encanta');

        // Pulsar «Me gusta» sobre un «Me encanta» de antes lo quita, igual que un «Me gusta»
        $component->call('toggleReaction', $message->id, 'like');
        $this->assertDatabaseMissing('support_chat_message_reactions', ['support_chat_message_id' => $message->id]);

        $component->call('toggleReaction', $message->id, 'heart')->assertStatus(422);
        $this->assertDatabaseMissing('support_chat_message_reactions', ['support_chat_message_id' => $message->id]);
    }

    public function test_automated_account_posts_one_greeting_per_time_period_and_stays_online(): void
    {
        $user = User::factory()->create();
        User::factory()->create([
            'name' => 'Lucía',
            'last_name' => 'Soporte',
            'email' => 'lucia.soporte@sistema.local',
        ]);
        User::factory()->create([
            'name' => 'Dioni',
            'last_name' => 'Colaborador',
            'email' => 'administrador@datamid.com.mx',
        ]);

        Carbon::setTestNow(Carbon::parse('2026-08-11 09:00:00', config('support.timezone')));

        $component = Livewire::actingAs($user)
            ->test(TicketChat::class)
            ->assertSee('LUCÍA SOPORTE DEL CRM (BOT)')
            ->assertSee('lucia.soporte@sistema.local')
            ->assertSee('img/bots/lucia-soporte.png', false)
            ->assertSee('Hoy')
            ->assertSee('Buenos días');

        $this->assertTrue(collect($component->get('onlineUsers'))->contains('email', 'lucia.soporte@sistema.local'));
        // Solo los agentes están siempre en línea; el administrador aparece únicamente si tiene la web abierta
        $this->assertFalse(collect($component->get('onlineUsers'))->contains('email', 'administrador@datamid.com.mx'));
        $this->assertDatabaseHas('users', [
            'email' => 'lucia.soporte@sistema.local',
            'name' => 'LUCÍA',
            'last_name' => 'SOPORTE DEL CRM (BOT)',
        ]);

        $component->set('message', '@luc');
        $this->assertTrue(collect($component->get('mentionSuggestions'))->contains('email', 'lucia.soporte@sistema.local'));

        $this->assertDatabaseHas('support_chat_messages', [
            'message' => 'Buenos días',
            'automatic_key' => 'daily-greeting:2026-08-11:morning',
        ]);

        $component->call('refreshMessages')->call('refreshMessages');
        $this->assertSame(1, SupportChatMessage::query()->where('automatic_key', 'daily-greeting:2026-08-11:morning')->count());

        Carbon::setTestNow(Carbon::parse('2026-08-11 15:00:00', config('support.timezone')));
        $component->call('refreshMessages')->assertSee('Buenas tardes');

        Carbon::setTestNow(Carbon::parse('2026-08-11 21:00:00', config('support.timezone')));
        $component->call('refreshMessages')->assertSee('Buenas noches');

        $this->assertSame(3, SupportChatMessage::query()->whereNotNull('automatic_key')->count());

        Carbon::setTestNow();
    }

    public function test_the_support_agent_only_answers_when_a_user_addresses_her_and_uses_local_rules(): void
    {
        $user = User::factory()->create(['name' => 'Marina']);
        RateLimiter::clear('support-chat:'.$user->id);

        $component = Livewire::actingAs($user)->test(TicketChat::class);

        $component
            ->set('message', 'Hola Carlos, ¿cómo estás?')
            ->call('sendMessage')
            ->assertHasNoErrors();

        $this->assertSame(0, SupportChatMessage::query()->where('automatic_key', 'like', 'bot-reply:%')->count());

        $component
            ->set('message', 'Lucía, olvidé mi contraseña')
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSee('Para cambiar tu contraseña');

        $question = SupportChatMessage::query()
            ->where('user_id', $user->id)
            ->where('message', 'Lucía, olvidé mi contraseña')
            ->firstOrFail();

        $this->assertDatabaseHas('support_chat_messages', [
            'automatic_key' => 'bot-reply:'.$question->id,
            'message' => 'Para cambiar tu contraseña, abre Mi cuenta, entra a Mi perfil y busca la sección Cambiar contraseña. Si olvidaste la actual, utiliza “¿Olvidaste tu contraseña?” en el inicio de sesión.',
        ]);
    }

    public function test_the_support_agent_mentions_and_notifies_the_help_recipient_when_someone_reports_a_problem(): void
    {
        $sender = User::factory()->create(['name' => 'Laura']);
        $helpRecipient = User::factory()->create([
            'name' => 'Dioni',
            'last_name' => 'Colaborador',
            'email' => 'administrador@datamid.com.mx',
        ]);
        RateLimiter::clear('support-chat:'.$sender->id);

        Livewire::actingAs($sender)
            ->test(TicketChat::class)
            ->set('message', 'Lucía, necesito ayuda porque aparece un error')
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSee('@dioni-colaborador-'.$helpRecipient->id);

        $notification = $helpRecipient->fresh()->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertSame('Te mencionaron en Soporte', $notification->data['title']);
        $this->assertStringContainsString('LUCÍA SOPORTE DEL CRM (BOT) te mencionó', $notification->data['message']);
        $this->assertSame(route('soporte.ticket'), $notification->data['action_url']);

        $helpRecipient->update([
            'name' => 'Nuevo nombre',
            'last_name' => 'Actualizado',
            'email' => 'correo-nuevo@example.test',
        ]);

        Livewire::actingAs($sender)
            ->test(TicketChat::class)
            ->set('message', 'Lucía, el sistema no funciona y necesito soporte')
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSee('@nuevo-nombre-actualizado-'.$helpRecipient->id);

        $this->assertTrue($helpRecipient->fresh()->is_support_help_recipient);
        $this->assertSame(2, $helpRecipient->fresh()->notifications()->count());

        $helpRecipient->delete();

        Livewire::actingAs($sender)
            ->test(TicketChat::class)
            ->set('message', 'Lucía, necesito ayuda con otra falla')
            ->call('sendMessage')
            ->assertHasNoErrors()
            ->assertSee('Cuéntame brevemente qué apartado presenta el problema');

        $this->assertDatabaseMissing('users', ['id' => $helpRecipient->id]);
        $this->assertSame(3, SupportChatMessage::query()->where('automatic_key', 'like', 'bot-reply:%')->count());
    }

    public function test_all_users_can_read_messages_sent_today(): void
    {
        $author = User::factory()->create([
            'name' => 'Carlos',
            'email' => 'carlos@example.test',
        ]);
        $reader = User::factory()->create();

        SupportChatMessage::create([
            'user_id' => $author->id,
            'message' => 'Mensaje compartido para todos.',
        ]);

        Livewire::actingAs($reader)
            ->test(TicketChat::class)
            ->assertSee('CARLOS')
            ->assertSee('carlos@example.test')
            ->assertSee('Mensaje compartido para todos.');
    }

    public function test_automatic_greeting_uses_the_application_storage_timezone(): void
    {
        config([
            'app.timezone' => 'America/Mexico_City',
            'support.timezone' => 'America/Mexico_City',
        ]);
        Carbon::setTestNow(Carbon::parse('2026-08-11 13:22:00', 'America/Mexico_City'));
        $user = User::factory()->create();

        $component = Livewire::actingAs($user)->test(TicketChat::class);
        $greeting = collect($component->get('messages'))->firstWhere(
            'automatic_key',
            'daily-greeting:2026-08-11:afternoon'
        );

        $this->assertSame('13:22', $greeting['time']);
        $this->assertSame('Buenas tardes', $greeting['message']);

        Carbon::setTestNow();
    }

    public function test_existing_greeting_with_utc_shift_is_repaired_on_the_server(): void
    {
        config([
            'app.timezone' => 'America/Mexico_City',
            'support.timezone' => 'America/Mexico_City',
        ]);
        Carbon::setTestNow(Carbon::parse('2026-08-11 13:30:00', 'America/Mexico_City'));
        $user = User::factory()->create();
        $supportAgent = User::factory()->create([
            'name' => 'Lucía',
            'last_name' => 'Soporte',
            'email' => 'lucia.soporte@sistema.local',
        ]);

        DB::table('support_chat_messages')->insert([
            'user_id' => $supportAgent->id,
            'message' => 'Buenas tardes',
            'automatic_key' => 'daily-greeting:2026-08-11:afternoon',
            'created_at' => '2026-08-11 19:22:00',
            'updated_at' => '2026-08-11 19:22:00',
        ]);

        $component = Livewire::actingAs($user)->test(TicketChat::class);
        $greeting = collect($component->get('messages'))->firstWhere(
            'automatic_key',
            'daily-greeting:2026-08-11:afternoon'
        );

        $this->assertSame('13:22', $greeting['time']);
        $this->assertDatabaseHas('support_chat_messages', [
            'automatic_key' => 'daily-greeting:2026-08-11:afternoon',
            'created_at' => '2026-08-11 13:22:00',
        ]);

        Carbon::setTestNow();
    }

    public function test_the_forum_keeps_every_message_and_nobody_can_delete_them(): void
    {
        $administratorRole = Role::create([
            'role' => 'Administrador',
            'permission_profile' => Role::PROFILE_ADMINISTRATOR,
        ]);
        $administrator = User::factory()->create(['role_id' => $administratorRole->id]);
        $author = User::factory()->create();
        $message = SupportChatMessage::create([
            'user_id' => $author->id,
            'message' => 'Mensaje que se queda en el foro.',
        ]);

        foreach ([$author, $administrator] as $user) {
            Livewire::actingAs($user)
                ->test(TicketChat::class)
                ->assertSee('Mensaje que se queda en el foro.')
                ->assertDontSee('Eliminar mensaje')
                ->assertDontSee('wire:confirm', false);
        }

        $this->assertFalse(method_exists(TicketChat::class, 'deleteMessage'));
        $this->assertNotSoftDeleted('support_chat_messages', ['id' => $message->id]);
    }

    public function test_the_forum_marks_mentions_files_and_your_own_messages_for_the_filter(): void
    {
        $reader = User::factory()->create(['name' => 'Laura', 'last_name' => 'Méndez']);
        $other = User::factory()->create();
        SupportChatMessage::create(['user_id' => $reader->id, 'message' => 'Mi propio mensaje.']);
        SupportChatMessage::create(['user_id' => $other->id, 'message' => 'Hola @laura-mendez-'.$reader->id.' ¿me ayudas?']);
        SupportChatMessage::create(['user_id' => $other->id, 'message' => '', 'sticker_key' => 'ternura']);

        $component = Livewire::actingAs($reader)->test(TicketChat::class);
        $messages = collect($component->get('messages'))->keyBy('message');

        $this->assertTrue($messages['Mi propio mensaje.']['is_mine']);
        $this->assertTrue($messages['Hola @laura-mendez-'.$reader->id.' ¿me ayudas?']['mentions_me']);
        $this->assertTrue($messages['']['has_files']);
        $this->assertSame(SupportChatMessage::withTrashed()->count(), $component->get('totalMessages'));

        $component
            ->assertSee('Te menciona')
            ->assertSee('data-mentions="1"', false)
            ->assertSee('data-files="1"', false)
            ->assertSee('Todos los mensajes')
            ->assertDontSee('Tutorial rápido');
    }

    public function test_profile_photos_are_rendered_in_ticket_chat(): void
    {
        // Las fotos solo se muestran si el archivo existe (si no, el chat usa las iniciales)
        \Illuminate\Support\Facades\Storage::fake('public');
        \Illuminate\Support\Facades\Storage::disk('public')->put('profile-photos/dioni.png', 'x');
        \Illuminate\Support\Facades\Storage::disk('public')->put('profile-photos/laura.png', 'x');

        $currentUser = User::factory()->create([
            'name' => 'Dioni',
            'email' => 'dioni-photo@example.test',
            'profile_photo_path' => 'profile-photos/dioni.png',
        ]);
        $otherUser = User::factory()->create([
            'name' => 'Laura',
            'email' => 'laura-photo@example.test',
            'profile_photo_path' => 'profile-photos/laura.png',
        ]);

        SupportChatMessage::create([
            'user_id' => $otherUser->id,
            'message' => 'Mensaje con fotografía de perfil.',
        ]);

        Livewire::actingAs($currentUser)
            ->test(TicketChat::class)
            ->assertSee('storage/profile-photos/dioni.png', false)
            ->assertSee('storage/profile-photos/laura.png', false)
            ->set('message', '@lau')
            ->assertSee('storage/profile-photos/laura.png', false);
    }

    public function test_users_can_search_and_select_a_mention_that_notifies_the_recipient(): void
    {
        $sender = User::factory()->create([
            'name' => 'Carlos',
            'last_name' => 'Gómez',
            'email' => 'carlos@example.test',
        ]);
        $recipient = User::factory()->create([
            'name' => 'Laura',
            'last_name' => 'Méndez',
            'email' => 'laura@example.test',
        ]);
        $unrelated = User::factory()->create();
        RateLimiter::clear('support-chat:'.$sender->id);

        $component = Livewire::actingAs($sender)
            ->test(TicketChat::class)
            ->set('message', 'Hola @lau')
            ->assertSee('LAURA MÉNDEZ')
            ->assertSee('laura@example.test')
            ->call('selectMention', $recipient->id)
            ->assertSet('message', 'Hola @laura-mendez-'.$recipient->id.' ')
            ->call('sendMessage')
            ->assertHasNoErrors();

        $component
            ->assertSee('@laura-mendez-'.$recipient->id)
            ->assertSee('<span class="font-semibold text-blue-600">@laura-mendez-'.$recipient->id.'</span>', false);

        $notification = $recipient->fresh()->notifications()->first();

        $this->assertNotNull($notification);
        $this->assertSame('support', $notification->data['category']);
        $this->assertSame('Te mencionaron en Soporte', $notification->data['title']);
        $this->assertStringContainsString('CARLOS GÓMEZ te mencionó', $notification->data['message']);
        $this->assertSame(route('soporte.ticket'), $notification->data['action_url']);
        $this->assertSame(0, $unrelated->fresh()->notifications()->count());
    }

    public function test_everyone_mention_notifies_every_user_except_the_sender(): void
    {
        $sender = User::factory()->create([
            'name' => 'Coordinador',
            'email' => 'coordinador@example.test',
        ]);
        $firstRecipient = User::factory()->create();
        $secondRecipient = User::factory()->create();
        RateLimiter::clear('support-chat:'.$sender->id);

        Livewire::actingAs($sender)
            ->test(TicketChat::class)
            ->set('message', 'Aviso para @to')
            ->assertSee('Todos')
            ->assertSee('Notificar a todos los colaboradores')
            ->call('selectMention', 0)
            ->assertSet('message', 'Aviso para @todos ')
            ->call('sendMessage')
            ->assertHasNoErrors();

        $this->assertSame(0, $sender->fresh()->notifications()->count());
        $this->assertSame('Mensaje para todos en Soporte', $firstRecipient->fresh()->notifications()->first()->data['title']);
        $this->assertSame('Mensaje para todos en Soporte', $secondRecipient->fresh()->notifications()->first()->data['title']);
    }

    public function test_sidebar_only_lists_users_with_recent_session_activity(): void
    {
        $currentUser = User::factory()->create([
            'name' => 'Usuario',
            'last_name' => 'Actual',
            'email' => 'actual@example.test',
        ]);
        $onlineUser = User::factory()->create([
            'name' => 'Persona',
            'last_name' => 'En Línea',
            'email' => 'online@example.test',
        ]);
        $offlineUser = User::factory()->create([
            'name' => 'Persona',
            'last_name' => 'Ausente',
            'email' => 'offline@example.test',
        ]);

        // La conexión se registra con la última actividad en la web (TrackUserPresence)
        $onlineUser->forceFill(['last_seen_at' => now()])->save();
        $offlineUser->forceFill(['last_seen_at' => now()->subMinutes(User::ONLINE_MINUTES + 1)])->save();

        Livewire::actingAs($currentUser)
            ->test(TicketChat::class)
            ->assertSee('En línea ahora')
            ->assertSee('actual@example.test')
            ->assertSee('online@example.test')
            ->assertDontSee('offline@example.test');
    }

    public function test_chat_keeps_previous_days_and_separates_them_by_date(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-10 12:00:00', config('support.timezone')));

        $user = User::factory()->create();
        $older = SupportChatMessage::create(['user_id' => $user->id, 'message' => 'Mensaje de hace ocho días.']);
        $older->forceFill([
            'created_at' => Carbon::now(config('support.timezone'))->subDays(8)->utc(),
            'updated_at' => Carbon::now(config('support.timezone'))->subDays(8)->utc(),
        ])->save();
        SupportChatMessage::create(['user_id' => $user->id, 'message' => 'Mensaje de hoy.']);

        Livewire::actingAs($user)
            ->test(TicketChat::class)
            ->assertSee('Mensaje de hace ocho días.')
            ->assertSee('Mensaje de hoy.')
            ->assertDontSee('Cargar mensajes anteriores');

        $this->assertDatabaseHas('support_chat_messages', ['id' => $older->id]);

        Carbon::setTestNow();
    }

    public function test_questions_bot_returns_a_predefined_application_answer(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(QuestionsBot::class)
            ->call('ask', 'control_horas', 'reloj_checador')
            ->assertSet('selectedQuestion', '¿Cómo consulto mis marcas del reloj checador?')
            ->assertSee('Consultar periodo')
            ->assertSee('últimos 15 días');
    }

    public function test_questions_bot_keeps_only_a_temporary_conversation_history(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(QuestionsBot::class)
            ->call('ask', 'inicio', 'tarjetas')
            ->call('ask', 'control_horas', 'reloj_checador')
            ->assertCount('conversation', 2)
            ->assertSee('¿A dónde llevan las tarjetas de Inicio?')
            ->assertSee('¿Cómo consulto mis marcas del reloj checador?')
            ->call('resetConversation')
            ->assertSet('conversation', [])
            ->assertSet('selectedQuestion', null)
            ->assertSet('selectedAnswer', null);
    }

    public function test_questions_bot_includes_the_expanded_support_reports_help(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(QuestionsBot::class)
            ->call('ask', 'reportes_soporte', 'generar')
            ->assertSet('selectedQuestion', '¿Cómo genero un reporte de soporte?')
            ->assertSee('Reportes de Soporte')
            ->assertSee('personas o equipos');
    }

    public function test_questions_bot_categories_follow_the_menu_and_have_four_questions_each(): void
    {
        $categories = config('support.questions');

        $this->assertSame(
            [
                'inicio', 'panel_general', 'conciliacion_ocr', 'conciliacion_bancaria', 'administracion', 'clientes',
                'control_horas', 'gestion_respaldos', 'hoja_entrega', 'reportes_soporte', 'reporte_respaldos',
                'preguntas', 'chat_soporte',
            ],
            array_keys($categories)
        );

        foreach ($categories as $category) {
            $this->assertCount(4, $category['items']);

            foreach ($category['items'] as $item) {
                $this->assertNotEmpty($item['question']);
                $this->assertNotEmpty($item['answer']);
                $this->assertNotEmpty($item['steps']);
            }
        }
    }

    public function test_questions_bot_downloads_a_pdf_guide_for_the_selected_section(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(QuestionsBot::class)
            ->call('selectCategory', 'conciliacion_ocr')
            ->call('downloadGuide')
            ->assertFileDownloaded();
    }
}

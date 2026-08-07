<?php

namespace Tests\Feature\Chat;

use App\Http\Middleware\CheckModuleEnabled;
use App\Http\Middleware\EnsureChatEulaAccepted;
use App\Http\Middleware\EnsureNotChatBanned;
use App\Models\Chat;
use App\Models\ChatMessage;
use App\Models\File;
use App\Models\User;
use App\Services\Chat\ChatService;
use Illuminate\Support\Str;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * task-218 (SECURITY) — write-side IDOR in chat message send.
 *
 * The send endpoint validated `attachment_file_id` with only `exists:files,id`,
 * so a DM participant could reference ANY other user's private file id (or one
 * of their own files from a different collection — a payment slip, member
 * document, …) and have it stamped onto a message. The fix scopes the attachment
 * to the AUTHENTICATED sender (`files.owner_user_id`) AND the `chat_attachment`
 * collection.
 *
 * These tests drive the REAL HTTP route (`POST /api/v1/chats/{chat}/messages`)
 * so the FormRequest validation is exercised exactly as a client would hit it —
 * a Livewire::test() / direct-controller call would skip the route pipeline. The
 * orthogonal chat access gates (module / EULA / ban) are bypassed so the test
 * isolates the attachment-ownership guard, mirroring how ProfilePhotoUpdateTest
 * bypasses the tenancy middleware to reach the `/api/v1/me/profile` FormRequest.
 */
class ChatAttachmentOwnershipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            CheckModuleEnabled::class,
            EnsureChatEulaAccepted::class,
            EnsureNotChatBanned::class,
        ]);
    }

    /**
     * @return array{0: User, 1: User, 2: Chat} [sender, recipient, dm]
     */
    private function dm(): array
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        $chat = app(ChatService::class)->createDm('user', $sender->id, 'user', $recipient->id);

        return [$sender, $recipient, $chat];
    }

    private function file(int $ownerUserId, string $collection = 'chat_attachment'): File
    {
        return File::query()->create([
            'disk' => 'private',
            'path' => 'uploads/'.$collection.'/'.Str::uuid()->toString().'.jpg',
            'original_name' => 'attachment.jpg',
            'mime_type' => 'image/jpeg',
            'size' => 4096,
            'scope' => 'private',
            'collection' => $collection,
            'owner_user_id' => $ownerUserId,
        ]);
    }

    /** POSITIVE control: a file the sender uploaded is a valid attachment. */
    public function test_sender_can_attach_their_own_chat_attachment_file(): void
    {
        [$sender, , $chat] = $this->dm();
        $file = $this->file($sender->id);

        $response = $this->actingAs($sender, 'sanctum')
            ->postJson("/api/v1/chats/{$chat->id}/messages", [
                'body' => 'here is my file',
                'attachment_file_id' => $file->id,
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.message.attachment_file_id', $file->id);

        $this->assertDatabaseHas('chat_messages', [
            'chat_id' => $chat->id,
            'sender_user_id' => $sender->id,
            'attachment_file_id' => $file->id,
        ]);
    }

    /** POSITIVE baseline: a plain message (no attachment) still sends. */
    public function test_message_without_attachment_still_sends(): void
    {
        [$sender, , $chat] = $this->dm();

        $response = $this->actingAs($sender, 'sanctum')
            ->postJson("/api/v1/chats/{$chat->id}/messages", [
                'body' => 'plain hello',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.message.attachment_file_id', null);
    }

    /**
     * NEGATIVE control (the IDOR): the sender may NOT attach a file that belongs
     * to the OTHER user — even though it is a legitimate chat_attachment. It must
     * 422 before any message row is created.
     */
    public function test_sender_cannot_attach_another_users_file(): void
    {
        [$sender, $recipient, $chat] = $this->dm();
        $victimFile = $this->file($recipient->id); // recipient's own chat upload

        $response = $this->actingAs($sender, 'sanctum')
            ->postJson("/api/v1/chats/{$chat->id}/messages", [
                'body' => 'stealing your file id',
                'attachment_file_id' => $victimFile->id,
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('attachment_file_id', $response->json('error.details'));

        // The attack must not persist anything.
        $this->assertSame(0, ChatMessage::query()->count());
    }

    /**
     * NEGATIVE control (cross-collection): a file the sender DOES own but that is
     * NOT a chat attachment (e.g. their payment slip) must be rejected — the
     * collection scope, not just ownership, is enforced.
     */
    public function test_sender_cannot_attach_own_file_from_a_different_collection(): void
    {
        [$sender, , $chat] = $this->dm();
        $ownSlip = $this->file($sender->id, 'payment_slip');

        $response = $this->actingAs($sender, 'sanctum')
            ->postJson("/api/v1/chats/{$chat->id}/messages", [
                'body' => 'wrong collection',
                'attachment_file_id' => $ownSlip->id,
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $this->assertArrayHasKey('attachment_file_id', $response->json('error.details'));

        $this->assertSame(0, ChatMessage::query()->count());
    }

    /** NEGATIVE control: a non-existent file id is rejected. */
    public function test_nonexistent_attachment_file_id_is_rejected(): void
    {
        [$sender, , $chat] = $this->dm();

        $response = $this->actingAs($sender, 'sanctum')
            ->postJson("/api/v1/chats/{$chat->id}/messages", [
                'body' => 'ghost file',
                'attachment_file_id' => 999999,
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->assertSame(0, ChatMessage::query()->count());
    }
}

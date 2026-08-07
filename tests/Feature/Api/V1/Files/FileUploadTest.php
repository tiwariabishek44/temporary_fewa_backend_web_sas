<?php

namespace Tests\Feature\Api\V1\Files;

use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_upload_file(): void
    {
        Storage::fake('private');

        $user = User::factory()->create();
        $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/files', [
                'file' => $file,
                'scope' => 'private',
                'collection' => 'documents',
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => [
                    'file' => [
                        'id',
                        'scope',
                        'collection',
                        'path',
                        'url',
                    ],
                ],
                'meta',
                'error',
            ]);

        $this->assertNull($response->json('error'));
        $this->assertEquals('private', $response->json('data.file.scope'));
        $this->assertEquals('documents', $response->json('data.file.collection'));
        $this->assertDatabaseHas('files', [
            'scope' => 'private',
            'collection' => 'documents',
        ]);
    }

    public function test_upload_requires_authentication(): void
    {
        $file = UploadedFile::fake()->create('document.pdf', 100);

        $response = $this->postJson('/api/v1/files', [
            'file' => $file,
        ]);

        $response->assertStatus(401);
    }

    public function test_upload_validates_file_type(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->create('document.txt', 100, 'text/plain');

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/files', [
                'file' => $file,
            ]);

        $response->assertStatus(422);
    }

    public function test_upload_validates_file_size(): void
    {
        $user = User::factory()->create();
        $file = UploadedFile::fake()->create('document.pdf', 6000, 'application/pdf');

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/files', [
                'file' => $file,
            ]);

        $response->assertStatus(422);
    }
}

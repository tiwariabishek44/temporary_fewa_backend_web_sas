<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Livewire\Superadmin\System\Apis\Tabs\DocsTab;
use App\Models\ApiEndpoint;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class DocsTabSchemaTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_flat_rules_build_single_level_tree(): void
    {
        $endpoint = $this->endpointWith([
            'title' => ['required', 'string', 'max:120'],
            'price' => ['required', 'numeric'],
        ]);

        $tree = $this->invokeBuildSchemaTree($endpoint, $endpoint->request_rules);

        $this->assertArrayHasKey('title', $tree);
        $this->assertArrayHasKey('price', $tree);
        $this->assertSame(['required', 'string', 'max:120'], $tree['title']['_rules']);
        $this->assertSame([], $tree['title']['_children']);
    }

    public function test_dotted_rules_build_nested_tree(): void
    {
        $endpoint = $this->endpointWith([
            'contact.email' => ['required', 'email'],
            'contact.phone' => ['required', 'string'],
        ]);

        $tree = $this->invokeBuildSchemaTree($endpoint, $endpoint->request_rules);

        $this->assertArrayHasKey('contact', $tree);
        $this->assertNull($tree['contact']['_rules']);
        $this->assertArrayHasKey('email', $tree['contact']['_children']);
        $this->assertArrayHasKey('phone', $tree['contact']['_children']);
    }

    public function test_wildcard_rules_render_as_array_segments(): void
    {
        $endpoint = $this->endpointWith([
            'documents' => ['array'],
            'documents.*.code' => ['required', 'string'],
        ]);

        $tree = $this->invokeBuildSchemaTree($endpoint, $endpoint->request_rules);

        $this->assertArrayHasKey('documents', $tree);
        $this->assertArrayHasKey('*', $tree['documents']['_children']);
        $this->assertArrayHasKey('code', $tree['documents']['_children']['*']['_children']);
    }

    private function endpointWith(array $rules): ApiEndpoint
    {
        return ApiEndpoint::create([
            'method' => 'POST',
            'uri' => 'api/v1/things',
            'tag' => 'Things',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'request_rules' => $rules,
            'last_synced_at' => now(),
        ]);
    }

    private function invokeBuildSchemaTree(ApiEndpoint $endpoint, array $rules): array
    {
        $component = new DocsTab();
        $component->mount($endpoint->id);
        $method = new \ReflectionMethod($component, 'buildSchemaTree');
        $method->setAccessible(true);
        return $method->invoke($component, $rules);
    }
}

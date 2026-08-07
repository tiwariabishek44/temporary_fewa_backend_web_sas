<?php

namespace App\Livewire\Superadmin\System\Apis\Tabs;

use App\Models\ApiEndpoint;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class DocsTab extends Component
{
    public int $endpointId;

    public bool $editing = false;

    public string $draft = '';

    public function mount(int $endpointId): void
    {
        $this->endpointId = $endpointId;
    }

    public function toggleEdit(): void
    {
        $this->editing = ! $this->editing;
        if ($this->editing) {
            $this->draft = (string) ApiEndpoint::find($this->endpointId)?->description;
        }
    }

    public function save(): void
    {
        ApiEndpoint::where('id', $this->endpointId)->update([
            'description' => $this->draft,
        ]);
        $this->editing = false;
        $this->dispatch('toast', type: 'success', message: 'Description saved.');
    }

    /**
     * @param array<string, mixed> $rules
     * @return array<string, array{_rules: ?list<string>, _children: array}>
     */
    protected function buildSchemaTree(array $rules): array
    {
        $tree = [];
        foreach ($rules as $field => $ruleList) {
            $segments = explode('.', (string) $field);
            $cursor = &$tree;
            foreach ($segments as $i => $seg) {
                if (! isset($cursor[$seg])) {
                    $cursor[$seg] = ['_rules' => null, '_children' => []];
                }
                if ($i === count($segments) - 1) {
                    $cursor[$seg]['_rules'] = $this->normalizeRules($ruleList);
                }
                $cursor = &$cursor[$seg]['_children'];
            }
            unset($cursor);
        }
        return $tree;
    }

    /** @return list<string> */
    private function normalizeRules(mixed $rules): array
    {
        if (is_string($rules)) {
            $rules = explode('|', $rules);
        }
        if (! is_array($rules)) {
            return [];
        }
        return array_values(array_filter(
            array_map(fn ($r) => is_string($r) ? $r : (is_scalar($r) ? (string) $r : null), $rules),
            fn ($r) => $r !== null && $r !== '',
        ));
    }

    public function render(): View
    {
        $endpoint = ApiEndpoint::findOrFail($this->endpointId);

        $allFixtures = $endpoint->fixtures()->orderBy('response_status')->get();
        $fixturesByStatus = $allFixtures->groupBy('response_status');

        return view('livewire.superadmin.system.apis.tabs.docs-tab', [
            'endpoint' => $endpoint,
            'schemaTree' => $this->buildSchemaTree($endpoint->request_rules ?? []),
            'fixturesByStatus' => $fixturesByStatus,
        ]);
    }
}

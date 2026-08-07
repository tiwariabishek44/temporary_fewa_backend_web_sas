<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AppSetting;
use App\Support\Cms\MenuTree;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * MenuBuilder — full tree-based menu editor (replaces the legacy MenuManager).
 *
 * Supports:
 *   • Adding page nodes (picked from known internal pages)
 *   • Adding custom link nodes (url, open_in_new, bilingual labels)
 *   • Adding dropdown nodes with one level of page/link children
 *   • Reordering top-level nodes (move up / move down)
 *   • Reordering children within a dropdown
 *   • Setting each top-level node's placement (navbar | footer)
 *   • Editing bilingual labels (label_en / label_ne) on any node
 *   • Toggling visibility
 *   • Deleting nodes
 *   • Nesting page/link nodes one level into a dropdown
 *   • Persists to AppSetting key `cms.menu_config`
 */
class MenuBuilder extends Component
{
    use InteractsWithToasts;

    // -----------------------------------------------------------------------
    // State — tree
    // -----------------------------------------------------------------------

    /** @var array<int, array<string, mixed>> */
    public array $nodes = [];

    // -----------------------------------------------------------------------
    // State — add-node form
    // -----------------------------------------------------------------------

    /** 'page' | 'link' | 'dropdown' */
    public string $addType = '';

    /** For type=page */
    public string $addPageKey = '';

    public string $addPlacement = 'navbar';

    /** For type=link */
    public string $addLinkLabelEn = '';

    public string $addLinkLabelNe = '';

    public string $addLinkUrl = '';

    public bool $addLinkOpenInNew = false;

    /** For type=dropdown */
    public string $addDropdownLabelEn = '';

    public string $addDropdownLabelNe = '';

    // -----------------------------------------------------------------------
    // State — inline edit form
    // -----------------------------------------------------------------------

    public ?string $editingId = null;

    public string $editLabelEn = '';

    public string $editLabelNe = '';

    public string $editPlacement = 'navbar';

    public string $editUrl = '';

    public bool $editOpenInNew = false;

    // -----------------------------------------------------------------------
    // State — dropdown child attachment (staged, applied on saveEdit)
    // -----------------------------------------------------------------------

    /**
     * IDs of menu items currently attached as children of the dropdown being
     * edited. Initialised from the dropdown's `children` on startEdit; the
     * checklist in the Blade view binds directly to this so the user picks
     * the final set and `saveEdit` reconciles attach/detach in one pass.
     *
     * @var array<int, string>
     */
    public array $editChildIds = [];

    // Manual-add link form (writes immediately into editing dropdown)

    public string $editNewChildLabelEn = '';

    public string $editNewChildLabelNe = '';

    public string $editNewChildUrl = '';

    public bool $editNewChildOpenInNew = false;

    // -----------------------------------------------------------------------
    // Lifecycle
    // -----------------------------------------------------------------------

    public function mount(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'cms.home.manage'),
            403
        );

        $this->loadNodes();
    }

    // -----------------------------------------------------------------------
    // Add nodes
    // -----------------------------------------------------------------------

    public function openAddForm(string $type): void
    {
        $this->addType = $type;
        $this->addPageKey = '';
        $this->addPlacement = 'navbar';
        $this->addLinkLabelEn = '';
        $this->addLinkLabelNe = '';
        $this->addLinkUrl = '';
        $this->addLinkOpenInNew = false;
        $this->addDropdownLabelEn = '';
        $this->addDropdownLabelNe = '';
    }

    public function cancelAddForm(): void
    {
        $this->addType = '';
    }

    public function addPageNode(): void
    {
        $this->validate([
            'addPageKey' => 'required|string',
            'addPlacement' => 'required|in:navbar,footer',
        ]);

        // Find the page in knownPages (static) + custom pages (tenant-specific
        // published pages). Mirror render()'s sector filter on the WRITE path so
        // a crafted wire:call can't add an out-of-sector module page to the saved
        // config: only pages whose gating module is enabled (or un-gated) are
        // addable. Custom pages (module null) are always addable.
        $enabled = Settings::enabledModules();
        $knownPages = array_values(array_filter(
            MenuTree::knownPages(),
            static fn (array $p): bool => empty($p['module']) || ($enabled[$p['module']] ?? false),
        ));
        $knownPages = array_merge($knownPages, MenuTree::customPagesForCurrentTenant());
        $page = collect($knownPages)->firstWhere('page_key', $this->addPageKey);

        if (! $page) {
            $this->toastError(__('Unknown page key.'));

            return;
        }

        $this->nodes[] = [
            'id' => 'page.'.$this->addPageKey.'-'.uniqid(),
            'type' => 'page',
            'label_en' => $page['label_en'],
            'label_ne' => $page['label_ne'],
            'placement' => $this->addPlacement,
            'visible' => true,
            'page_key' => $this->addPageKey,
            'module' => $page['module'],
        ];

        $this->addType = '';
        $this->toastSuccess(__('Page node added.'));
    }

    public function addLinkNode(): void
    {
        $this->validate([
            'addLinkLabelEn' => 'required|string|max:120',
            'addLinkUrl' => 'required|url',
            'addPlacement' => 'required|in:navbar,footer',
        ]);

        $this->nodes[] = [
            'id' => 'link.custom-'.uniqid(),
            'type' => 'link',
            'label_en' => $this->addLinkLabelEn,
            'label_ne' => $this->addLinkLabelNe,
            'placement' => $this->addPlacement,
            'visible' => true,
            'url' => $this->addLinkUrl,
            'open_in_new' => $this->addLinkOpenInNew,
        ];

        $this->addType = '';
        $this->toastSuccess(__('Link node added.'));
    }

    public function addDropdownNode(): void
    {
        $this->validate([
            'addDropdownLabelEn' => 'required|string|max:120',
            'addPlacement' => 'required|in:navbar,footer',
        ]);

        $this->nodes[] = [
            'id' => 'dropdown.'.uniqid(),
            'type' => 'dropdown',
            'label_en' => $this->addDropdownLabelEn,
            'label_ne' => $this->addDropdownLabelNe,
            'placement' => $this->addPlacement,
            'visible' => true,
            'children' => [],
        ];

        $this->addType = '';
        $this->toastSuccess(__('Dropdown node added.'));
    }

    // -----------------------------------------------------------------------
    // Nest page/link into a dropdown (one level)
    // -----------------------------------------------------------------------

    /**
     * Nest the node at $childIndex into the dropdown at $dropdownIndex.
     * The child must be a top-level page or link node.
     */
    public function nestIntoDropdown(int $childIndex, int $dropdownIndex): void
    {
        if (! isset($this->nodes[$childIndex], $this->nodes[$dropdownIndex])) {
            return;
        }

        $child = $this->nodes[$childIndex];
        $dropdown = $this->nodes[$dropdownIndex];

        if ($dropdown['type'] !== 'dropdown') {
            return;
        }

        if (! in_array($child['type'], ['page', 'link'], true)) {
            return;
        }

        // Remove placement from child (children inherit from parent)
        unset($child['placement']);

        // Add to dropdown children
        $dropdown['children'][] = $child;
        $this->nodes[$dropdownIndex] = $dropdown;

        // Remove the child from top-level
        array_splice($this->nodes, $childIndex, 1);
        $this->nodes = array_values($this->nodes);
    }

    /**
     * Remove a child from a dropdown and promote it to top-level.
     */
    public function unnestChild(int $dropdownIndex, int $childIndex): void
    {
        if (! isset($this->nodes[$dropdownIndex])) {
            return;
        }

        $dropdown = $this->nodes[$dropdownIndex];

        if (! isset($dropdown['children'][$childIndex])) {
            return;
        }

        $child = $dropdown['children'][$childIndex];
        $child['placement'] = $dropdown['placement'] ?? 'navbar';

        // Remove from dropdown
        array_splice($dropdown['children'], $childIndex, 1);
        $dropdown['children'] = array_values($dropdown['children']);
        $this->nodes[$dropdownIndex] = $dropdown;

        // Insert after the dropdown
        array_splice($this->nodes, $dropdownIndex + 1, 0, [$child]);
        $this->nodes = array_values($this->nodes);
    }

    // -----------------------------------------------------------------------
    // Reorder
    // -----------------------------------------------------------------------

    public function moveUp(int $index): void
    {
        if ($index < 1 || ! isset($this->nodes[$index], $this->nodes[$index - 1])) {
            return;
        }

        [$this->nodes[$index - 1], $this->nodes[$index]] = [$this->nodes[$index], $this->nodes[$index - 1]];
        $this->nodes = array_values($this->nodes);
    }

    public function moveDown(int $index): void
    {
        if (! isset($this->nodes[$index], $this->nodes[$index + 1])) {
            return;
        }

        [$this->nodes[$index], $this->nodes[$index + 1]] = [$this->nodes[$index + 1], $this->nodes[$index]];
        $this->nodes = array_values($this->nodes);
    }

    public function moveChildUp(int $dropdownIndex, int $childIndex): void
    {
        if ($childIndex < 1) {
            return;
        }

        if (! isset($this->nodes[$dropdownIndex]['children'][$childIndex], $this->nodes[$dropdownIndex]['children'][$childIndex - 1])) {
            return;
        }

        $children = $this->nodes[$dropdownIndex]['children'];
        [$children[$childIndex - 1], $children[$childIndex]] = [$children[$childIndex], $children[$childIndex - 1]];
        $this->nodes[$dropdownIndex]['children'] = array_values($children);
    }

    public function moveChildDown(int $dropdownIndex, int $childIndex): void
    {
        $children = $this->nodes[$dropdownIndex]['children'] ?? [];

        if (! isset($children[$childIndex], $children[$childIndex + 1])) {
            return;
        }

        [$children[$childIndex], $children[$childIndex + 1]] = [$children[$childIndex + 1], $children[$childIndex]];
        $this->nodes[$dropdownIndex]['children'] = array_values($children);
    }

    // -----------------------------------------------------------------------
    // Drag-and-drop: rebuild the whole tree from the dropped DOM order
    // -----------------------------------------------------------------------

    /**
     * Rebuild $nodes from a flat, ordered description of the post-drop DOM.
     *
     * This is the single source of truth for every drag operation — reorder
     * within a zone, move across the navbar/footer zones (placement change),
     * nest a page/link under a dropdown, and unnest a child back to top level.
     * Driving it all through one payload avoids fragile cross-zone index math.
     *
     * Payload is an ordered list of top-level entries:
     *   [['id' => string, 'placement' => 'navbar'|'footer', 'children' => string[]], ...]
     *
     * Invariants enforced here (mirrors MenuTree):
     *  - children may only be page/link nodes — a dropdown listed as a child is
     *    rejected (kept as a top-level node, never nested → max one level);
     *  - children inherit placement from their parent, so their own placement
     *    key is stripped;
     *  - unknown ids are ignored; any known node missing from the payload is
     *    preserved at the end (drag never deletes).
     *
     * @param  array<int, array<string, mixed>>  $payload
     */
    public function applyTreeOrder(array $payload): void
    {
        $map = $this->flattenNodeMap();
        $consumed = [];
        $newNodes = [];

        foreach ($payload as $entry) {
            $id = $entry['id'] ?? null;

            if (! is_string($id) || ! isset($map[$id]) || isset($consumed[$id])) {
                continue;
            }

            $node = $map[$id];
            $consumed[$id] = true;
            $placement = in_array($entry['placement'] ?? '', ['navbar', 'footer'], true)
                ? $entry['placement']
                : 'navbar';
            $node['placement'] = $placement;

            if (($node['type'] ?? '') === 'dropdown') {
                $node['children'] = $this->resolveDroppedChildren($entry['children'] ?? [], $map, $consumed);
            } else {
                unset($node['children']);
            }

            $newNodes[] = $node;
        }

        // Safety net: never drop a node just because the client omitted it.
        foreach ($map as $id => $node) {
            if (isset($consumed[$id])) {
                continue;
            }

            $node['placement'] = in_array($node['placement'] ?? '', ['navbar', 'footer'], true)
                ? $node['placement']
                : 'navbar';

            if (($node['type'] ?? '') !== 'dropdown') {
                unset($node['children']);
            }

            $newNodes[] = $node;
        }

        $this->nodes = array_values($newNodes);
    }

    /**
     * Resolve an ordered list of child ids into nested child nodes, rejecting
     * anything that isn't a page/link (enforces the one-level dropdown limit).
     *
     * @param  array<int, mixed>  $childIds
     * @param  array<string, array<string, mixed>>  $map
     * @param  array<string, bool>  $consumed  (mutated by reference)
     * @return array<int, array<string, mixed>>
     */
    private function resolveDroppedChildren(array $childIds, array $map, array &$consumed): array
    {
        $children = [];

        foreach ($childIds as $childId) {
            if (! is_string($childId) || ! isset($map[$childId]) || isset($consumed[$childId])) {
                continue;
            }

            $child = $map[$childId];

            // Only page/link nodes may live inside a dropdown.
            if (! in_array($child['type'] ?? '', ['page', 'link'], true)) {
                continue;
            }

            unset($child['placement'], $child['children']);
            $consumed[$childId] = true;
            $children[] = $child;
        }

        return $children;
    }

    /**
     * Flatten the current tree (top-level nodes + one level of children) into
     * an id => node lookup, so any node can be relocated by id regardless of
     * where it currently lives.
     *
     * @return array<string, array<string, mixed>>
     */
    private function flattenNodeMap(): array
    {
        $map = [];

        foreach ($this->nodes as $node) {
            if (! isset($node['id'])) {
                continue;
            }

            $map[$node['id']] = $node;

            foreach ($node['children'] ?? [] as $child) {
                if (isset($child['id'])) {
                    $map[$child['id']] = $child;
                }
            }
        }

        return $map;
    }

    // -----------------------------------------------------------------------
    // Inline edit
    // -----------------------------------------------------------------------

    public function startEdit(string $nodeId): void
    {
        $node = $this->findNode($nodeId);

        if (! $node) {
            return;
        }

        $this->editingId = $nodeId;
        $this->editLabelEn = $node['label_en'] ?? '';
        $this->editLabelNe = $node['label_ne'] ?? '';
        $this->editPlacement = $node['placement'] ?? 'navbar';
        $this->editUrl = $node['url'] ?? '';
        $this->editOpenInNew = (bool) ($node['open_in_new'] ?? false);

        $this->editChildIds = ($node['type'] ?? '') === 'dropdown'
            ? array_values(array_filter(array_map(
                fn (array $c) => $c['id'] ?? null,
                $node['children'] ?? []
            )))
            : [];

        $this->resetNewChildForm();
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->editChildIds = [];
        $this->resetNewChildForm();
    }

    public function saveEdit(): void
    {
        $this->validate([
            'editLabelEn' => 'required|string|max:120',
            'editPlacement' => 'required|in:navbar,footer',
        ]);

        $editingId = $this->editingId;
        $editingNode = $editingId ? $this->findNode($editingId) : null;

        $this->updateNode($editingId, function (array $node): array {
            $node['label_en'] = $this->editLabelEn;
            $node['label_ne'] = $this->editLabelNe;

            // Only top-level nodes have placement
            if (isset($node['placement'])) {
                $node['placement'] = $this->editPlacement;
            }

            if ($node['type'] === 'link') {
                $node['url'] = $this->editUrl;
                $node['open_in_new'] = $this->editOpenInNew;
            }

            return $node;
        });

        if (($editingNode['type'] ?? '') === 'dropdown' && $editingId !== null) {
            $this->reconcileDropdownChildren($editingId, $this->editChildIds);
        }

        $this->editingId = null;
        $this->editChildIds = [];
        $this->resetNewChildForm();
        $this->toastSuccess(__('Changes saved.'));
    }

    // -----------------------------------------------------------------------
    // Dropdown edit — manual-add link child
    // -----------------------------------------------------------------------

    /**
     * Append a brand-new link node as a child of the dropdown currently being
     * edited. Writes immediately (mirrors the top-level addLinkNode flow); the
     * staged attach/detach checklist is left intact.
     */
    public function addManualChildLink(): void
    {
        $this->validate([
            'editNewChildLabelEn' => 'required|string|max:120',
            'editNewChildUrl' => 'required|url',
        ]);

        $dropdownId = $this->editingId;
        $dropdown = $dropdownId ? $this->findNode($dropdownId) : null;

        if (! $dropdown || ($dropdown['type'] ?? '') !== 'dropdown') {
            $this->toastError(__('Open a dropdown to add a child link.'));

            return;
        }

        $newChild = [
            'id' => 'link.custom-'.uniqid(),
            'type' => 'link',
            'label_en' => $this->editNewChildLabelEn,
            'label_ne' => $this->editNewChildLabelNe,
            'visible' => true,
            'url' => $this->editNewChildUrl,
            'open_in_new' => $this->editNewChildOpenInNew,
        ];

        foreach ($this->nodes as $i => $node) {
            if (($node['id'] ?? null) === $dropdownId) {
                $children = $node['children'] ?? [];
                $children[] = $newChild;
                $this->nodes[$i]['children'] = array_values($children);
                break;
            }
        }

        // Reflect the new child in the staged list so the checklist stays in sync.
        $this->editChildIds[] = $newChild['id'];
        $this->resetNewChildForm();
        $this->toastSuccess(__('Child link added.'));
    }

    // -----------------------------------------------------------------------
    // Drag-and-drop: nest source under target (drop-on-item gesture)
    // -----------------------------------------------------------------------

    /**
     * Drop-on-item nest gesture from the menu builder DnD layer.
     *
     * Behaviour by target type:
     *  - dropdown        → source moves into target's children
     *  - page or link    → target is auto-converted to a dropdown in place;
     *                      the original target payload becomes the first child
     *                      (preserving its url/page_key/labels), the source
     *                      becomes the second child
     *
     * Rejections (silent, returns without mutating):
     *  - source == target
     *  - source is a dropdown (would break the one-level nesting invariant)
     *  - either id missing from the tree
     */
    public function nestUnder(string $sourceId, string $targetId): void
    {
        if ($sourceId === '' || $sourceId === $targetId) {
            return;
        }

        $map = $this->flattenNodeMap();

        if (! isset($map[$sourceId], $map[$targetId])) {
            return;
        }

        $source = $map[$sourceId];

        if (($source['type'] ?? '') === 'dropdown') {
            $this->toastError(__('Dropdowns cannot be nested inside another dropdown.'));

            return;
        }

        // Remove the source from wherever it currently lives.
        $this->removeNodeAnywhere($sourceId);

        $targetType = $map[$targetId]['type'] ?? '';

        if ($targetType === 'dropdown') {
            $this->appendChildToDropdown($targetId, $this->stripChildOnlyKeys($source));

            return;
        }

        if (in_array($targetType, ['page', 'link'], true)) {
            $this->convertToDropdownAndNest($targetId, $source);
        }
    }

    /**
     * Convert a top-level page/link to a dropdown in place. The original
     * payload (page_key OR url+open_in_new, labels) is preserved as the first
     * child; the freshly dropped source becomes the second.
     */
    private function convertToDropdownAndNest(string $targetId, array $source): void
    {
        foreach ($this->nodes as $i => $node) {
            if (($node['id'] ?? null) !== $targetId) {
                continue;
            }

            $originalAsChild = $this->stripChildOnlyKeys($node);
            // Give the demoted child a fresh id so we can keep the target's id
            // bound to the new dropdown wrapper.
            $originalAsChild['id'] = ($node['type'].'.'.uniqid());

            $this->nodes[$i] = [
                'id' => $node['id'],
                'type' => 'dropdown',
                'label_en' => $node['label_en'] ?? '',
                'label_ne' => $node['label_ne'] ?? '',
                'placement' => $node['placement'] ?? 'navbar',
                'visible' => $node['visible'] ?? true,
                'children' => [
                    $originalAsChild,
                    $this->stripChildOnlyKeys($source),
                ],
            ];

            return;
        }
    }

    // -----------------------------------------------------------------------
    // Helpers (dropdown-edit + nesting)
    // -----------------------------------------------------------------------

    /**
     * Reconcile the editing dropdown's children to exactly $finalIds.
     *
     * Items already inside the dropdown but not in $finalIds → unnest (promote
     * to top-level with the dropdown's placement).
     * Items in $finalIds but currently elsewhere → move into the dropdown.
     * Order of $finalIds becomes the new child order.
     *
     * @param  array<int, string>  $finalIds
     */
    private function reconcileDropdownChildren(string $dropdownId, array $finalIds): void
    {
        $dropdown = $this->findNode($dropdownId);

        if (! $dropdown || ($dropdown['type'] ?? '') !== 'dropdown') {
            return;
        }

        $finalIds = array_values(array_unique(array_filter($finalIds, 'is_string')));
        $currentChildIds = array_values(array_filter(array_map(
            fn (array $c) => $c['id'] ?? null,
            $dropdown['children'] ?? []
        )));

        // Detach: children currently nested but absent from $finalIds.
        $toDetach = array_diff($currentChildIds, $finalIds);
        foreach ($toDetach as $childId) {
            $this->detachChildFromDropdown($dropdownId, $childId);
        }

        // Attach: ids in $finalIds that are not currently this dropdown's children.
        // Iterate in $finalIds order so the eventual child order matches.
        $orderedChildren = [];
        foreach ($finalIds as $childId) {
            $node = $this->findNode($childId);

            if (! $node || ! in_array($node['type'] ?? '', ['page', 'link'], true)) {
                continue;
            }

            // Pull from wherever it lives now.
            $this->removeNodeAnywhere($childId);
            $orderedChildren[] = $this->stripChildOnlyKeys($node);
        }

        foreach ($this->nodes as $i => $node) {
            if (($node['id'] ?? null) === $dropdownId) {
                $this->nodes[$i]['children'] = $orderedChildren;
                break;
            }
        }
    }

    /**
     * Remove a child by id from a dropdown and promote it back to top-level
     * (inheriting the dropdown's placement).
     */
    private function detachChildFromDropdown(string $dropdownId, string $childId): void
    {
        foreach ($this->nodes as $i => $node) {
            if (($node['id'] ?? null) !== $dropdownId) {
                continue;
            }

            $placement = $node['placement'] ?? 'navbar';

            foreach ($node['children'] ?? [] as $j => $child) {
                if (($child['id'] ?? null) !== $childId) {
                    continue;
                }

                $child['placement'] = $placement;
                array_splice($this->nodes[$i]['children'], $j, 1);
                $this->nodes[$i]['children'] = array_values($this->nodes[$i]['children']);
                // Promote after the dropdown so context is preserved.
                array_splice($this->nodes, $i + 1, 0, [$child]);
                $this->nodes = array_values($this->nodes);

                return;
            }
        }
    }

    /**
     * Append a child node into the named dropdown's children array.
     * Caller is responsible for stripping placement/children from $child.
     */
    private function appendChildToDropdown(string $dropdownId, array $child): void
    {
        foreach ($this->nodes as $i => $node) {
            if (($node['id'] ?? null) === $dropdownId) {
                $children = $node['children'] ?? [];
                $children[] = $child;
                $this->nodes[$i]['children'] = array_values($children);

                return;
            }
        }
    }

    /**
     * Remove a node by id from wherever it lives (top-level or any dropdown's
     * children). Returns true if removed. Used as the first step of any move.
     */
    private function removeNodeAnywhere(string $nodeId): bool
    {
        foreach ($this->nodes as $i => $node) {
            if (($node['id'] ?? null) === $nodeId) {
                array_splice($this->nodes, $i, 1);
                $this->nodes = array_values($this->nodes);

                return true;
            }

            foreach ($node['children'] ?? [] as $j => $child) {
                if (($child['id'] ?? null) === $nodeId) {
                    array_splice($this->nodes[$i]['children'], $j, 1);
                    $this->nodes[$i]['children'] = array_values($this->nodes[$i]['children']);

                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Strip the keys that don't make sense on a nested child (placement is
     * inherited; dropdowns can't be children so children arrays are dropped).
     *
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private function stripChildOnlyKeys(array $node): array
    {
        unset($node['placement'], $node['children']);

        return $node;
    }

    private function resetNewChildForm(): void
    {
        $this->editNewChildLabelEn = '';
        $this->editNewChildLabelNe = '';
        $this->editNewChildUrl = '';
        $this->editNewChildOpenInNew = false;
        $this->resetErrorBag(['editNewChildLabelEn', 'editNewChildUrl']);
    }

    /**
     * Items the user can pick (in the dropdown-edit checklist) as children:
     * every page/link node in the tree EXCEPT the dropdown being edited and
     * its own current children (those are listed separately so the user just
     * unticks them to detach).
     *
     * Returns a flat list of ['id','label','type','origin'] where origin is
     * 'top' or the parent dropdown's label, so the user knows where each
     * candidate currently lives.
     *
     * @return array{currentChildren: array<int, array<string,mixed>>, candidates: array<int, array<string,mixed>>}
     */
    public function attachableSplit(): array
    {
        $editingId = $this->editingId;

        if ($editingId === null) {
            return ['currentChildren' => [], 'candidates' => []];
        }

        $editing = $this->findNode($editingId);

        if (! $editing || ($editing['type'] ?? '') !== 'dropdown') {
            return ['currentChildren' => [], 'candidates' => []];
        }

        $currentIds = array_values(array_filter(array_map(
            fn (array $c) => $c['id'] ?? null,
            $editing['children'] ?? []
        )));

        $currentChildren = [];
        foreach ($editing['children'] ?? [] as $child) {
            $currentChildren[] = [
                'id' => $child['id'] ?? '',
                'label' => $child['label_en'] ?? '',
                'type' => $child['type'] ?? '',
                'origin' => __('this dropdown'),
            ];
        }

        $candidates = [];
        foreach ($this->nodes as $node) {
            if (($node['id'] ?? null) === $editingId) {
                continue;
            }

            if (in_array($node['type'] ?? '', ['page', 'link'], true)
                && ! in_array($node['id'], $currentIds, true)
            ) {
                $candidates[] = [
                    'id' => $node['id'],
                    'label' => $node['label_en'] ?? '',
                    'type' => $node['type'],
                    'origin' => __('top-level'),
                ];
            }

            foreach ($node['children'] ?? [] as $child) {
                if (($node['type'] ?? '') !== 'dropdown') {
                    continue;
                }

                if (in_array($child['type'] ?? '', ['page', 'link'], true)
                    && ! in_array($child['id'] ?? null, $currentIds, true)
                ) {
                    $candidates[] = [
                        'id' => $child['id'],
                        'label' => $child['label_en'] ?? '',
                        'type' => $child['type'],
                        'origin' => $node['label_en'] ?? __('another dropdown'),
                    ];
                }
            }
        }

        return [
            'currentChildren' => $currentChildren,
            'candidates' => $candidates,
        ];
    }

    // -----------------------------------------------------------------------
    // Toggle visibility / delete
    // -----------------------------------------------------------------------

    public function toggleVisible(string $nodeId): void
    {
        $this->updateNode($nodeId, function (array $node): array {
            $node['visible'] = ! ($node['visible'] ?? true);

            return $node;
        });
    }

    public function toggleChildVisible(int $dropdownIndex, int $childIndex): void
    {
        if (! isset($this->nodes[$dropdownIndex]['children'][$childIndex])) {
            return;
        }

        $child = $this->nodes[$dropdownIndex]['children'][$childIndex];
        $child['visible'] = ! ($child['visible'] ?? true);
        $this->nodes[$dropdownIndex]['children'][$childIndex] = $child;
    }

    public function deleteNode(string $nodeId): void
    {
        foreach ($this->nodes as $i => $node) {
            if ($node['id'] === $nodeId) {
                array_splice($this->nodes, $i, 1);
                $this->nodes = array_values($this->nodes);

                return;
            }
        }
    }

    public function deleteChild(int $dropdownIndex, int $childIndex): void
    {
        if (! isset($this->nodes[$dropdownIndex]['children'][$childIndex])) {
            return;
        }

        $children = $this->nodes[$dropdownIndex]['children'];
        array_splice($children, $childIndex, 1);
        $this->nodes[$dropdownIndex]['children'] = array_values($children);
    }

    // -----------------------------------------------------------------------
    // Placement
    // -----------------------------------------------------------------------

    public function setPlacement(string $nodeId, string $placement): void
    {
        if (! in_array($placement, ['navbar', 'footer'], true)) {
            return;
        }

        $this->updateNode($nodeId, function (array $node) use ($placement): array {
            $node['placement'] = $placement;

            return $node;
        });
    }

    // -----------------------------------------------------------------------
    // Persist
    // -----------------------------------------------------------------------

    public function save(): void
    {
        AppSetting::updateValue('cms.menu_config', [
            'value_json' => array_values($this->nodes),
        ], auth('admin')->id());

        Settings::flushCache();

        $this->toastSuccess(__('Menu saved successfully.'));
    }

    // -----------------------------------------------------------------------
    // Render
    // -----------------------------------------------------------------------

    public function render(): View
    {
        $modules = Settings::enabledModules();

        // Only offer addable pages whose gating module is enabled for the
        // current tenant's sector. Pages with no module (home/contact) and all
        // custom pages are always offered. This closes the UX gap where the
        // palette listed an out-of-sector module page (render-time it is already
        // filtered, but the palette should never offer it in the first place).
        $knownPages = array_values(array_filter(
            MenuTree::knownPages(),
            static fn (array $p): bool => empty($p['module']) || ($modules[$p['module']] ?? false),
        ));
        $knownPages = array_merge($knownPages, MenuTree::customPagesForCurrentTenant());

        $attachable = $this->attachableSplit();

        return view('livewire.admin.cms.menu-builder', [
            'knownPages' => $knownPages,
            'modules' => $modules,
            'attachableCurrent' => $attachable['currentChildren'],
            'attachableCandidates' => $attachable['candidates'],
        ])->layout('layouts.dashboard', ['title' => __('Menu Builder')]);
    }

    // -----------------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------------

    private function loadNodes(): void
    {
        $raw = Settings::getArray('cms.menu_config', []);
        $this->nodes = MenuTree::fromConfig(empty($raw) ? null : $raw);
    }

    /**
     * Find a node (top-level or child) by id.
     *
     * @return array<string, mixed>|null
     */
    private function findNode(string $nodeId): ?array
    {
        foreach ($this->nodes as $node) {
            if ($node['id'] === $nodeId) {
                return $node;
            }

            if (! empty($node['children'])) {
                foreach ($node['children'] as $child) {
                    if ($child['id'] === $nodeId) {
                        return $child;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Apply a callback to a node (by id) wherever it lives in the tree.
     *
     * @param  callable(array<string, mixed>): array<string, mixed>  $callback
     */
    private function updateNode(string $nodeId, callable $callback): void
    {
        foreach ($this->nodes as $i => $node) {
            if ($node['id'] === $nodeId) {
                $this->nodes[$i] = $callback($node);

                return;
            }

            if (! empty($node['children'])) {
                foreach ($node['children'] as $j => $child) {
                    if ($child['id'] === $nodeId) {
                        $this->nodes[$i]['children'][$j] = $callback($child);

                        return;
                    }
                }
            }
        }
    }
}

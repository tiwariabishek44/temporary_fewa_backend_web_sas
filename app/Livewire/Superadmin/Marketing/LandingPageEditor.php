<?php

namespace App\Livewire\Superadmin\Marketing;

use App\Models\LandingPage;
use App\Models\LandingPageSection;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class LandingPageEditor extends Component
{
    public ?int $pageId = null;

    public string $slug = '';

    public string $title = '';

    public ?string $meta_title = null;

    public ?string $meta_description = null;

    public bool $is_published = false;

    public bool $is_system = false;

    public string $sort_order = '0';

    /**
     * Sections in editing form. Each entry:
     * [id?, type, title, subtitle, content_json, sort_order, is_visible].
     */
    public array $sections = [];

    public bool $editing = false;

    public function mount(?int $page = null): void
    {
        if ($page === null) {
            return;
        }

        $model = LandingPage::with('sections')->findOrFail($page);
        $this->pageId = $model->id;
        $this->slug = $model->slug;
        $this->title = $model->title;
        $this->meta_title = $model->meta_title;
        $this->meta_description = $model->meta_description;
        $this->is_published = $model->is_published;
        $this->is_system = $model->is_system;
        $this->sort_order = (string) $model->sort_order;
        $this->editing = true;

        foreach ($model->sections as $section) {
            $this->sections[] = [
                'id' => $section->id,
                'type' => $section->type,
                'title' => $section->title ?? '',
                'subtitle' => $section->subtitle ?? '',
                'content_json' => json_encode($section->content ?? [], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                'sort_order' => (string) $section->sort_order,
                'is_visible' => $section->is_visible,
            ];
        }
    }

    public function rules(): array
    {
        $slugRule = $this->editing
            ? Rule::unique('central.landing_pages', 'slug')->ignore($this->pageId)
            : Rule::unique('central.landing_pages', 'slug');

        return [
            'slug' => ['required', 'string', 'max:100', 'alpha_dash:ascii', $slugRule],
            'title' => ['required', 'string', 'max:255'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'is_published' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'sections' => ['array'],
            'sections.*.type' => ['required', Rule::in(array_keys(LandingPageSection::TYPES))],
            'sections.*.title' => ['nullable', 'string', 'max:255'],
            'sections.*.subtitle' => ['nullable', 'string', 'max:500'],
            'sections.*.content_json' => ['nullable', 'string'],
            'sections.*.sort_order' => ['required', 'integer', 'min:0'],
            'sections.*.is_visible' => ['boolean'],
        ];
    }

    public function addSection(string $type = LandingPageSection::TYPE_TEXT): void
    {
        $this->sections[] = [
            'id' => null,
            'type' => $type,
            'title' => '',
            'subtitle' => '',
            'content_json' => "{\n    \n}",
            'sort_order' => (string) count($this->sections),
            'is_visible' => true,
        ];
    }

    public function removeSection(int $index): void
    {
        if (isset($this->sections[$index])) {
            array_splice($this->sections, $index, 1);
        }
    }

    public function save(): mixed
    {
        $data = $this->validate();

        $page = $this->editing
            ? LandingPage::findOrFail($this->pageId)
            : new LandingPage();

        $page->fill([
            'slug' => $data['slug'],
            'title' => $data['title'],
            'meta_title' => $data['meta_title'] ?: null,
            'meta_description' => $data['meta_description'] ?: null,
            'is_published' => (bool) $data['is_published'],
            'is_system' => $this->is_system,
            'sort_order' => (int) $data['sort_order'],
            'updated_by' => auth('superadmin')->id(),
        ])->save();

        // Reconcile sections: keep ids that came in, drop the rest, update or insert.
        $keptIds = [];
        foreach ($this->sections as $i => $row) {
            $contentJson = $row['content_json'] ?? '';
            $content = $contentJson === '' ? [] : json_decode($contentJson, true);
            if (! is_array($content)) {
                $this->addError("sections.{$i}.content_json", 'Invalid JSON.');
                return null;
            }

            $payload = [
                'page_id' => $page->id,
                'type' => $row['type'],
                'title' => $row['title'] ?: null,
                'subtitle' => $row['subtitle'] ?: null,
                'content' => $content,
                'settings' => null,
                'sort_order' => (int) ($row['sort_order'] ?? $i),
                'is_visible' => (bool) ($row['is_visible'] ?? true),
            ];

            if (! empty($row['id'])) {
                LandingPageSection::where('id', $row['id'])->update($payload);
                $keptIds[] = (int) $row['id'];
            } else {
                $section = LandingPageSection::create($payload);
                $keptIds[] = $section->id;
            }
        }

        LandingPageSection::query()
            ->where('page_id', $page->id)
            ->whereNotIn('id', $keptIds)
            ->delete();

        session()->flash('message', "Page '{$page->title}' saved.");

        return $this->redirect(route('superadmin.marketing.pages.index'), navigate: false);
    }

    public function render(): View
    {
        return view('livewire.superadmin.marketing.landing-page-editor', [
            'sectionTypes' => LandingPageSection::TYPES,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => $this->editing ? 'Edit Page' : 'Create Page',
        ]);
    }
}

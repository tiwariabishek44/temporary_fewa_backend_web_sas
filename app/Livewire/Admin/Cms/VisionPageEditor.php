<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\VisionPage;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Admin editor for the mobile "Our Vision" page.
 *
 * The NCDA (and other board_members-module) mobile client fetches this content
 * from `GET /api/v1/vision/vision` — a FIXED slug of `vision` (see the Flutter
 * `VisionPage.route(slug: 'vision')` call). That endpoint 404s whenever there is
 * no published `vision_pages` row, and until now there was NO admin surface to
 * author one, so the page was permanently unreachable. This is a singleton
 * editor bound to the `vision` slug: it self-bootstraps a draft row (mirroring
 * AboutPageEditor / ContactPageEditor) so the owner can fill title + body in
 * EN/NE (and KO when active) and publish it. Once published, the API returns 200.
 *
 * The slug is intentionally NOT user-editable — the shipped mobile app hardcodes
 * `vision`, so exposing the slug would only create a foot-gun that breaks the
 * live client.
 */
class VisionPageEditor extends Component
{
    use InteractsWithToasts;

    /** The fixed slug the mobile client requests. */
    public const SLUG = 'vision';

    public VisionPage $page;

    /** @var array<string, mixed> */
    public array $form = [
        'title_en' => '',
        'title_ne' => null,
        'title_ko' => null,
        'body_en' => '',
        'body_ne' => null,
        'body_ko' => null,
        'publish_status' => 'draft',
    ];

    /**
     * Layer B (dynamic i18n): true when `ko` is an ACTIVE registry language.
     * Gates the Korean inputs; when false the KO keys are omitted from the
     * validated payload so any stored KO translation is preserved on save.
     */
    public bool $koActive = false;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'board.manage'), 403);

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        // Self-bootstrap the singleton `vision` row so a tenant provisioned
        // without a seeder can still open the editor. `first() ?? create()`
        // assigns a non-null model in one expression so the typed property
        // never sees null. `title_en`/`body_en` are NOT NULL at the DB level.
        $this->page = VisionPage::query()->where('slug', self::SLUG)->first()
            ?? VisionPage::query()->create([
                'slug' => self::SLUG,
                'title_en' => 'Our Vision',
                'body_en' => '',
                'publish_status' => 'draft',
            ]);

        $this->form = [
            'title_en' => $this->page->title_en ?? '',
            'title_ne' => $this->page->title_ne,
            'title_ko' => $this->page->title_ko,
            'body_en' => $this->page->body_en ?? '',
            'body_ne' => $this->page->body_ne,
            'body_ko' => $this->page->body_ko,
            'publish_status' => $this->page->publish_status ?? 'draft',
        ];
    }

    public function save(): void
    {
        $validated = $this->validate($this->rules(), [], $this->attributes());

        DB::transaction(function () use ($validated): void {
            $data = $validated['form'];

            // Layer B (dynamic i18n): the `{base}_en/_ne/_ko` columns are STORED
            // generated columns (read-only) and ONLY the `{base}` JSON column is
            // fillable, so a flat `{base}_ko` mass-assignment key would be silently
            // dropped. Fold the suffix keys into the canonical JSON base maps
            // (mirrors NewsForm). KO is only collected when the ko locale is
            // active; otherwise the existing KO translation is carried through so
            // a non-KO tenant's save never wipes previously-authored Korean.
            foreach (['title', 'body'] as $base) {
                $ko = $this->koActive
                    ? ($data[$base.'_ko'] ?? null)
                    : ($this->page->translations($base)['ko'] ?? null);

                $data[$base] = [
                    'en' => $data[$base.'_en'] ?? null,
                    'ne' => $data[$base.'_ne'] ?? null,
                    'ko' => $ko,
                ];

                unset($data[$base.'_en'], $data[$base.'_ne'], $data[$base.'_ko']);
            }

            // Stamp published_at the first time the page goes live; clear it when
            // it leaves the published state so the API's published gate stays honest.
            if ($data['publish_status'] === 'published') {
                $data['published_at'] = $this->page->published_at ?? now();
            } else {
                $data['published_at'] = null;
            }

            $data['updated_by'] = auth('admin')->id();

            if (! $this->page->exists) {
                $data['slug'] = self::SLUG;
                $data['created_by'] = auth('admin')->id();
                $this->page = VisionPage::query()->create($data);
            } else {
                $this->page->update($data);
            }
        });

        $this->mount();

        $this->toastSuccess(__('cms.vision.saved'));
    }

    public function render(): View
    {
        return view('livewire.admin.cms.vision-page-editor')
            ->layout('layouts.dashboard', [
                'title' => __('nav.admin.vision'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $rules = [
            'form.title_en' => ['required', 'string', 'max:200'],
            'form.title_ne' => ['nullable', 'string', 'max:200'],
            'form.body_en' => ['required', 'string'],
            'form.body_ne' => ['nullable', 'string'],
            'form.publish_status' => ['required', 'in:draft,published,archived'],
        ];

        // KO is optional; only validate the inputs when Korean is active. When
        // inactive, the KO keys are absent from the validated payload, so the
        // model trait leaves any stored KO parent-field translation untouched.
        if ($this->koActive) {
            $rules['form.title_ko'] = ['nullable', 'string', 'max:200'];
            $rules['form.body_ko'] = ['nullable', 'string'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return [
            'form.title_en' => __('cms.vision.fields.title_en'),
            'form.body_en' => __('cms.vision.fields.body_en'),
        ];
    }
}

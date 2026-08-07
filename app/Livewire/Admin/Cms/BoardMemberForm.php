<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Admin\Cms\Support\MediaUploads;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\BoardMember;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Create / edit a board member, including the detail-page fields the NCDA mobile
 * client reads from `GET /api/v1/board/members/{id}`: bio, term, email, phone,
 * facebook_url, linkedin_url. Those were previously unauthorable, so the mobile
 * detail screen only ever showed a name, role and photo.
 */
class BoardMemberForm extends Component
{
    use InteractsWithToasts;
    use MediaUploads;
    use WithFileUploads;

    public ?BoardMember $member = null;

    /** @var array<string, mixed> */
    public array $form = [
        'full_name_en' => '',
        'full_name_ne' => null,
        'full_name_ko' => null,
        'role_title_en' => '',
        'role_title_ne' => null,
        'role_title_ko' => null,
        'bio_en' => null,
        'bio_ne' => null,
        'bio_ko' => null,
        'term_en' => null,
        'term_ne' => null,
        'term_ko' => null,
        'email' => null,
        'phone' => null,
        'facebook_url' => null,
        'linkedin_url' => null,
        'photo_path' => null,
        'order_index' => 100,
        // New board members default to PUBLISHED so they appear in the NCDA
        // mobile app immediately on add — the board API only returns
        // `publish_status='published'` rows. This matches the owner-facing
        // convention set by News/Notice, whose forms surface an explicit
        // "Publish" button as the primary create action; the board form has a
        // single save() driven by this select, so the select must default to
        // published (the admin can still pick draft/archived explicitly).
        // Edit loads overwrite this from the persisted row in mount(), so this
        // default only governs the create path.
        'publish_status' => 'published',
    ];

    public ?TemporaryUploadedFile $photoUpload = null;

    public bool $koActive = false;

    /**
     * The `$member` parameter is deliberately a UNION type (`BoardMember|int|null`)
     * rather than the more obvious `?BoardMember`, and it must stay that way.
     *
     * Livewire resolves full-page mount() arguments through its own
     * `Livewire\ImplicitlyBoundMethod`, which attempts route-model binding for any
     * parameter whose reflected type is a `ReflectionNamedType` implementing
     * `UrlRoutable` — regardless of whether the matched route actually declares that
     * URI parameter. `?BoardMember` is such a named type, so on the CREATE route
     * (`/admin/board-members` — no `{member}` segment) Livewire still called
     * `resolveRouteBinding(null)`, got no model back, and threw
     * `ModelNotFoundException` → the create screen 404'd. A union type reflects as
     * `ReflectionUnionType`, so `getParameterClassName()` returns null, implicit
     * binding is skipped, and we resolve the id ourselves below.
     *
     * This mirrors NewsForm / NoticeForm / PressReleaseForm / EventForm, the other
     * full-page editors bound directly to both a create and an edit route.
     */
    public function mount(BoardMember|int|null $member = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'board.manage'), 403);

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        // Edit route → a persisted model (or its numeric id). Create route → null.
        $resolved = $member instanceof BoardMember
            ? $member
            : ($member ? BoardMember::query()->findOrFail($member) : null);

        if ($resolved && $resolved->exists) {
            $this->member = $resolved;
            $this->form = [
                'full_name_en' => $resolved->full_name_en ?? '',
                'full_name_ne' => $resolved->full_name_ne,
                'full_name_ko' => $resolved->full_name_ko,
                'role_title_en' => $resolved->role_title_en ?? '',
                'role_title_ne' => $resolved->role_title_ne,
                'role_title_ko' => $resolved->role_title_ko,
                'bio_en' => $resolved->bio_en,
                'bio_ne' => $resolved->bio_ne,
                'bio_ko' => $resolved->bio_ko,
                'term_en' => $resolved->term_en,
                'term_ne' => $resolved->term_ne,
                'term_ko' => $resolved->term_ko,
                'email' => $resolved->email,
                'phone' => $resolved->phone,
                'facebook_url' => $resolved->facebook_url,
                'linkedin_url' => $resolved->linkedin_url,
                'photo_path' => $resolved->photo_path,
                'order_index' => $resolved->order_index ?? 100,
                'is_active' => (bool) $resolved->is_active,
                'publish_status' => $resolved->publish_status ?? 'draft',
            ];
        }
    }

    public function save(): void
    {
        $validated = $this->validate($this->rules(), [], $this->attributes());

        DB::transaction(function () use ($validated): void {
            $data = $validated['form'];

            // Layer B (dynamic i18n): the `{base}_en/_ne/_ko` columns are STORED
            // generated columns (read-only) and ONLY the `{base}` JSON column is
            // fillable, so a flat `{base}_ko` mass-assignment key is silently
            // dropped — the Korean value a ko-locale admin typed would vanish on
            // create. Fold the suffix keys into the canonical JSON base maps
            // (mirrors NewsForm). KO is only collected when the ko locale is
            // active; otherwise the existing KO translation is carried through so
            // a non-KO tenant's save never wipes previously-authored Korean.
            $existing = $this->member ?? new BoardMember;

            foreach (['full_name', 'role_title', 'bio', 'term'] as $base) {
                $ko = $this->koActive
                    ? ($data[$base.'_ko'] ?? null)
                    : ($existing->translations($base)['ko'] ?? null);

                $data[$base] = [
                    'en' => $data[$base.'_en'] ?? null,
                    'ne' => $data[$base.'_ne'] ?? null,
                    'ko' => $ko,
                ];

                unset($data[$base.'_en'], $data[$base.'_ne'], $data[$base.'_ko']);
            }

            if ($this->photoUpload) {
                $data['photo_path'] = $this->storeUpload($this->photoUpload, 'board-members', $this->member?->photo_path);
            }

            $data['is_active'] = (bool) $data['is_active'];

            // Keep published_at consistent with the publish state so the API's
            // `where('publish_status','published')` gate returns live members only.
            if ($data['publish_status'] === 'published') {
                $data['published_at'] = $this->member?->published_at ?? now();
            } else {
                $data['published_at'] = null;
            }

            $data['updated_by'] = auth('admin')->id();

            if ($this->member && $this->member->exists) {
                $this->member->update($data);
            } else {
                $data['created_by'] = auth('admin')->id();
                $this->member = BoardMember::query()->create($data);
            }
        });

        $this->toastSuccess(__('cms.board.notifications.saved'));

        $this->redirectRoute('admin.board-members.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.cms.board-member-form')
            ->layout('layouts.dashboard', [
                'title' => $this->member?->exists
                    ? __('cms.board.edit_title')
                    : __('cms.board.create_title'),
            ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $rules = [
            'form.full_name_en' => ['required', 'string', 'max:160'],
            'form.full_name_ne' => ['nullable', 'string', 'max:160'],
            'form.role_title_en' => ['required', 'string', 'max:160'],
            'form.role_title_ne' => ['nullable', 'string', 'max:160'],
            'form.bio_en' => ['nullable', 'string'],
            'form.bio_ne' => ['nullable', 'string'],
            'form.term_en' => ['nullable', 'string', 'max:120'],
            'form.term_ne' => ['nullable', 'string', 'max:120'],
            'form.email' => ['nullable', 'email', 'max:190'],
            'form.phone' => ['nullable', 'string', 'max:40'],
            'form.facebook_url' => ['nullable', 'url', 'max:255'],
            'form.linkedin_url' => ['nullable', 'url', 'max:255'],
            'form.order_index' => ['required', 'integer', 'min:0', 'max:100000'],
            'form.is_active' => ['required', 'boolean'],
            'form.publish_status' => ['required', 'in:draft,published,archived'],
            'photoUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];

        if ($this->koActive) {
            $rules['form.full_name_ko'] = ['nullable', 'string', 'max:160'];
            $rules['form.role_title_ko'] = ['nullable', 'string', 'max:160'];
            $rules['form.bio_ko'] = ['nullable', 'string'];
            $rules['form.term_ko'] = ['nullable', 'string', 'max:120'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return [
            'form.full_name_en' => __('cms.board.fields.full_name_en'),
            'form.role_title_en' => __('cms.board.fields.role_title_en'),
            'photoUpload' => __('cms.board.fields.photo'),
        ];
    }
}

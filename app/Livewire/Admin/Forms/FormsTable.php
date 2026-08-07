<?php

namespace App\Livewire\Admin\Forms;

use App\Models\Form;
use App\Models\MemberType;
use App\Services\Membership\FormMembershipRouter;
use App\Support\Forms\FieldType;
use App\Support\Membership\MembershipFieldMapProvisioner;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Task 5 — admin index for the form_generator module.
 *
 * Lists forms (paginated, with live submission counts), supports title search,
 * a copy-public-link control, a publish/close toggle, create (→ redirect into
 * the builder) and soft delete. Every mutating action re-checks the matching
 * form_generator.* permission on the `admin` guard — Livewire state persists
 * server-side, so mount()'s gate alone is insufficient (mirrors FieldsConfig).
 */
class FormsTable extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    #[Url(as: 'q')]
    public string $search = '';

    // ── "Feeds membership" per-form config modal ──────────────────────────
    public bool $showMembershipModal = false;

    public ?int $membershipFormId = null;

    public bool $feedsMembership = false;

    public ?int $membershipMemberTypeId = null;

    /** @var array<string, string> form_field_key => member_target ('' = unmapped) */
    public array $membershipFieldMap = [];

    public function mount(): void
    {
        $this->authorizeAbility('form_generator.view');
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Create a blank draft form and jump straight into its builder, mirroring
     * how the medicines/loans flows open a create screen. A shell row (rather
     * than a bare /create route) means the builder always has a persisted Form
     * to attach fields to via drag-drop.
     */
    public function createForm(): mixed
    {
        $this->authorizeAbility('form_generator.create');

        $admin = auth('admin')->user();

        $form = Form::create([
            'slug' => $this->uniqueSlug('untitled-form'),
            // Layer B (dynamic i18n): write the canonical `title` JSON base; the
            // `title_en` column is a read-only STORED generated column.
            'title' => ['en' => __('Untitled form')],
            'status' => 'draft',
            'created_by' => $admin?->id,
        ]);

        // Jump into the builder when its route is wired (Task 6); until then
        // fall back to the index so the shell row is at least visible.
        if (Route::has('admin.forms.edit')) {
            return $this->redirectRoute('admin.forms.edit', ['form' => $form], navigate: true);
        }

        return $this->redirectRoute('admin.forms.index', navigate: true);
    }

    /**
     * Cycle a form through its lifecycle from the index:
     *   draft|closed → published, published → closed.
     * (A draft is "opened" by publishing; a published form is "closed".)
     */
    public function togglePublish(int $id): void
    {
        $this->authorizeAbility('form_generator.publish');

        $form = Form::findOrFail($id);
        $form->status = $form->status === 'published' ? 'closed' : 'published';
        $form->save();

        session()->flash('ok', __('Form status updated.'));
    }

    /**
     * Open the "feeds membership" config modal for a form: which MemberType a
     * flagged form routes new submissions into, and how each field maps to a
     * member field. State is pre-populated from forms.settings.
     */
    public function openMembershipConfig(int $id): void
    {
        $this->authorizeMembershipConfig();

        $form = Form::with('fields')->findOrFail($id);
        $settings = $form->settings ?? [];

        $this->membershipFormId = $form->id;
        $this->feedsMembership = (bool) ($settings['feeds_membership'] ?? false);
        $this->membershipMemberTypeId = isset($settings['member_type_id']) ? (int) $settings['member_type_id'] : null;

        // Seed the map with every current field key so each row has a control,
        // pre-selecting any target already saved.
        $saved = (array) ($settings['field_map'] ?? []);
        $map = [];
        foreach ($form->fields as $field) {
            $map[$field->key] = (string) ($saved[$field->key] ?? '');
        }
        $this->membershipFieldMap = $map;

        $this->showMembershipModal = true;
    }

    public function closeMembershipConfig(): void
    {
        $this->reset([
            'showMembershipModal',
            'membershipFormId',
            'feedsMembership',
            'membershipMemberTypeId',
            'membershipFieldMap',
        ]);
    }

    /**
     * Persist the membership routing config into forms.settings (merged, never
     * overwriting sibling settings keys). When the form feeds membership we
     * require a linked member type and at least one identity mapping (email or
     * phone) so the router can always key an applicant account.
     */
    public function saveMembershipConfig(): void
    {
        $this->authorizeMembershipConfig();

        $form = Form::with('fields')->findOrFail($this->membershipFormId);
        $fieldTypes = $form->fields->pluck('type', 'key')->all();

        // Drop empty selections; keep only real target mappings for known keys.
        $fieldMap = array_filter(
            $this->membershipFieldMap,
            static fn ($target, $key): bool => is_string($target) && $target !== '' && array_key_exists($key, $fieldTypes),
            ARRAY_FILTER_USE_BOTH,
        );

        if ($this->feedsMembership) {
            $memberType = $this->membershipMemberTypeId
                ? MemberType::query()->whereKey($this->membershipMemberTypeId)->whereNotNull('membership_type_id')->first()
                : null;

            if (! $memberType) {
                $this->addError('membershipMemberTypeId', __('Choose a member type linked to a membership type.'));

                return;
            }

            $targets = array_values($fieldMap);
            if (! in_array(FormMembershipRouter::TARGET_EMAIL, $targets, true)
                && ! in_array(FormMembershipRouter::TARGET_PHONE, $targets, true)) {
                $this->addError('membershipFieldMap', __('Map at least one field to Email or Phone so applicants get an account.'));

                return;
            }

            // A file target (photo/slip) may ONLY be mapped from a file/image
            // field — never a text/number field carrying an arbitrary files.id.
            foreach ($fieldMap as $key => $target) {
                if (in_array($target, FormMembershipRouter::FILE_TARGETS, true)
                    && ! in_array($fieldTypes[$key] ?? null, [FieldType::FILE, FieldType::IMAGE], true)) {
                    $this->addError('membershipFieldMap', __('Photo and payment slip can only be mapped from file or image fields.'));

                    return;
                }
            }
        }

        $form->settings = array_merge($form->settings ?? [], [
            'feeds_membership' => $this->feedsMembership,
            'member_type_id' => $this->feedsMembership ? (int) $this->membershipMemberTypeId : null,
            'field_map' => $fieldMap,
        ]);
        $form->save();

        // ADMIN-TIME (authenticated) provisioning of the registration fields the
        // mapping needs — the anonymous public router only ever READS these.
        if ($this->feedsMembership && isset($memberType) && $memberType->membership_type_id) {
            app(MembershipFieldMapProvisioner::class)->provision((int) $memberType->membership_type_id, $fieldMap);
        }

        session()->flash('ok', __('Membership routing saved.'));
        $this->closeMembershipConfig();
    }

    public function delete(int $id): void
    {
        $this->authorizeAbility('form_generator.delete');

        Form::findOrFail($id)->delete();

        session()->flash('ok', __('Form deleted.'));
    }

    /**
     * Absolute public URL for a form's shareable link. Resolves through the
     * Phase 3 public route when it exists (tenant-absolute via the request
     * host); otherwise falls back to the documented /forms/{slug} path so the
     * copy-link control is usable before Phase 3 wires the public group.
     */
    public function publicUrl(Form $form): string
    {
        if (Route::has('public.forms.show')) {
            return route('public.forms.show', ['form' => $form->slug]);
        }

        return url('/forms/'.$form->slug);
    }

    public function render(): View
    {
        $forms = Form::query()
            ->withCount('submissions')
            ->when($this->search !== '', function ($query): void {
                $term = '%'.$this->search.'%';
                $query->where(function ($q) use ($term): void {
                    $q->where('title_en', 'like', $term)
                        ->orWhere('title_ne', 'like', $term);
                });
            })
            ->orderByDesc('id')
            ->paginate(15);

        return view('livewire.admin.forms.forms-table', [
            'forms' => $forms,
            'membershipMemberTypes' => $this->membershipMemberTypes(),
            'membershipFields' => $this->membershipModalFields(),
            'membershipTargets' => FormMembershipRouter::MEMBER_FIELD_TARGETS,
            'membershipFileTargets' => FormMembershipRouter::FILE_TARGETS,
            'membershipFileFieldTypes' => [FieldType::FILE, FieldType::IMAGE],
        ])->layout('layouts.dashboard');
    }

    /**
     * MemberTypes eligible as a routing target: those linked to a membership
     * type (member_types.membership_type_id) — onboarding assigns a
     * MembershipType, so an unlinked type could never onboard the applicant.
     *
     * @return Collection<int, MemberType>
     */
    private function membershipMemberTypes(): Collection
    {
        if (! $this->showMembershipModal) {
            return collect();
        }

        return MemberType::query()
            ->whereNotNull('membership_type_id')
            ->orderBy('order_index')
            ->orderBy('id')
            ->get();
    }

    /**
     * The fields of the form being configured, for the field-map rows.
     *
     * @return Collection<int, \App\Models\FormField>
     */
    private function membershipModalFields(): Collection
    {
        if (! $this->showMembershipModal || ! $this->membershipFormId) {
            return collect();
        }

        return Form::query()
            ->whereKey($this->membershipFormId)
            ->first()?->fields()->get() ?? collect();
    }

    private function authorizeAbility(string $ability): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), $ability)) {
            abort(403);
        }
    }

    /**
     * Enabling/configuring membership routing mints members from public input, so
     * it requires BOTH the forms edit permission AND a membership capability — a
     * forms-only admin must not be able to turn a form into a member factory.
     */
    private function authorizeMembershipConfig(): void
    {
        $admin = auth('admin')->user();

        $allowed = PermissionHelper::adminCan($admin, 'form_generator.update')
            && (
                PermissionHelper::adminCan($admin, 'membership.requests.review')
                || PermissionHelper::adminCan($admin, 'membership.members.manage')
            );

        if (! $allowed) {
            abort(403);
        }
    }

    private function uniqueSlug(string $base): string
    {
        $slug = Str::slug($base) ?: 'form';
        $candidate = $slug;
        $i = 1;

        while (Form::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $slug.'-'.(++$i);
        }

        return $candidate;
    }
}

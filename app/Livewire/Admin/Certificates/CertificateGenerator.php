<?php

namespace App\Livewire\Admin\Certificates;

use App\Jobs\Certificates\RenderCertificateJob;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Models\Member;
use App\Services\Certificates\IssueService;
use App\Services\Certificates\TemplateService;
use App\Support\Renderers\CacheHasher;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class CertificateGenerator extends Component
{
    use InteractsWithToasts;

    public array $templateOptions = [];

    public ?int $templateId = null;

    /** @var array<int, array<string, mixed>> */
    public array $fieldDefinitions = [];

    /** @var array<string, mixed> */
    public array $fieldValues = [];

    public ?int $memberId = null;

    public string $memberQuery = '';

    /** @var array<int, array<string, mixed>> */
    public array $memberResults = [];

    /** @var array<int, array<string, mixed>> */
    public array $recentIssues = [];

    public ?string $previewDataUri = null;

    public bool $isGenerating = false;

    public ?int $pendingIssueId = null;

    // Preview modal
    public ?int $previewIssueId = null;

    public ?array $previewMeta = null;

    // Bulk selection on the issues list
    public array $selectedIssueIds = [];

    public bool $selectAll = false;

    // Bulk-generation progress
    public int $bulkTotal = 0;

    public int $bulkCompleted = 0;

    protected TemplateService $templateService;

    protected IssueService $issueService;

    protected $queryString = [
        'templateId' => ['except' => null],
    ];

    public function boot(TemplateService $templateService, IssueService $issueService): void
    {
        $this->templateService = $templateService;
        $this->issueService = $issueService;
    }

    public function mount(): void
    {
        $this->loadTemplates();

        if (! $this->templateId && ! empty($this->templateOptions)) {
            $default = collect($this->templateOptions)->firstWhere('is_default', true)
                ?? $this->templateOptions[0];
            $this->templateId = (int) $default['id'];
        }

        if ($this->templateId) {
            $this->loadTemplate((int) $this->templateId);
        }
    }

    public function render(): View
    {
        return view('livewire.admin.certificates.certificate-generator', [
            'templateOptions' => $this->templateOptions,
            'fieldDefinitions' => $this->fieldDefinitions,
            'memberResults' => $this->memberResults,
            'recentIssues' => $this->recentIssues,
            'previewDataUri' => $this->previewDataUri,
        ]);
    }

    public function updatedMemberQuery(): void
    {
        $this->searchMembers();
    }

    public function updatedTemplateId($value): void
    {
        if (! $value) {
            return;
        }

        $this->loadTemplate((int) $value);
    }

    public function searchMembers(): void
    {
        $query = trim($this->memberQuery);

        if ($query === '') {
            $this->memberResults = [];

            return;
        }

        $this->memberResults = Member::query()
            ->with([
                'user',
                'memberships' => fn ($query) => $query->latest('term_start')->limit(1),
            ])
            ->where(function (Builder $builder) use ($query): void {
                $builder->where('member_code', 'like', '%'.$query.'%')
                    ->orWhereHas('user', function (Builder $userQuery) use ($query): void {
                        $userQuery->where('name', 'like', '%'.$query.'%')
                            ->orWhere('email', 'like', '%'.$query.'%');
                    });
            })
            ->limit(7)
            ->get()
            ->map(fn (Member $member) => [
                'id' => $member->id,
                'display' => sprintf(
                    '%s — %s',
                    $member->member_code ?? __('certificates.generator.labels.unassigned_code'),
                    $member->user?->name ?? __('certificates.generator.labels.no_user')
                ),
                'member_code' => $member->member_code,
                'name' => $member->user?->name,
                'latest_membership_id' => $member->memberships->first()?->id,
            ])
            ->all();
    }

    public function selectMember(int $memberId): void
    {
        $member = Member::query()->with(['user', 'memberships' => fn ($query) => $query->latest('term_start')])->findOrFail($memberId);

        $this->memberId = $member->id;
        $membershipId = $member->memberships->first()?->id;

        $this->prefillFieldsFromMember($member);

        foreach ($this->memberResults as &$result) {
            $result['is_selected'] = $result['id'] === $member->id;
        }

        $this->toastSuccess(__('certificates.generator.messages.member_selected', [
            'name' => $member->user?->name ?? $member->member_code,
        ]));

        if ($membershipId) {
            $this->fieldValues['membership_id'] = $membershipId;
        }
    }

    public function clearMember(): void
    {
        $this->memberId = null;
        $this->memberResults = [];
        $this->memberQuery = '';
    }

    public function generateCertificate(): void
    {
        $template = $this->currentTemplate();
        $payload = $this->validateFieldValues($template);

        $actor = auth('admin')->user();

        if (! $actor) {
            throw ValidationException::withMessages([
                'templateId' => __('certificates.generator.messages.unauthorized'),
            ]);
        }

        $membershipId = $this->fieldValues['membership_id'] ?? null;

        $issue = $this->issueService->createDraft(
            $template,
            $payload,
            $actor,
            memberId: $this->memberId,
            membershipId: $membershipId ? (int) $membershipId : null
        );

        $this->queueRender($issue, $template);

        $this->pendingIssueId = $issue->id;
        $this->isGenerating = true;
        $this->previewDataUri = null;

        $this->toastInfo(__('certificates.generator.messages.render_started'));

        $this->refreshIssues();
    }

    public function refreshIssues(): void
    {
        if (! $this->templateId) {
            return;
        }

        $template = $this->currentTemplate();
        $this->recentIssues = $this->issueService->listRecent($template, 50)
            ->map(fn (CertificateIssue $issue) => $this->mapIssue($issue))
            ->all();

        $visibleIds = array_column($this->recentIssues, 'id');
        $this->selectedIssueIds = array_values(array_intersect($this->selectedIssueIds, $visibleIds));
        $this->selectAll = ! empty($visibleIds) && count($this->selectedIssueIds) === count($visibleIds);
    }

    public function generateBulk(): void
    {
        $template = $this->currentTemplate();
        $basePayload = $this->validateFieldValues($template);

        $actor = auth('admin')->user();
        if (! $actor) {
            throw ValidationException::withMessages([
                'templateId' => __('certificates.generator.messages.unauthorized'),
            ]);
        }

        $members = Member::query()
            ->with(['user', 'memberships' => fn ($q) => $q->latest('term_start')->limit(1)])
            ->where('is_active', true)
            ->whereNull('suspended_at')
            ->get();

        if ($members->isEmpty()) {
            $this->toastError(__('No active members found.'));

            return;
        }

        $count = 0;
        foreach ($members as $member) {
            $perMemberPayload = $basePayload;
            // Per-member field overrides — mirrors prefillFieldsFromMember().
            if (isset($perMemberPayload['entity_name'])) {
                $perMemberPayload['entity_name'] = $member->user?->name ?? '';
            }
            if (isset($perMemberPayload['proprietor_name'])) {
                $perMemberPayload['proprietor_name'] = $member->user?->name ?? '';
            }
            if (isset($perMemberPayload['address']) && $member->user?->email) {
                $perMemberPayload['address'] = __('certificates.generator.prefill.address_with_email', ['email' => $member->user->email]);
            }
            if (isset($perMemberPayload['issue_date']) && blank($perMemberPayload['issue_date'])) {
                $perMemberPayload['issue_date'] = now()->toDateString();
            }

            $membershipId = $member->memberships->first()?->id;

            $issue = $this->issueService->createDraft(
                $template,
                $perMemberPayload,
                $actor,
                memberId: $member->id,
                membershipId: $membershipId,
            );

            $this->queueRender($issue, $template);
            $count++;
        }

        $this->isGenerating = true;
        $this->bulkTotal = $count;
        $this->bulkCompleted = 0;
        $this->toastInfo(__('Bulk generation queued for :count members.', ['count' => $count]));
        $this->refreshIssues();
    }

    /**
     * Queue a certificate render UNLESS the issue already holds a rendered file
     * whose inputs (template + payload) hash to the value the last successful
     * render stored — the cache-hash skip gate that mirrors
     * App\Services\IdCards\IssueService::issueForRecipient().
     *
     * cache_hash was previously write-only (RenderCertificateJob stamped it but
     * nothing read it), so an identical re-generate always paid for a fresh
     * Imagick PNG + Dompdf PDF. Because every certificate generate currently
     * mints a FRESH draft (createDraft → null cache_hash, no file_id), the gate
     * is a deliberate no-op on today's paths (a fresh draft always renders);
     * it becomes load-bearing the moment an issue is ever re-rendered in place.
     * $force bypasses it (used by the failed-render Retry, which must always run).
     *
     * Same accepted limitations as the ID-card gate (see
     * App\Services\IdCards\IssueService::issueForRecipient()): ORG-level Settings the
     * renderer reads outside payload_json are not in the hash, and deploy-time render
     * inputs (layout/template files, config) do not invalidate a ready issue's hash —
     * a layout/config change needs $force or a payload/template change to re-render.
     */
    protected function queueRender(CertificateIssue $issue, CertificateTemplate $template, bool $force = false): void
    {
        if (! $force
            && $issue->render_status === 'ready'
            && $issue->file_id
            && CacheHasher::matches(
                $issue->cache_hash,
                $template->id,
                (string) $template->updated_at,
                $issue->payload_json ?? [],
            )
        ) {
            return;
        }

        $issue->forceFill(['render_status' => 'pending'])->save();
        RenderCertificateJob::dispatch($issue->id);
    }

    public function openPreview(int $issueId): void
    {
        $issue = CertificateIssue::query()->with(['template', 'member.user'])->find($issueId);

        if (! $issue || $issue->render_status !== 'ready' || ! $issue->file_id) {
            $this->toastError(__('Preview not available yet.'));

            return;
        }

        $this->previewIssueId = $issue->id;
        $this->previewMeta = [
            'id' => $issue->id,
            'serial' => $issue->serial,
            'recipient_name' => $issue->member?->user?->name ?? __('certificates.generator.labels.no_member_attached'),
            'member_code' => $issue->member?->member_code,
            'issued_at' => optional($issue->issued_at)->toDateString(),
            'template_name' => $issue->template?->name ?? '',
            'has_pdf' => (bool) $issue->pdf_file_id,
        ];
    }

    public function closePreview(): void
    {
        $this->previewIssueId = null;
        $this->previewMeta = null;
    }

    public function toggleSelect(int $issueId): void
    {
        if (in_array($issueId, $this->selectedIssueIds, true)) {
            $this->selectedIssueIds = array_values(array_diff($this->selectedIssueIds, [$issueId]));
        } else {
            $this->selectedIssueIds[] = $issueId;
        }
        $visibleIds = array_column($this->recentIssues, 'id');
        $this->selectAll = ! empty($visibleIds) && count($this->selectedIssueIds) === count($visibleIds);
    }

    public function toggleSelectAll(): void
    {
        $visibleIds = array_column($this->recentIssues, 'id');
        if (count($this->selectedIssueIds) === count($visibleIds) && ! empty($visibleIds)) {
            $this->selectedIssueIds = [];
            $this->selectAll = false;
        } else {
            $this->selectedIssueIds = $visibleIds;
            $this->selectAll = true;
        }
    }

    public function clearSelection(): void
    {
        $this->selectedIssueIds = [];
        $this->selectAll = false;
    }

    public function bulkDelete(): void
    {
        if (empty($this->selectedIssueIds)) {
            return;
        }

        $count = CertificateIssue::query()
            ->whereIn('id', $this->selectedIssueIds)
            ->delete();

        $this->selectedIssueIds = [];
        $this->selectAll = false;
        $this->refreshIssues();
        $this->toastSuccess(__(':count certificate(s) deleted.', ['count' => $count]));
    }

    /**
     * OOM FIX — redirect to the streaming controller instead of returning the ZIP.
     *
     * Livewire 3's SupportFileDownloads reads any file response a component action
     * returns FULLY into memory (base64) to smuggle it through the AJAX cycle, and
     * the old body ALSO zipped via addFromString(Storage::get()) — every selected
     * PNG+PDF in memory at once. The action now only validates the selection and
     * redirects to CertificateDownloadController::bulkDownload(), which streams the
     * archive from disk via addFile(). A redirect's effect payload is just a URL, so
     * SupportFileDownloads never sees a file response. Mirrors
     * App\Livewire\Admin\IdCards\IdCardGenerator::bulkDownloadZip(); the return type
     * MUST stay `mixed` (Livewire rebinds redirect() to its own Redirector, which is
     * not an Illuminate RedirectResponse).
     */
    public function bulkDownloadZip(): mixed
    {
        if (empty($this->selectedIssueIds)) {
            return null;
        }

        $hasReady = CertificateIssue::query()
            ->whereIn('id', $this->selectedIssueIds)
            ->where('render_status', 'ready')
            ->exists();

        if (! $hasReady) {
            $this->toastError(__('No ready certificates in selection.'));

            return null;
        }

        return redirect()->route('admin.certificates.bulk-download', ['ids' => $this->selectedIssueIds]);
    }

    public function pollPendingIssue(): void
    {
        if (! $this->pendingIssueId) {
            return;
        }

        $issue = CertificateIssue::query()
            ->with('file')
            ->find($this->pendingIssueId);

        $this->refreshIssues();

        if (! $issue) {
            $this->isGenerating = false;
            $this->pendingIssueId = null;

            return;
        }

        if ($issue->render_status === 'failed') {
            $this->isGenerating = false;
            $this->pendingIssueId = null;
            $this->toastError(__('certificates.generator.messages.render_failed', [
                'reason' => $issue->failure_reason ?? 'Unknown error',
            ]));

            return;
        }

        if ($issue->render_status === 'ready' && $issue->file_id) {
            $this->previewDataUri = $this->buildPreviewDataUri($issue);
            $this->isGenerating = false;
            $this->pendingIssueId = null;
            $this->toastSuccess(__('certificates.generator.messages.render_complete'));
        }
    }

    public function retryIssue(int $issueId): void
    {
        $issue = CertificateIssue::findOrFail($issueId);
        $issue->forceFill([
            'render_status' => 'pending',
            'failure_reason' => null,
        ])->save();
        RenderCertificateJob::dispatch($issueId);
        session()->flash('status', 'Render requeued.');
        $this->toastInfo(__('Render requeued.'));
        $this->refreshIssues();
    }

    public function clearFailed(): void
    {
        \App\Models\CertificateIssue::query()->where('render_status', 'failed')->delete();

        session()->flash('status', 'Cleared all failed renders.');
        $this->toastSuccess(__('Cleared all failed renders.'));
        $this->refreshIssues();
    }

    public function deleteIssue(int $issueId): void
    {
        $issue = CertificateIssue::find($issueId);

        if (! $issue) {
            $this->toastError(__('Issue not found.'));

            return;
        }

        $issue->delete();
        $this->refreshIssues();
        $this->toastSuccess(__('Certificate removed.'));
    }

    protected function loadTemplates(): void
    {
        $this->templateOptions = $this->templateService->list()
            ->map(fn (CertificateTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'is_default' => $template->is_default,
            ])
            ->values()
            ->all();
    }

    protected function loadTemplate(int $templateId): void
    {
        $template = $this->templateService->find($templateId);
        $this->templateId = $template->id;
        $this->previewDataUri = null;

        $this->fieldDefinitions = $template->fields
            ->map(fn ($field) => [
                'key' => $field->key,
                'label_en' => $field->label_en,
                'label_ne' => $field->label_ne,
                'type' => $field->type,
                'is_required' => $field->is_required,
                'placeholder_ne' => $field->placeholder_ne,
                'placeholder_en' => $field->placeholder_en,
            ])
            ->values()
            ->all();

        $this->fieldValues = collect($this->fieldDefinitions)
            ->mapWithKeys(fn ($field) => [$field['key'] => $field['type'] === 'date' ? now()->toDateString() : ''])
            ->all();

        $this->refreshIssues();
    }

    protected function currentTemplate(): CertificateTemplate
    {
        if (! $this->templateId) {
            throw ValidationException::withMessages([
                'templateId' => __('certificates.generator.messages.select_template'),
            ]);
        }

        return $this->templateService->find($this->templateId);
    }

    protected function validateFieldValues(CertificateTemplate $template): array
    {
        $payload = [];
        foreach ($template->fields as $field) {
            $value = Arr::get($this->fieldValues, $field->key);

            if ($field->is_required && blank($value)) {
                throw ValidationException::withMessages([
                    "fieldValues.{$field->key}" => __('certificates.generator.messages.field_required', [
                        'field' => $field->label_ne ?: $field->label_en ?? $field->key,
                    ]),
                ]);
            }

            if ($field->type === 'date' && $value) {
                try {
                    $value = date('Y-m-d', strtotime((string) $value));
                } catch (\Throwable $e) {
                    throw ValidationException::withMessages([
                        "fieldValues.{$field->key}" => __('certificates.generator.messages.invalid_date'),
                    ]);
                }
            }

            $payload[$field->key] = $value;
        }

        return $payload;
    }

    protected function prefillFieldsFromMember(Member $member): void
    {
        foreach ($this->fieldDefinitions as $definition) {
            switch ($definition['key']) {
                case 'entity_name':
                    $this->fieldValues[$definition['key']] = $member->user?->name ?? '';

                    break;
                case 'address':
                    $this->fieldValues[$definition['key']] = $member->user?->email
                        ? __('certificates.generator.prefill.address_with_email', ['email' => $member->user->email])
                        : '';

                    break;
                case 'proprietor_name':
                    $this->fieldValues[$definition['key']] = $member->user?->name ?? '';

                    break;
                case 'issue_date':
                    $this->fieldValues[$definition['key']] = now()->toDateString();

                    break;
                default:
                    // leave as-is
                    break;
            }
        }
    }

    protected function mapIssue(CertificateIssue $issue): array
    {
        return [
            'id' => $issue->id,
            'serial' => $issue->serial,
            'status' => $issue->status,
            'render_status' => $issue->render_status ?? 'pending',
            'failure_reason' => $issue->failure_reason,
            'issued_at' => optional($issue->issued_at)->toDateString(),
            'member_name' => $issue->member?->user?->name,
            'member_code' => $issue->member?->member_code,
            'file_available' => (bool) $issue->file_id,
            'render_error' => $issue->render_error,
            'render_started_at' => optional($issue->render_started_at)->toDateTimeString(),
            'render_completed_at' => optional($issue->render_completed_at)->toDateTimeString(),
        ];
    }

    protected function buildPreviewDataUri(CertificateIssue $issue): ?string
    {
        $file = $issue->file;

        if (! $file) {
            return null;
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            return null;
        }

        $binary = $disk->get($file->path);
        $mime = $file->mime_type ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($binary);
    }
}

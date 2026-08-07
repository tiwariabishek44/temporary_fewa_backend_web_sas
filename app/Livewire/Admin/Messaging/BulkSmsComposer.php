<?php

namespace App\Livewire\Admin\Messaging;

use App\Models\MembershipType;
use App\Models\SmsBatch;
use App\Services\Messaging\SmsBatchService;
use App\Support\Messaging\SmsRecipientQuery;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithPagination;

class BulkSmsComposer extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    public string $search = '';

    public array $selectedTypes = [];

    public array $selectedStates = ['active'];

    public bool $withPhoneOnly = true;

    public bool $activeOnly = false;

    public string $deliveryScope = 'selected';

    public array $selectedUserIds = [];

    public string $message = '';

    public bool $showAdvancedFilters = false;

    public ?string $lastBatchId = null;

    public bool $smsEnabled = true;

    public function mount(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'messaging.sms.manage'), 403);

        $this->smsEnabled = (bool) Settings::get('features.enable_sms', false);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'selectedTypes', 'selectedStates', 'withPhoneOnly', 'activeOnly'], true)) {
            $this->resetPage();
        }
    }

    public function updatedDeliveryScope(string $scope): void
    {
        if (! in_array($scope, ['selected', 'all'], true)) {
            $this->deliveryScope = 'selected';
        }
    }

    public function updatedSelectedTypes($value): void
    {
        $this->selectedTypes = array_values(array_filter(array_map('intval', (array) $value)));
    }

    public function updatedSelectedStates($value): void
    {
        $allowed = ['pending', 'active', 'expired', 'suspended'];
        $incoming = array_values(array_filter(array_map('strtolower', (array) $value)));
        $this->selectedStates = array_values(array_intersect($incoming, $allowed));
    }

    public function updatedWithPhoneOnly($value): void
    {
        $this->withPhoneOnly = filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function updatedActiveOnly($value): void
    {
        $this->activeOnly = filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function toggleSelection(int $userId): void
    {
        if (in_array($userId, $this->selectedUserIds, true)) {
            $this->selectedUserIds = array_values(array_diff($this->selectedUserIds, [$userId]));
        } else {
            $this->selectedUserIds[] = $userId;
        }
    }

    public function selectVisible(array $userIds): void
    {
        $existing = $this->selectedUserIds;
        $merged = array_unique(array_merge($existing, array_map('intval', $userIds)));
        $this->selectedUserIds = array_values($merged);
    }

    public function clearSelection(): void
    {
        $this->selectedUserIds = [];
    }

    public function queueBatch(SmsBatchService $service): void
    {
        $this->validate([
            'message' => ['required', 'string'],
            'deliveryScope' => ['required', Rule::in(['selected', 'all'])],
        ]);

        if (! $this->smsEnabled) {
            $this->addError('message', __('messaging.sms.errors.sms_disabled'));

            return;
        }

        $admin = auth('admin')->user();

        $batch = $service->queue(
            $admin,
            $this->message,
            $this->filters(),
            $this->selectedUserIds,
            $this->deliveryScope
        );

        if ($this->deliveryScope === 'selected') {
            $this->clearSelection();
        }

        $this->message = '';
        $this->lastBatchId = (string) $batch->id;

        $this->dispatch('notify', type: 'success', message: __('messaging.sms.toast.queued', ['id' => $batch->id]));
    }

    public function render(): View
    {
        return view('livewire.admin.messaging.bulk-sms-composer', [
            'members' => SmsRecipientQuery::build($this->filters())
                ->with(['user', 'membershipType'])
                ->paginate(10),
            'membershipTypes' => MembershipType::ordered()->get(),
            'stateOptions' => [
                'pending' => __('membership.status.pending'),
                'active' => __('membership.status.active'),
                'expired' => __('membership.status.expired'),
                'suspended' => __('membership.status.suspended'),
            ],
            'recentBatches' => SmsBatch::query()
                ->with('creator')
                ->recent()
                ->limit(10)
                ->get(),
        ])->layout('layouts.dashboard', [
            'title' => __('messaging.sms.page_title'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(): array
    {
        return [
            'search' => $this->search,
            'types' => $this->selectedTypes,
            'states' => $this->selectedStates,
            'with_phone_only' => $this->withPhoneOnly,
            'active_only' => $this->activeOnly,
        ];
    }
}

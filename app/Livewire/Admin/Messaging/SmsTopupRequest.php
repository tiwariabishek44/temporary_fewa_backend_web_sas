<?php

namespace App\Livewire\Admin\Messaging;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\File;
use App\Services\Messaging\SmsWalletService;
use App\Support\Sms\Contracts\SmsClient;
use App\Support\Sms\Data\SmsBalance;
use App\Support\Sms\Exceptions\SmsClientException;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Admin "request for addition" screen: submit an SMS wallet top-up with a
 * payment slip (multipart) to the Fewatech Teams API, and review the tenant's
 * submitted top-up history.
 *
 * This is an admin Livewire component (NOT a REST endpoint) so no
 * ApiEndpointDescriptionsSeeder / /api/v1/* route is involved. The uploaded
 * slip is also persisted locally (private disk + File row) for the tenant's own
 * audit trail before being forwarded to the provider.
 */
class SmsTopupRequest extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public string $nprAmount = '';

    public string $paymentMethod = 'bank';

    public string $paymentReference = '';

    public string $requestedPoints = '';

    /** @var TemporaryUploadedFile|null */
    public $slip;

    /** @var array<int, array<string, mixed>> */
    public array $history = [];

    public ?array $balanceSnapshot = null;

    public function mount(): void
    {
        $this->refreshBalance();
        $this->refreshHistory();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'nprAmount' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'paymentMethod' => ['required', Rule::in(['bank', 'wallet', 'cash', 'cheque', 'other'])],
            'paymentReference' => ['required', 'string', 'max:120'],
            'requestedPoints' => ['required', 'integer', 'min:1', 'max:10000000'],
            'slip' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ];
    }

    public function submit(): void
    {
        $validated = $this->validate();

        // Persist the slip locally first (private disk + File row) for the
        // tenant's audit trail, mirroring the manual payment-slip pattern.
        $this->storeSlipFile();

        try {
            app(SmsClient::class)->submitTopup([
                'npr_amount' => $validated['nprAmount'],
                'payment_method' => $validated['paymentMethod'],
                'payment_reference' => $validated['paymentReference'],
                'requested_points' => $validated['requestedPoints'],
            ], $this->slip);
        } catch (SmsClientException $exception) {
            $this->addError('slip', __('messaging.topup.errors.submit_failed', ['message' => $exception->getMessage()]));

            return;
        }

        $this->reset(['nprAmount', 'paymentReference', 'requestedPoints', 'slip']);
        $this->paymentMethod = 'bank';

        $this->refreshHistory();
        $this->refreshBalance();

        $this->toastSuccess(__('messaging.topup.messages.submitted'));
    }

    public function refreshBalance(): void
    {
        $balance = app(SmsWalletService::class)->balance(fresh: true);
        $this->balanceSnapshot = $balance?->toArray();
    }

    public function refreshHistory(): void
    {
        try {
            $response = app(SmsClient::class)->topups(['per_page' => 25]);
        } catch (SmsClientException) {
            $this->history = [];

            return;
        }

        $data = $response['data'] ?? $response;
        $this->history = is_array($data) ? array_values($data) : [];
    }

    public function getBalanceProperty(): ?SmsBalance
    {
        return $this->balanceSnapshot ? SmsBalance::fromArray($this->balanceSnapshot) : null;
    }

    public function render(): View
    {
        return view('livewire.admin.messaging.sms-topup-request')->layout('layouts.dashboard', [
            'title' => __('messaging.topup.title'),
        ]);
    }

    private function storeSlipFile(): void
    {
        if ($this->slip === null) {
            return;
        }

        $path = $this->slip->store('messaging/sms-topups', 'private');

        File::query()->create([
            'disk' => 'private',
            'path' => $path,
            'original_name' => $this->slip->getClientOriginalName(),
            'mime_type' => $this->slip->getMimeType(),
            'size' => $this->slip->getSize(),
            'scope' => 'private',
            'collection' => 'sms_topup_slip',
            'created_by' => auth('admin')->id(),
        ]);
    }
}

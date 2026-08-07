<?php

namespace App\Livewire\Admin\Fundraiser;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\FrCampaign;
use App\Models\PaymentMethod;
use App\Services\Fundraiser\FundraiserCampaignService;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use App\Support\Time\KathmanduDateTime;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CampaignForm extends Component
{
    use InteractsWithToasts;

    public ?FrCampaign $campaign = null;

    public string $title_en = '';

    public string $title_ne = '';

    public string $summary_en = '';

    public string $summary_ne = '';

    public string $body_en = '';

    public string $body_ne = '';

    // Layer B/C (dynamic i18n): the third language slot, only rendered +
    // validated when 'ko' is active in the registry (Settings::supportedLocales()).
    // Persists into the canonical `title`/`summary`/`body` JSON columns and
    // surfaces via the `*_ko` generated columns. KO is optional.
    public string $title_ko = '';

    public string $summary_ko = '';

    public string $body_ko = '';

    public bool $koActive = false;

    public ?string $goal_amount_npr = null;

    public string $min_donation_npr = '100';

    public ?string $max_donation_npr = null;

    public string $starts_at = '';

    public string $ends_at = '';

    public bool $allow_guest_donations = true;

    public bool $show_donor_names = true;

    public bool $show_progress_bar = true;

    public bool $is_featured = false;

    public array $selectedPaymentMethods = [];

    public array $tiers = [];

    public function mount(?int $frCampaign = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'fundraiser.campaigns.manage'), 403);

        if ($frCampaign !== null) {
            $frCampaign = FrCampaign::findOrFail($frCampaign);
            $this->campaign = $frCampaign;
            $this->title_en = $frCampaign->title_en;
            $this->title_ne = $frCampaign->title_ne ?? '';
            $this->summary_en = $frCampaign->summary_en ?? '';
            $this->summary_ne = $frCampaign->summary_ne ?? '';
            $this->body_en = $frCampaign->body_en ?? '';
            $this->body_ne = $frCampaign->body_ne ?? '';
            $this->title_ko = $frCampaign->title_ko ?? '';
            $this->summary_ko = $frCampaign->summary_ko ?? '';
            $this->body_ko = $frCampaign->body_ko ?? '';
            $this->goal_amount_npr = $frCampaign->goal_amount_npr;
            $this->min_donation_npr = $frCampaign->min_donation_npr ?? '100';
            $this->max_donation_npr = $frCampaign->max_donation_npr;
            // Display stored UTC values back as Kathmandu wall time so the
            // datetime-local input shows what the admin typed in.
            $this->starts_at = $frCampaign->starts_at?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i') ?? '';
            $this->ends_at = $frCampaign->ends_at?->copy()->setTimezone(KathmanduDateTime::TIMEZONE)->format('Y-m-d\TH:i') ?? '';
            $this->allow_guest_donations = $frCampaign->allow_guest_donations;
            $this->show_donor_names = $frCampaign->show_donor_names;
            $this->show_progress_bar = $frCampaign->show_progress_bar;
            $this->is_featured = $frCampaign->is_featured;
            $this->selectedPaymentMethods = $frCampaign->paymentMethods()->pluck('payment_methods.id')->all();
            $this->tiers = $frCampaign->tiers->map(fn ($tier) => [
                'id' => $tier->id,
                'label_en' => $tier->label_en,
                'label_ne' => $tier->label_ne ?? '',
                'label_ko' => $tier->label_ko ?? '',
                'description_en' => $tier->description_en ?? '',
                'description_ne' => $tier->description_ne ?? '',
                'description_ko' => $tier->description_ko ?? '',
                'amount_npr' => $tier->amount_npr,
                'is_active' => $tier->is_active,
            ])->all();
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function addTier(): void
    {
        $this->tiers[] = [
            'label_en' => '',
            'label_ne' => '',
            'label_ko' => '',
            'description_en' => '',
            'description_ne' => '',
            'description_ko' => '',
            'amount_npr' => '',
            'is_active' => true,
        ];
    }

    public function removeTier(int $index): void
    {
        unset($this->tiers[$index]);
        $this->tiers = array_values($this->tiers);
    }

    public function save(FundraiserCampaignService $service): void
    {
        $rules = [
            'title_en' => ['required', 'string', 'max:200'],
            'title_ne' => ['nullable', 'string', 'max:200'],
            'summary_en' => ['nullable', 'string'],
            'summary_ne' => ['nullable', 'string'],
            'body_en' => ['nullable', 'string'],
            'body_ne' => ['nullable', 'string'],
            'goal_amount_npr' => ['nullable', 'numeric', 'min:0'],
            'min_donation_npr' => ['required', 'numeric', 'min:1'],
            'max_donation_npr' => ['nullable', 'numeric', 'gt:min_donation_npr'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'allow_guest_donations' => ['boolean'],
            'show_donor_names' => ['boolean'],
            'show_progress_bar' => ['boolean'],
            'is_featured' => ['boolean'],
            'selectedPaymentMethods' => ['array'],
            'tiers' => ['array'],
            'tiers.*.label_en' => ['required', 'string', 'max:100'],
            'tiers.*.label_ne' => ['nullable', 'string', 'max:100'],
            'tiers.*.amount_npr' => ['required', 'numeric', 'min:1'],
            'tiers.*.is_active' => ['boolean'],
        ];

        // KO is always optional; validated only when the language is active.
        if ($this->koActive) {
            $rules['title_ko'] = ['nullable', 'string', 'max:200'];
            $rules['summary_ko'] = ['nullable', 'string'];
            $rules['body_ko'] = ['nullable', 'string'];
            $rules['tiers.*.label_ko'] = ['nullable', 'string', 'max:100'];
        }

        $validated = $this->validate($rules);

        $data = collect($validated)->except([
            'selectedPaymentMethods', 'tiers',
            'title_en', 'title_ne', 'title_ko',
            'summary_en', 'summary_ne', 'summary_ko',
            'body_en', 'body_ne', 'body_ko',
        ])->all();

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps instead
        // of the (now read-only generated) `_en`/`_ne`/`_ko` columns. KO is
        // preserved from the stored value when the language is inactive.
        $titleKo = $this->koActive ? ($validated['title_ko'] ?? null) : ($this->campaign?->translations('title')['ko'] ?? null);
        $summaryKo = $this->koActive ? ($validated['summary_ko'] ?? null) : ($this->campaign?->translations('summary')['ko'] ?? null);
        $bodyKo = $this->koActive ? ($validated['body_ko'] ?? null) : ($this->campaign?->translations('body')['ko'] ?? null);

        $data['title'] = ['en' => $validated['title_en'], 'ne' => $validated['title_ne'] ?: null, 'ko' => $titleKo ?: null];
        $data['summary'] = ['en' => $validated['summary_en'] ?: null, 'ne' => $validated['summary_ne'] ?: null, 'ko' => $summaryKo ?: null];
        $data['body'] = ['en' => $validated['body_en'] ?: null, 'ne' => $validated['body_ne'] ?: null, 'ko' => $bodyKo ?: null];

        // datetime-local inputs are tz-naive Kathmandu wall times; convert
        // to UTC before persisting (app.timezone=UTC, naive parse shifts 5h45m).
        $data['starts_at'] = KathmanduDateTime::fromInput($data['starts_at'] ?? null);
        $data['ends_at'] = KathmanduDateTime::fromInput($data['ends_at'] ?? null);
        $data['goal_amount_npr'] = $data['goal_amount_npr'] ?: null;
        $data['max_donation_npr'] = $data['max_donation_npr'] ?: null;

        if ($this->campaign) {
            $campaign = $service->update($this->campaign, $data);
        } else {
            $campaign = $service->create($data, auth('admin')->user());
        }

        $service->syncPaymentMethods($campaign, $this->selectedPaymentMethods);
        $service->syncTiers($campaign, $this->tiers);

        $this->toastSuccess($this->campaign ? __('Campaign updated.') : __('Campaign created.'));

        $this->redirect(route('admin.fundraiser.index'), navigate: true);
    }

    public function render(): View
    {
        $paymentMethods = PaymentMethod::where('is_active', true)->orderBy('sort_order')->get();

        return view('livewire.admin.fundraiser.campaign-form', [
            'paymentMethods' => $paymentMethods,
        ])->layout('layouts.dashboard', [
            'title' => $this->campaign ? __('Edit Campaign') : __('Create Campaign'),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Api\V1\Fundraiser;

use App\Http\Controllers\Controller;
use App\Models\FrCampaign;
use App\Models\FrDonation;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ApiFrCampaignController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $locale = $request->query('lang', 'en');
        $pageSize = min((int) $request->query('page_size', 15), 50);

        $query = FrCampaign::published()->featuredFirst();

        if ($request->boolean('is_featured')) {
            $query->where('is_featured', true);
        }

        $campaigns = $query->cursorPaginate($pageSize);

        $items = $campaigns->map(fn (FrCampaign $c) => $this->transformSummary($c, $locale));

        return ApiResponse::paginated(
            ['items' => $items->values()->all()],
            $campaigns,
            ['page_size' => $pageSize]
        );
    }

    public function show(Request $request, FrCampaign $frCampaign): JsonResponse
    {
        if (! in_array($frCampaign->status, [FrCampaign::STATUS_PUBLISHED, FrCampaign::STATUS_ACTIVE, FrCampaign::STATUS_COMPLETED], true)) {
            return ApiResponse::error('NOT_FOUND', 'Campaign not found.', [], 404);
        }

        $locale = $request->query('lang', 'en');

        $frCampaign->load([
            'tiers' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'),
            'paymentMethods' => fn ($q) => $q->where('is_active', true)->with(['paymentAccounts' => fn ($q2) => $q2->where('is_active', true)->orderBy('sort_order')]),
        ]);

        return ApiResponse::success([
            'campaign' => $this->transformDetail($frCampaign, $locale),
        ]);
    }

    public function paymentMethods(Request $request, FrCampaign $frCampaign): JsonResponse
    {
        $locale = $request->query('lang', 'en');

        $methods = $frCampaign->paymentMethods()
            ->where('is_active', true)
            ->with(['paymentAccounts' => fn ($q) => $q->where('is_active', true)->with('qrCodeFile')->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get();

        $items = $methods->map(function ($pm) use ($locale) {
            $nameKey = "name_{$locale}";
            $instrKey = "instructions_{$locale}";

            return [
                'id' => $pm->id,
                'code' => $pm->code,
                'name' => $pm->$nameKey ?? $pm->name_en,
                'instructions' => $pm->$instrKey ?? $pm->instructions_en,
                'accounts' => $pm->paymentAccounts->map(function ($account) use ($locale) {
                    $bankKey = "bank_name_{$locale}";
                    $accNameKey = "account_name_{$locale}";

                    return [
                        'id' => $account->id,
                        'label' => $account->label,
                        'account_name' => $account->$accNameKey ?? $account->account_name_en,
                        'account_number' => $account->account_number,
                        'bank_name' => $account->$bankKey ?? $account->bank_name_en,
                        'branch' => $account->{"branch_{$locale}"} ?? $account->branch_en,
                        'instructions' => $account->{"instructions_{$locale}"} ?? $account->instructions_en,
                        'qr_code_url' => $account->qrCodeFile
                            ? Storage::disk($account->qrCodeFile->disk)->url($account->qrCodeFile->path)
                            : null,
                    ];
                })->values()->all(),
            ];
        });

        return ApiResponse::success(['items' => $items->values()->all()]);
    }

    public function donors(Request $request, FrCampaign $frCampaign): JsonResponse
    {
        if (! $frCampaign->show_donor_names) {
            return ApiResponse::paginated(['items' => []]);
        }

        $pageSize = min((int) $request->query('page_size', 20), 50);

        $donors = $frCampaign->donations()
            ->where('status', FrDonation::STATUS_CONFIRMED)
            ->where('is_anonymous', false)
            ->orderByDesc('created_at')
            ->cursorPaginate($pageSize);

        $items = $donors->map(fn ($d) => [
            'donor_name' => $d->donor_name ?? 'Donor',
            'amount_npr' => (float) $d->amount_npr,
            'message' => $d->message,
            'donated_at' => $d->created_at->toIso8601String(),
        ]);

        return ApiResponse::paginated(
            ['items' => $items->values()->all()],
            $donors
        );
    }

    private function transformSummary(FrCampaign $campaign, string $locale): array
    {
        return [
            'id' => $campaign->id,
            'title' => $campaign->localizedTitle($locale),
            'slug' => $campaign->slug,
            'summary' => $campaign->localizedSummary($locale),
            'goal_amount_npr' => $campaign->goal_amount_npr ? (float) $campaign->goal_amount_npr : null,
            'total_raised_npr' => $campaign->totalConfirmedNpr(),
            'progress_percent' => $campaign->progressPercent(),
            'donor_count' => $campaign->donorCount(),
            'hero_media_url' => $campaign->heroMedia
                ? Storage::disk($campaign->heroMedia->disk)->url($campaign->heroMedia->path)
                : null,
            'status' => $campaign->status,
            'is_featured' => $campaign->is_featured,
            'starts_at' => $campaign->starts_at?->toIso8601String(),
            'ends_at' => $campaign->ends_at?->toIso8601String(),
            'is_accepting_donations' => $campaign->isAcceptingDonations(),
        ];
    }

    private function transformDetail(FrCampaign $campaign, string $locale): array
    {
        $summary = $this->transformSummary($campaign, $locale);

        $summary['body'] = $campaign->localizedBody($locale);
        $summary['min_donation_npr'] = (float) $campaign->min_donation_npr;
        $summary['max_donation_npr'] = $campaign->max_donation_npr ? (float) $campaign->max_donation_npr : null;
        $summary['allow_guest_donations'] = $campaign->allow_guest_donations;
        $summary['show_donor_names'] = $campaign->show_donor_names;
        $summary['show_progress_bar'] = $campaign->show_progress_bar;

        $summary['tiers'] = $campaign->tiers->map(fn ($tier) => [
            'id' => $tier->id,
            'label' => $tier->localizedLabel($locale),
            'description' => $tier->localizedDescription($locale),
            'amount_npr' => (float) $tier->amount_npr,
        ])->values()->all();

        return $summary;
    }
}

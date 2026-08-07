<?php

namespace App\Services\Fundraiser;

use App\Models\AdminUser;
use App\Models\FrCampaign;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class FundraiserCampaignService
{
    public function create(array $data, AdminUser $admin): FrCampaign
    {
        // Layer B (dynamic i18n): the English title now lives in the canonical
        // `title` JSON base (`['en'=>..,'ne'=>..,'ko'=>..]`); fall back to the
        // legacy `title_en` key for any caller still passing the suffix form.
        $data['slug'] = $this->generateSlug($this->titleEn($data));
        $data['created_by'] = $admin->id;

        $campaign = FrCampaign::query()->create($data);

        return $campaign;
    }

    public function update(FrCampaign $campaign, array $data): FrCampaign
    {
        $newTitleEn = $this->titleEn($data);

        if ($newTitleEn !== null && $newTitleEn !== $campaign->title_en) {
            $data['slug'] = $this->generateSlug($newTitleEn, $campaign->id);
        }

        $campaign->update($data);

        return $campaign->fresh();
    }

    /**
     * Extract the English title from either the canonical `title` JSON base or
     * the legacy `title_en` suffix key.
     *
     * @param  array<string, mixed>  $data
     */
    private function titleEn(array $data): ?string
    {
        if (isset($data['title']) && is_array($data['title'])) {
            return $data['title']['en'] ?? null;
        }

        return $data['title_en'] ?? null;
    }

    public function publish(FrCampaign $campaign): FrCampaign
    {
        if ($campaign->status !== FrCampaign::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => __('Only draft campaigns can be published.'),
            ]);
        }

        $campaign->forceFill([
            'status' => FrCampaign::STATUS_PUBLISHED,
            'published_at' => now(),
        ])->save();

        return $campaign->fresh();
    }

    public function activate(FrCampaign $campaign): FrCampaign
    {
        if ($campaign->status !== FrCampaign::STATUS_PUBLISHED) {
            throw ValidationException::withMessages([
                'status' => __('Only published campaigns can be activated.'),
            ]);
        }

        $campaign->forceFill([
            'status' => FrCampaign::STATUS_ACTIVE,
        ])->save();

        return $campaign->fresh();
    }

    public function complete(FrCampaign $campaign): FrCampaign
    {
        if ($campaign->status !== FrCampaign::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'status' => __('Only active campaigns can be completed.'),
            ]);
        }

        $campaign->forceFill([
            'status' => FrCampaign::STATUS_COMPLETED,
        ])->save();

        return $campaign->fresh();
    }

    public function close(FrCampaign $campaign): FrCampaign
    {
        if ($campaign->status === FrCampaign::STATUS_CLOSED) {
            return $campaign;
        }

        $campaign->forceFill([
            'status' => FrCampaign::STATUS_CLOSED,
        ])->save();

        return $campaign->fresh();
    }

    public function delete(FrCampaign $campaign): void
    {
        if ($campaign->status !== FrCampaign::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => __('Only draft campaigns can be deleted.'),
            ]);
        }

        $campaign->delete();
    }

    public function syncPaymentMethods(FrCampaign $campaign, array $paymentMethodIds): void
    {
        $campaign->paymentMethods()->sync($paymentMethodIds);
    }

    public function syncTiers(FrCampaign $campaign, array $tiersData): void
    {
        $existingIds = $campaign->tiers()->pluck('id')->all();
        $updatedIds = [];

        foreach ($tiersData as $index => $tierData) {
            $tierId = $tierData['id'] ?? null;

            // Layer B (dynamic i18n): write the canonical `label`/`description`
            // JSON bases instead of the (now read-only generated)
            // `_en`/`_ne`/`_ko` columns. This replaces the previous builder
            // `->update([...])` (which bypassed the model and would hit the
            // read-only generated columns) with a model-instance save.
            $tier = ($tierId !== null && in_array($tierId, $existingIds, true))
                ? $campaign->tiers()->whereKey($tierId)->first()
                : $campaign->tiers()->make();

            if (! $tier) {
                continue;
            }

            $tier->fill([
                'sort_order' => $index,
                'amount_npr' => $tierData['amount_npr'] ?? 0,
                'is_active' => $tierData['is_active'] ?? true,
            ]);

            // Only overlay the locales actually provided, so an update that omits
            // a locale (e.g. `ko` when the language is inactive) preserves the
            // stored value rather than nulling it out.
            $tier->setTranslations('label', $this->tierLocaleMap($tierData, 'label'));
            $tier->setTranslations('description', $this->tierLocaleMap($tierData, 'description'));

            $tier->save();
            $updatedIds[] = $tier->id;
        }

        $campaign->tiers()->whereNotIn('id', $updatedIds)->delete();
    }

    /**
     * Build a partial locale map from a tier's flat `{base}_{locale}` inputs,
     * including only the locales actually present (empty strings become null).
     *
     * @param  array<string, mixed>  $tierData
     * @return array<string, mixed>
     */
    private function tierLocaleMap(array $tierData, string $base): array
    {
        $map = [];

        foreach (['en', 'ne', 'ko'] as $locale) {
            $key = "{$base}_{$locale}";
            if (array_key_exists($key, $tierData)) {
                $map[$locale] = ($tierData[$key] ?? '') !== '' ? $tierData[$key] : null;
            }
        }

        return $map;
    }

    public function computeProgress(FrCampaign $campaign): array
    {
        $total = $campaign->totalConfirmedNpr();
        $percent = $campaign->progressPercent();
        $donors = $campaign->donorCount();

        return [
            'total_confirmed_npr' => $total,
            'progress_percent' => $percent,
            'donor_count' => $donors,
            'goal_amount_npr' => $campaign->goal_amount_npr,
        ];
    }

    private function generateSlug(string $title, ?int $excludeId = null): string
    {
        $slug = Str::slug($title);
        $original = $slug;
        $counter = 1;

        while (true) {
            $query = FrCampaign::where('slug', $slug);
            if ($excludeId) {
                $query->where('id', '!=', $excludeId);
            }
            if (! $query->exists()) {
                break;
            }
            $slug = $original.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}

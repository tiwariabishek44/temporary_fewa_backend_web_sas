<?php

namespace App\Services\BusinessDirectory;

use App\Events\BusinessListingApproved;
use App\Events\BusinessListingDeleted;
use App\Events\BusinessListingRejected;
use App\Events\BusinessListingSubmitted;
use App\Events\BusinessListingUnlisted;
use App\Models\AdminUser;
use App\Models\BusinessDirectoryAuditLog;
use App\Models\BusinessListing;
use App\Models\BusinessListingFieldDefinition;
use App\Models\BusinessListingFieldValue;
use App\Models\User;
use App\Services\Notifications\NotificationDispatcher;
use App\Support\BusinessDirectory\AutoApproveResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Orchestrates business-listing creation, update, and deletion.
 *
 * Controllers/Livewire components stay thin and delegate to this service
 * (per CLAUDE.md: "business logic lives in app/Services/, not controllers").
 *
 * Validation lives in FormRequests; this service trusts the inputs handed to
 * it and focuses on transactional persistence + side-effects (slug, images,
 * EAV field values).
 *
 * @phpstan-type FieldInput array{
 *     field_definition_id: int,
 *     value_text?: ?string,
 *     value_number?: ?float,
 *     value_image?: ?UploadedFile,
 * }
 */
final class ListingService
{
    /**
     * Member-driven submission entry point. Writes a new listing row in
     * `pending` status (or `active` when the tenant has enabled
     * auto-approve), persists EAV field values, and writes audit-log rows
     * (`submitted`; plus `approved` with meta_json.auto = true when
     * auto-approve fired).
     *
     * Banner / profile images are first-class fixed fields: they arrive in
     * `$fixedImages` (keys `banner_image` / `profile_image`) and persist to the
     * `banner_path` / `profile_image_path` columns. Dynamic image-typed entries
     * inside `$fieldInputs` remain supported for optional custom fields.
     *
     * Caller is responsible for FormRequest validation; the service trusts
     * inputs and focuses on transactional persistence.
     *
     * @param  array<string, mixed>  $attributes  Validated scalar attributes
     * @param  array<int, FieldInput>  $fieldInputs  Custom field rows from the form
     * @param  array<string, ?UploadedFile>  $fixedImages  banner_image / profile_image uploads
     */
    public function submit(
        User $member,
        array $attributes,
        array $fieldInputs = [],
        array $fixedImages = [],
    ): BusinessListing {
        return DB::transaction(function () use ($member, $attributes, $fieldInputs, $fixedImages) {
            $autoApprove = AutoApproveResolver::isEnabled();

            $listing = BusinessListing::create([
                'user_id' => $member->id,
                'business_name' => $attributes['business_name'],
                'slug' => SlugGenerator::generate($attributes['business_name']),
                'phone_primary' => $attributes['phone_primary'],
                'category_id' => $attributes['category_id'] ?? null,
                'province_id' => $attributes['province_id'] ?? null,
                'district_id' => $attributes['district_id'] ?? null,
                'local_level_id' => $attributes['local_level_id'] ?? null,
                'gps_lat' => $attributes['gps_lat'] ?? null,
                'gps_lng' => $attributes['gps_lng'] ?? null,
                'status' => $autoApprove ? BusinessListing::STATUS_ACTIVE : BusinessListing::STATUS_PENDING,
                'submitted_at' => now(),
                'approved_at' => $autoApprove ? now() : null,
            ]);

            $this->storeFixedImages($listing, $fixedImages);
            $this->upsertFieldValues($listing, $fieldInputs);

            BusinessDirectoryAuditLog::create([
                'listing_id' => $listing->id,
                'actor_user_id' => $member->id,
                'action' => BusinessDirectoryAuditLog::ACTION_SUBMITTED,
                'created_at' => now(),
            ]);

            if ($autoApprove) {
                BusinessDirectoryAuditLog::create([
                    'listing_id' => $listing->id,
                    'action' => BusinessDirectoryAuditLog::ACTION_APPROVED,
                    'meta_json' => ['auto' => true],
                    'created_at' => now(),
                ]);
            }

            // Member-driven submission: notify the owner that their listing
            // is received. When auto-approve is on, fire the approved event
            // instead (the listing is already live).
            $fresh = $listing->fresh(['fieldValues.definition']);

            if ($autoApprove) {
                BusinessListingApproved::dispatch($fresh);
            } else {
                BusinessListingSubmitted::dispatch($fresh);
            }

            return $fresh;
        });
    }

    /**
     * Admin-driven create-on-behalf entry point. Publishes the listing as
     * `active` immediately — admin authority is treated as implicit approval,
     * so the `auto_approve` tenant setting is ignored. The audit log captures
     * the admin actor; no notification is dispatched (the member did not
     * initiate this and "your listing was approved" would be misleading).
     *
     * Caller must have authorized via `business_directory.moderate`.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, FieldInput>  $fieldInputs
     * @param  array<string, ?UploadedFile>  $fixedImages  banner_image / profile_image uploads
     */
    public function createByAdmin(
        User $owner,
        AdminUser $admin,
        array $attributes,
        array $fieldInputs = [],
        array $fixedImages = [],
    ): BusinessListing {
        return DB::transaction(function () use ($owner, $admin, $attributes, $fieldInputs, $fixedImages) {
            $listing = BusinessListing::create([
                'user_id' => $owner->id,
                'business_name' => $attributes['business_name'],
                'slug' => SlugGenerator::generate($attributes['business_name']),
                'phone_primary' => $attributes['phone_primary'],
                'category_id' => $attributes['category_id'] ?? null,
                'province_id' => $attributes['province_id'] ?? null,
                'district_id' => $attributes['district_id'] ?? null,
                'local_level_id' => $attributes['local_level_id'] ?? null,
                'gps_lat' => $attributes['gps_lat'] ?? null,
                'gps_lng' => $attributes['gps_lng'] ?? null,
                'status' => BusinessListing::STATUS_ACTIVE,
                'submitted_at' => now(),
                'approved_at' => now(),
                'approved_by' => $admin->id,
            ]);

            $this->storeFixedImages($listing, $fixedImages);
            $this->upsertFieldValues($listing, $fieldInputs);

            BusinessDirectoryAuditLog::create([
                'listing_id' => $listing->id,
                'actor_admin_id' => $admin->id,
                'action' => BusinessDirectoryAuditLog::ACTION_CREATED_BY_ADMIN,
                'meta_json' => ['owner_user_id' => $owner->id],
                'created_at' => now(),
            ]);

            return $listing->fresh(['fieldValues.definition']);
        });
    }

    /**
     * Admin moderation: approve a pending submission. Idempotent w.r.t.
     * the active state — calling twice keeps the listing active and
     * overwrites approved_at/by, which is the intended UX (re-confirms the
     * approval). Clears any prior rejection metadata so the row history
     * isn't ambiguous.
     *
     * Caller has already authorized via the
     * `business_directory.moderate` permission middleware on the admin
     * route; this service does not re-check.
     */
    public function approve(BusinessListing $listing, AdminUser $admin): BusinessListing
    {
        return DB::transaction(function () use ($listing, $admin) {
            $listing->update([
                'status' => BusinessListing::STATUS_ACTIVE,
                'approved_at' => now(),
                'approved_by' => $admin->id,
                'rejected_at' => null,
                'rejected_by' => null,
                'reject_reason' => null,
            ]);

            BusinessDirectoryAuditLog::create([
                'listing_id' => $listing->id,
                'actor_admin_id' => $admin->id,
                'action' => BusinessDirectoryAuditLog::ACTION_APPROVED,
                'created_at' => now(),
            ]);

            // Notify the listing owner (in-app + push) that their
            // submission has been approved and is now live.
            $fresh = $listing->fresh();
            BusinessListingApproved::dispatch($fresh);

            return $fresh;
        });
    }

    /**
     * Member-driven edit on an already-published listing. Per the
     * public-discovery design, member edits on an `active` listing
     * auto-publish (no second moderation pass) — the audit log captures
     * who changed what so admins can reverse via unlist if necessary.
     *
     * Banner / profile uploads flow through `$fixedImages` and update the
     * fixed `banner_path` / `profile_image_path` columns. Omitting an image
     * key keeps the existing file untouched.
     *
     * Caller must have authorized via BusinessListingPolicy::update.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, FieldInput>|null  $fieldInputs
     * @param  array<string, ?UploadedFile>  $fixedImages  banner_image / profile_image uploads
     */
    public function update(
        BusinessListing $listing,
        array $attributes,
        ?array $fieldInputs = null,
        array $fixedImages = [],
    ): BusinessListing {
        return DB::transaction(function () use ($listing, $attributes, $fieldInputs, $fixedImages) {
            // Re-slug only if the business name actually changed.
            if (isset($attributes['business_name']) && $attributes['business_name'] !== $listing->business_name) {
                $attributes['slug'] = SlugGenerator::generate(
                    $attributes['business_name'],
                    $listing->id,
                );
            }

            $listing->update($attributes);

            $this->storeFixedImages($listing, $fixedImages);

            if ($fieldInputs !== null) {
                $this->upsertFieldValues($listing, $fieldInputs);
            }

            BusinessDirectoryAuditLog::create([
                'listing_id' => $listing->id,
                'actor_user_id' => $listing->user_id,
                'action' => BusinessDirectoryAuditLog::ACTION_MEMBER_EDITED,
                'created_at' => now(),
            ]);

            return $listing->fresh(['fieldValues.definition']);
        });
    }

    /**
     * Admin moderation: reject a pending submission with a reason. The
     * reason is stored on the listing row and copied into the audit
     * log's meta_json so the rejection rationale survives later edits.
     *
     * Caller has already authorized via the
     * `business_directory.moderate` permission middleware.
     */
    public function reject(BusinessListing $listing, AdminUser $admin, string $reason): BusinessListing
    {
        return DB::transaction(function () use ($listing, $admin, $reason) {
            $listing->update([
                'status' => BusinessListing::STATUS_REJECTED,
                'rejected_at' => now(),
                'rejected_by' => $admin->id,
                'reject_reason' => $reason,
                'approved_at' => null,
                'approved_by' => null,
            ]);

            BusinessDirectoryAuditLog::create([
                'listing_id' => $listing->id,
                'actor_admin_id' => $admin->id,
                'action' => BusinessDirectoryAuditLog::ACTION_REJECTED,
                'meta_json' => ['reason' => $reason],
                'created_at' => now(),
            ]);

            // Notify the listing owner (in-app + push) of the rejection,
            // carrying the reason so it appears in the notification body.
            $fresh = $listing->fresh();
            BusinessListingRejected::dispatch($fresh, $reason);

            return $fresh;
        });
    }

    /**
     * Member-driven resubmission of a previously rejected listing. Clears
     * the rejection metadata, applies the edited attributes / field
     * values, and either flips back to `pending` for re-moderation or
     * straight to `active` when auto-approve is enabled.
     *
     * Caller must have authorized via BusinessListingPolicy::resubmit
     * (which checks both ownership and current `rejected` status).
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, FieldInput>  $fieldInputs
     * @param  array<string, ?UploadedFile>  $fixedImages  banner_image / profile_image uploads
     */
    public function resubmit(
        BusinessListing $listing,
        array $attributes,
        array $fieldInputs = [],
        array $fixedImages = [],
    ): BusinessListing {
        return DB::transaction(function () use ($listing, $attributes, $fieldInputs, $fixedImages) {
            $autoApprove = AutoApproveResolver::isEnabled();

            if (isset($attributes['business_name']) && $attributes['business_name'] !== $listing->business_name) {
                $attributes['slug'] = SlugGenerator::generate(
                    $attributes['business_name'],
                    $listing->id,
                );
            }

            $attributes['status'] = $autoApprove ? BusinessListing::STATUS_ACTIVE : BusinessListing::STATUS_PENDING;
            $attributes['submitted_at'] = now();
            $attributes['rejected_at'] = null;
            $attributes['rejected_by'] = null;
            $attributes['reject_reason'] = null;
            $attributes['approved_at'] = $autoApprove ? now() : null;
            $attributes['approved_by'] = null;

            $listing->update($attributes);
            $this->storeFixedImages($listing, $fixedImages);
            $this->upsertFieldValues($listing, $fieldInputs);

            BusinessDirectoryAuditLog::create([
                'listing_id' => $listing->id,
                'actor_user_id' => $listing->user_id,
                'action' => BusinessDirectoryAuditLog::ACTION_MEMBER_RESUBMITTED,
                'created_at' => now(),
            ]);

            if ($autoApprove) {
                BusinessDirectoryAuditLog::create([
                    'listing_id' => $listing->id,
                    'action' => BusinessDirectoryAuditLog::ACTION_APPROVED,
                    'meta_json' => ['auto' => true],
                    'created_at' => now(),
                ]);
            }

            // Resubmission is a member-driven submission too: notify the
            // owner it is pending again, or approved when auto-approve is on.
            $fresh = $listing->fresh(['fieldValues.definition']);

            if ($autoApprove) {
                BusinessListingApproved::dispatch($fresh);
            } else {
                BusinessListingSubmitted::dispatch($fresh);
            }

            return $fresh;
        });
    }

    /**
     * Hard-delete a listing and its image directory. Cascades remove
     * field_values and audit_logs via FK constraints. Dispatches
     * BusinessListingDeleted (carrying the id, since the row is gone by
     * dispatch time) so downstream consumers — currently the Availability
     * Networks module — can scrub anything keyed to this business.
     */
    public function delete(BusinessListing $listing): void
    {
        DB::transaction(function () use ($listing) {
            $id = $listing->id;

            ListingImageStore::deleteAll($listing);
            $listing->delete();

            BusinessListingDeleted::dispatch($id);
        });
    }

    /**
     * Move a listing into 'unlisted' status. Atomically:
     *   1) update the row,
     *   2) write an audit log entry,
     *   3) dispatch a member-tier notification (in-app + push) via the
     *      existing NotificationDispatcher (matches 2026-04-29 multi-tier
     *      design — push goes only to that user's tokens).
     *
     * Caller must already have authorized the action via BusinessListingPolicy::unlist.
     */
    public function unlist(BusinessListing $listing, AdminUser $admin, ?string $reason = null): BusinessListing
    {
        return DB::transaction(function () use ($listing, $admin, $reason) {
            $listing->update([
                'status' => BusinessListing::STATUS_UNLISTED,
                'unlisted_at' => now(),
                'unlisted_by' => $admin->id,
                'unlist_reason' => $reason,
            ]);

            BusinessDirectoryAuditLog::create([
                'listing_id' => $listing->id,
                'actor_admin_id' => $admin->id,
                'action' => BusinessDirectoryAuditLog::ACTION_UNLISTED,
                'meta_json' => ['reason' => $reason],
                'created_at' => now(),
            ]);

            // Notify the affected member (only). Bilingual title/body resolved
            // out-of-locale via app()->setLocale() round-trips inside __().
            // Deep-link is singular `/you/my-business-listing` since the
            // unique(user_id) constraint makes one-listing-per-member: a
            // plural URL has no meaningful target.
            app(NotificationDispatcher::class)->dispatch([
                'user_id' => $listing->user_id,
                'type' => 'business_listing_unlisted',
                'audience_tier' => 'member',
                'title_en' => self::translate('business_directory.unlist_notification.title', 'en'),
                'title_ne' => self::translate('business_directory.unlist_notification.title', 'ne'),
                'body_en' => $reason ?: self::translate('business_directory.unlist_notification.default_reason', 'en'),
                'body_ne' => $reason ?: self::translate('business_directory.unlist_notification.default_reason', 'ne'),
                'link' => '/you/my-business-listing',
                'channel_mask' => NotificationDispatcher::CHANNEL_IN_APP | NotificationDispatcher::CHANNEL_PUSH,
                'created_by' => $admin->id,
            ]);

            $fresh = $listing->fresh();

            BusinessListingUnlisted::dispatch($fresh);

            return $fresh;
        });
    }

    /**
     * Move a listing back to 'active' status and write an audit log entry.
     * No notification — the listing returning silently is the intended UX.
     */
    public function relist(BusinessListing $listing, AdminUser $admin): BusinessListing
    {
        return DB::transaction(function () use ($listing, $admin) {
            $listing->update([
                'status' => BusinessListing::STATUS_ACTIVE,
                'unlisted_at' => null,
                'unlisted_by' => null,
                'unlist_reason' => null,
            ]);

            BusinessDirectoryAuditLog::create([
                'listing_id' => $listing->id,
                'actor_admin_id' => $admin->id,
                'action' => BusinessDirectoryAuditLog::ACTION_RELISTED,
                'meta_json' => null,
                'created_at' => now(),
            ]);

            return $listing->fresh();
        });
    }

    /**
     * Translate a key under a forced locale without leaking locale state into
     * the rest of the request. Used so the same notification persists both
     * en and ne strings regardless of the dispatching admin's UI locale.
     */
    private static function translate(string $key, string $locale): string
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);
        $value = (string) __($key);
        app()->setLocale($previous);

        return $value;
    }

    /**
     * Persist fixed banner/profile uploads to the dedicated columns.
     *
     * Only keys present with an UploadedFile are written; a missing or null
     * value leaves the existing image untouched (so a text-only PATCH does not
     * wipe images). When replacing, the previous file is deleted first so a
     * format change (jpg → png) does not orphan the old file.
     *
     * @param  array<string, ?UploadedFile>  $images
     */
    private function storeFixedImages(BusinessListing $listing, array $images): void
    {
        $updates = [];

        if (($images['banner_image'] ?? null) instanceof UploadedFile) {
            if ($listing->banner_path) {
                Storage::disk('public')->delete($listing->banner_path);
            }
            $updates['banner_path'] = ListingImageStore::storeBanner($listing, $images['banner_image']);
        }

        if (($images['profile_image'] ?? null) instanceof UploadedFile) {
            if ($listing->profile_image_path) {
                Storage::disk('public')->delete($listing->profile_image_path);
            }
            $updates['profile_image_path'] = ListingImageStore::storeProfile($listing, $images['profile_image']);
        }

        if ($updates !== []) {
            $listing->update($updates);
        }
    }

    /**
     * Persist EAV field values, looping over the resolved field set for the
     * listing's branch. Inputs whose field_definition_id does not belong to
     * the resolved set are silently ignored (defense in depth — the
     * StoreListingRequest already validates this).
     *
     * @param  array<int, FieldInput>  $fieldInputs
     */
    private function upsertFieldValues(BusinessListing $listing, array $fieldInputs): void
    {
        if ($fieldInputs === []) {
            return;
        }

        /** @var Collection<int, BusinessListingFieldDefinition> $definitions */
        $definitions = BusinessListingFieldDefinition::resolveAll()
            ->keyBy('id');

        foreach ($fieldInputs as $input) {
            $definitionId = (int) ($input['field_definition_id'] ?? 0);
            $definition = $definitions->get($definitionId);
            if ($definition === null) {
                continue;
            }

            $payload = [
                'value_text' => null,
                'value_number' => null,
                'value_image_path' => null,
            ];

            switch ($definition->type) {
                case BusinessListingFieldDefinition::TYPE_TEXT:
                case BusinessListingFieldDefinition::TYPE_EMAIL:
                case BusinessListingFieldDefinition::TYPE_SELECT:
                case BusinessListingFieldDefinition::TYPE_URL:
                case BusinessListingFieldDefinition::TYPE_TEXTAREA:
                case BusinessListingFieldDefinition::TYPE_PHONE:
                    $payload['value_text'] = $input['value_text'] ?? null;
                    break;

                case BusinessListingFieldDefinition::TYPE_NUMBER:
                    $payload['value_number'] = isset($input['value_number'])
                        ? (string) $input['value_number']
                        : null;
                    break;

                case BusinessListingFieldDefinition::TYPE_IMAGE:
                    if (isset($input['value_image']) && $input['value_image'] instanceof UploadedFile) {
                        $payload['value_image_path'] = ListingImageStore::storeFieldImage(
                            $listing,
                            $definition->id,
                            $input['value_image'],
                        );
                    } else {
                        // Preserve existing image when no new upload is supplied.
                        $existing = BusinessListingFieldValue::query()
                            ->where('listing_id', $listing->id)
                            ->where('field_definition_id', $definition->id)
                            ->first();
                        $payload['value_image_path'] = $existing?->value_image_path;
                    }
                    break;

                default:
                    // Future-proof: any new text-like field type still persists
                    // via value_text instead of being silently dropped. The read
                    // serializer already falls back to value_text for any type
                    // that isn't number or image.
                    $payload['value_text'] = $input['value_text'] ?? null;
                    break;
            }

            BusinessListingFieldValue::updateOrCreate(
                [
                    'listing_id' => $listing->id,
                    'field_definition_id' => $definition->id,
                ],
                $payload,
            );
        }
    }
}

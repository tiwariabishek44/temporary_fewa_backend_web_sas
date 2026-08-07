<?php

namespace App\Services\ProductListings;

use App\Events\ProductListingApproved;
use App\Events\ProductListingRejected;
use App\Events\ProductListingSubmitted;
use App\Models\AdminUser;
use App\Models\BusinessListing;
use App\Models\ProductImage;
use App\Models\ProductListing;
use App\Models\ProductListingAuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class ProductListingService
{
    /**
     * Member-driven submission entry point. Writes a new listing in `pending`
     * status (or `active` when auto-approve is enabled), stores images, writes
     * audit-log rows, and dispatches the appropriate event.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, UploadedFile>  $images  Max 6; first becomes primary.
     */
    public function submit(BusinessListing $business, array $attributes, array $images = []): ProductListing
    {
        return DB::transaction(function () use ($business, $attributes, $images): ProductListing {
            $autoApprove = ProductListingSettings::isAutoApprove();

            $product = ProductListing::create([
                'business_listing_id' => $business->id,
                'product_category_id' => $attributes['product_category_id'] ?? null,
                'name' => $attributes['name'],
                'description' => $attributes['description'] ?? null,
                'price' => $attributes['price'] ?? null,
                'is_negotiable' => (bool) ($attributes['is_negotiable'] ?? false),
                'is_available' => (bool) ($attributes['is_available'] ?? true),
                'status' => $autoApprove ? ProductListing::STATUS_ACTIVE : ProductListing::STATUS_PENDING,
                'submitted_at' => now(),
                'approved_at' => $autoApprove ? now() : null,
            ]);

            $this->syncImages($product, $images);

            ProductListingAuditLog::create([
                'product_listing_id' => $product->id,
                'actor_user_id' => $business->user_id,
                'action' => ProductListingAuditLog::ACTION_SUBMITTED,
                'created_at' => now(),
            ]);

            if ($autoApprove) {
                ProductListingAuditLog::create([
                    'product_listing_id' => $product->id,
                    'action' => ProductListingAuditLog::ACTION_APPROVED,
                    'meta_json' => ['auto' => true],
                    'created_at' => now(),
                ]);
            }

            $fresh = $product->fresh(['images']);

            $autoApprove
                ? ProductListingApproved::dispatch($fresh)
                : ProductListingSubmitted::dispatch($fresh);

            return $fresh;
        });
    }

    /**
     * Member-driven edit. If the listing is currently `active`, the edit
     * stays live and is audit-logged as `member_edited`. Otherwise (pending /
     * rejected) the edit re-enters `pending` (or `active` with auto-approve)
     * and clears any rejection fields.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<int, UploadedFile>  $images
     */
    public function updateByOwner(ProductListing $product, array $attributes, array $images = []): ProductListing
    {
        return DB::transaction(function () use ($product, $attributes, $images): ProductListing {
            $wasActive = $product->isActive();
            $autoApprove = ProductListingSettings::isAutoApprove();

            $product->update([
                'product_category_id' => $attributes['product_category_id'] ?? null,
                'name' => $attributes['name'],
                'description' => $attributes['description'] ?? null,
                'price' => $attributes['price'] ?? null,
                'is_negotiable' => (bool) ($attributes['is_negotiable'] ?? false),
                'is_available' => (bool) ($attributes['is_available'] ?? true),
            ]);

            if ($images !== []) {
                $this->syncImages($product, $images);
            }

            if ($wasActive) {
                // Active listing: edits auto-publish, just audit-log.
                ProductListingAuditLog::create([
                    'product_listing_id' => $product->id,
                    'actor_user_id' => $product->businessListing->user_id,
                    'action' => ProductListingAuditLog::ACTION_MEMBER_EDITED,
                    'created_at' => now(),
                ]);
            } else {
                // Pending / rejected listing: re-enters the queue (or auto-publishes).
                $product->update([
                    'status' => $autoApprove ? ProductListing::STATUS_ACTIVE : ProductListing::STATUS_PENDING,
                    'submitted_at' => now(),
                    'approved_at' => $autoApprove ? now() : null,
                    'rejected_at' => null,
                    'rejected_by' => null,
                    'reject_reason' => null,
                    'unlisted_at' => null,
                    'unlisted_by' => null,
                    'unlist_reason' => null,
                ]);

                ProductListingAuditLog::create([
                    'product_listing_id' => $product->id,
                    'actor_user_id' => $product->businessListing->user_id,
                    'action' => ProductListingAuditLog::ACTION_SUBMITTED,
                    'created_at' => now(),
                ]);
            }

            return $product->fresh(['images']);
        });
    }

    /**
     * Admin moderation: approve a pending submission.
     */
    public function approve(ProductListing $product, AdminUser $admin): ProductListing
    {
        return DB::transaction(function () use ($product, $admin): ProductListing {
            $product->update([
                'status' => ProductListing::STATUS_ACTIVE,
                'approved_at' => now(),
                'approved_by' => $admin->id,
                'rejected_at' => null,
                'rejected_by' => null,
                'reject_reason' => null,
                'unlisted_at' => null,
                'unlisted_by' => null,
                'unlist_reason' => null,
            ]);

            ProductListingAuditLog::create([
                'product_listing_id' => $product->id,
                'actor_admin_id' => $admin->id,
                'action' => ProductListingAuditLog::ACTION_APPROVED,
                'created_at' => now(),
            ]);

            $fresh = $product->fresh();
            ProductListingApproved::dispatch($fresh);

            return $fresh;
        });
    }

    /**
     * Admin moderation: reject a pending submission with a reason.
     */
    public function reject(ProductListing $product, AdminUser $admin, string $reason): ProductListing
    {
        return DB::transaction(function () use ($product, $admin, $reason): ProductListing {
            $product->update([
                'status' => ProductListing::STATUS_REJECTED,
                'rejected_at' => now(),
                'rejected_by' => $admin->id,
                'reject_reason' => $reason,
                'approved_at' => null,
                'approved_by' => null,
            ]);

            ProductListingAuditLog::create([
                'product_listing_id' => $product->id,
                'actor_admin_id' => $admin->id,
                'action' => ProductListingAuditLog::ACTION_REJECTED,
                'meta_json' => ['reason' => $reason],
                'created_at' => now(),
            ]);

            $fresh = $product->fresh();
            ProductListingRejected::dispatch($fresh, $reason);

            return $fresh;
        });
    }

    /**
     * Admin moderation: unlist an active product listing.
     */
    public function unlist(ProductListing $product, AdminUser $admin, ?string $reason = null): ProductListing
    {
        return DB::transaction(function () use ($product, $admin, $reason): ProductListing {
            $product->update([
                'status' => ProductListing::STATUS_UNLISTED,
                'unlisted_at' => now(),
                'unlisted_by' => $admin->id,
                'unlist_reason' => $reason,
            ]);

            ProductListingAuditLog::create([
                'product_listing_id' => $product->id,
                'actor_admin_id' => $admin->id,
                'action' => ProductListingAuditLog::ACTION_UNLISTED,
                'meta_json' => ['reason' => $reason],
                'created_at' => now(),
            ]);

            return $product->fresh();
        });
    }

    /**
     * Admin moderation: relist an unlisted product listing back to active.
     */
    public function relist(ProductListing $product, AdminUser $admin): ProductListing
    {
        return DB::transaction(function () use ($product, $admin): ProductListing {
            $product->update([
                'status' => ProductListing::STATUS_ACTIVE,
                'unlisted_at' => null,
                'unlisted_by' => null,
                'unlist_reason' => null,
            ]);

            ProductListingAuditLog::create([
                'product_listing_id' => $product->id,
                'actor_admin_id' => $admin->id,
                'action' => ProductListingAuditLog::ACTION_RELISTED,
                'created_at' => now(),
            ]);

            return $product->fresh();
        });
    }

    /**
     * Replace the gallery with the given uploads (max 6). The first image is
     * primary. No-op when $images is empty (caller decides whether to call).
     *
     * @param  array<int, UploadedFile>  $images
     */
    private function syncImages(ProductListing $product, array $images): void
    {
        if ($images === []) {
            return;
        }

        $images = array_slice(array_values($images), 0, 6);

        ProductImageStore::deleteAll($product);
        $product->images()->delete();

        foreach ($images as $index => $file) {
            $path = ProductImageStore::store($product, $file, $index);
            ProductImage::create([
                'product_listing_id' => $product->id,
                'image_path' => $path,
                'is_primary' => $index === 0,
                'sort_order' => $index,
            ]);
        }
    }
}

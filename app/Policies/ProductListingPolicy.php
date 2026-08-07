<?php
// app/Policies/ProductListingPolicy.php
namespace App\Policies;

use App\Models\ProductListing;
use App\Models\User;

class ProductListingPolicy
{
    public function update(User $user, ProductListing $product): bool
    {
        if (! $this->owns($user, $product)) {
            return false;
        }

        return in_array($product->status, [
            ProductListing::STATUS_PENDING,
            ProductListing::STATUS_ACTIVE,
            ProductListing::STATUS_REJECTED,
        ], true);
    }

    public function delete(User $user, ProductListing $product): bool
    {
        return $this->owns($user, $product);
    }

    private function owns(User $user, ProductListing $product): bool
    {
        return $user->id === $product->businessListing?->user_id;
    }
}

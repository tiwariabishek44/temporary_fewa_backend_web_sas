<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Support\Members\MemberBusinessListingResolver;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;

class PublicMemberShowController extends Controller
{
    public function __invoke(int $id): View
    {
        // Eager-load whichever listing relation this tenant's directory module
        // actually uses (`ncdaBusinessListing` for the NCDA fork, else the
        // legacy `businessListing`). Taking the relation name from the resolver
        // keeps it in lockstep with what the view resolves — a hardcoded
        // `user.businessListing` here would silently N+1, or load the wrong
        // table, on a fork tenant.
        $member = Member::publiclyListed()
            ->with(['user.'.MemberBusinessListingResolver::relation(), 'membershipType'])
            ->findOrFail($id);

        $name = $member->user?->name ?? __('members.directory.not_provided');
        $type = $member->membershipType?->name_en;
        $orgName = Settings::get('org.name_en', config('app.name'));

        $description = trim(
            $name.($type ? ', '.$type : '').' member of '.$orgName.'.'
        );

        $jsonLd = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Person',
            'name' => $name,
            'jobTitle' => $type ?: null,
            'memberOf' => ['@type' => 'Organization', 'name' => $orgName],
            'image' => $member->profilePhotoUrl(),
        ], fn ($v) => $v !== null);

        return view('public.members.show', [
            'member' => $member,
            'seoTitle' => $name,
            'seoDescription' => $description,
            'seoImage' => $member->profilePhotoUrl(),
            'jsonLd' => $jsonLd,
        ]);
    }
}

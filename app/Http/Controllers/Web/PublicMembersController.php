<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\PublicSite\MembersDirectory;
use Illuminate\Contracts\View\View;

class PublicMembersController extends Controller
{
    public function __construct(private readonly MembersDirectory $directory) {}

    public function __invoke(): View
    {
        $locale = app()->getLocale();

        $directory = $this->directory->fullDirectory($locale);

        return view('public.members', [
            // Configurable curated member types (board, founding, and any new
            // curated type) — replaces the former hardcoded board+founding lists.
            'curatedSections' => $this->directory->curatedSections($locale),
            // Registered-member groups — unchanged.
            'membershipGroups' => $directory['membership_groups'],
        ]);
    }
}

<?php

namespace App\View\Components\Public;

use App\Models\Member;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\Component;

/**
 * Shared Facebook-style member hero (cover + overlapping avatar + identity +
 * verified/under-review status). Self-resolves the signed-in member's identity
 * from the web guard.
 *
 * TWO MODES:
 *   - display-only (default) — every read-only surface.
 *   - $editable — the /you profile header. The cover and the avatar each get
 *     their OWN <x-image-cropper>, and each saves on its own the moment it is
 *     cropped. Those uploads are owned by App\Livewire\User\Profile\MemberHero,
 *     which is the Livewire host this component must be rendered INSIDE for the
 *     editable mode to work at all (the cropper resolves its Livewire component
 *     via $root.closest('[wire:id]'), and Alpine itself only reaches the You
 *     shell because Livewire injects it).
 *
 * Before this, the cover/avatar were two fields at the BOTTOM of
 * <livewire:user.profile.form> behind one shared "Save changes" button, and the
 * hero only carried an "Edit cover & photo" pill that LINKED down to them.
 */
class MemberHero extends Component
{
    public string $name;

    public string $initials;

    public ?string $avatarUrl;

    public ?string $coverUrl;

    public ?string $memberCode;

    public ?string $membershipTypeName;

    public bool $isVerified;

    public function __construct(public bool $editable = false)
    {
        $user = Auth::guard('web')->user();
        /** @var Member|null $member */
        $member = $user?->member;
        $locale = app()->getLocale();

        $this->name = (string) ($user?->name ?? '');
        $this->initials = Str::of($this->name)
            ->explode(' ')
            ->filter()
            ->take(2)
            ->map(fn ($part) => Str::substr($part, 0, 1))
            ->implode('');
        $this->avatarUrl = $member?->profilePhotoUrl() ?? $user?->profilePhotoUrl();
        $this->coverUrl = $user?->profileBannerUrl();
        $this->memberCode = $member?->member_code;
        $this->membershipTypeName = $member?->membershipType
            ? ($member->membershipType->{'name_'.$locale} ?? $member->membershipType->name_en)
            : null;
        $this->isVerified = (bool) ($user?->is_member) && $member !== null && (bool) $member->is_active;
    }

    public function render(): View
    {
        return view('components.public.member-hero');
    }
}

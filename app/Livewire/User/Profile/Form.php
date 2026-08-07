<?php

namespace App\Livewire\User\Profile;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Livewire\Concerns\WithAddressCapture;
use App\Models\Member;
use App\Support\Phone\PhoneNumber;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * The member's account DETAILS form — name, phone, preferred language, addresses.
 *
 * It no longer owns the profile photo or the cover banner. Those were two fields
 * at the BOTTOM of this form, behind its single "Save changes" button, so a member
 * had to scroll past every text input to change their picture and could not touch
 * one image without re-submitting the other. They now live at the TOP, in the hero
 * that IS the profile header, each with its own cropper that saves on its own:
 * App\Livewire\User\Profile\MemberHero. Do not re-add them here.
 */
class Form extends Component
{
    use InteractsWithToasts;
    use WithAddressCapture;

    public string $name = '';

    public string $email = '';

    public ?string $phone = null;

    public ?string $preferredLocale = null;

    public function mount(): void
    {
        $user = Auth::user();

        if (! $user) {
            abort(403);
        }

        $this->name = $user->name ?? '';
        $this->email = $user->email ?? '';
        $this->phone = $user->phone;
        $this->preferredLocale = $user->preferred_locale ?? Settings::defaultLocaleWeb();

        // Self-service address editing hydrates from (and saves onto) the member —
        // it carries the FK triple the choropleth reads; the bare User does not.
        $this->initAddresses($user->member);
    }

    /**
     * The membership type gates which kinds are collected. A self-service user has
     * no `membershipTypeId` property, so read it off their member.
     */
    protected function addressMembershipTypeId(): ?int
    {
        return Auth::user()?->member?->membership_type_id;
    }

    /**
     * Persist the member's addresses (separate form from the profile save so the
     * two never entangle their validation). AddressService derives the choropleth
     * triple + dual-writes the ID-card line. No-op for a tenant without the feature.
     */
    public function saveMemberAddresses(): void
    {
        $member = Auth::user()?->member;

        if (! $member instanceof Member) {
            $this->toastError(__('Only members can save an address.'));

            return;
        }

        $this->validateAddresses();
        $this->saveAddresses($member);

        $this->toastSuccess(__('Addresses updated successfully.'));
    }

    public function save(): void
    {
        $locales = Settings::supportedLocales();

        // Canonicalize to the bare 10-digit login form before validating, so a
        // profile edit here can't reintroduce the login lockout — this is the web
        // twin of Api/V1/Me/ProfileController::update, and it writes users.phone
        // directly via forceFill() below. normalize() leaves null, blank, and
        // non-Nepali numbers untouched beyond stripping formatting.
        $this->phone = PhoneNumber::normalizeNullable($this->phone);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:190'],
            'phone' => ['nullable', 'string', 'max:50'],
            'preferredLocale' => ['nullable', Rule::in($locales)],
        ]);

        $user = Auth::user();
        if (! $user) {
            abort(403);
        }

        $user->forceFill([
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?? null,
            'preferred_locale' => $validated['preferredLocale'] ?? Settings::defaultLocaleWeb(),
        ])->save();

        $this->dispatch('notify', type: 'success', message: __('Profile updated successfully.'));
    }

    public function render()
    {
        return view('livewire.user.profile.form', [
            'locales' => Settings::supportedLocales(),
        ]);
    }
}

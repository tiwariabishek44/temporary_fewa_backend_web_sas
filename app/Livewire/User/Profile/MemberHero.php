<?php

namespace App\Livewire\User\Profile;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\File;
use App\Models\User;
use App\Rules\ApproximateAspectRatio;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The member hero — and, since the profile page was folded into /you, the ONLY
 * writer of the member's avatar and cover banner.
 *
 * Both images sit at the TOP of the profile (the hero IS the header) and each
 * saves ON ITS OWN the moment it is cropped: <x-image-cropper> hands the blob to
 * Livewire's component.upload(), which fires the matching updated<Property> hook
 * below, which validates and persists immediately. Changing the avatar never
 * touches the banner and vice versa — there is no shared submit, so neither can
 * clobber the other. They used to be two fields at the BOTTOM of
 * <livewire:user.profile.form>, reachable only by scrolling past the whole
 * account form and pressing one "Save changes" button that wrote both at once.
 *
 * WHERE EACH IMAGE LIVES (the asymmetry is deliberate — do not "simplify" it):
 *   - avatar → members.profile_photo_file_id when the user HAS a member row (the
 *     ID card, certificates, the public directory, chat and the admin UI all read
 *     it there), else users.profile_photo_file_id. Same precedence as
 *     PATCH /api/v1/me/profile.
 *   - banner → always users.profile_banner_file_id. Facebook-style: every
 *     authenticated user can have a cover, member or not.
 *
 * Every uploaded file is stamped with owner_user_id. That is what authorizes the
 * signed files.private download (PrivateFileDownloadController) — without it a
 * non-member's own photo resolves to no owner and 403s, and the avatar renders
 * blank.
 *
 * Rendering Livewire here also matters for the SHELL: layouts/you loads no Alpine
 * of its own, and <x-image-cropper> is Alpine (x-data + x-teleport). Alpine
 * arrives because Livewire 3 auto-injects it on any response that rendered a
 * component — this one. (Phosphor, which the cropper's icons need, is loaded by
 * layouts/you via public-head's `phosphor => true`.)
 */
class MemberHero extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    /** Read-only on public surfaces; the host page opts into the editing controls. */
    public bool $editable = false;

    public $avatarUpload;

    public $bannerUpload;

    public function mount(bool $editable = false): void
    {
        $this->editable = $editable;
    }

    /** Avatar picked + cropped → validate and persist NOW. No form submit. */
    public function updatedAvatarUpload(): void
    {
        $this->guardEditable();

        $this->validateOnly('avatarUpload', [
            'avatarUpload' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', new ApproximateAspectRatio(1)],
        ]);

        $user = $this->user();
        $file = $this->storeImage($this->avatarUpload, 'profile/photos', 'profile_photo', $user);
        $member = $user->member;

        if ($member) {
            $member->forceFill([
                'profile_photo_file_id' => $file->id,
                'profile_photo_path' => null,
            ])->save();
        } else {
            $user->forceFill([
                'profile_photo_file_id' => $file->id,
                'profile_photo_path' => null,
            ])->save();
        }

        $this->avatarUpload = null;
        $this->refreshUser($user);

        $this->toastSuccess(__('profile.hero.photo_updated'));
    }

    /** Cover picked + cropped → validate and persist NOW. Independent of the avatar. */
    public function updatedBannerUpload(): void
    {
        $this->guardEditable();

        $this->validateOnly('bannerUpload', [
            'bannerUpload' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $user = $this->user();
        $file = $this->storeImage($this->bannerUpload, 'profile/banners', 'profile_banner', $user);

        $user->forceFill([
            'profile_banner_file_id' => $file->id,
            'profile_banner_path' => null,
        ])->save();

        $this->bannerUpload = null;
        $this->refreshUser($user);

        $this->toastSuccess(__('profile.hero.cover_updated'));
    }

    public function removeAvatar(): void
    {
        $this->guardEditable();

        $user = $this->user();
        $member = $user->member;

        if ($member) {
            // A3 (see InitialsFallbackTest docblock): never bake a placeholder path
            // into profile_photo_path — null lets profilePhotoUrl() return null so
            // client-side UI (hero, id-card render) falls back to initials/blank.
            $member->forceFill([
                'profile_photo_file_id' => null,
                'profile_photo_path' => null,
            ])->save();
        } else {
            $user->forceFill([
                'profile_photo_file_id' => null,
                'profile_photo_path' => null,
            ])->save();
        }

        $this->avatarUpload = null;
        $this->refreshUser($user);

        $this->toastSuccess(__('profile.hero.photo_removed'));
    }

    public function removeBanner(): void
    {
        $this->guardEditable();

        $user = $this->user();

        $user->forceFill([
            'profile_banner_file_id' => null,
            'profile_banner_path' => null,
        ])->save();

        $this->bannerUpload = null;
        $this->refreshUser($user);

        $this->toastSuccess(__('profile.hero.cover_removed'));
    }

    public function render(): View
    {
        return view('livewire.user.profile.member-hero');
    }

    private function user(): User
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    /**
     * `editable` is a PUBLIC Livewire property, i.e. attacker-writable — a crafted
     * request can flip it to true. That is harmless on its own (every action here
     * only ever touches the CALLER'S own row, resolved from the web guard, never
     * an id taken from the request), but the flag is a UI contract and these
     * actions have no business running on a page that never opted in. Fail closed.
     */
    private function guardEditable(): void
    {
        if (! $this->editable) {
            abort(403);
        }
    }

    /**
     * Persist an uploaded image privately and register it in `files`.
     *
     * owner_user_id is the whole point: PrivateFileDownloadController authorizes
     * profile photos and banners from that column. It is stamped to the END USER
     * who owns the image (always the caller here — this component is self-service
     * only), never inferred later from whoever claims the file id, because those
     * claim columns are attacker-writable through PATCH /api/v1/me/profile.
     */
    private function storeImage(mixed $upload, string $directory, string $collection, User $owner): File
    {
        $disk = 'private';
        $path = $upload->store($directory, $disk);

        return File::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $upload->getClientOriginalName(),
            'mime_type' => $upload->getMimeType(),
            'size' => $upload->getSize(),
            'scope' => 'private',
            'collection' => $collection,
            'owner_user_id' => $owner->id,
        ]);
    }

    /**
     * Drop the cached `member` relation and re-read the row, so the hero that
     * re-renders in THIS response shows the image just saved rather than the one
     * the guard loaded at the start of the request.
     */
    private function refreshUser(User $user): void
    {
        $user->unsetRelation('member');
        $user->refresh();
    }
}

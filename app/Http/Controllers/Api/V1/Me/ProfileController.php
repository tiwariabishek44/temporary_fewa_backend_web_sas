<?php

namespace App\Http\Controllers\Api\V1\Me;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Me\UpdatePasswordRequest;
use App\Http\Requests\Api\V1\Me\UpdateProfileRequest;
use App\Models\File;
use App\Models\IdCardTemplate;
use App\Models\Member;
use App\Models\User;
use App\Services\Auth\RefreshTokenService;
use App\Support\Api\ApiResponse;
use App\Support\Phone\PhoneNumber;
use App\Support\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user()->load([
            'member.membershipType',
            'member.activeMembershipTerm',
            'member.currentMembershipTerm',
            'member.province',
            'member.district',
            'member.localLevel',
            'profileBannerFile',
            'profilePhotoFile',
        ]);

        return ApiResponse::success([
            'profile' => $this->transformProfile($user),
        ]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        foreach (['name', 'phone'] as $attribute) {
            if (array_key_exists($attribute, $data)) {
                $value = $data[$attribute];

                // Canonicalize a submitted phone to the bare 10-digit login form
                // so a post-register profile edit can't reintroduce the login
                // lockout — a stored "+977 98…" here would never match what the
                // login resolver derives. normalize() leaves null, blank, and
                // non-Nepali numbers untouched (beyond stripping formatting).
                if ($attribute === 'phone' && is_string($value)) {
                    $value = PhoneNumber::normalize($value);
                }

                $user->{$attribute} = $value;
            }
        }

        if (! empty($data['preferred_locale'])) {
            $user->preferred_locale = $data['preferred_locale'];
        }

        // array_key_exists, not empty(): false is a valid (toggle-off) value.
        if (array_key_exists('push_notifications_chat_enabled', $data)) {
            $user->push_notifications_chat_enabled = (bool) $data['push_notifications_chat_enabled'];
        }

        // Banner now lives on the User model so non-members (registered users
        // who haven't been approved as members yet) can still set one. See
        // 2026_05_26_180000_move_profile_banner_to_users_table migration.
        if ($request->boolean('remove_profile_banner')) {
            $user->profile_banner_file_id = null;
            $user->profile_banner_path = null;
        } elseif (! empty($data['profile_banner_file_id'])) {
            $bannerFile = File::query()->find($data['profile_banner_file_id']);

            if (! $bannerFile
                || $bannerFile->scope !== 'private'
                || $this->fileOwnedByAnotherUser($bannerFile, $user->id)) {
                throw ValidationException::withMessages([
                    'profile_banner_file_id' => [__('Selected profile banner is invalid.')],
                ]);
            }

            $user->profile_banner_file_id = $bannerFile->id;
            $user->profile_banner_path = null;
        }

        // Resolve the profile photo file id once, since both member and
        // non-member paths share the same validation step.
        $photoFile = null;
        if (! $request->boolean('remove_profile_photo') && ! empty($data['profile_photo_file_id'])) {
            $photoFile = File::query()->find($data['profile_photo_file_id']);

            if (! $photoFile
                || $photoFile->scope !== 'private'
                || $this->fileOwnedByAnotherUser($photoFile, $user->id)) {
                throw ValidationException::withMessages([
                    'profile_photo_file_id' => [__('Selected profile photo is invalid.')],
                ]);
            }
        }

        /** @var Member|null $member */
        $member = $user->member;
        if ($member) {
            // Members: photo lives on the Member row (consumed by ID cards,
            // certificates, public directory, chat, admin UI).
            $defaultPath = Settings::get('media.profile_default_path', 'placeholders/samle-profile-picture.jpeg');

            if ($request->boolean('remove_profile_photo')) {
                $member->forceFill([
                    'profile_photo_file_id' => null,
                    'profile_photo_path' => $defaultPath,
                ])->save();
            } elseif ($photoFile) {
                $member->forceFill([
                    'profile_photo_file_id' => $photoFile->id,
                    'profile_photo_path' => null,
                ])->save();
            }
        } else {
            // Registered users without a Member row: photo lives on the User
            // row (added 2026_05_27 to mirror the banner pattern from
            // 2026_05_26_180000_move_profile_banner_to_users_table). Lets
            // non-members set an avatar before applying for membership.
            if ($request->boolean('remove_profile_photo')) {
                $user->profile_photo_file_id = null;
                $user->profile_photo_path = null;
            } elseif ($photoFile) {
                $user->profile_photo_file_id = $photoFile->id;
                $user->profile_photo_path = null;
            }
        }

        $user->save();

        $user->load([
            'member.membershipType',
            'member.province',
            'member.district',
            'member.localLevel',
            'profileBannerFile',
            'profilePhotoFile',
        ]);

        return ApiResponse::success([
            'profile' => $this->transformProfile($user),
        ]);
    }

    public function updatePassword(UpdatePasswordRequest $request, RefreshTokenService $refreshTokens): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->string('current_password'), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('The provided password does not match our records.')],
            ]);
        }

        $user->forceFill([
            'password' => $request->string('new_password'),
            'remember_token' => Str::random(60),
        ])->save();

        // CROSS-SURFACE EFFECT (new): web `auth.session` is now registered
        // app-wide, so changing this User's password hash HERE (mobile) — or via
        // an admin editing the member's password, or a forgot-password reset —
        // also tears down that member's OTHER live WEB sessions on their next
        // request. Intended for compromise recovery, but a user-visible behavior
        // change: a password change on any surface signs the member out of the
        // web app everywhere except the surface that made the change.

        // Compromise-recovery (audit finding MEDIUM): revoke every OTHER personal
        // access token so a token stolen with the old password dies, while the
        // caller's current token keeps this session working. The remember_token
        // is rotated above to kill any "remember me" web persistence too.
        //
        // Guard the exclusion: a null current-token id (e.g. a TransientToken)
        // would make `id != NULL` match zero rows and revoke NOTHING. When we
        // can't identify the current token we fail safe and revoke ALL of them.
        $currentTokenId = optional($user->currentAccessToken())->id;

        $user->tokens()
            ->when($currentTokenId, fn ($query) => $query->where('id', '!=', $currentTokenId))
            ->delete();

        // Revoke EVERY refresh-token family so no device can silently refresh a
        // new access token with the pre-change credential — a stolen refresh
        // token dies the moment the password changes. It only marks the families
        // revoked (it does not touch personal_access_tokens), so the caller's
        // current access token kept above stays alive.
        //
        // Best-effort: the password hash and the other PATs are ALREADY
        // committed by this point, so a database failure here must not 500 the
        // request and leave the user unsure whether the change took effect. The
        // service logs any failure on the security channel for alerting.
        $refreshTokens->revokeAllForUserBestEffort($user);

        return ApiResponse::success([
            'updated' => true,
        ]);
    }

    /**
     * True when the file is authoritatively owned by a DIFFERENT user.
     *
     * Controller-level defense-in-depth for the profile file-id claim vector,
     * alongside UpdateProfileRequest::notOwnedByAnotherUser. Deliberately
     * NULL-SAFE (a null owner_user_id — legacy/unstamped rows from older app
     * builds — is allowed) so it mirrors the FormRequest predicate exactly and
     * never rejects a legitimate legacy id; the private-file download path
     * fails closed on null-owner rows regardless. Every file uploaded via
     * POST /api/v1/files is stamped to its uploader, so current flows pass.
     */
    private function fileOwnedByAnotherUser(File $file, int $callerId): bool
    {
        return $file->owner_user_id !== null && (int) $file->owner_user_id !== $callerId;
    }

    private function transformProfile(User $user): array
    {
        $member = $user->member;
        // Validity dates on the mobile ID card must reflect the term currently
        // IN EFFECT, so prefer the active term and only fall back to the newest
        // term of any status when none is active (see Member::activeMembershipTerm).
        // Otherwise a pending renewal would print a validity a full cycle late.
        $term = $member?->activeMembershipTerm ?? $member?->currentMembershipTerm;

        // Respect ?lang= (en|ne) like other API endpoints, falling back to the
        // active app locale. Used for the geo (province/district/local_level)
        // labels the mobile ID card renders.
        $locale = in_array(request()->query('lang'), ['en', 'ne'], true)
            ? request()->query('lang')
            : app()->getLocale();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'preferred_locale' => $user->preferred_locale ?? Settings::defaultLocaleApp(),
            'push_notifications_chat_enabled' => (bool) $user->push_notifications_chat_enabled,
            'profile_photo_url' => $member ? $member->profilePhotoUrl() : $user->profilePhotoUrl(),
            'profile_banner_url' => $user->profileBannerUrl(),
            'profile_banner_file_id' => $user->profile_banner_file_id,
            'member' => $member ? [
                'id' => $member->id,
                'member_code' => $member->member_code,
                'status' => $member->is_active ? 'active' : 'inactive',
                'membership_type' => $member->membershipType?->{'name_'.app()->getLocale()} ?? $member->membershipType?->name_en,
                'profile_photo_file_id' => $member->profile_photo_file_id,
                'province' => $member->province?->{'name_'.$locale} ?? $member->province?->name_en,
                'district' => $member->district?->{'name_'.$locale} ?? $member->district?->name_en,
                'local_level' => $member->localLevel?->{'name_'.$locale} ?? $member->localLevel?->name_en,
                'valid_from' => $term?->term_start?->toDateString(),
                'valid_until' => $term?->is_lifetime ? null : $term?->term_end?->toDateString(),
                'is_lifetime' => (bool) ($term?->is_lifetime ?? false),
                'verification_url' => $member->member_code
                    ? url('/verify/member/'.$member->member_code)
                    : null,
                'president_signature_url' => $this->signatureUrl('president_signature_file_id'),
                'secretary_signature_url' => $this->signatureUrl('secretary_signature_file_id'),
            ] : null,
        ];
    }

    /**
     * Resolve a temporary signed URL for a signature column on the tenant's
     * active (default) IdCardTemplate, or null when unset.
     *
     * @param  'president_signature_file_id'|'secretary_signature_file_id'  $column
     */
    private function signatureUrl(string $column): ?string
    {
        /** @var IdCardTemplate|null $template */
        $template = IdCardTemplate::query()
            ->where('is_default', true)
            ->with(['presidentSignatureFile', 'secretarySignatureFile'])
            ->first();

        if (! $template) {
            return null;
        }

        /** @var File|null $file */
        $file = $column === 'president_signature_file_id'
            ? $template->presidentSignatureFile
            : $template->secretarySignatureFile;

        if (! $file) {
            return null;
        }

        return URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(15),
            ['path' => $file->path]
        );
    }
}

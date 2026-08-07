<?php

namespace Tests\Unit\Http\Me;

use App\Actions\Account\DeactivatePublicDataAction;
use App\Http\Controllers\Api\V1\Me\DeleteAccountController;
use App\Http\Requests\Api\V1\Me\DeleteAccountRequest;
use App\Models\Member;
use App\Models\RemovalRequest;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AC-ACC-1 — in-app account-deletion REQUEST flow, tested at the controller /
 * FormRequest level because tenant /api/v1/* HTTP routes 404 without tenant
 * context locally.
 *
 * New behaviour: the endpoint NO LONGER hard-anonymizes immediately. It files a
 * pending admin RemovalRequest (the destructive AnonymizeUserAction stays
 * admin-gated) and only hides public data immediately (reversible). The account
 * stays active + usable (login + tokens intact) until an admin actions it.
 */
class DeleteAccountControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_correct_password_files_a_pending_request_without_anonymizing(): void
    {
        $user = User::factory()->create([
            'email' => 'del@example.com',
            'phone' => '9800000001',
            'password' => Hash::make('Secret123!'),
            'is_active' => true,
        ]);
        $user->createToken('app');
        $this->assertSame(1, $user->tokens()->count());

        // A public member row that should be de-listed by the immediate
        // reversible public-data hide.
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'is_public' => true,
        ]);

        $request = $this->makeRequest($user, ['password' => 'Secret123!']);

        $response = $this->invoke($request);

        // (success response shape)
        $this->assertSame(200, $response->getStatusCode());
        $data = $response->getData(true)['data'];
        $this->assertTrue($data['requested']);
        $this->assertSame(RemovalRequest::STATUS_PENDING, $data['status']);
        // `deleted: true` retained for backward-compatibility with clients that
        // still inspect that flag.
        $this->assertTrue($data['deleted']);

        // (a) exactly ONE pending account RemovalRequest, matched to this user.
        $requests = RemovalRequest::query()->where('type', RemovalRequest::TYPE_ACCOUNT)->get();
        $this->assertCount(1, $requests);
        $this->assertSame(RemovalRequest::STATUS_PENDING, $requests->first()->status);
        $this->assertSame($user->id, (int) $requests->first()->matched_user_id);
        $this->assertSame('9800000001', $requests->first()->phone);
        $this->assertSame('del@example.com', $requests->first()->email);

        // (b) the account is NOT anonymized / soft-deleted: still active, email
        //     intact, password intact, tokens intact.
        $user->refresh();
        $this->assertFalse($user->trashed(), 'account must stay until an admin actions the request');
        $this->assertTrue((bool) $user->is_active);
        $this->assertSame('del@example.com', $user->email);
        $this->assertTrue(Hash::check('Secret123!', $user->password), 'password must be untouched');
        $this->assertSame(1, $user->tokens()->count(), 'tokens must NOT be revoked');

        // (c) public data deactivated immediately (reversible): member hidden.
        $this->assertFalse((bool) $member->fresh()->is_public);
    }

    public function test_second_call_is_idempotent_and_keeps_one_pending_request(): void
    {
        $user = User::factory()->create([
            'email' => 'twice@example.com',
            'phone' => '9800000003',
            'password' => Hash::make('Secret123!'),
            'is_active' => true,
        ]);

        $this->invoke($this->makeRequest($user, ['password' => 'Secret123!']));
        $this->invoke($this->makeRequest($user, ['password' => 'Secret123!']));

        $this->assertSame(
            1,
            RemovalRequest::query()
                ->where('type', RemovalRequest::TYPE_ACCOUNT)
                ->where('matched_user_id', $user->id)
                ->whereIn('status', [RemovalRequest::STATUS_PENDING, RemovalRequest::STATUS_IN_PROGRESS])
                ->count(),
            'a second request while one is still open must not stack a duplicate'
        );
    }

    public function test_phoneless_user_files_one_request_and_is_idempotent(): void
    {
        // A user with NO phone: the dedupe `phone` branch is skipped (guarded by
        // filled()), so idempotency rests entirely on matched_user_id. The NOT
        // NULL phone column is satisfied by the 'app-user' placeholder.
        $user = User::factory()->create([
            'email' => 'nophone@example.com',
            'phone' => null,
            'password' => Hash::make('Secret123!'),
            'is_active' => true,
        ]);

        $this->invoke($this->makeRequest($user, ['password' => 'Secret123!']));
        $this->invoke($this->makeRequest($user, ['password' => 'Secret123!']));

        $requests = RemovalRequest::query()
            ->where('type', RemovalRequest::TYPE_ACCOUNT)
            ->where('matched_user_id', $user->id)
            ->get();
        $this->assertCount(1, $requests, 'a phoneless user must not stack a duplicate request');
        $this->assertSame('app-user', $requests->first()->phone, 'NOT NULL phone satisfied by placeholder');
    }

    public function test_wrong_password_is_rejected_and_no_request_is_created(): void
    {
        $user = User::factory()->create([
            'email' => 'keep@example.com',
            'phone' => '9800000002',
            'password' => Hash::make('Secret123!'),
            'is_active' => true,
        ]);

        try {
            $this->makeRequest($user, ['password' => 'WRONG-password']);
            $this->fail('Expected ValidationException for wrong password.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('password', $e->errors());
        }

        // The FormRequest gate throws before the controller runs → no request.
        $this->assertSame(0, RemovalRequest::query()->count(), 'no request on a rejected re-confirmation');

        $user->refresh();
        $this->assertFalse($user->trashed(), 'account must remain when re-confirmation fails');
        $this->assertTrue((bool) $user->is_active);
        $this->assertSame('keep@example.com', $user->email);
    }

    public function test_google_linked_account_with_a_password_must_still_supply_it(): void
    {
        // Re-confirmation-gate bypass guard: an account that has BOTH google_id
        // and a usable password must NOT be deletable with an empty password.
        $user = User::factory()->create([
            'email' => 'glink@example.com',
            'google_id' => 'g-123',
            'password' => Hash::make('Secret123!'),
            'is_active' => true,
        ]);

        try {
            $this->makeRequest($user, ['password' => '']);
            $this->fail('Empty password must not bypass the gate for a google account that has a password.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('password', $e->errors());
        }

        $this->assertSame(0, RemovalRequest::query()->count());

        $user->refresh();
        $this->assertFalse($user->trashed(), 'account must survive an empty-password bypass attempt');
        $this->assertTrue((bool) $user->is_active);
    }

    public function test_passwordless_google_account_may_request_deletion_without_a_password(): void
    {
        // A genuine google-only account (no usable password) cannot re-confirm
        // via password, so the empty-password path is allowed for it.
        $user = User::factory()->create([
            'email' => 'goauth@example.com',
            'phone' => '9800000004',
            'google_id' => 'g-456',
            'password' => '',
            'is_active' => true,
        ]);

        $request = $this->makeRequest($user, ['password' => '']);
        $this->assertInstanceOf(DeleteAccountRequest::class, $request);

        $response = $this->invoke($request);
        $this->assertSame(200, $response->getStatusCode());

        $this->assertSame(
            1,
            RemovalRequest::query()
                ->where('type', RemovalRequest::TYPE_ACCOUNT)
                ->where('matched_user_id', $user->id)
                ->where('status', RemovalRequest::STATUS_PENDING)
                ->count()
        );

        $user->refresh();
        $this->assertFalse($user->trashed());
        $this->assertTrue((bool) $user->is_active);
    }

    /**
     * Run the controller with the real DeactivatePublicDataAction.
     */
    private function invoke(DeleteAccountRequest $request): \Illuminate\Http\JsonResponse
    {
        return (new DeleteAccountController)($request, app(DeactivatePublicDataAction::class));
    }

    /**
     * Build a validated DeleteAccountRequest bound to the given user, running the
     * full FormRequest validation + passedValidation re-confirmation gate.
     */
    private function makeRequest(User $user, array $body): DeleteAccountRequest
    {
        $request = DeleteAccountRequest::create('/api/v1/me/account', 'DELETE', $body);
        $request->setUserResolver(fn () => $user);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        return $request;
    }
}

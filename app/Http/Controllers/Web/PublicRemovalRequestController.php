<?php

namespace App\Http\Controllers\Web;

use App\Actions\Account\NotifyAdminsOfRemovalRequest;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\RemovalRequestStoreRequest;
use App\Models\RemovalRequest;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Public account/data removal request pages. Mirrors PublicContactController:
 * a public form writes a RemovalRequest row and notifies admins. Two pages
 * (account, data) share this controller via a bound `type` default on the
 * route. Visibility is gated by the master toggle plus the per-type toggle.
 */
class PublicRemovalRequestController extends Controller
{
    public function show(string $type): View
    {
        $this->assertEnabled($type);

        return view("public.{$this->view($type)}", [
            'type' => $type,
        ]);
    }

    public function store(RemovalRequestStoreRequest $request, string $type): RedirectResponse
    {
        $this->assertEnabled($type);

        $data = $request->validated();

        $removalRequest = RemovalRequest::query()->create([
            'type' => $type,
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'reason' => $data['reason'],
            'ip_address' => $request->ip(),
            'submitted_at' => now(),
        ]);

        $this->notifyAdmins($removalRequest);

        return redirect()
            ->route("public.{$this->routeName($type)}")
            ->with('status', trans('removal.thank_you', [], app()->getLocale()));
    }

    /**
     * Email the configured admin address about a new request. The logic now
     * lives in {@see NotifyAdminsOfRemovalRequest} so the in-app API removal
     * endpoints share the same alert path; behaviour here is unchanged.
     */
    protected function notifyAdmins(RemovalRequest $removalRequest): void
    {
        app(NotifyAdminsOfRemovalRequest::class)($removalRequest);
    }

    private function assertEnabled(string $type): void
    {
        abort_unless(in_array($type, [RemovalRequest::TYPE_ACCOUNT, RemovalRequest::TYPE_DATA], true), 404);
        abort_unless((bool) Settings::get('removal.requests_enabled', true), 404);

        $perType = $type === RemovalRequest::TYPE_ACCOUNT
            ? 'removal.account_enabled'
            : 'removal.data_enabled';

        abort_unless((bool) Settings::get($perType, true), 404);
    }

    private function view(string $type): string
    {
        return $type === RemovalRequest::TYPE_ACCOUNT ? 'account-deletion' : 'data-deletion';
    }

    private function routeName(string $type): string
    {
        return $type === RemovalRequest::TYPE_ACCOUNT ? 'account-deletion' : 'data-deletion';
    }
}

<?php

namespace App\Http\Controllers\Web\Membership;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Payments\ManualSlipService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ManualSlipController extends Controller
{
    public function store(Request $request, ManualSlipService $manualSlipService): RedirectResponse
    {
        $user = Auth::guard('web')->user();

        $validated = $request->validate([
            'invoice_id' => ['required', 'integer', 'exists:invoices,id'],
            'slip' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:5120'],
        ]);

        /** @var Invoice $invoice */
        $invoice = Invoice::query()
            ->where('id', $validated['invoice_id'])
            ->whereHas('membershipRequest', fn ($query) => $query->where('user_id', $user->id))
            ->with(['membershipRequest'])
            ->firstOrFail();

        try {
            $manualSlipService->submitSlip($invoice, $validated['slip'], $user->id);

            $invoice->membershipRequest->forceFill([
                'payment_status' => 'pending',
            ])->save();
        } catch (ValidationException $exception) {
            throw $exception;
        }

        return back()->with('status', __('membership.request.slip_uploaded_status'));
    }
}

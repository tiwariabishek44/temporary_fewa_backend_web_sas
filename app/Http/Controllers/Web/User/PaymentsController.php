<?php

namespace App\Http\Controllers\Web\User;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class PaymentsController extends Controller
{
    public function __invoke(Invoice $invoice): View
    {
        $user = Auth::guard('web')->user();

        if ($invoice->membershipRequest?->user_id !== $user?->id) {
            abort(404);
        }

        $invoice->load(['paymentMethod.paymentAccounts', 'payments' => fn ($query) => $query->latest('submitted_at')]);

        return view('user.payments.show', [
            'invoice' => $invoice,
        ]);
    }
}

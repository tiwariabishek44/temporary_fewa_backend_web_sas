<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class PaymentMethodController extends Controller
{
    public function index(): JsonResponse
    {
        $locale = request()->input('lang', app()->getLocale());

        $methods = PaymentMethod::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with(['paymentAccounts' => function ($query): void {
                $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')->with('qrCodeFile');
            }])
            ->get()
            ->map(fn (PaymentMethod $method) => $this->transformMethod($method, $locale))
            ->values()
            ->all();

        return ApiResponse::success([
            'items' => $methods,
        ], [
            'count' => count($methods),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function transformMethod(PaymentMethod $method, string $locale): array
    {
        return [
            'id' => $method->id,
            'code' => $method->code,
            'driver' => $method->driver,
            'name' => $locale === 'ne' && $method->name_ne ? $method->name_ne : $method->name_en,
            'instructions' => $locale === 'ne' && $method->instructions_ne ? $method->instructions_ne : $method->instructions_en,
            'is_default' => (bool) $method->is_default,
            'accounts' => $method->paymentAccounts
                ->map(fn ($account) => [
                    'id' => $account->id,
                    'label' => $account->label,
                    'account_name' => $locale === 'ne' && $account->account_name_ne ? $account->account_name_ne : $account->account_name_en,
                    'account_number' => $account->account_number,
                    'bank_name' => $locale === 'ne' && $account->bank_name_ne ? $account->bank_name_ne : $account->bank_name_en,
                    'branch' => $locale === 'ne' && $account->branch_ne ? $account->branch_ne : $account->branch_en,
                    'instructions' => $locale === 'ne' && $account->instructions_ne ? $account->instructions_ne : $account->instructions_en,
                    'qr_code_file_id' => $account->qr_code_file_id,
                    'qr_code_url' => $account->qrCodeFile
                        ? Storage::disk($account->qrCodeFile->disk)->url($account->qrCodeFile->path)
                        : null,
                ])
                ->values()
                ->all(),
        ];
    }
}

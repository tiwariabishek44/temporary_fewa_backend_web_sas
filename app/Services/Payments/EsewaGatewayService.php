<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class EsewaGatewayService
{
    /**
     * Build the form payload for initiating an eSewa payment.
     *
     * @return array{form_url: string, form_params: array<string, string>}
     */
    public function initiatePayment(Invoice $invoice, PaymentMethod $paymentMethod, string $successUrl, string $failureUrl): array
    {
        $config = $this->resolveConfig($paymentMethod);

        $totalAmount = (float) $invoice->amount_npr;
        $transactionUuid = $this->generateTransactionUuid($invoice);

        $signature = $this->generateSignature(
            totalAmount: $totalAmount,
            transactionUuid: $transactionUuid,
            productCode: $config['merchant_code'],
            secretKey: $config['secret_key'],
        );

        return [
            'form_url' => $config['epay_url'],
            'form_params' => [
                'amount' => (string) $totalAmount,
                'tax_amount' => '0',
                'total_amount' => (string) $totalAmount,
                'transaction_uuid' => $transactionUuid,
                'product_code' => $config['merchant_code'],
                'product_service_charge' => '0',
                'product_delivery_charge' => '0',
                'success_url' => $successUrl,
                'failure_url' => $failureUrl,
                'signed_field_names' => 'total_amount,transaction_uuid,product_code',
                'signature' => $signature,
            ],
        ];
    }

    /**
     * Verify an eSewa callback by decoding the Base64 data and checking the signature.
     *
     * @return array{verified: bool, status: string|null, transaction_code: string|null, transaction_uuid: string|null, total_amount: float|null}
     */
    public function verifyCallback(string $base64Data, PaymentMethod $paymentMethod): array
    {
        $config = $this->resolveConfig($paymentMethod);

        $decoded = json_decode(base64_decode($base64Data), true);

        if (! is_array($decoded)) {
            return ['verified' => false, 'status' => null, 'transaction_code' => null, 'transaction_uuid' => null, 'total_amount' => null];
        }

        $receivedSignature = $decoded['signature'] ?? '';
        $signedFieldNames = $decoded['signed_field_names'] ?? '';

        // Rebuild the message from signed fields
        $fields = explode(',', $signedFieldNames);
        $values = [];
        foreach ($fields as $field) {
            $values[] = $decoded[trim($field)] ?? '';
        }
        $message = implode(',', $values);

        $expectedSignature = base64_encode(hash_hmac('sha256', $message, $config['secret_key'], true));

        $verified = hash_equals($expectedSignature, $receivedSignature);

        if (! $verified) {
            // Log only the transaction identifier + status for forensics — never
            // the HMAC signatures or the full decoded payload (sensitive).
            Log::warning('eSewa callback signature mismatch', [
                'transaction_uuid' => $decoded['transaction_uuid'] ?? null,
                'status' => $decoded['status'] ?? null,
            ]);
        }

        return [
            'verified' => $verified,
            'status' => $decoded['status'] ?? null,
            'transaction_code' => $decoded['transaction_code'] ?? null,
            'transaction_uuid' => $decoded['transaction_uuid'] ?? null,
            'total_amount' => isset($decoded['total_amount']) ? (float) $decoded['total_amount'] : null,
        ];
    }

    /**
     * Server-to-server verification against eSewa's transaction status API.
     */
    public function verifyTransaction(string $transactionUuid, float $totalAmount, PaymentMethod $paymentMethod): array
    {
        $config = $this->resolveConfig($paymentMethod);

        try {
            $response = Http::timeout(15)->get($config['verify_url'], [
                'product_code' => $config['merchant_code'],
                'total_amount' => $totalAmount,
                'transaction_uuid' => $transactionUuid,
            ]);

            if ($response->successful()) {
                $data = $response->json();

                return [
                    'verified' => true,
                    'status' => $data['status'] ?? null,
                    'ref_id' => $data['ref_id'] ?? null,
                ];
            }

            Log::warning('eSewa verification API failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return ['verified' => false, 'status' => null, 'ref_id' => null];
        } catch (\Throwable $e) {
            Log::error('eSewa verification API error', ['error' => $e->getMessage()]);

            return ['verified' => false, 'status' => null, 'ref_id' => null];
        }
    }

    /**
     * Generate HMAC-SHA256 signature for eSewa ePay V2.
     */
    public function generateSignature(float $totalAmount, string $transactionUuid, string $productCode, string $secretKey): string
    {
        $message = "{$totalAmount},{$transactionUuid},{$productCode}";

        return base64_encode(hash_hmac('sha256', $message, $secretKey, true));
    }

    private function generateTransactionUuid(Invoice $invoice): string
    {
        return 'INV-'.$invoice->id.'-'.now()->format('ymdHis').'-'.Str::random(4);
    }

    /**
     * @return array{merchant_code: string, secret_key: string, environment: string, epay_url: string, verify_url: string}
     */
    private function resolveConfig(PaymentMethod $paymentMethod): array
    {
        $config = $paymentMethod->config ?? [];

        $environment = $config['environment'] ?? 'test';
        $isProduction = $environment === 'production';

        return [
            'merchant_code' => $config['merchant_code'] ?? 'EPAYTEST',
            'secret_key' => $config['secret_key'] ?? '8gBm/:&EnhH.1/q',
            'environment' => $environment,
            'epay_url' => $isProduction
                ? 'https://epay.esewa.com.np/api/epay/main/v2/form'
                : 'https://rc-epay.esewa.com.np/api/epay/main/v2/form',
            'verify_url' => $isProduction
                ? 'https://epay.esewa.com.np/api/epay/transaction/status/'
                : 'https://uat.esewa.com.np/api/epay/transaction/status/',
        ];
    }
}

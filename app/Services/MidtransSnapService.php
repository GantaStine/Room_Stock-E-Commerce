<?php

namespace App\Services;

use App\Exceptions\MidtransGatewayException;
use App\Models\CustomerOrder;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MidtransSnapService
{
    public function isConfigured(): bool
    {
        return filled(config('services.midtrans.server_key'))
            && filled(config('services.midtrans.signature_secret_key'));
    }

    public function createPaymentRedirect(Payment $payment, CustomerOrder $order): string
    {
        $serverKey = (string) config('services.midtrans.server_key');
        $grossAmount = (int) round((float) $payment->amount);

        if (! $this->isConfigured() || abs($grossAmount - (float) $payment->amount) > 0.001) {
            throw new MidtransGatewayException('Pembayaran otomatis belum siap. Periksa konfigurasi Midtrans dan nominal pesanan.');
        }

        $secondsRemaining = now()->diffInSeconds($order->reserved_until, false);
        if ($secondsRemaining <= 0) {
            throw new MidtransGatewayException('Batas waktu pembayaran pesanan telah berakhir.');
        }

        $isProduction = (bool) config('services.midtrans.is_production');
        $baseUrl = $isProduction ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
        $payload = [
            'transaction_details' => [
                'order_id' => $order->order_number,
                'gross_amount' => $grossAmount,
            ],
            'enabled_payments' => [$payment->method === 'qris' ? 'gopay' : 'bank_transfer'],
            'expiry' => [
                'start_time' => now()->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => max(1, (int) ceil($secondsRemaining / 60)),
            ],
            'customer_details' => [
                'first_name' => $order->recipient_name,
                'email' => $order->user->email,
                'phone' => $order->recipient_phone,
            ],
            'callbacks' => [
                'finish' => route('orders.index'),
            ],
        ];

        try {
            $response = Http::acceptJson()
                ->withBasicAuth($serverKey, '')
                ->connectTimeout(3)
                ->timeout(10)
                ->post($baseUrl.'/snap/v1/transactions', $payload);
        } catch (ConnectionException $exception) {
            Log::warning('Midtrans Snap transaction request failed to connect.', ['payment_id' => $payment->id]);

            throw new MidtransGatewayException('Layanan pembayaran sedang tidak dapat dihubungi. Coba lagi.', previous: $exception);
        }

        $redirectUrl = $response->json('redirect_url');
        $token = $response->json('token');
        $redirectHost = is_string($redirectUrl) ? parse_url($redirectUrl, PHP_URL_HOST) : null;
        $expectedHost = $isProduction ? 'app.midtrans.com' : 'app.sandbox.midtrans.com';

        if (! $response->successful() || ! is_string($token) || $token === '' ||
            ! is_string($redirectUrl) || parse_url($redirectUrl, PHP_URL_SCHEME) !== 'https' ||
            $redirectHost !== $expectedHost) {
            Log::warning('Midtrans rejected the Snap transaction request.', [
                'payment_id' => $payment->id,
                'response_status' => $response->status(),
                'error_messages' => $response->json('error_messages', []),
            ]);

            throw new MidtransGatewayException('Midtrans belum dapat membuat pembayaran. Periksa kredensial dan aktivasi metode pembayaran.');
        }

        return $redirectUrl;
    }

    /**
     * @return array<string, mixed>
     */
    public function transactionStatus(string $orderId): array
    {
        if (! $this->isConfigured()) {
            throw new MidtransGatewayException('Konfigurasi Midtrans belum tersedia.');
        }

        $serverKey = (string) config('services.midtrans.server_key');
        $isProduction = (bool) config('services.midtrans.is_production');
        $baseUrl = $isProduction ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';

        try {
            $response = Http::acceptJson()
                ->withBasicAuth($serverKey, '')
                ->connectTimeout(3)
                ->timeout(10)
                ->get($baseUrl.'/v2/'.rawurlencode($orderId).'/status');
        } catch (ConnectionException $exception) {
            Log::warning('Midtrans status request failed to connect.', ['gateway_order_id' => $orderId]);

            throw new MidtransGatewayException('Status pembayaran belum dapat diperiksa. Coba lagi.', previous: $exception);
        }

        $status = $response->json();
        if (! $response->successful() || ! is_array($status)) {
            Log::warning('Midtrans status request failed.', [
                'gateway_order_id' => $orderId,
                'response_status' => $response->status(),
            ]);

            throw new MidtransGatewayException('Midtrans belum dapat memastikan status pembayaran. Coba lagi.');
        }

        return $status;
    }

    /**
     * @param  array<string, mixed>  $notification
     */
    public function hasValidNotificationSignature(array $notification): bool
    {
        $signatureSecretKey = (string) config('services.midtrans.signature_secret_key');
        $orderId = $notification['order_id'] ?? null;
        $statusCode = $notification['status_code'] ?? null;
        $grossAmount = $notification['gross_amount'] ?? null;
        $signature = $notification['signature_key'] ?? null;

        if ($signatureSecretKey === '' || ! is_string($orderId) || ! is_string($statusCode) ||
            ! is_string($grossAmount) || ! is_string($signature)) {
            return false;
        }

        $expectedSignature = hash('sha512', $orderId.$statusCode.$grossAmount.$signatureSecretKey);

        return hash_equals($expectedSignature, $signature);
    }
}

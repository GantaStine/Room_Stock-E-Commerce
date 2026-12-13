<?php

namespace App\Http\Controllers;

use App\Exceptions\MidtransGatewayException;
use App\Models\CustomerOrder;
use App\Models\Payment;
use App\Services\MidtransSnapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MidtransController extends Controller
{
    public function startPayment(
        Request $request,
        CustomerOrder $order,
        MidtransSnapService $midtransSnapService,
    ): RedirectResponse {
        abort_unless($order->user_id === $request->user()->id, 404);

        try {
            $redirectUrl = DB::transaction(function () use ($order, $midtransSnapService): string {
                $lockedOrder = CustomerOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
                $payment = Payment::where('order_id', $lockedOrder->id)->lockForUpdate()->firstOrFail();

                abort_unless(
                    $payment->provider === 'midtrans'
                        && in_array($payment->method, ['qris', 'bank_transfer'], true)
                        && $lockedOrder->status === 'awaiting_payment'
                        && $lockedOrder->reserved_until?->isFuture(),
                    422,
                    'Pesanan ini tidak dapat dibayar melalui Midtrans.'
                );

                if ($payment->status === 'pending' && $payment->gateway_redirect_url) {
                    return $payment->gateway_redirect_url;
                }

                abort_unless(
                    $payment->status === 'awaiting_upload',
                    422,
                    'Pembayaran ini sudah tidak dapat dimulai. Periksa status pesanan.'
                );

                $lockedOrder->loadMissing('user');
                $redirectUrl = $midtransSnapService->createPaymentRedirect($payment, $lockedOrder);
                $payment->update([
                    'status' => 'pending',
                    'gateway_order_id' => $lockedOrder->order_number,
                    'gateway_redirect_url' => $redirectUrl,
                ]);

                return $redirectUrl;
            });
        } catch (MidtransGatewayException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->away($redirectUrl);
    }

    public function refreshPaymentStatus(
        Request $request,
        CustomerOrder $order,
        MidtransSnapService $midtransSnapService,
    ): RedirectResponse {
        abort_unless($order->user_id === $request->user()->id, 404);
        $payment = $order->payment()->firstOrFail();

        abort_unless(
            $payment->provider === 'midtrans' && $payment->gateway_order_id,
            422,
            'Pembayaran Midtrans belum dimulai.'
        );

        try {
            $status = $midtransSnapService->transactionStatus($payment->gateway_order_id);
            $this->ensureStatusMatchesPayment($payment, $status);
            $this->synchronizePayment($payment, $status);
        } catch (MidtransGatewayException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Status pembayaran diperbarui dari Midtrans.');
    }

    public function notification(
        Request $request,
        MidtransSnapService $midtransSnapService,
    ): JsonResponse {
        if (! $midtransSnapService->isConfigured()) {
            return response()->json(['message' => 'Midtrans is not configured.'], 503);
        }

        $notification = $request->validate([
            'order_id' => ['required', 'string', 'max:50'],
            'status_code' => ['required', 'string', 'max:10'],
            'gross_amount' => ['required', 'numeric'],
            'signature_key' => ['required', 'string', 'size:128'],
        ]);

        if (! $midtransSnapService->hasValidNotificationSignature($notification)) {
            Log::warning('Midtrans notification signature validation failed.');

            return response()->json(['message' => 'Invalid notification signature.'], 401);
        }

        $payment = Payment::where('gateway_order_id', $notification['order_id'])->first();
        if (! $payment || $payment->provider !== 'midtrans') {
            return response()->json(['message' => 'Payment was not found.'], 404);
        }

        try {
            $status = $midtransSnapService->transactionStatus($notification['order_id']);
            $this->ensureStatusMatchesPayment($payment, $status);
            $this->synchronizePayment($payment, $status);
        } catch (MidtransGatewayException $exception) {
            Log::warning('Midtrans notification could not be reconciled.', [
                'payment_id' => $payment->id,
                'message' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'Payment status could not be verified.'], 503);
        }

        return response()->json(['message' => 'Notification processed.']);
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function ensureStatusMatchesPayment(Payment $payment, array $status): void
    {
        $grossAmount = $status['gross_amount'] ?? null;
        if (($status['order_id'] ?? null) !== $payment->gateway_order_id ||
            ! is_numeric($grossAmount) ||
            (int) round((float) $grossAmount) !== (int) round((float) $payment->amount)) {
            throw new MidtransGatewayException('Data transaksi Midtrans tidak cocok dengan pesanan. Hubungi Owner.');
        }
    }

    /**
     * @param  array<string, mixed>  $status
     */
    private function synchronizePayment(Payment $payment, array $status): void
    {
        $transactionStatus = $status['transaction_status'] ?? null;
        $transactionId = is_string($status['transaction_id'] ?? null) ? $status['transaction_id'] : null;

        DB::transaction(function () use ($payment, $transactionStatus, $transactionId, $status): void {
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $order = CustomerOrder::whereKey($lockedPayment->order_id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->provider !== 'midtrans') {
                return;
            }

            if (in_array($lockedPayment->status, ['verified', 'paid_after_cancellation'], true)) {
                return;
            }

            if (in_array($transactionStatus, ['settlement', 'capture'], true) &&
                ($transactionStatus !== 'capture' || ($status['fraud_status'] ?? null) === 'accept')) {
                if ($order->status === 'cancelled') {
                    $lockedPayment->update([
                        'status' => 'paid_after_cancellation',
                        'gateway_transaction_id' => $transactionId,
                    ]);
                    Log::critical('Midtrans confirmed payment for an already cancelled Roomstock order.', [
                        'order_id' => $order->id,
                        'payment_id' => $lockedPayment->id,
                        'gateway_transaction_id' => $transactionId,
                    ]);

                    return;
                }

                $lockedPayment->update([
                    'status' => 'verified',
                    'verified_at' => $lockedPayment->verified_at ?? now(),
                    'gateway_transaction_id' => $transactionId,
                ]);

                if ($order->status === 'awaiting_payment') {
                    $order->update([
                        'status' => 'paid',
                        'paid_at' => now(),
                        'reserved_until' => null,
                    ]);
                }

                return;
            }

            $nextPaymentStatus = match ($transactionStatus) {
                'pending' => 'pending',
                'expire' => 'expired',
                'cancel' => 'cancelled',
                'deny', 'failure' => 'failed',
                default => null,
            };

            if ($nextPaymentStatus) {
                $lockedPayment->update([
                    'status' => $nextPaymentStatus,
                    'gateway_transaction_id' => $transactionId,
                ]);
            }
        });
    }
}

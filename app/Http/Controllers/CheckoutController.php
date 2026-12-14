<?php

namespace App\Http\Controllers;

use App\Exceptions\AddressGeocodingUnavailableException;
use App\Exceptions\DeliveryRadiusExceededException;
use App\Exceptions\RouteDistanceUnavailableException;
use App\Models\Branch;
use App\Models\Cart;
use App\Models\CustomerOrder;
use App\Models\Inventory;
use App\Models\Payment;
use App\Models\ShippingSetting;
use App\Models\StockMovement;
use App\Models\Voucher;
use App\Rules\IndonesianMobileNumber;
use App\Services\AddressGeocodingService;
use App\Services\RouteDistanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CheckoutController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        $cart = $request->user()->cart()->with('items.variant.product', 'items.branch')->firstOrCreate([]);
        abort_if($cart->items->isEmpty(), 404, 'Keranjang masih kosong.');

        if ($cart->items->contains(fn ($item): bool => ! $item->branch || ! $item->branch->is_active)) {
            return redirect()->route('cart.index')
                ->with('error', 'Pilih toko aktif untuk setiap produk sebelum checkout.');
        }

        $branches = $cart->items->pluck('branch')->unique('id')->sortBy('name')->values();
        $manualBankTransferReady = $branches->every(fn (Branch $branch): bool => filled($branch->payment_bank_name)
            && filled($branch->payment_account_name)
            && filled($branch->payment_account_number));
        $manualQrisReady = $branches->every(fn (Branch $branch): bool => filled($branch->qris_image_path));

        return view('customer.checkout', [
            'cart' => $cart,
            'branches' => $branches,
            'midtransReady' => filled(config('services.midtrans.server_key'))
                && filled(config('services.midtrans.signature_secret_key')),
            'manualBankTransferReady' => $manualBankTransferReady,
            'manualQrisReady' => $manualQrisReady,
        ]);
    }

    public function locateShippingAddress(Request $request, AddressGeocodingService $addressGeocodingService): JsonResponse
    {
        $data = $request->validate([
            'address' => ['required', 'string', 'min:4', 'max:1000'],
        ]);

        try {
            return response()->json($addressGeocodingService->geocode($data['address']));
        } catch (AddressGeocodingUnavailableException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function locateShippingDevice(Request $request, AddressGeocodingService $addressGeocodingService): JsonResponse
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        try {
            return response()->json($addressGeocodingService->reverse(
                (float) $data['latitude'],
                (float) $data['longitude'],
            ));
        } catch (AddressGeocodingUnavailableException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function estimateShipping(Request $request, RouteDistanceService $routeDistanceService): JsonResponse
    {
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);
        $cart = $request->user()->cart()->with('items.branch')->firstOrFail();

        if ($cart->items->isEmpty()) {
            return response()->json(['message' => 'Keranjang masih kosong.'], 422);
        }

        try {
            $quotes = $this->shippingQuotes(
                $cart,
                (float) $data['latitude'],
                (float) $data['longitude'],
                $routeDistanceService,
            );
        } catch (DeliveryRadiusExceededException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        } catch (RouteDistanceUnavailableException $exception) {
            return response()->json([
                'message' => 'Ongkir belum dapat dihitung. Pastikan koordinat setiap toko sudah diatur dan coba lagi.',
            ], 422);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first() ?? 'Perbarui pilihan toko lalu coba lagi.',
            ], 422);
        }

        return response()->json([
            'branches' => array_values($quotes),
            'total_shipping_fee' => array_sum(array_column($quotes, 'shipping_fee')),
        ]);
    }

    public function store(Request $request, RouteDistanceService $routeDistanceService): RedirectResponse
    {
        $data = $request->validate([
            'fulfillment_method' => ['required', 'in:delivery,pickup'],
            'payment_method' => ['required', 'in:bank_transfer,qris,cash'],
            'recipient_name' => ['required', 'string', 'max:120'],
            'recipient_phone' => ['required', 'string', new IndonesianMobileNumber],
            'shipping_address' => ['required_if:fulfillment_method,delivery', 'nullable', 'string', 'max:1000'],
            'destination_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'destination_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'voucher_code' => ['nullable', 'string', 'max:40'],
        ]);
        if ($data['payment_method'] === 'cash' && $data['fulfillment_method'] !== 'pickup') {
            throw ValidationException::withMessages([
                'payment_method' => 'Pembayaran tunai hanya tersedia untuk pesanan ambil di toko.',
            ]);
        }
        if ($data['fulfillment_method'] === 'delivery' &&
            (! array_key_exists('destination_latitude', $data) || ! array_key_exists('destination_longitude', $data))) {
            throw ValidationException::withMessages([
                'destination_latitude' => 'Pilih lokasi pengiriman untuk menghitung ongkir berdasarkan rute.',
            ]);
        }

        $midtransReady = filled(config('services.midtrans.server_key'))
            && filled(config('services.midtrans.signature_secret_key'));
        $cart = $request->user()->cart()->with('items.variant.product.categories', 'items.branch')->firstOrFail();
        if ($cart->items->isEmpty()) {
            throw ValidationException::withMessages(['cart' => 'Keranjang masih kosong.']);
        }
        if ($cart->items->contains(fn ($item): bool => ! $item->branch || ! $item->branch->is_active)) {
            throw ValidationException::withMessages(['cart' => 'Pilih toko aktif untuk setiap produk sebelum checkout.']);
        }

        $shippingQuotes = [];
        if ($data['fulfillment_method'] === 'delivery') {
            try {
                $shippingQuotes = $this->shippingQuotes(
                    $cart,
                    (float) $data['destination_latitude'],
                    (float) $data['destination_longitude'],
                    $routeDistanceService,
                );
            } catch (DeliveryRadiusExceededException $exception) {
                throw ValidationException::withMessages([
                    'shipping_address' => $exception->getMessage(),
                ]);
            } catch (RouteDistanceUnavailableException $exception) {
                throw ValidationException::withMessages([
                    'shipping_address' => 'Ongkir belum dapat dihitung. Pastikan koordinat setiap toko sudah diatur dan coba lagi.',
                ]);
            }
        }

        $orders = DB::transaction(function () use ($cart, $data, $request, $shippingQuotes, $midtransReady): array {
            $lockedCart = Cart::whereKey($cart->id)->lockForUpdate()->firstOrFail();
            $items = $lockedCart->items()
                ->with('variant.product.categories', 'branch')
                ->lockForUpdate()
                ->get();
            $branchIds = $items->pluck('branch_id')->unique()->sort()->values();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['cart' => 'Keranjang sudah kosong. Silakan muat ulang halaman.']);
            }
            if ($items->contains(fn ($item): bool => ! $item->branch || ! $item->branch->is_active)) {
                throw ValidationException::withMessages(['cart' => 'Pilih toko aktif untuk setiap produk sebelum checkout.']);
            }

            if ($data['fulfillment_method'] === 'delivery' &&
                $branchIds->diff(array_keys($shippingQuotes))->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => 'Toko pada keranjang berubah. Muat ulang checkout untuk menghitung ongkir terbaru.',
                ]);
            }

            $branches = Branch::whereIn('id', $branchIds)
                ->where('is_active', true)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            if ($branches->count() !== $branchIds->count()) {
                throw ValidationException::withMessages(['cart' => 'Salah satu toko sudah tidak aktif. Perbarui pilihan toko.']);
            }

            foreach ($branches as $branch) {
                $paymentMethodIsAvailable = match ($data['payment_method']) {
                    'bank_transfer' => $midtransReady || (
                        filled($branch->payment_bank_name)
                        && filled($branch->payment_account_name)
                        && filled($branch->payment_account_number)
                    ),
                    'qris' => $midtransReady || filled($branch->qris_image_path),
                    'cash' => $data['fulfillment_method'] === 'pickup',
                };
                if (! $paymentMethodIsAvailable) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'Instruksi pembayaran tersebut belum tersedia di semua toko pemenuhan.',
                    ]);
                }
            }

            $branchSubtotals = array_fill_keys($branchIds->all(), 0.0);
            $lockedItems = [];
            foreach ($items as $item) {
                $variant = $item->variant;
                abort_unless(
                    $variant->is_active && $variant->product->is_active && $variant->product->hasActiveCategory(),
                    422,
                    'Salah satu produk sudah tidak tersedia.'
                );
                $inventory = Inventory::where('branch_id', $item->branch_id)
                    ->where('product_variant_id', $variant->id)
                    ->lockForUpdate()
                    ->first();
                $available = $inventory ? $inventory->qty_on_hand - $inventory->qty_reserved : 0;
                if ($available < $item->quantity) {
                    throw ValidationException::withMessages([
                        'cart' => "Stok {$variant->product->name} di {$item->branch->name} tidak mencukupi.",
                    ]);
                }

                $price = (float) ($variant->price_override ?? $variant->product->price);
                $branchSubtotals[$item->branch_id] += $price * $item->quantity;
                $lockedItems[] = [$item, $variant, $inventory, $price];
            }
            $subtotal = array_sum($branchSubtotals);

            $voucher = null;
            $discount = 0;
            if (! empty($data['voucher_code'])) {
                $voucher = Voucher::where('code', strtoupper($data['voucher_code']))->lockForUpdate()->first();
                if (! $voucher || ! $voucher->is_active ||
                    ($voucher->starts_at && $voucher->starts_at->isFuture()) ||
                    ($voucher->ends_at && $voucher->ends_at->isPast()) ||
                    ($voucher->usage_limit !== null && $voucher->usage_count >= $voucher->usage_limit) ||
                    $subtotal < $voucher->minimum_purchase) {
                    throw ValidationException::withMessages(['voucher_code' => 'Voucher tidak valid atau syarat minimum belum terpenuhi.']);
                }
                $discount = $voucher->discount_type === 'percent'
                    ? $subtotal * ((float) $voucher->discount_value / 100)
                    : (float) $voucher->discount_value;
                $discount = min($subtotal, $discount);
                $voucher->increment('usage_count');
            }

            $discountByBranch = array_fill_keys(array_keys($branchSubtotals), 0.0);
            if ($discount > 0 && $subtotal > 0) {
                $remainingDiscountCents = (int) round($discount * 100);
                $branchKeys = array_keys($branchSubtotals);
                foreach ($branchKeys as $index => $branchId) {
                    $shareCents = $index === array_key_last($branchKeys)
                        ? $remainingDiscountCents
                        : min(
                            $remainingDiscountCents,
                            (int) round($discount * 100 * $branchSubtotals[$branchId] / $subtotal),
                        );
                    $discountByBranch[$branchId] = $shareCents / 100;
                    $remainingDiscountCents -= $shareCents;
                }
            }

            $createdOrders = [];
            $checkoutTime = now();
            foreach ($branchSubtotals as $branchId => $branchSubtotal) {
                $branch = $branches->get($branchId);
                $shippingQuote = $data['fulfillment_method'] === 'delivery' ? $shippingQuotes[$branchId] : null;
                $shippingFee = (float) ($shippingQuote['shipping_fee'] ?? 0);
                $branchDiscount = $discountByBranch[$branchId];
                $order = CustomerOrder::create([
                    'order_number' => 'RS-'.$checkoutTime->format('ymd').'-'.Str::upper(Str::random(6)),
                    'user_id' => $request->user()->id,
                    'branch_id' => $branch->id,
                    'status' => 'awaiting_payment',
                    'fulfillment_method' => $data['fulfillment_method'],
                    'recipient_name' => $data['recipient_name'],
                    'recipient_phone' => $data['recipient_phone'],
                    'shipping_address' => $data['fulfillment_method'] === 'delivery' ? $data['shipping_address'] : null,
                    'subtotal' => $branchSubtotal,
                    'shipping_fee' => $shippingFee,
                    'shipping_distance_km' => $shippingQuote['distance_km'] ?? null,
                    'discount_amount' => $branchDiscount,
                    'total' => $branchSubtotal + $shippingFee - $branchDiscount,
                    'reserved_until' => $checkoutTime->copy()->addHours(
                        $data['fulfillment_method'] === 'pickup' ? 24 : 2,
                    ),
                ]);

                foreach ($lockedItems as [$item, $variant, $inventory, $price]) {
                    if ($item->branch_id !== $branch->id) {
                        continue;
                    }

                    $inventory->increment('qty_reserved', $item->quantity);
                    $order->items()->create([
                        'product_variant_id' => $variant->id,
                        'product_name' => $variant->product->name,
                        'sku' => $variant->sku,
                        'size' => $variant->size,
                        'color' => $variant->color,
                        'quantity' => $item->quantity,
                        'unit_price' => $price,
                        'unit_cost' => $variant->cost_price,
                    ]);
                    StockMovement::create([
                        'branch_id' => $branch->id,
                        'product_variant_id' => $variant->id,
                        'user_id' => $request->user()->id,
                        'type' => 'reserve',
                        'quantity' => -$item->quantity,
                        'reference_type' => CustomerOrder::class,
                        'reference_id' => $order->id,
                        'notes' => 'Stok ditahan untuk '.$order->order_number,
                        'created_at' => now(),
                    ]);
                }

                Payment::create([
                    'order_id' => $order->id,
                    'method' => $data['payment_method'],
                    'provider' => $data['payment_method'] === 'cash' || ! $midtransReady ? 'manual' : 'midtrans',
                    'amount' => $order->total,
                    'status' => $data['payment_method'] === 'cash' ? 'awaiting_cash' : 'awaiting_upload',
                    'destination_bank_name' => ! $midtransReady && $data['payment_method'] === 'bank_transfer'
                        ? $branch->payment_bank_name
                        : null,
                    'destination_account_name' => ! $midtransReady && $data['payment_method'] === 'bank_transfer'
                        ? $branch->payment_account_name
                        : null,
                    'destination_account_number' => ! $midtransReady && $data['payment_method'] === 'bank_transfer'
                        ? $branch->payment_account_number
                        : null,
                    'destination_qris_image_path' => ! $midtransReady && $data['payment_method'] === 'qris'
                        ? $branch->qris_image_path
                        : null,
                ]);
                $createdOrders[] = $order;
            }

            $lockedCart->items()->delete();

            return $createdOrders;
        });

        $orderNumbers = implode(', ', array_map(fn (CustomerOrder $order): string => $order->order_number, $orders));
        $successMessage = count($orders) > 1
            ? "Checkout berhasil. Pesanan terpisah dibuat untuk tiap toko: {$orderNumbers}."
            : "Pesanan {$orders[0]->order_number} berhasil dibuat.";

        return redirect()->route('orders.index')->with('success', $successMessage);
    }

    /**
     * @return array<int, array{branch_id: int, name: string, distance_km: float, shipping_fee: float}>
     */
    private function shippingQuotes(
        Cart $cart,
        float $destinationLatitude,
        float $destinationLongitude,
        RouteDistanceService $routeDistanceService,
    ): array {
        if ($cart->items->contains(fn ($item): bool => ! $item->branch || ! $item->branch->is_active)) {
            throw ValidationException::withMessages(['cart' => 'Pilih toko aktif untuk setiap produk sebelum checkout.']);
        }

        $settings = ShippingSetting::current();
        $quotes = [];
        foreach ($cart->items->pluck('branch')->unique('id')->sortBy('id') as $branch) {
            $quotes[$branch->id] = [
                'branch_id' => $branch->id,
                'name' => $branch->name,
                ...$routeDistanceService->quote($branch, $destinationLatitude, $destinationLongitude, $settings),
            ];
        }

        return $quotes;
    }

    public function qris(Request $request, CustomerOrder $order): BinaryFileResponse
    {
        $order->loadMissing(['branch', 'payment']);
        abort_unless(
            $order->user_id === $request->user()->id
                && in_array($order->status, ['awaiting_payment', 'payment_review'], true)
                && $order->payment?->provider === 'manual'
                && $order->payment?->method === 'qris',
            404
        );
        $qrisImagePath = $order->payment->destination_qris_image_path ?: $order->branch->qris_image_path;
        abort_unless($qrisImagePath && Storage::disk('local')->exists($qrisImagePath), 404);

        $response = response()->file(Storage::disk('local')->path($qrisImagePath), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function uploadProof(Request $request, CustomerOrder $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id && $order->status === 'awaiting_payment', 404);
        $order->loadMissing('payment');
        abort_unless($order->payment?->method !== 'cash', 422, 'Pembayaran tunai tidak memerlukan bukti transfer.');
        abort_unless($order->payment?->provider !== 'midtrans', 422, 'Pembayaran Midtrans dikonfirmasi otomatis dan tidak memerlukan unggahan bukti.');
        $data = $request->validate(['proof' => ['required', 'image', 'max:5120']]);

        DB::transaction(function () use ($request, $order, $data): void {
            $lockedOrder = CustomerOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                $lockedOrder->user_id === $request->user()->id &&
                $lockedOrder->status === 'awaiting_payment' &&
                $lockedOrder->reserved_until?->isFuture(),
                422,
                'Batas waktu pembayaran telah berakhir atau pesanan tidak lagi menunggu pembayaran.'
            );
            $payment = $lockedOrder->payment()->lockForUpdate()->firstOrFail();
            if ($payment->proof_path) {
                Storage::disk('local')->delete($payment->proof_path);
            }
            $path = $data['proof']->store('payment-proofs', 'local');
            $payment->update(['proof_path' => $path, 'status' => 'under_review']);
            $lockedOrder->update(['status' => 'payment_review']);
        });

        return back()->with('success', 'Bukti pembayaran terkirim dan menunggu verifikasi.');
    }

    public function cancel(Request $request, CustomerOrder $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id && in_array($order->status, ['awaiting_payment', 'payment_review'], true), 404);

        DB::transaction(function () use ($order, $request): void {
            $lockedOrder = CustomerOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                $lockedOrder->user_id === $request->user()->id &&
                in_array($lockedOrder->status, ['awaiting_payment', 'payment_review'], true),
                422,
                'Pesanan sudah tidak dapat dibatalkan.'
            );
            $lockedOrder->load('items', 'payment');
            abort_unless(
                ! ($lockedOrder->payment?->provider === 'midtrans' && $lockedOrder->payment?->status === 'pending'),
                422,
                'Pembayaran sedang diproses Midtrans dan tidak dapat dibatalkan dari halaman ini.'
            );
            foreach ($lockedOrder->items as $item) {
                $inventory = Inventory::where('branch_id', $lockedOrder->branch_id)
                    ->where('product_variant_id', $item->product_variant_id)->lockForUpdate()->firstOrFail();
                abort_if($inventory->qty_reserved < $item->quantity, 422, 'Jumlah stok reservasi tidak konsisten.');
                $inventory->decrement('qty_reserved', $item->quantity);
                StockMovement::create([
                    'branch_id' => $lockedOrder->branch_id,
                    'product_variant_id' => $item->product_variant_id,
                    'user_id' => $request->user()->id,
                    'type' => 'release',
                    'quantity' => $item->quantity,
                    'reference_type' => CustomerOrder::class,
                    'reference_id' => $lockedOrder->id,
                    'notes' => 'Pelepasan stok pesanan '.$lockedOrder->order_number,
                    'created_at' => now(),
                ]);
            }
            $lockedOrder->update(['status' => 'cancelled', 'reserved_until' => null]);
            $lockedOrder->payment?->update(['status' => 'cancelled']);
        });

        return back()->with('success', 'Pesanan dibatalkan dan stok dilepas.');
    }
}

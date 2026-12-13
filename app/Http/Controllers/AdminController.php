<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\CustomerOrder;
use App\Models\Inventory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ShippingSetting;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminController extends Controller
{
    private const BANK_NAMES = [
        'BCA' => 'Bank Central Asia (BCA)',
        'BNI' => 'Bank Negara Indonesia (BNI)',
        'BRI' => 'Bank Rakyat Indonesia (BRI)',
        'MANDIRI' => 'Bank Mandiri',
        'BTN' => 'Bank Tabungan Negara (BTN)',
        'BSI' => 'Bank Syariah Indonesia (BSI)',
        'CIMB Niaga' => 'CIMB Niaga',
        'Danamon' => 'Bank Danamon',
        'PermataBank' => 'PermataBank',
        'Maybank Indonesia' => 'Maybank Indonesia',
        'OCBC' => 'OCBC',
        'BTPN' => 'BTPN',
        'Bank Jago' => 'Bank Jago',
        'SeaBank' => 'SeaBank',
        'Bank Mega' => 'Bank Mega',
        'Bank Jambi' => 'Bank Jambi',
    ];

    public function dashboard(Request $request, string $page = 'overview'): View
    {
        abort_unless(in_array($page, [
            'overview', 'stock', 'orders', 'products', 'categories', 'branch-payment', 'shipping', 'transfers', 'vouchers',
        ], true), 404);
        abort_unless(
            ! in_array($page, ['branch-payment', 'shipping'], true) || $request->user()->role === 'owner',
            403,
            'Pengaturan ini hanya dapat diakses Owner.'
        );

        $data = ['page' => $page];

        if ($page === 'overview') {
            $branches = Branch::where('is_active', true)->orderBy('name')->get();
            $branchId = $this->selectedBranch($request);
            $inventory = Inventory::when($branchId, fn ($query) => $query->where('branch_id', $branchId))->get();
            $orders = $this->staffOrders($request)->whereIn('status', ['paid', 'processing', 'shipped', 'completed'])
                ->sum('total');
            $completedOrders = $this->staffOrders($request)->where('status', 'completed');
            $revenue = (clone $completedOrders)->sum(DB::raw('subtotal - discount_amount'));
            $cost = DB::table('order_items')
                ->whereIn('order_id', (clone $completedOrders)->select('id'))
                ->sum(DB::raw('unit_cost * quantity'));
            $profit = $revenue - $cost;
            $branchStats = Branch::withSum('inventories', 'qty_on_hand')->get();
            $data += compact('branches', 'branchId', 'inventory', 'profit', 'branchStats');
            $data['sales'] = $orders;
        } elseif ($page === 'stock') {
            $branches = Branch::where('is_active', true)->orderBy('name')->get();
            $branchId = $this->selectedBranch($request);
            $inventory = Inventory::with(['branch', 'variant.product'])
                ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
                ->orderBy('branch_id')->get();
            $data += compact('branches', 'branchId', 'inventory');
        } elseif ($page === 'orders') {
            $orders = $this->staffOrders($request)->with(['user', 'branch', 'payment', 'items'])
                ->latest()->take(50)->get();
            $data += compact('orders');
        } elseif ($page === 'products') {
            $products = Product::with(['category', 'variants'])
                ->latest()
                ->paginate(12, ['*'], 'products_page')
                ->withQueryString();
            $categories = Category::withCount('products')->orderBy('name')->get();
            $data += compact('products', 'categories');
        } elseif ($page === 'categories') {
            $categories = Category::withCount('products')->orderBy('name')->get();
            $data += compact('categories');
        } elseif ($page === 'branch-payment') {
            $branches = Branch::where('is_active', true)->orderBy('name')->get();
            $data += ['branches' => $branches, 'bankNames' => self::BANK_NAMES];
        } elseif ($page === 'shipping') {
            $branches = Branch::where('is_active', true)->orderBy('name')->get();
            $shippingSettings = ShippingSetting::current();
            $data += compact('branches', 'shippingSettings');
        } elseif ($page === 'transfers') {
            $branches = Branch::where('is_active', true)->orderBy('name')->get();
            $variants = ProductVariant::with('product')
                ->where('is_active', true)
                ->whereHas('product')
                ->orderBy('sku')
                ->get();
            $transfers = StockTransfer::with(['items', 'sourceBranch', 'destinationBranch', 'requestedBy'])
                ->when($request->user()->role !== 'owner', fn ($query) => $query->where(function ($query) use ($request): void {
                    $query->where('source_branch_id', $request->user()->branch_id)
                        ->orWhere('destination_branch_id', $request->user()->branch_id);
                }))
                ->latest()->take(8)->get();
            $data += compact('branches', 'variants', 'transfers');
        } elseif ($page === 'vouchers') {
            $vouchers = Voucher::latest()->get();
            $data += compact('vouchers');
        }

        return view('admin.dashboard', $data);
    }

    public function updateBranchLocation(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($request->user()->role === 'owner', 403, 'Lokasi toko hanya dapat diubah Owner.');
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $branch->update($data);

        return back()->with('success', 'Koordinat toko '.$branch->name.' berhasil diperbarui.');
    }

    public function updateShippingSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->role === 'owner', 403, 'Tarif pengiriman hanya dapat diubah Owner.');
        $data = $request->validate([
            'base_fee' => ['required', 'integer', 'min:0', 'max:100000000'],
            'included_distance_km' => ['required', 'numeric', 'gt:0', 'max:100'],
            'per_kilometer_fee' => ['required', 'integer', 'min:0', 'max:100000000'],
            'additional_fee' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);

        ShippingSetting::current()->update($data);

        return back()->with('success', 'Tarif kurir berhasil diperbarui.');
    }

    public function updateBranchPayment(Request $request, Branch $branch): RedirectResponse
    {
        abort_unless($request->user()->role === 'owner', 403, 'Pengaturan pembayaran cabang hanya dapat diubah Owner.');
        $data = $request->validate([
            'payment_bank_name' => [
                'nullable',
                'required_with:payment_account_name,payment_account_number',
                'string',
                Rule::in(array_keys(self::BANK_NAMES)),
            ],
            'payment_account_name' => ['nullable', 'required_with:payment_bank_name,payment_account_number', 'string', 'max:120'],
            'payment_account_number' => [
                'nullable',
                'required_with:payment_bank_name,payment_account_name',
                'string',
                'regex:/\A[0-9]{1,20}\z/',
            ],
            'qris_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_qris' => ['nullable', 'boolean'],
        ], [
            'payment_account_number.regex' => 'Nomor rekening hanya boleh berisi angka, maksimal 20 digit.',
        ]);
        $attributes = Arr::only($data, ['payment_bank_name', 'payment_account_name', 'payment_account_number']);

        DB::transaction(function () use ($request, $data, $attributes, $branch): void {
            $lockedBranch = Branch::whereKey($branch->id)->lockForUpdate()->firstOrFail();
            $previousQrisImagePath = $lockedBranch->qris_image_path;
            if (isset($data['qris_image'])) {
                $lockedBranch->qris_image_path = $data['qris_image']->store('branch-qris/'.$lockedBranch->id, 'local');
            } elseif ($request->boolean('remove_qris')) {
                $lockedBranch->qris_image_path = null;
            }

            $lockedBranch->fill($attributes);
            $lockedBranch->save();

            if ($previousQrisImagePath
                && $previousQrisImagePath !== $lockedBranch->qris_image_path
                && ! Payment::where('destination_qris_image_path', $previousQrisImagePath)->exists()) {
                Storage::disk('local')->delete($previousQrisImagePath);
            }
        });

        return back()->with('success', 'Instruksi pembayaran cabang berhasil diperbarui.');
    }

    public function branchQris(Request $request, Branch $branch): BinaryFileResponse
    {
        abort_unless($request->user()->role === 'owner', 403, 'QRIS cabang hanya dapat diakses Owner.');
        abort_unless($branch->qris_image_path && Storage::disk('local')->exists($branch->qris_image_path), 404);

        $response = response()->file(Storage::disk('local')->path($branch->qris_image_path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', Rule::exists('categories', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:180'],
            'brand' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0'],
            'sku' => ['required', 'string', 'max:80', 'unique:product_variants,sku'],
            'size' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:80'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'image' => ['nullable', 'image', 'max:5120'],
        ]);
        $imagePath = isset($data['image']) ? $data['image']->store('products', 'public') : null;

        DB::transaction(function () use ($data, $imagePath): void {
            $product = Product::create([
                'category_id' => $data['category_id'],
                'name' => $data['name'],
                'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(5)),
                'brand' => $data['brand'] ?? null,
                'description' => $data['description'] ?? null,
                'price' => $data['price'],
                'image_path' => $imagePath,
            ]);
            $variant = $product->variants()->create([
                'sku' => $data['sku'],
                'size' => $data['size'] ?? null,
                'color' => $data['color'] ?? null,
                'cost_price' => $data['cost_price'],
            ]);
            foreach (Branch::all() as $branch) {
                Inventory::create(['branch_id' => $branch->id, 'product_variant_id' => $variant->id]);
            }
        });

        return back()->withFragment('produk-terkelola')->with('success', 'Produk dan SKU berhasil dibuat.');
    }

    public function storeVariant(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:80', 'unique:product_variants,sku'],
            'size' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:80'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'price_override' => ['nullable', 'numeric', 'min:0'],
        ]);

        $variant = DB::transaction(function () use ($data, $product): ProductVariant {
            $variant = $product->variants()->create($data + ['is_active' => true]);

            foreach (Branch::all() as $branch) {
                Inventory::create([
                    'branch_id' => $branch->id,
                    'product_variant_id' => $variant->id,
                ]);
            }

            return $variant;
        });

        return back()->withFragment('sku-'.$variant->id)->with('success', 'Varian produk berhasil ditambahkan.');
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'category_id' => ['required', Rule::exists('categories', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:180'],
            'brand' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
        ]);
        $product->update($data);

        return back()->withFragment('produk-'.$product->id)->with('success', 'Informasi produk diperbarui.');
    }

    public function deleteProduct(Product $product): RedirectResponse
    {
        $product->delete();

        return back()->withFragment('produk-terkelola')->with('success', 'Produk disembunyikan dari katalog.');
    }

    public function updateVariant(Request $request, ProductVariant $variant): RedirectResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:80', Rule::unique('product_variants', 'sku')->ignore($variant->id)],
            'size' => ['nullable', 'string', 'max:50'],
            'color' => ['nullable', 'string', 'max:80'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'price_override' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
        ]);
        $variant->update($data);

        return back()->withFragment('sku-'.$variant->id)->with('success', 'SKU dan harga pokok diperbarui.');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:categories,name'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $slug = Str::slug($data['name']);
        validator(['slug' => $slug], ['slug' => ['required', 'string', 'max:100', Rule::unique('categories', 'slug')]])->validate();
        Category::create($data + ['slug' => $slug]);

        return back()->withFragment('kategori-terkelola')->with('success', 'Kategori berhasil dibuat.');
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category->id)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['required', 'boolean'],
        ]);
        $slug = Str::slug($data['name']);
        validator(['slug' => $slug], ['slug' => [Rule::unique('categories', 'slug')->ignore($category->id)]])->validate();
        $category->update($data + ['slug' => $slug]);

        return back()->withFragment('kategori-'.$category->id)->with('success', 'Kategori diperbarui.');
    }

    public function deleteCategory(Category $category): RedirectResponse
    {
        if (Product::withTrashed()->where('category_id', $category->id)->exists()) {
            return back()->withFragment('kategori-'.$category->id)->with('error', 'Kategori yang masih dipakai produk tidak dapat dihapus.');
        }

        $category->delete();

        return back()->withFragment('kategori-terkelola')->with('success', 'Kategori dihapus.');
    }

    public function adjustStock(Request $request, ProductVariant $variant): RedirectResponse
    {
        $data = $request->validate([
            'branch_id' => ['required', 'exists:branches,id'],
            'quantity' => ['required', 'integer', 'not_in:0', 'between:-10000,10000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $this->authorizeBranch($request, (int) $data['branch_id']);

        $adjusted = DB::transaction(function () use ($request, $data, $variant): bool {
            $inventory = Inventory::where('branch_id', $data['branch_id'])
                ->where('product_variant_id', $variant->id)->lockForUpdate()->firstOrFail();
            $newOnHand = $inventory->qty_on_hand + $data['quantity'];
            if ($newOnHand < $inventory->qty_reserved) {
                return false;
            }
            $inventory->update(['qty_on_hand' => $newOnHand]);
            StockMovement::create([
                'branch_id' => $inventory->branch_id,
                'product_variant_id' => $variant->id,
                'user_id' => $request->user()->id,
                'type' => 'adjustment',
                'quantity' => $data['quantity'],
                'notes' => $data['notes'] ?? null,
                'created_at' => now(),
            ]);

            return true;
        });

        if (! $adjusted) {
            return back()->with('error', 'Stok tersedia tidak cukup untuk penyesuaian.');
        }

        return back()->with('success', 'Stok berhasil disesuaikan dan tercatat pada riwayat.');
    }

    public function verifyPayment(Request $request, Payment $payment): RedirectResponse
    {
        $order = $payment->order()->firstOrFail();
        $this->authorizeBranch($request, $order->branch_id);
        abort_unless($payment->provider === 'manual', 422, 'Pembayaran Midtrans diverifikasi otomatis.');
        DB::transaction(function () use ($request, $payment): void {
            $lockedOrder = CustomerOrder::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedPayment->status === 'under_review' && $lockedOrder->status === 'payment_review', 422, 'Pembayaran tidak sedang menunggu verifikasi.');
            $lockedPayment->update([
                'status' => 'verified',
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
            ]);
            $lockedOrder->update(['status' => 'paid', 'paid_at' => now(), 'reserved_until' => null]);
        });

        return back()->with('success', 'Pembayaran diverifikasi.');
    }

    public function collectCash(Request $request, Payment $payment): RedirectResponse
    {
        $order = $payment->order()->firstOrFail();
        $this->authorizeBranch($request, $order->branch_id);

        DB::transaction(function () use ($request, $payment): void {
            $lockedOrder = CustomerOrder::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_unless(
                $lockedPayment->method === 'cash'
                    && $lockedPayment->status === 'awaiting_cash'
                    && $lockedOrder->status === 'awaiting_payment'
                    && $lockedOrder->fulfillment_method === 'pickup'
                    && $lockedOrder->reserved_until?->isFuture(),
                422,
                'Pesanan ini tidak sedang menunggu pembayaran tunai di toko.'
            );
            $lockedPayment->update([
                'status' => 'verified',
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
                'notes' => 'Pembayaran tunai diterima di toko.',
            ]);
            $lockedOrder->update(['status' => 'processing', 'paid_at' => now(), 'reserved_until' => null]);
        });

        return back()->with('success', 'Pembayaran tunai diterima. Pesanan langsung masuk ke proses.');
    }

    public function rejectPayment(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:1000']]);
        $order = $payment->order()->with('items')->firstOrFail();
        $this->authorizeBranch($request, $order->branch_id);
        abort_unless($payment->provider === 'manual', 422, 'Pembayaran Midtrans diverifikasi otomatis.');
        DB::transaction(function () use ($request, $payment, $data): void {
            $lockedOrder = CustomerOrder::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedPayment->status === 'under_review' && $lockedOrder->status === 'payment_review', 422, 'Pembayaran tidak sedang menunggu verifikasi.');
            $lockedPayment->update([
                'status' => 'rejected',
                'verified_by' => $request->user()->id,
                'notes' => $data['notes'] ?? 'Bukti pembayaran perlu diperiksa kembali.',
            ]);
            $lockedOrder->update(['status' => 'awaiting_payment']);
        });

        return back()->with('success', 'Bukti ditolak. Pelanggan dapat mengunggah bukti pengganti sebelum batas waktu.');
    }

    public function paymentProof(Request $request, Payment $payment)
    {
        $this->authorizeBranch($request, $payment->order()->value('branch_id'));
        abort_unless($payment->proof_path && Storage::disk('local')->exists($payment->proof_path), 404);

        return response()->file(Storage::disk('local')->path($payment->proof_path));
    }

    public function updateOrderStatus(Request $request, CustomerOrder $order): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['processing', 'shipped', 'ready_pickup', 'completed'])]]);
        $this->authorizeBranch($request, $order->branch_id);
        DB::transaction(function () use ($request, $order, $data): void {
            $lockedOrder = CustomerOrder::whereKey($order->id)->lockForUpdate()->with('items')->firstOrFail();
            $status = $data['status'];
            if (in_array($status, ['shipped', 'ready_pickup'], true)) {
                $fulfillmentMethod = $status === 'shipped' ? 'delivery' : 'pickup';
                $allowedPreviousStatuses = $status === 'shipped' ? ['paid', 'processing'] : ['processing'];
                abort_unless(
                    $lockedOrder->fulfillment_method === $fulfillmentMethod
                        && in_array($lockedOrder->status, $allowedPreviousStatuses, true),
                    422,
                    $status === 'shipped' ? 'Pesanan belum siap dikirim.' : 'Pesanan belum siap diambil.'
                );
                foreach ($lockedOrder->items as $item) {
                    $inventory = Inventory::where('branch_id', $lockedOrder->branch_id)
                        ->where('product_variant_id', $item->product_variant_id)->lockForUpdate()->firstOrFail();
                    abort_if($inventory->qty_reserved < $item->quantity || $inventory->qty_on_hand < $item->quantity, 422, 'Stok pesanan tidak konsisten.');
                    $inventory->decrement('qty_reserved', $item->quantity);
                    $inventory->decrement('qty_on_hand', $item->quantity);
                    StockMovement::create([
                        'branch_id' => $lockedOrder->branch_id,
                        'product_variant_id' => $item->product_variant_id,
                        'user_id' => $request->user()->id,
                        'type' => 'sale',
                        'quantity' => -$item->quantity,
                        'reference_type' => CustomerOrder::class,
                        'reference_id' => $lockedOrder->id,
                        'notes' => 'Pemenuhan pesanan '.$lockedOrder->order_number,
                        'created_at' => now(),
                    ]);
                }
            } elseif ($status === 'processing') {
                abort_unless($lockedOrder->status === 'paid', 422, 'Hanya pesanan terbayar yang dapat diproses.');
            } elseif ($status === 'completed') {
                $requiredPreviousStatus = $lockedOrder->fulfillment_method === 'pickup' ? 'ready_pickup' : 'shipped';
                abort_unless($lockedOrder->status === $requiredPreviousStatus, 422, 'Pesanan belum diserahkan atau diterima.');
                $lockedOrder->completed_at = now();
            }
            $lockedOrder->update(['status' => $status]);
        });

        return back()->with('success', 'Status pesanan diperbarui.');
    }

    public function customers(Request $request): View
    {
        abort_unless($request->user()->role === 'owner', 403, 'Pengelolaan pelanggan hanya dapat diakses Owner.');
        $customers = User::where('role', 'customer')->withCount('cart')->latest()->paginate(20);

        return view('admin.customers', compact('customers') + ['page' => 'customers']);
    }

    public function toggleCustomer(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->role === 'owner', 403, 'Pengelolaan pelanggan hanya dapat diakses Owner.');
        abort_unless($user->role === 'customer', 404);
        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', 'Status akun pelanggan diperbarui.');
    }

    public function storeVoucher(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'alpha_dash', 'unique:vouchers,code'],
            'name' => ['required', 'string', 'max:100'],
            'discount_type' => ['required', Rule::in(['percent', 'amount'])],
            'discount_value' => ['required', 'numeric', 'gt:0'],
            'minimum_purchase' => ['required', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'ends_at' => ['nullable', 'date', 'after:today'],
        ]);
        $data['code'] = strtoupper($data['code']);
        Voucher::create($data);

        return back()->with('success', 'Voucher dibuat.');
    }

    public function updateVoucher(Request $request, Voucher $voucher): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'discount_type' => ['required', Rule::in(['percent', 'amount'])],
            'discount_value' => ['required', 'numeric', 'gt:0'],
            'minimum_purchase' => ['required', 'numeric', 'min:0'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'ends_at' => ['nullable', 'date'],
            'is_active' => ['required', 'boolean'],
        ]);
        $voucher->update($data);

        return back()->with('success', 'Voucher diperbarui.');
    }

    public function deleteVoucher(Voucher $voucher): RedirectResponse
    {
        $voucher->delete();

        return back()->with('success', 'Voucher dihapus.');
    }

    public function createTransfer(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'source_branch_id' => ['required', 'exists:branches,id', 'different:destination_branch_id'],
            'destination_branch_id' => ['required', 'exists:branches,id'],
            'product_variant_id' => ['required', 'exists:product_variants,id'],
            'quantity_requested' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        if (! ProductVariant::whereKey($data['product_variant_id'])->whereHas('product')->exists()) {
            throw ValidationException::withMessages([
                'product_variant_id' => 'SKU untuk produk yang diarsipkan tidak dapat dimutasi.',
            ]);
        }
        $this->authorizeBranch($request, (int) $data['source_branch_id']);

        $isOwner = $request->user()->role === 'owner';
        $created = DB::transaction(function () use ($data, $request, $isOwner): bool {
            if ($isOwner) {
                $sourceInventory = Inventory::where('branch_id', $data['source_branch_id'])
                    ->where('product_variant_id', $data['product_variant_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $sourceInventory || $sourceInventory->qty_on_hand - $sourceInventory->qty_reserved < $data['quantity_requested']) {
                    return false;
                }
            }

            $transfer = StockTransfer::create([
                'transfer_number' => 'MT-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
                'source_branch_id' => $data['source_branch_id'],
                'destination_branch_id' => $data['destination_branch_id'],
                'requested_by' => $request->user()->id,
                'status' => 'requested',
                'notes' => $data['notes'] ?? null,
            ]);
            StockTransferItem::create([
                'stock_transfer_id' => $transfer->id,
                'product_variant_id' => $data['product_variant_id'],
                'quantity_requested' => $data['quantity_requested'],
            ]);

            if ($isOwner) {
                $transfer->load('items');
                if (! $this->shipTransferInventory($transfer, $request)) {
                    $transfer->items()->delete();
                    $transfer->delete();

                    return false;
                }

                $transfer->update([
                    'status' => 'in_transit',
                    'approved_by' => $request->user()->id,
                ]);
            }

            return true;
        });

        if (! $created) {
            return back()->with('error', 'Stok tersedia tidak cukup untuk mutasi.');
        }

        return back()->with(
            'success',
            $isOwner
                ? 'Mutasi langsung dikirim oleh Owner.'
                : 'Permintaan mutasi dibuat dan menunggu persetujuan Owner.'
        );
    }

    public function approveTransfer(Request $request, StockTransfer $transfer): RedirectResponse
    {
        abort_unless($request->user()->role === 'owner', 403, 'Persetujuan mutasi hanya dapat dilakukan Owner.');
        $shipped = DB::transaction(function () use ($request, $transfer): ?bool {
            $lockedTransfer = StockTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedTransfer->status === 'requested', 422, 'Mutasi tidak sedang menunggu persetujuan.');
            $lockedTransfer->load('items');
            $requestedByOwner = User::whereKey($lockedTransfer->requested_by)->value('role') === 'owner';
            if (! $requestedByOwner) {
                $lockedTransfer->update([
                    'status' => 'approved',
                    'approved_by' => $request->user()->id,
                ]);

                return null;
            }

            if (! $this->shipTransferInventory($lockedTransfer, $request)) {
                return false;
            }
            $lockedTransfer->update([
                'status' => 'in_transit',
                'approved_by' => $request->user()->id,
            ]);

            return true;
        });

        if ($shipped === false) {
            return back()->with('error', 'Stok tersedia tidak cukup untuk mutasi.');
        }

        return back()->with(
            'success',
            $shipped
                ? 'Mutasi Owner yang tertunda berhasil dikirim.'
                : 'Mutasi disetujui. Admin cabang dapat mengonfirmasi pengiriman.'
        );
    }

    public function shipTransfer(Request $request, StockTransfer $transfer): RedirectResponse
    {
        $this->authorizeBranch($request, $transfer->source_branch_id);
        $shipped = DB::transaction(function () use ($transfer, $request): bool {
            $lockedTransfer = StockTransfer::whereKey($transfer->id)->lockForUpdate()->with('items')->firstOrFail();
            abort_unless($lockedTransfer->status === 'approved', 422, 'Mutasi harus disetujui sebelum dikirim.');
            if (! $this->shipTransferInventory($lockedTransfer, $request)) {
                return false;
            }
            $lockedTransfer->update(['status' => 'in_transit']);

            return true;
        });

        if (! $shipped) {
            return back()->with('error', 'Stok tersedia tidak cukup untuk mutasi.');
        }

        return back()->with('success', 'Barang mutasi dikirim.');
    }

    public function receiveTransfer(Request $request, StockTransfer $transfer): RedirectResponse
    {
        $this->authorizeBranch($request, $transfer->destination_branch_id);
        $transfer->load('items');
        $rules = [];
        foreach ($transfer->items as $item) {
            $rules['received.'.$item->id] = ['nullable', 'integer', 'min:0', 'max:'.$item->quantity_shipped];
            $rules['discrepancy.'.$item->id] = ['nullable', 'string', 'max:500'];
        }
        $receivedData = $request->validate($rules);
        DB::transaction(function () use ($transfer, $request, $receivedData): void {
            $lockedTransfer = StockTransfer::whereKey($transfer->id)->lockForUpdate()->with('items')->firstOrFail();
            abort_unless($lockedTransfer->status === 'in_transit', 422, 'Mutasi belum dalam perjalanan.');
            foreach ($lockedTransfer->items as $item) {
                $quantity = (int) ($receivedData['received'][$item->id] ?? $item->quantity_shipped);
                abort_if($quantity < 0 || $quantity > $item->quantity_shipped, 422, 'Jumlah penerimaan tidak valid.');
                $destination = Inventory::where('branch_id', $lockedTransfer->destination_branch_id)
                    ->where('product_variant_id', $item->product_variant_id)->lockForUpdate()->firstOrFail();
                $destination->decrement('qty_transit', $item->quantity_shipped);
                $destination->increment('qty_on_hand', $quantity);
                $item->update([
                    'quantity_received' => $quantity,
                    'discrepancy_note' => $receivedData['discrepancy'][$item->id] ?? null,
                ]);
                StockMovement::create([
                    'branch_id' => $destination->branch_id, 'product_variant_id' => $item->product_variant_id,
                    'user_id' => $request->user()->id, 'type' => 'transfer_in',
                    'quantity' => $quantity, 'reference_type' => StockTransfer::class,
                    'reference_id' => $lockedTransfer->id, 'notes' => $lockedTransfer->transfer_number, 'created_at' => now(),
                ]);
            }
            $lockedTransfer->update(['status' => 'received']);
        });

        return back()->with('success', 'Penerimaan mutasi dicatat.');
    }

    private function selectedBranch(Request $request): ?int
    {
        if ($request->user()->role !== 'owner') {
            abort_unless($request->user()->branch_id, 403, 'Akun staf ini belum ditautkan ke cabang.');

            return (int) $request->user()->branch_id;
        }

        return $request->filled('branch_id') ? (int) $request->validate(['branch_id' => ['nullable', 'exists:branches,id']])['branch_id'] : null;
    }

    private function staffOrders(Request $request)
    {
        return CustomerOrder::query()
            ->when($request->user()->role !== 'owner', fn ($query) => $query->where('branch_id', $request->user()->branch_id))
            ->when($request->user()->role === 'owner' && $request->filled('branch_id'), fn ($query) => $query->where('branch_id', $request->integer('branch_id')));
    }

    private function authorizeBranch(Request $request, int $branchId): void
    {
        abort_if($request->user()->role !== 'owner' && $request->user()->branch_id !== $branchId, 403, 'Anda tidak memiliki akses ke cabang tersebut.');
    }

    private function shipTransferInventory(StockTransfer $transfer, Request $request): bool
    {
        $sourceInventories = [];
        foreach ($transfer->items as $item) {
            $source = Inventory::where('branch_id', $transfer->source_branch_id)
                ->where('product_variant_id', $item->product_variant_id)->lockForUpdate()->firstOrFail();
            if ($source->qty_on_hand - $source->qty_reserved < $item->quantity_requested) {
                return false;
            }
            $sourceInventories[$item->id] = $source;
        }

        foreach ($transfer->items as $item) {
            $source = $sourceInventories[$item->id];
            $destination = Inventory::firstOrCreate([
                'branch_id' => $transfer->destination_branch_id,
                'product_variant_id' => $item->product_variant_id,
            ]);
            $source->decrement('qty_on_hand', $item->quantity_requested);
            $destination->increment('qty_transit', $item->quantity_requested);
            $item->update(['quantity_shipped' => $item->quantity_requested]);
            StockMovement::create([
                'branch_id' => $source->branch_id,
                'product_variant_id' => $item->product_variant_id,
                'user_id' => $request->user()->id,
                'type' => 'transfer_out',
                'quantity' => -$item->quantity_requested,
                'reference_type' => StockTransfer::class,
                'reference_id' => $transfer->id,
                'notes' => $transfer->transfer_number,
                'created_at' => now(),
            ]);
        }

        return true;
    }
}

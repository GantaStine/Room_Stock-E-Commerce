<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Category;
use App\Models\CustomerOrder;
use App\Models\Inventory;
use App\Models\OrderItem;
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
            $request->validate(['q' => ['nullable', 'string', 'max:120']]);
            $branches = Branch::where('is_active', true)->orderBy('name')->get();
            $branchId = $this->selectedBranch($request);
            $inventory = Inventory::with(['branch', 'variant.product'])
                ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
                ->whereHas('variant', fn ($query) => $query
                    ->where('is_active', true)
                    ->whereHas('product'))
                ->when($request->filled('q'), function ($query) use ($request): void {
                    $search = trim((string) $request->input('q'));
                    $query->whereHas('variant', function ($variantQuery) use ($search): void {
                        $variantQuery->where('sku', 'like', '%'.$search.'%')
                            ->orWhere('size', 'like', '%'.$search.'%')
                            ->orWhere('color', 'like', '%'.$search.'%')
                            ->orWhereHas('product', fn ($productQuery) => $productQuery
                                ->where('name', 'like', '%'.$search.'%')
                                ->orWhere('brand', 'like', '%'.$search.'%'));
                    });
                })
                ->orderBy('branch_id')->get();
            $stockProducts = Product::where('is_active', true)
                ->whereHas('variants', fn ($query) => $query->where('is_active', true))
                ->orderBy('name')
                ->get(['id', 'name']);
            $stockBranches = $request->user()->role === 'owner'
                ? $branches
                : $branches->where('id', $branchId)->values();
            $bulkDefaultBranchIds = $branchId ? [(int) $branchId] : $stockBranches->pluck('id')->map(fn ($id) => (int) $id)->all();
            $data += compact('branches', 'branchId', 'inventory', 'stockProducts', 'stockBranches', 'bulkDefaultBranchIds');
            $data['stockSearch'] = trim((string) $request->input('q', ''));
        } elseif ($page === 'orders') {
            $orders = $this->staffOrders($request)->with(['user', 'branch', 'payment', 'items'])
                ->latest()->take(50)->get();
            $data += compact('orders');
        } elseif ($page === 'products') {
            $products = Product::with(['categories', 'variants'])
                ->latest()
                ->paginate(12, ['*'], 'products_page')
                ->withQueryString();
            $categories = Category::withCount('products')->orderBy('name')->get();
            $productCategories = Category::where('is_active', true)->orderBy('name')->get();
            $data += compact('products', 'categories', 'productCategories');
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
        $this->normalizeProductCategoryInput($request);
        $data = $request->validate([
            'category_ids' => ['required', 'array', 'min:1'],
            'category_ids.*' => ['required', 'integer', 'distinct', Rule::exists('categories', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:180'],
            'brand' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0'],
            'sku_prefix' => ['required', 'string', 'max:40', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/'],
            'sizes' => ['required', 'string', 'max:2000'],
            'colors' => ['nullable', 'string', 'max:2000'],
            'variants' => ['required', 'array', 'min:1', 'max:120'],
            'variants.*.size' => ['required', 'string', 'max:50'],
            'variants.*.color' => ['nullable', 'string', 'max:80'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'image' => ['nullable', 'image', 'max:5120'],
            'images' => ['nullable', 'array', 'max:3'],
            'images.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $variantRows = $this->buildVariantRows($data);
        $imageUploads = collect($data['images'] ?? [])->filter()->all();
        if ($imageUploads === [] && isset($data['image'])) {
            $imageUploads = [0 => $data['image']];
        }
        $galleryImages = $this->storeProductGallery($imageUploads);
        $imagePath = $galleryImages[0]['path'] ?? null;
        $categoryIds = array_map('intval', $data['category_ids']);

        DB::transaction(function () use ($data, $imagePath, $galleryImages, $variantRows, $categoryIds): void {
            $product = Product::create([
                'category_id' => $categoryIds[0],
                'name' => $data['name'],
                'slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(5)),
                'brand' => $data['brand'] ?? null,
                'description' => $data['description'] ?? null,
                'price' => $data['price'],
                'image_path' => $imagePath,
                'gallery_images' => $galleryImages ?: null,
            ]);
            $product->categories()->sync($categoryIds);
            $this->createProductVariants($product, $variantRows);
        });

        return back()->withFragment('produk-terkelola')->with('success', 'Produk dan seluruh varian berhasil dibuat. Stok awal setiap cabang adalah nol.');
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

    public function storeVariants(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'sku_prefix' => ['required', 'string', 'max:40', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]*\z/'],
            'sizes' => ['required', 'string', 'max:2000'],
            'colors' => ['nullable', 'string', 'max:2000'],
            'variants' => ['required', 'array', 'min:1', 'max:120'],
            'variants.*.size' => ['required', 'string', 'max:50'],
            'variants.*.color' => ['nullable', 'string', 'max:80'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'price_override' => ['nullable', 'numeric', 'min:0'],
        ]);
        $variantRows = $this->buildVariantRows($data);

        DB::transaction(function () use ($product, $variantRows): void {
            $this->createProductVariants($product, $variantRows);
        });

        return back()->withFragment('produk-'.$product->id)->with('success', 'Seluruh varian berhasil ditambahkan. Stok awal setiap cabang adalah nol.');
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $this->normalizeProductCategoryInput($request);
        $data = $request->validate([
            'category_ids' => ['required', 'array', 'min:1'],
            'category_ids.*' => ['required', 'integer', 'distinct', Rule::exists('categories', 'id')->where('is_active', true)],
            'name' => ['required', 'string', 'max:180'],
            'brand' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0'],
            'is_active' => ['required', 'boolean'],
            'image' => ['nullable', 'image', 'max:5120'],
            'images' => ['nullable', 'array', 'max:3'],
            'images.*' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_gallery' => ['sometimes', 'boolean'],
        ]);
        $categoryIds = array_map('intval', $data['category_ids']);
        $data['category_id'] = $categoryIds[0];
        $imageUploads = collect($data['images'] ?? [])->filter()->all();
        if ($imageUploads === [] && isset($data['image'])) {
            $imageUploads = [0 => $data['image']];
        }
        $galleryImages = $this->storeProductGallery($imageUploads);
        $removeGallery = (bool) ($data['remove_gallery'] ?? false);
        $oldImagePaths = $this->productImagePaths($product);
        unset($data['category_ids'], $data['image'], $data['images'], $data['remove_gallery']);

        if ($galleryImages !== []) {
            $data['image_path'] = $galleryImages[0]['path'];
            $data['gallery_images'] = $galleryImages;
        } elseif ($removeGallery) {
            $data['image_path'] = null;
            $data['gallery_images'] = null;
        }

        DB::transaction(function () use ($product, $data, $categoryIds): void {
            $product->update($data);
            $product->categories()->sync($categoryIds);
        });

        if (($galleryImages !== [] || $removeGallery) && ! $this->deleteUnreferencedProductImages($oldImagePaths)) {
            return back()->withFragment('produk-'.$product->id)->with(
                'error',
                'Informasi produk tersimpan, tetapi sebagian foto lama gagal dihapus dari penyimpanan.'
            );
        }

        return back()->withFragment('produk-'.$product->id)->with('success', 'Informasi produk diperbarui.');
    }

    public function deleteProduct(Product $product): RedirectResponse
    {
        $variantIds = $product->variants()->select('id');
        $hasProtectedRecords = OrderItem::whereIn('product_variant_id', $variantIds)->exists()
            || StockMovement::whereIn('product_variant_id', $variantIds)->exists()
            || StockTransferItem::whereIn('product_variant_id', $variantIds)->exists()
            || Inventory::whereIn('product_variant_id', $variantIds)
                ->where(function ($query): void {
                    $query->where('qty_on_hand', '>', 0)
                        ->orWhere('qty_reserved', '>', 0)
                        ->orWhere('qty_transit', '>', 0);
                })
                ->exists();

        if ($hasProtectedRecords) {
            $product->update(['is_active' => false]);
            $product->delete();

            return back()->withFragment('produk-terkelola')->with(
                'success',
                'Produk memiliki stok atau riwayat transaksi, jadi produk diarsipkan agar catatan lama tetap aman.'
            );
        }

        $imagePaths = $this->productImagePaths($product);
        DB::transaction(function () use ($product): void {
            $product->forceDelete();
        });

        if (! $this->deleteUnreferencedProductImages($imagePaths)) {
            return back()->withFragment('produk-terkelola')->with(
                'error',
                'Produk berhasil dihapus, tetapi sebagian foto produknya gagal dihapus dari penyimpanan.'
            );
        }

        return back()->withFragment('produk-terkelola')->with('success', 'Produk dan seluruh SKU tanpa riwayat berhasil dihapus.');
    }

    public function deleteVariant(ProductVariant $variant): RedirectResponse
    {
        $hasProtectedRecords = OrderItem::where('product_variant_id', $variant->id)->exists()
            || StockMovement::where('product_variant_id', $variant->id)->exists()
            || StockTransferItem::where('product_variant_id', $variant->id)->exists()
            || $variant->inventories()
                ->where(function ($query): void {
                    $query->where('qty_on_hand', '>', 0)
                        ->orWhere('qty_reserved', '>', 0)
                        ->orWhere('qty_transit', '>', 0);
                })
                ->exists();

        if ($hasProtectedRecords) {
            $variant->update(['is_active' => false]);

            return back()->withFragment('sku-'.$variant->id)->with(
                'success',
                'SKU memiliki stok atau riwayat, jadi SKU dinonaktifkan agar catatan lama tetap aman.'
            );
        }

        $productId = $variant->product_id;
        $variant->delete();

        return back()->withFragment('produk-'.$productId)->with('success', 'SKU berhasil dihapus.');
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
        if (Product::withTrashed()
            ->where('category_id', $category->id)
            ->orWhereHas('categories', fn ($query) => $query->whereKey($category->id))
            ->exists()) {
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

    public function adjustStockBulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'adjustments' => ['required', 'array', 'min:1'],
            'adjustments.*' => ['required', 'array:inventory_id,quantity,notes'],
            'adjustments.*.inventory_id' => ['required', 'integer', 'distinct', 'exists:inventories,id'],
            'adjustments.*.quantity' => ['nullable', 'integer', 'not_in:0', 'between:-10000,10000'],
            'adjustments.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $adjustments = [];
        foreach ($data['adjustments'] as $index => $adjustment) {
            $quantity = $adjustment['quantity'] ?? null;
            $notes = $adjustment['notes'] ?? null;

            if ($quantity === null && blank($notes)) {
                continue;
            }

            if ($quantity === null) {
                throw ValidationException::withMessages([
                    "adjustments.{$index}.quantity" => 'Isi jumlah perubahan stok sebelum menambahkan alasan.',
                ]);
            }

            $adjustments[] = [
                'index' => $index,
                'inventory_id' => (int) $adjustment['inventory_id'],
                'quantity' => (int) $quantity,
                'notes' => $notes,
            ];
        }

        if ($adjustments === []) {
            throw ValidationException::withMessages([
                'adjustments' => 'Isi setidaknya satu perubahan stok sebelum menyimpan.',
            ]);
        }

        DB::transaction(function () use ($request, $adjustments): void {
            foreach ($adjustments as $adjustment) {
                $inventory = Inventory::with(['variant.product'])
                    ->whereKey($adjustment['inventory_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
                $this->authorizeBranch($request, (int) $inventory->branch_id);

                if (! $inventory->variant->is_active || ! $inventory->variant->product) {
                    throw ValidationException::withMessages([
                        "adjustments.{$adjustment['index']}.inventory_id" => 'SKU yang diarsipkan tidak dapat disesuaikan.',
                    ]);
                }

                $newOnHand = $inventory->qty_on_hand + $adjustment['quantity'];
                if ($newOnHand < $inventory->qty_reserved) {
                    throw ValidationException::withMessages([
                        "adjustments.{$adjustment['index']}.quantity" => 'Stok tersedia tidak cukup untuk penyesuaian ini.',
                    ]);
                }

                $inventory->update(['qty_on_hand' => $newOnHand]);
                StockMovement::create([
                    'branch_id' => $inventory->branch_id,
                    'product_variant_id' => $inventory->product_variant_id,
                    'user_id' => $request->user()->id,
                    'type' => 'adjustment',
                    'quantity' => $adjustment['quantity'],
                    'notes' => $adjustment['notes'] ?: null,
                    'created_at' => now(),
                ]);
            }
        });

        return back()->with(
            'success',
            count($adjustments).' penyesuaian stok berhasil disimpan dan dicatat pada riwayat.'
        );
    }

    public function distributeStock(Request $request): RedirectResponse
    {
        $productIdRules = $request->input('product_id') === 'all'
            ? ['required', Rule::in(['all'])]
            : ['required', 'integer', 'exists:products,id'];
        $data = $request->validate([
            'product_id' => $productIdRules,
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => ['required', 'integer', 'distinct', Rule::exists('branches', 'id')->where('is_active', true)],
            'total_quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);
        $allProducts = $data['product_id'] === 'all';
        $branchIds = array_map('intval', $data['branch_ids']);
        $totalQuantity = (int) $data['total_quantity'];

        $distributedCount = DB::transaction(function () use ($request, $data, $allProducts, $branchIds, $totalQuantity): int {
            $products = Product::where('is_active', true)
                ->when(! $allProducts, fn ($query) => $query->whereKey((int) $data['product_id']))
                ->whereHas('variants', fn ($query) => $query->where('is_active', true))
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            if ($products->isEmpty()) {
                throw ValidationException::withMessages([
                    'product_id' => $allProducts
                        ? 'Belum ada produk aktif dengan varian aktif untuk menerima stok.'
                        : 'Produk ini tidak memiliki ukuran atau warna aktif untuk menerima stok.',
                ]);
            }

            $variants = ProductVariant::whereIn('product_id', $products->modelKeys())
                ->where('is_active', true)
                ->orderBy('product_id')
                ->orderBy('sku')
                ->lockForUpdate()
                ->get();

            if ($variants->isEmpty()) {
                throw ValidationException::withMessages([
                    'product_id' => 'Tidak ada ukuran atau warna aktif untuk menerima stok.',
                ]);
            }

            foreach ($branchIds as $branchId) {
                $this->authorizeBranch($request, $branchId);
            }

            $inventories = Inventory::whereIn('branch_id', $branchIds)
                ->whereIn('product_variant_id', $variants->modelKeys())
                ->orderBy('branch_id')
                ->orderBy('product_variant_id')
                ->lockForUpdate()
                ->get();
            $expectedInventoryCount = count($branchIds) * $variants->count();

            if ($inventories->count() !== $expectedInventoryCount) {
                throw ValidationException::withMessages([
                    'product_id' => 'Data stok belum tersedia untuk semua ukuran dan cabang yang dipilih. Periksa stok produk terlebih dahulu.',
                ]);
            }

            $quantityPerRow = intdiv($totalQuantity, $inventories->count());
            $remainder = $totalQuantity % $inventories->count();
            if ($quantityPerRow + ($remainder > 0 ? 1 : 0) > 10000) {
                throw ValidationException::withMessages([
                    'total_quantity' => 'Jumlah yang diterima setiap ukuran tidak boleh lebih dari 10.000 unit.',
                ]);
            }

            $movementNotes = filled($data['notes'] ?? null)
                ? $data['notes']
                : ($allProducts
                    ? "Penambahan stok massal semua produk: {$totalQuantity} unit total."
                    : "Penambahan stok massal: {$totalQuantity} unit total.");
            $distributedCount = 0;

            foreach ($inventories as $index => $inventory) {
                $quantity = $quantityPerRow + ($index < $remainder ? 1 : 0);
                if ($quantity === 0) {
                    continue;
                }

                $inventory->update(['qty_on_hand' => $inventory->qty_on_hand + $quantity]);
                StockMovement::create([
                    'branch_id' => $inventory->branch_id,
                    'product_variant_id' => $inventory->product_variant_id,
                    'user_id' => $request->user()->id,
                    'type' => 'adjustment',
                    'quantity' => $quantity,
                    'notes' => $movementNotes,
                    'created_at' => now(),
                ]);
                $distributedCount++;
            }

            return $distributedCount;
        });

        return back()->with(
            'success',
            "{$totalQuantity} unit stok berhasil dibagi ke {$distributedCount} kombinasi ukuran/warna dan cabang".($allProducts ? ' untuk semua produk aktif.' : '.')
        );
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

    public function paymentProof(Request $request, Payment $payment): BinaryFileResponse
    {
        $this->authorizeBranch($request, $payment->order()->value('branch_id'));
        abort_unless($payment->proof_path && Storage::disk('local')->exists($payment->proof_path), 404);

        $response = response()->file(Storage::disk('local')->path($payment->proof_path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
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

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array{sku: string, size: string, color: ?string, cost_price: numeric-string|int|float, price_override: numeric-string|int|float|null}>
     */
    private function buildVariantRows(array $data): array
    {
        $sizes = $this->splitVariantOptions((string) $data['sizes'], 'sizes');
        $colors = $this->splitVariantOptions((string) ($data['colors'] ?? ''), 'colors', true);
        $colorsForMatrix = $colors === [] ? [''] : $colors;

        if (count($sizes) * count($colorsForMatrix) > 120) {
            throw ValidationException::withMessages([
                'sizes' => 'Maksimal 120 kombinasi dalam satu kali penyimpanan. Tambahkan sisanya melalui form varian produk.',
            ]);
        }

        $allowedCombinations = [];
        foreach ($sizes as $size) {
            foreach ($colorsForMatrix as $color) {
                $allowedCombinations[Str::lower($size.'|'.$color)] = true;
            }
        }

        $prefix = Str::upper(trim((string) $data['sku_prefix']));
        $seenCombinations = [];
        $rows = [];
        foreach ($data['variants'] as $variant) {
            $size = trim((string) $variant['size']);
            $color = trim((string) ($variant['color'] ?? ''));
            $combination = Str::lower($size.'|'.$color);

            if (! isset($allowedCombinations[$combination]) || isset($seenCombinations[$combination])) {
                throw ValidationException::withMessages([
                    'variants' => 'Kombinasi ukuran dan warna tidak valid atau terduplikat. Perbarui pilihan varian lalu coba lagi.',
                ]);
            }
            $seenCombinations[$combination] = true;

            $segments = [$prefix, Str::upper(Str::slug($size))];
            if ($color !== '') {
                $segments[] = Str::upper(Str::slug($color));
            }
            $sku = implode('-', $segments);

            if (mb_strlen($sku) > 80) {
                throw ValidationException::withMessages([
                    'sku_prefix' => 'SKU gabungan terlalu panjang. Gunakan kode dasar produk yang lebih singkat.',
                ]);
            }

            $rows[] = [
                'sku' => $sku,
                'size' => $size,
                'color' => $color !== '' ? $color : null,
                'cost_price' => $data['cost_price'],
                'price_override' => $data['price_override'] ?? null,
            ];
        }

        $skus = array_column($rows, 'sku');
        if (ProductVariant::whereIn('sku', $skus)->exists()) {
            throw ValidationException::withMessages([
                'sku_prefix' => 'Ada SKU yang sudah digunakan. Ubah kode dasar atau periksa varian yang dipilih.',
            ]);
        }

        return $rows;
    }

    private function normalizeProductCategoryInput(Request $request): void
    {
        if (! array_key_exists('category_ids', $request->all()) && $request->filled('category_id')) {
            $request->merge(['category_ids' => [$request->input('category_id')]]);
        }
    }

    private function storeProductGallery(array $uploads): array
    {
        return collect($uploads)->map(function ($upload): array {
            if (! $upload) {
                return [];
            }

            return ['path' => $upload->store('products', 'public')];
        })->filter()->values()->all();
    }

    private function productImagePaths(Product $product): array
    {
        $galleryPaths = collect($product->gallery_images ?? [])->map(
            fn ($image) => is_string($image) ? $image : (is_array($image) ? ($image['path'] ?? null) : null)
        );

        return collect([$product->image_path])
            ->merge($galleryPaths)
            ->filter(fn ($path): bool => is_string($path) && $path !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function deleteUnreferencedProductImages(array $imagePaths): bool
    {
        $referencedPaths = Product::withTrashed()->get(['image_path', 'gallery_images'])
            ->flatMap(function (Product $product): array {
                $galleryPaths = collect($product->gallery_images ?? [])->map(
                    fn ($image) => is_string($image) ? $image : (is_array($image) ? ($image['path'] ?? null) : null)
                )->all();

                return array_merge([$product->image_path], $galleryPaths);
            })
            ->filter()
            ->unique()
            ->all();

        foreach (array_unique($imagePaths) as $path) {
            if (str_starts_with($path, 'catalog/') || in_array($path, $referencedPaths, true)) {
                continue;
            }

            if (Storage::disk('public')->exists($path) && ! Storage::disk('public')->delete($path)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, string>
     */
    private function splitVariantOptions(string $value, string $field, bool $nullable = false): array
    {
        $options = array_values(array_filter(
            array_map('trim', explode(',', $value)),
            static fn (string $option): bool => $option !== ''
        ));

        if ($options === [] && $nullable) {
            return [];
        }

        if ($options === []) {
            throw ValidationException::withMessages([
                $field => 'Pilih setidaknya satu ukuran.',
            ]);
        }

        $normalized = array_map(Str::lower(...), $options);
        if (count(array_unique($normalized)) !== count($options)) {
            throw ValidationException::withMessages([
                $field => 'Hapus pilihan ukuran atau warna yang duplikat.',
            ]);
        }

        return $options;
    }

    /**
     * @param  array<int, array{sku: string, size: string, color: ?string, cost_price: numeric-string|int|float, price_override: numeric-string|int|float|null}>  $variantRows
     */
    private function createProductVariants(Product $product, array $variantRows): void
    {
        $branches = Branch::all();
        foreach ($variantRows as $variantRow) {
            $variant = $product->variants()->create($variantRow);
            foreach ($branches as $branch) {
                Inventory::create([
                    'branch_id' => $branch->id,
                    'product_variant_id' => $variant->id,
                ]);
            }
        }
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

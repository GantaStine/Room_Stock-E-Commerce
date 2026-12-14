<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\CustomerOrder;
use App\Models\Inventory;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Notifications\VerifyCustomerEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_features_open_as_separate_pages(): void
    {
        Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'page-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Dashboard operasional')
            ->assertDontSee('Stok per cabang')
            ->assertDontSee('Tambah produk');

        $this->get(route('admin.stock.index'))
            ->assertOk()
            ->assertSee('Stok per cabang')
            ->assertDontSee('Tambah produk')
            ->assertDontSee('Pesanan terbaru');

        $this->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Produk & SKU')
            ->assertSee('Tambah produk')
            ->assertSee('id="produk-terkelola"', false)
            ->assertDontSee('Mutasi stok antar cabang');
        $this->get(route('admin.orders.index'))->assertOk()->assertSee('Pesanan terbaru & verifikasi pembayaran', false);
        $this->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Tambah kategori')
            ->assertSee('admin-category-layout', false);
        $this->get(route('admin.branches.payment.index'))
            ->assertOk()
            ->assertSee('Rekening & QRIS setiap cabang', false)
            ->assertSee('name="payment_bank_name"', false)
            ->assertSee('Nama bank')
            ->assertDontSee('Nama bank (opsional)')
            ->assertSee('Pilih bank');
        $this->get(route('admin.shipping.index'))->assertOk()->assertSee('Tarif kurir & lokasi toko', false);
        $this->get(route('admin.transfers.index'))->assertOk()->assertSee('Ajukan mutasi');
        $this->get(route('admin.vouchers.index'))->assertOk()->assertSee('Buat voucher baru');

        $this->get(route('admin.customers.index'))
            ->assertOk()
            ->assertSee('Kelola akses akun pelanggan.')
            ->assertSee('Pelanggan');
    }

    public function test_product_form_supports_size_profiles_and_branch_stock_search(): void
    {
        Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'product-form-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Pakaian — XS sampai XXL')
            ->assertSee('Sepatu — nomor')
            ->assertSee('Aksesori — All Size')
            ->assertSee('SKU dibuat otomatis')
            ->assertSee('name="category_ids[]"', false)
            ->assertSee('pilih satu atau lebih');

        $this->get(route('admin.stock.index'))
            ->assertOk()
            ->assertSee('name="q"', false)
            ->assertSee('Cari berdasarkan produk, merek, SKU, ukuran, atau warna');
    }

    public function test_owner_can_create_product_with_generated_size_and_color_skus(): void
    {
        Storage::fake('public');
        $handil = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $arizona = Branch::create(['code' => 'ARIZONA', 'name' => 'Arizona', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Olahraga', 'slug' => 'olahraga']);
        $womenCategory = Category::create(['name' => 'Wanita', 'slug' => 'wanita']);
        $accessoriesCategory = Category::create(['name' => 'Aksesoris', 'slug' => 'aksesoris']);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'bulk-product-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);
        $variants = [];
        foreach (['42', '43'] as $size) {
            foreach (['Hitam', 'Biru'] as $color) {
                $variants[] = ['size' => $size, 'color' => $color];
            }
        }
        $imageContent = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r4UAAAAASUVORK5CYII=');

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.products.index'))
            ->post(route('admin.products.store'), [
                'name' => 'Classic Runner',
                'category_ids' => [$category->id, $womenCategory->id],
                'brand' => 'Vans',
                'price' => 250000,
                'sku_prefix' => 'VANS-01',
                'sizes' => '42, 43',
                'colors' => 'Hitam, Biru',
                'variants' => $variants,
                'cost_price' => 150000,
                'images' => [
                    0 => UploadedFile::fake()->createWithContent('classic-runner-black.png', $imageContent),
                    1 => UploadedFile::fake()->createWithContent('classic-runner-blue.png', $imageContent),
                ],
            ])
            ->assertRedirect(route('admin.products.index').'#produk-terkelola')
            ->assertSessionHasNoErrors();

        $product = Product::where('name', 'Classic Runner')->firstOrFail();
        $this->assertSame(
            [$category->id, $womenCategory->id],
            $product->categories()->orderBy('categories.id')->pluck('categories.id')->all()
        );
        $this->assertSame($category->id, $product->category_id);
        $this->assertCount(2, $product->gallery_images);
        foreach ($product->gallery_images as $image) {
            $this->assertArrayHasKey('path', $image);
            Storage::disk('public')->assertExists($image['path']);
        }
        $this->assertDatabaseCount('product_variants', 4);
        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'sku' => 'VANS-01-42-HITAM',
            'size' => '42',
            'color' => 'Hitam',
            'cost_price' => 150000,
        ]);
        $this->assertDatabaseCount('inventories', 8);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $handil->id,
            'qty_on_hand' => 0,
        ]);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $arizona->id,
            'qty_on_hand' => 0,
        ]);

        $this->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('Foto 1')
            ->assertSee('Hapus semua foto produk tersimpan');
        $this->get(route('store.product', $product->slug))
            ->assertOk()
            ->assertSee('css/roomstock.css?v=', false)
            ->assertSee('Pilih ukuran')
            ->assertSee('data-gallery-next', false)
            ->assertSee('id="product-color"', false)
            ->assertDontSee('data-gallery-color', false)
            ->assertDontSee('data-product-color-option', false);
        $this->get(route('store.catalog'))
            ->assertOk()
            ->assertSee('Classic Runner')
            ->assertDontSee('42 · Hitam')
            ->assertSee('name="categories[]"', false);

        $this->from(route('admin.products.index'))
            ->patch(route('admin.products.update', $product), [
            'category_ids' => [$womenCategory->id, $accessoriesCategory->id],
            'name' => $product->name,
            'price' => $product->price,
            'is_active' => true,
            ])->assertRedirect(route('admin.products.index').'#produk-'.$product->id)
            ->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertSame(
            [$womenCategory->id, $accessoriesCategory->id],
            $product->categories()->orderBy('categories.id')->pluck('categories.id')->all()
        );
        $this->assertSame($womenCategory->id, $product->category_id);
        $this->from(route('admin.categories.index'))
            ->delete(route('admin.categories.destroy', $accessoriesCategory))
            ->assertSessionHas('error');
        $this->assertModelExists($accessoriesCategory);
    }

    public function test_bulk_variant_creation_rejects_existing_skus_without_partial_saves(): void
    {
        Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Classic Tee',
            'slug' => 'classic-tee-bulk-variants',
            'brand' => 'Roomstock',
            'price' => 150000,
        ]);
        ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'TEE-01-M-HITAM',
            'size' => 'M',
            'color' => 'Hitam',
            'cost_price' => 80000,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'bulk-variant-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.products.index'))
            ->post(route('admin.products.variants.bulk-store', $product), [
                'sku_prefix' => 'TEE-01',
                'sizes' => 'M, L',
                'colors' => 'Hitam',
                'variants' => [
                    ['size' => 'M', 'color' => 'Hitam'],
                    ['size' => 'L', 'color' => 'Hitam'],
                ],
                'cost_price' => 80000,
            ])
            ->assertRedirect(route('admin.products.index'))
            ->assertSessionHasErrors('sku_prefix');

        $this->assertDatabaseCount('product_variants', 1);
        $this->assertDatabaseCount('inventories', 0);
    }

    public function test_stock_search_filters_by_sku_and_selected_branch(): void
    {
        $handil = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $arizona = Branch::create(['code' => 'ARIZONA', 'name' => 'Arizona', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Olahraga', 'slug' => 'olahraga']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Classic Runner',
            'slug' => 'classic-runner-stock-search',
            'brand' => 'Vans',
            'price' => 250000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'VANS-01-42-BIRU',
            'size' => '42',
            'color' => 'Biru',
            'cost_price' => 150000,
        ]);
        foreach ([$handil, $arizona] as $branch) {
            Inventory::create([
                'branch_id' => $branch->id,
                'product_variant_id' => $variant->id,
                'qty_on_hand' => 3,
            ]);
        }
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'stock-search-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.stock.index', ['q' => 'VANS-01-42', 'branch_id' => $handil->id]))
            ->assertOk()
            ->assertSee('VANS-01-42-BIRU')
            ->assertSee('Biru')
            ->assertSee('Handil')
            ->assertDontSee('<td>Arizona</td>', false);
    }

    public function test_owner_can_permanently_delete_a_product_without_stock_or_history(): void
    {
        Storage::fake('public');
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Aksesoris', 'slug' => 'aksesoris']);
        $imagePath = 'products/unused-product.jpg';
        Storage::disk('public')->put($imagePath, 'image');
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Unused Product',
            'slug' => 'unused-product-delete-test',
            'price' => 10000,
            'image_path' => $imagePath,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'UNUSED-PRODUCT-OS',
            'size' => 'All Size',
            'cost_price' => 5000,
        ]);
        Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'product-delete-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.products.index'))
            ->delete(route('admin.products.destroy', $product))
            ->assertRedirect(route('admin.products.index').'#produk-terkelola');

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('product_variants', ['id' => $variant->id]);
        $this->assertDatabaseMissing('inventories', ['product_variant_id' => $variant->id]);
        Storage::disk('public')->assertMissing($imagePath);
    }

    public function test_owner_can_permanently_delete_a_sku_without_stock_or_history(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Aksesoris', 'slug' => 'aksesoris']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Unused Accessory',
            'slug' => 'unused-accessory-sku-delete-test',
            'price' => 10000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'UNUSED-ACCESSORY-OS',
            'size' => 'All Size',
            'cost_price' => 5000,
        ]);
        Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'sku-delete-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.products.index'))
            ->delete(route('admin.variants.destroy', $variant))
            ->assertRedirect(route('admin.products.index').'#produk-'.$product->id)
            ->assertSessionHas('success', 'SKU berhasil dihapus.');

        $this->assertDatabaseMissing('product_variants', ['id' => $variant->id]);
        $this->assertDatabaseMissing('inventories', ['product_variant_id' => $variant->id]);
    }

    public function test_delete_requests_preserve_sku_and_product_with_existing_stock(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Olahraga', 'slug' => 'olahraga']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Stocked Runner',
            'slug' => 'stocked-runner-delete-test',
            'price' => 100000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'STOCKED-RUNNER-42',
            'size' => '42',
            'cost_price' => 60000,
        ]);
        Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 2,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'stocked-delete-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.products.index'))
            ->delete(route('admin.variants.destroy', $variant))
            ->assertRedirect(route('admin.products.index').'#sku-'.$variant->id)
            ->assertSessionHas('success', 'SKU memiliki stok atau riwayat, jadi SKU dinonaktifkan agar catatan lama tetap aman.');

        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'is_active' => false,
        ]);
        $this->get(route('admin.stock.index'))
            ->assertOk()
            ->assertDontSee($variant->sku);

        $this->from(route('admin.products.index'))
            ->delete(route('admin.products.destroy', $product))
            ->assertRedirect()
            ->assertSessionHas('success', 'Produk memiliki stok atau riwayat transaksi, jadi produk diarsipkan agar catatan lama tetap aman.');

        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertDatabaseHas('inventories', [
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 2,
        ]);
        $this->get(route('admin.stock.index'))
            ->assertOk()
            ->assertDontSee($variant->sku);
    }

    public function test_admin_order_list_shows_product_names_skus_and_variant_details(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Roomstock Heritage Tee',
            'slug' => 'roomstock-heritage-tee-admin-order',
            'price' => 169000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-ORDER-ITEM-001',
            'size' => 'M',
            'color' => 'Hitam',
            'cost_price' => 90000,
        ]);
        $customer = User::create([
            'name' => 'Roomstock Customer',
            'email' => 'admin-order-customer@example.com',
            'password' => 'password-long',
        ]);
        $order = CustomerOrder::create([
            'order_number' => 'RS-ADMIN-ORDER-001',
            'user_id' => $customer->id,
            'branch_id' => $branch->id,
            'status' => 'awaiting_payment',
            'fulfillment_method' => 'pickup',
            'recipient_name' => $customer->name,
            'recipient_phone' => '08123456789',
            'subtotal' => 338000,
            'shipping_fee' => 0,
            'discount_amount' => 0,
            'total' => 338000,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Roomstock Heritage Tee',
            'sku' => 'RS-ORDER-ITEM-001',
            'size' => 'M',
            'color' => 'Hitam',
            'quantity' => 2,
            'unit_price' => 169000,
            'unit_cost' => 90000,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'admin-order-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Produk & SKU', false)
            ->assertSee('Roomstock Heritage Tee')
            ->assertSee('RS-ORDER-ITEM-001')
            ->assertSee('Hitam')
            ->assertSee('2 pcs');
    }

    public function test_dashboard_profit_uses_completed_order_totals_for_selected_branch(): void
    {
        $selectedBranch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $otherBranch = Branch::create(['code' => 'ARIZONA', 'name' => 'Arizona', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Roomstock Tee',
            'slug' => 'roomstock-tee-profit-test',
            'price' => 100000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-MNS-PROFIT-001',
            'cost_price' => 30000,
        ]);
        $customer = User::create([
            'name' => 'Roomstock Customer',
            'email' => 'dashboard-customer@example.com',
            'password' => 'password-long',
            'role' => 'customer',
        ]);

        foreach ([
            [
                'branch' => $selectedBranch,
                'order_number' => 'RS-PROFIT-001',
                'subtotal' => 150000,
                'discount_amount' => 20000,
                'total' => 130000,
                'unit_cost' => 30000,
            ],
            [
                'branch' => $otherBranch,
                'order_number' => 'RS-PROFIT-002',
                'subtotal' => 300000,
                'discount_amount' => 10000,
                'total' => 290000,
                'unit_cost' => 50000,
            ],
        ] as $orderData) {
            $order = CustomerOrder::create([
                'order_number' => $orderData['order_number'],
                'user_id' => $customer->id,
                'branch_id' => $orderData['branch']->id,
                'status' => 'completed',
                'fulfillment_method' => 'pickup',
                'recipient_name' => $customer->name,
                'recipient_phone' => '08123456789',
                'subtotal' => $orderData['subtotal'],
                'shipping_fee' => 0,
                'discount_amount' => $orderData['discount_amount'],
                'total' => $orderData['total'],
            ]);
            OrderItem::create([
                'order_id' => $order->id,
                'product_variant_id' => $variant->id,
                'product_name' => $product->name,
                'sku' => $variant->sku,
                'quantity' => 2,
                'unit_price' => 75000,
                'unit_cost' => $orderData['unit_cost'],
            ]);
        }

        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'dashboard-profit-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.dashboard', ['branch_id' => $selectedBranch->id]))
            ->assertOk()
            ->assertSee('Estimasi laba pesanan selesai')
            ->assertSee('Rp 70.000')
            ->assertDontSee('Rp 190.000');
    }

    public function test_stock_adjustment_rejects_shortfall_with_a_notice_and_allows_optional_notes(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Aksesoris', 'slug' => 'aksesoris']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Crossbody Bag',
            'slug' => 'crossbody-bag-stock-test',
            'price' => 100000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-ACC-STOCK-001',
            'cost_price' => 50000,
        ]);
        Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 6,
        ]);
        $staff = User::create([
            'name' => 'Admin Handil',
            'email' => 'stock-staff@example.com',
            'password' => 'password-long',
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($staff)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.stock.index'))
            ->post(route('admin.inventory.adjust', $variant), [
                'branch_id' => $branch->id,
                'quantity' => -7,
            ])
            ->assertRedirect(route('admin.stock.index'))
            ->assertSessionHas('error', 'Stok tersedia tidak cukup untuk penyesuaian.');

        $this->get(route('admin.stock.index'))
            ->assertOk()
            ->assertSee('Stok tersedia tidak cukup untuk penyesuaian.');

        $this->assertDatabaseHas('inventories', [
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 6,
        ]);
        $this->assertDatabaseCount('stock_movements', 0);

        $this->from(route('admin.stock.index'))
            ->post(route('admin.inventory.adjust', $variant), [
                'branch_id' => $branch->id,
                'quantity' => -2,
            ])
            ->assertRedirect(route('admin.stock.index'))
            ->assertSessionHas('success', 'Stok berhasil disesuaikan dan tercatat pada riwayat.');

        $this->assertDatabaseHas('inventories', [
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 4,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'quantity' => -2,
            'notes' => null,
        ]);
    }

    public function test_owner_can_save_multiple_stock_adjustments_and_reasons_together(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Sepatu', 'slug' => 'sepatu']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Bulk Stock Runner',
            'slug' => 'bulk-stock-runner-test',
            'price' => 100000,
        ]);
        $firstVariant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BULK-STOCK-41',
            'size' => '41',
            'cost_price' => 50000,
        ]);
        $secondVariant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BULK-STOCK-42',
            'size' => '42',
            'cost_price' => 50000,
        ]);
        $firstInventory = Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $firstVariant->id,
            'qty_on_hand' => 6,
            'qty_reserved' => 1,
        ]);
        $secondInventory = Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $secondVariant->id,
            'qty_on_hand' => 0,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'bulk-stock-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.stock.index'))
            ->assertOk()
            ->assertSee(route('admin.inventory.bulk-adjust'), false)
            ->assertSee('Simpan semua penyesuaian')
            ->assertSee('adjustments[0][quantity]', false)
            ->assertSee('adjustments[1][quantity]', false);

        $this->from(route('admin.stock.index'))
            ->post(route('admin.inventory.bulk-adjust'), [
                'adjustments' => [
                    [
                        'inventory_id' => $firstInventory->id,
                        'quantity' => -2,
                        'notes' => 'Koreksi hitung fisik',
                    ],
                    [
                        'inventory_id' => $secondInventory->id,
                        'quantity' => 5,
                        'notes' => 'Stok masuk',
                    ],
                ],
            ])
            ->assertRedirect(route('admin.stock.index'))
            ->assertSessionHas('success', '2 penyesuaian stok berhasil disimpan dan dicatat pada riwayat.');

        $this->assertDatabaseHas('inventories', [
            'id' => $firstInventory->id,
            'qty_on_hand' => 4,
        ]);
        $this->assertDatabaseHas('inventories', [
            'id' => $secondInventory->id,
            'qty_on_hand' => 5,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $firstVariant->id,
            'quantity' => -2,
            'notes' => 'Koreksi hitung fisik',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_variant_id' => $secondVariant->id,
            'quantity' => 5,
            'notes' => 'Stok masuk',
        ]);
    }

    public function test_owner_can_distribute_a_total_stock_quantity_across_variants_and_branches(): void
    {
        $handil = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $arizona = Branch::create(['code' => 'ARIZONA', 'name' => 'Arizona', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Sepatu', 'slug' => 'sepatu']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Distributed Stock Runner',
            'slug' => 'distributed-stock-runner-test',
            'price' => 100000,
        ]);
        $firstVariant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'DISTRIBUTED-STOCK-41',
            'size' => '41',
            'cost_price' => 50000,
        ]);
        $secondVariant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'DISTRIBUTED-STOCK-42',
            'size' => '42',
            'cost_price' => 50000,
        ]);
        foreach ([$handil, $arizona] as $branch) {
            foreach ([$firstVariant, $secondVariant] as $variant) {
                Inventory::create([
                    'branch_id' => $branch->id,
                    'product_variant_id' => $variant->id,
                ]);
            }
        }
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'distributed-stock-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.stock.index'))
            ->assertOk()
            ->assertSee(route('admin.inventory.distribute'), false)
            ->assertSee('name="total_quantity"', false)
            ->assertSee('name="branch_ids[]"', false)
            ->assertSee('Semua produk aktif')
            ->assertSee('adjustments[0][quantity]', false)
            ->assertSee('Simpan semua penyesuaian');

        $this->from(route('admin.stock.index'))
            ->post(route('admin.inventory.distribute'), [
                'product_id' => $product->id,
                'branch_ids' => [$handil->id, $arizona->id],
                'total_quantity' => 11,
                'notes' => 'Penerimaan barang',
            ])
            ->assertRedirect(route('admin.stock.index'))
            ->assertSessionHas('success', '11 unit stok berhasil dibagi ke 4 kombinasi ukuran/warna dan cabang.');

        $this->assertSame([3, 3, 3, 2], StockMovement::orderBy('branch_id')
            ->orderBy('product_variant_id')
            ->pluck('quantity')
            ->all());
        $this->assertSame(11, (int) StockMovement::sum('quantity'));
        $this->assertDatabaseCount('inventories', 4);
    }

    public function test_owner_can_distribute_one_grand_total_across_all_active_products(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $firstProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'First Bulk Product',
            'slug' => 'first-bulk-product-test',
            'price' => 100000,
        ]);
        $secondProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'Second Bulk Product',
            'slug' => 'second-bulk-product-test',
            'price' => 100000,
        ]);
        $inactiveProduct = Product::create([
            'category_id' => $category->id,
            'name' => 'Inactive Bulk Product',
            'slug' => 'inactive-bulk-product-test',
            'price' => 100000,
            'is_active' => false,
        ]);
        $variants = [];
        foreach ([
            [$firstProduct, 'ALL-PRODUCT-FIRST'],
            [$secondProduct, 'ALL-PRODUCT-SECOND'],
            [$inactiveProduct, 'ALL-PRODUCT-INACTIVE'],
        ] as [$product, $sku]) {
            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'sku' => $sku,
                'size' => 'All Size',
                'cost_price' => 50000,
            ]);
            Inventory::create([
                'branch_id' => $branch->id,
                'product_variant_id' => $variant->id,
            ]);
            $variants[$sku] = $variant;
        }
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'all-products-stock-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.stock.index'))
            ->post(route('admin.inventory.distribute'), [
                'product_id' => 'all',
                'branch_ids' => [$branch->id],
                'total_quantity' => 3,
            ])
            ->assertRedirect(route('admin.stock.index'))
            ->assertSessionHas('success', '3 unit stok berhasil dibagi ke 2 kombinasi ukuran/warna dan cabang untuk semua produk aktif.');

        $this->assertSame([2, 1], StockMovement::orderBy('product_variant_id')->pluck('quantity')->all());
        $this->assertSame(3, (int) StockMovement::sum('quantity'));
        $this->assertDatabaseHas('inventories', [
            'product_variant_id' => $variants['ALL-PRODUCT-FIRST']->id,
            'qty_on_hand' => 2,
        ]);
        $this->assertDatabaseHas('inventories', [
            'product_variant_id' => $variants['ALL-PRODUCT-SECOND']->id,
            'qty_on_hand' => 1,
        ]);
        $this->assertDatabaseHas('inventories', [
            'product_variant_id' => $variants['ALL-PRODUCT-INACTIVE']->id,
            'qty_on_hand' => 0,
        ]);
    }

    public function test_bulk_stock_adjustments_roll_back_all_rows_if_one_would_underflow_reserved_stock(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Sepatu', 'slug' => 'sepatu']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Atomic Stock Runner',
            'slug' => 'atomic-stock-runner-test',
            'price' => 100000,
        ]);
        $firstVariant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'ATOMIC-STOCK-41',
            'size' => '41',
            'cost_price' => 50000,
        ]);
        $secondVariant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'ATOMIC-STOCK-42',
            'size' => '42',
            'cost_price' => 50000,
        ]);
        $firstInventory = Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $firstVariant->id,
            'qty_on_hand' => 6,
        ]);
        $secondInventory = Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $secondVariant->id,
            'qty_on_hand' => 3,
            'qty_reserved' => 3,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'atomic-stock-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.stock.index'))
            ->post(route('admin.inventory.bulk-adjust'), [
                'adjustments' => [
                    ['inventory_id' => $firstInventory->id, 'quantity' => 2],
                    ['inventory_id' => $secondInventory->id, 'quantity' => -1],
                ],
            ])
            ->assertRedirect(route('admin.stock.index'))
            ->assertSessionHasErrors('adjustments.1.quantity');

        $this->assertDatabaseHas('inventories', [
            'id' => $firstInventory->id,
            'qty_on_hand' => 6,
        ]);
        $this->assertDatabaseHas('inventories', [
            'id' => $secondInventory->id,
            'qty_on_hand' => 3,
        ]);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_branch_staff_cannot_bulk_adjust_inventory_from_another_branch(): void
    {
        $handil = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $arizona = Branch::create(['code' => 'ARIZONA', 'name' => 'Arizona', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Sepatu', 'slug' => 'sepatu']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Branch Stock Runner',
            'slug' => 'branch-stock-runner-test',
            'price' => 100000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'BRANCH-STOCK-41',
            'size' => '41',
            'cost_price' => 50000,
        ]);
        $inventory = Inventory::create([
            'branch_id' => $arizona->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 4,
        ]);
        $staff = User::create([
            'name' => 'Admin Handil',
            'email' => 'bulk-stock-branch-staff@example.com',
            'password' => 'password-long',
            'role' => 'branch_admin',
            'branch_id' => $handil->id,
        ]);

        $this->actingAs($staff)->withSession(['admin_otp_verified' => true])
            ->post(route('admin.inventory.bulk-adjust'), [
                'adjustments' => [
                    ['inventory_id' => $inventory->id, 'quantity' => -1],
                ],
            ])
            ->assertForbidden();

        $this->post(route('admin.inventory.distribute'), [
            'product_id' => $product->id,
            'branch_ids' => [$arizona->id],
            'total_quantity' => 10,
        ])->assertForbidden();

        $this->assertDatabaseHas('inventories', [
            'id' => $inventory->id,
            'qty_on_hand' => 4,
        ]);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_owner_transfer_sends_immediately_while_branch_transfer_requires_approval_and_confirmation(): void
    {
        $source = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $destination = Branch::create(['code' => 'ARIZONA', 'name' => 'Arizona', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Roomstock Tee',
            'slug' => 'roomstock-tee-transfer-test',
            'price' => 200000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-MNS-TRANSFER-001',
            'cost_price' => 100000,
        ]);
        Inventory::create([
            'branch_id' => $source->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 6,
        ]);
        Inventory::create([
            'branch_id' => $destination->id,
            'product_variant_id' => $variant->id,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'transfer-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);
        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->post(route('admin.transfers.store'), [
                'source_branch_id' => $source->id,
                'destination_branch_id' => $destination->id,
                'product_variant_id' => $variant->id,
                'quantity_requested' => 3,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Mutasi langsung dikirim oleh Owner.');

        $transfer = StockTransfer::where('requested_by', $owner->id)->firstOrFail();

        $this->assertDatabaseHas('stock_transfers', [
            'id' => $transfer->id,
            'status' => 'in_transit',
            'approved_by' => $owner->id,
        ]);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $source->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 3,
        ]);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $destination->id,
            'product_variant_id' => $variant->id,
            'qty_transit' => 3,
        ]);

        $branchAdmin = User::create([
            'name' => 'Admin Handil',
            'email' => 'transfer-branch-admin@example.com',
            'password' => 'password-long',
            'role' => 'branch_admin',
            'branch_id' => $source->id,
        ]);

        $this->actingAs($branchAdmin)->withSession(['admin_otp_verified' => true])
            ->post(route('admin.transfers.store'), [
                'source_branch_id' => $source->id,
                'destination_branch_id' => $destination->id,
                'product_variant_id' => $variant->id,
                'quantity_requested' => 2,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Permintaan mutasi dibuat dan menunggu persetujuan Owner.');

        $branchRequestedTransfer = StockTransfer::where('requested_by', $branchAdmin->id)->firstOrFail();
        $this->assertDatabaseHas('stock_transfers', [
            'id' => $branchRequestedTransfer->id,
            'status' => 'requested',
        ]);

        $legacyOwnerTransfer = StockTransfer::create([
            'transfer_number' => 'MT-TEST-OWNER-LEGACY',
            'source_branch_id' => $source->id,
            'destination_branch_id' => $destination->id,
            'requested_by' => $owner->id,
            'status' => 'requested',
        ]);
        StockTransferItem::create([
            'stock_transfer_id' => $legacyOwnerTransfer->id,
            'product_variant_id' => $variant->id,
            'quantity_requested' => 1,
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.transfers.index'))
            ->assertOk()
            ->assertSee('Kirim stok sekarang')
            ->assertSee('Setujui & kirim stok');

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->post(route('admin.transfers.approve', $branchRequestedTransfer))
            ->assertRedirect()
            ->assertSessionHas('success', 'Mutasi disetujui. Admin cabang dapat mengonfirmasi pengiriman.');

        $this->assertDatabaseHas('stock_transfers', [
            'id' => $branchRequestedTransfer->id,
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $source->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 3,
        ]);

        $this->actingAs($branchAdmin)->withSession(['admin_otp_verified' => true])
            ->post(route('admin.transfers.ship', $branchRequestedTransfer))
            ->assertRedirect()
            ->assertSessionHas('success', 'Barang mutasi dikirim.');

        $this->assertDatabaseHas('stock_transfers', [
            'id' => $branchRequestedTransfer->id,
            'status' => 'in_transit',
        ]);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $source->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 1,
        ]);
    }

    public function test_insufficient_transfer_stock_returns_a_notice_without_changing_inventory(): void
    {
        $source = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $destination = Branch::create(['code' => 'ARIZONA', 'name' => 'Arizona', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Roomstock Tee',
            'slug' => 'roomstock-tee-transfer-shortfall',
            'price' => 200000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-MNS-TRANSFER-002',
            'cost_price' => 100000,
        ]);
        Inventory::create([
            'branch_id' => $source->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 6,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'transfer-shortfall-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);
        $transfer = StockTransfer::create([
            'transfer_number' => 'MT-TEST-SHORT-001',
            'source_branch_id' => $source->id,
            'destination_branch_id' => $destination->id,
            'requested_by' => $owner->id,
            'status' => 'requested',
        ]);
        StockTransferItem::create([
            'stock_transfer_id' => $transfer->id,
            'product_variant_id' => $variant->id,
            'quantity_requested' => 7,
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.transfers.index'))
            ->post(route('admin.transfers.approve', $transfer))
            ->assertRedirect(route('admin.transfers.index'))
            ->assertSessionHas('error', 'Stok tersedia tidak cukup untuk mutasi.');

        $this->get(route('admin.transfers.index'))
            ->assertOk()
            ->assertSee('Stok tersedia tidak cukup untuk mutasi.');

        $this->assertDatabaseHas('stock_transfers', ['id' => $transfer->id, 'status' => 'requested']);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $source->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 6,
        ]);
        $this->assertDatabaseMissing('inventories', [
            'branch_id' => $destination->id,
            'product_variant_id' => $variant->id,
            'qty_transit' => 7,
        ]);

        $this->from(route('admin.transfers.index'))
            ->post(route('admin.transfers.store'), [
                'source_branch_id' => $source->id,
                'destination_branch_id' => $destination->id,
                'product_variant_id' => $variant->id,
                'quantity_requested' => 7,
            ])
            ->assertRedirect(route('admin.transfers.index'))
            ->assertSessionHas('error', 'Stok tersedia tidak cukup untuk mutasi.');

        $this->assertDatabaseCount('stock_transfers', 1);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $source->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 6,
        ]);
    }

    public function test_archived_product_variants_do_not_break_stock_or_transfer_pages(): void
    {
        $source = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $destination = Branch::create(['code' => 'ARIZONA', 'name' => 'Arizona', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Archived Tee',
            'slug' => 'archived-tee-test',
            'price' => 100000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-ARCHIVED-001',
            'cost_price' => 50000,
        ]);
        Inventory::create([
            'branch_id' => $source->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 3,
        ]);
        $product->delete();
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'archived-product-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.stock.index'))
            ->assertOk()
            ->assertDontSee($variant->sku)
            ->assertSee('Belum ada data stok.');

        $this->get(route('admin.transfers.index'))
            ->assertOk()
            ->assertDontSee($variant->sku);

        $this->from(route('admin.transfers.index'))
            ->post(route('admin.transfers.store'), [
                'source_branch_id' => $source->id,
                'destination_branch_id' => $destination->id,
                'product_variant_id' => $variant->id,
                'quantity_requested' => 1,
            ])
            ->assertRedirect(route('admin.transfers.index'))
            ->assertSessionHasErrors([
                'product_variant_id' => 'SKU untuk produk yang diarsipkan tidak dapat dimutasi.',
            ]);

        $this->assertDatabaseCount('stock_transfers', 0);
    }

    public function test_negative_admin_product_prices_are_rejected(): void
    {
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Roomstock Tee',
            'slug' => 'roomstock-tee-negative-price',
            'price' => 200000,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'negative-price-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->patch(route('admin.products.update', $product), [
                'category_id' => $category->id,
                'name' => $product->name,
                'price' => -1,
                'is_active' => true,
            ])
            ->assertSessionHasErrors('price');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'price' => 200000,
        ]);
    }

    public function test_saving_a_product_returns_to_its_card_without_resetting_the_catalog_position(): void
    {
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Roomstock Tee',
            'slug' => 'roomstock-tee-scroll-test',
            'price' => 200000,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'product-scroll-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.products.index'))
            ->patch(route('admin.products.update', $product), [
                'category_id' => $category->id,
                'name' => 'Roomstock Tee Updated',
                'price' => 210000,
                'is_active' => true,
            ])
            ->assertRedirect(route('admin.products.index').'#produk-'.$product->id);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Roomstock Tee Updated',
            'price' => 210000,
        ]);
    }

    public function test_category_slug_conflicts_are_reported_as_validation_errors(): void
    {
        Category::create(['name' => 'Pria-Wanita', 'slug' => 'pria-wanita']);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'category-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->post(route('admin.categories.store'), [
                'name' => 'Pria Wanita',
            ])
            ->assertSessionHasErrors('slug');

        $this->assertDatabaseCount('categories', 1);
    }

    public function test_category_in_use_is_blocked_with_a_notice_instead_of_an_error_page(): void
    {
        $category = Category::create(['name' => 'Aksesoris', 'slug' => 'aksesoris']);
        Product::create([
            'category_id' => $category->id,
            'name' => 'Crossbody Bag',
            'slug' => 'crossbody-bag-category-test',
            'price' => 100000,
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'category-delete-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.categories.index'))
            ->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index').'#kategori-'.$category->id)
            ->assertSessionHas('error', 'Kategori yang masih dipakai produk tidak dapat dihapus.');

        $this->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Kategori yang masih dipakai produk tidak dapat dihapus.');

        $this->assertModelExists($category);
    }

    public function test_customer_profile_password_fields_start_empty_and_prevent_saved_password_autofill(): void
    {
        $customer = User::create([
            'name' => 'Roomstock Customer',
            'email' => 'profile-customer@example.com',
            'password' => 'password-long',
        ]);

        $this->actingAs($customer)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('name="current_password" autocomplete="new-password"', false)
            ->assertDontSee('name="current_password" value=', false);
    }

    public function test_customer_profile_rejects_a_phone_number_with_symbols(): void
    {
        $customer = User::create([
            'name' => 'Roomstock Customer',
            'email' => 'profile-phone-customer@example.com',
            'password' => 'password-long',
        ]);

        $this->actingAs($customer)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => '08123-456-789',
                'address' => 'Jalan Jambi',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors([
                'phone' => 'Nomor telepon harus berupa 10–13 angka dan diawali 08.',
            ]);

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'phone' => null,
        ]);
    }

    public function test_customer_profile_saves_a_long_address(): void
    {
        $customer = User::create([
            'name' => 'Roomstock Customer',
            'email' => 'profile-address-customer@example.com',
            'password' => 'password-long',
        ]);
        $address = str_repeat('Alamat lengkap dan petunjuk rumah, ', 20).'Nomor 12';

        $this->actingAs($customer)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $customer->name,
                'email' => $customer->email,
                'address' => $address,
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'address' => $address,
        ]);
    }

    public function test_customer_must_confirm_password_before_changing_email(): void
    {
        $customer = User::factory()->create([
            'email' => 'profile-email-customer@example.com',
            'password' => 'password-long',
        ]);

        $this->actingAs($customer)
            ->from(route('profile.edit'))
            ->patch(route('profile.update'), [
                'name' => $customer->name,
                'email' => 'new-email@example.com',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('current_password');

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'email' => 'profile-email-customer@example.com',
        ]);
    }

    public function test_customer_email_change_requires_reverification_and_ends_the_current_session(): void
    {
        Notification::fake();
        $customer = User::factory()->create([
            'email' => 'profile-email-customer@example.com',
            'password' => 'password-long',
        ]);

        $this->actingAs($customer)
            ->patch(route('profile.update'), [
                'name' => $customer->name,
                'email' => 'New-Email@Example.com',
                'current_password' => 'password-long',
            ])
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('pending_email_verification', 'new-email@example.com')
            ->assertSessionHas('status', 'Email baru harus diverifikasi sebelum akun dapat digunakan kembali.');

        $this->assertGuest();
        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'email' => 'new-email@example.com',
            'email_verified_at' => null,
        ]);
        Notification::assertSentTo($customer->fresh(), VerifyCustomerEmail::class);
    }

    public function test_branch_admin_cannot_open_owner_only_pages_or_manage_customers(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $staff = User::create([
            'name' => 'Admin Handil',
            'email' => 'settings-branch-admin@example.com',
            'password' => 'password-long',
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
        ]);
        $customer = User::create([
            'name' => 'Roomstock Customer',
            'email' => 'restricted-customer@example.com',
            'password' => 'password-long',
        ]);

        $this->actingAs($staff)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.branches.payment.index'))
            ->assertForbidden();

        $this->get(route('admin.shipping.index'))
            ->assertForbidden();

        $this->get(route('admin.customers.index'))
            ->assertForbidden();

        $this->patch(route('admin.customers.toggle', $customer))
            ->assertForbidden();

        $this->assertDatabaseHas('users', [
            'id' => $customer->id,
            'is_active' => true,
        ]);
    }
}

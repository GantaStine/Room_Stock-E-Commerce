<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\CustomerOrder;
use App\Models\Inventory;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->assertSee($variant->sku)
            ->assertSee('Produk diarsipkan');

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

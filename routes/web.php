<?php

use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\MidtransController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::get('/', [StorefrontController::class, 'home'])->name('store.home');
Route::get('/katalog', [StorefrontController::class, 'catalog'])->name('store.catalog');
Route::get('/tentang-roomstock', [StorefrontController::class, 'about'])->name('store.about');
Route::get('/produk/{product:slug}', [StorefrontController::class, 'product'])->name('store.product');

Route::middleware('guest')->group(function (): void {
    Route::get('/masuk', [AuthController::class, 'loginForm'])->name('login');
    Route::post('/masuk', [AuthController::class, 'login'])->name('login.submit');
    Route::get('/lupa-password', [AuthController::class, 'passwordRequestForm'])->name('password.request');
    Route::post('/lupa-password', [AuthController::class, 'sendPasswordResetLink'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'passwordResetForm'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:6,1')
        ->name('password.update');
    Route::get('/masuk/{provider}', [SocialAuthController::class, 'redirect'])
        ->where('provider', 'google')
        ->name('social.redirect');
    Route::match(['get', 'post'], '/masuk/{provider}/callback', [SocialAuthController::class, 'callback'])
        ->where('provider', 'google')
        ->name('social.callback');
    Route::get('/daftar', [AuthController::class, 'registerForm'])->name('register');
    Route::post('/daftar', [AuthController::class, 'register'])->middleware('throttle:6,1')->name('register.submit');
});
Route::get('/email/verifikasi', [AuthController::class, 'verificationNotice'])->name('verification.notice');
Route::get('/email/verifikasi/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');
Route::post('/email/verifikasi/kirim-ulang', [AuthController::class, 'resendVerificationEmail'])
    ->middleware('throttle:6,1')
    ->name('verification.send');
Route::post('/keluar', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::post('/midtrans/notifications', [MidtransController::class, 'notification'])
    ->middleware('throttle:60,1')
    ->name('midtrans.notification');

Route::middleware(['auth', 'customer'])->group(function (): void {
    Route::get('/keranjang', [CartController::class, 'index'])->name('cart.index');
    Route::post('/keranjang', [CartController::class, 'add'])->name('cart.add');
    Route::patch('/keranjang/{item}', [CartController::class, 'update'])->name('cart.update');
    Route::delete('/keranjang/{item}', [CartController::class, 'remove'])->name('cart.remove');
    Route::delete('/keranjang', [CartController::class, 'clear'])->name('cart.clear');
    Route::get('/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
    Route::get('/checkout/ongkir', [CheckoutController::class, 'estimateShipping'])->middleware('throttle:10,1')->name('checkout.shipping-estimate');
    Route::post('/checkout/lokasi/alamat', [CheckoutController::class, 'locateShippingAddress'])
        ->middleware('throttle:6,1')
        ->name('checkout.shipping-location.address');
    Route::post('/checkout/lokasi/perangkat', [CheckoutController::class, 'locateShippingDevice'])
        ->middleware('throttle:6,1')
        ->name('checkout.shipping-location.device');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
    Route::get('/pesanan', [StorefrontController::class, 'orders'])->name('orders.index');
    Route::get('/akun', [StorefrontController::class, 'profile'])->name('profile.edit');
    Route::patch('/akun', [StorefrontController::class, 'updateProfile'])->name('profile.update');
    Route::post('/pesanan/{order}/bukti', [CheckoutController::class, 'uploadProof'])->name('orders.proof');
    Route::post('/pesanan/{order}/pembayaran/midtrans', [MidtransController::class, 'startPayment'])->name('orders.midtrans.start');
    Route::post('/pesanan/{order}/pembayaran/midtrans/periksa', [MidtransController::class, 'refreshPaymentStatus'])
        ->middleware('throttle:10,1')
        ->name('orders.midtrans.refresh');
    Route::get('/pesanan/{order}/qris', [CheckoutController::class, 'qris'])->name('orders.qris');
    Route::post('/pesanan/{order}/batal', [CheckoutController::class, 'cancel'])->name('orders.cancel');
    Route::post('/pesanan/{order}/diterima', [StorefrontController::class, 'confirmReceipt'])->name('orders.confirm');
    Route::get('/favorit', [StorefrontController::class, 'wishlist'])->name('wishlist.index');
    Route::post('/produk/{product:slug}/favorit', [StorefrontController::class, 'toggleWishlist'])->name('wishlist.toggle');
    Route::post('/produk/{product:slug}/ulasan', [StorefrontController::class, 'review'])->name('reviews.store');
});

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/masuk', [AdminAuthController::class, 'form'])->name('login');
    Route::post('/otp/kirim', [AdminAuthController::class, 'requestOtp'])->name('otp.request');
    Route::post('/otp/kirim-ulang', [AdminAuthController::class, 'resendOtp'])->name('otp.resend');
    Route::post('/otp/verifikasi', [AdminAuthController::class, 'verifyOtp'])->name('otp.verify');
    Route::post('/otp/batal', [AdminAuthController::class, 'cancelOtp'])->name('otp.cancel');
    Route::post('/keluar', [AdminAuthController::class, 'logout'])->middleware('auth')->name('logout');

    Route::middleware(['auth', 'staff'])->group(function (): void {
        Route::get('/', [AdminController::class, 'dashboard'])->defaults('page', 'overview')->name('dashboard');
        Route::get('/stok', [AdminController::class, 'dashboard'])->defaults('page', 'stock')->name('stock.index');
        Route::get('/pesanan', [AdminController::class, 'dashboard'])->defaults('page', 'orders')->name('orders.index');
        Route::get('/produk', [AdminController::class, 'dashboard'])->defaults('page', 'products')->name('products.index');
        Route::get('/kategori', [AdminController::class, 'dashboard'])->defaults('page', 'categories')->name('categories.index');
        Route::get('/pembayaran-cabang', [AdminController::class, 'dashboard'])->defaults('page', 'branch-payment')->name('branches.payment.index');
        Route::get('/pengaturan-pengiriman', [AdminController::class, 'dashboard'])->defaults('page', 'shipping')->name('shipping.index');
        Route::get('/mutasi', [AdminController::class, 'dashboard'])->defaults('page', 'transfers')->name('transfers.index');
        Route::get('/voucher', [AdminController::class, 'dashboard'])->defaults('page', 'vouchers')->name('vouchers.index');
        Route::post('/produk', [AdminController::class, 'storeProduct'])->name('products.store');
        Route::patch('/produk/{product}', [AdminController::class, 'updateProduct'])->name('products.update');
        Route::post('/produk/{product}/varian', [AdminController::class, 'storeVariant'])->name('products.variants.store');
        Route::post('/produk/{product}/varian/massal', [AdminController::class, 'storeVariants'])->name('products.variants.bulk-store');
        Route::delete('/produk/{product}', [AdminController::class, 'deleteProduct'])->name('products.destroy');
        Route::patch('/sku/{variant}', [AdminController::class, 'updateVariant'])->name('variants.update');
        Route::delete('/sku/{variant}', [AdminController::class, 'deleteVariant'])->name('variants.destroy');
        Route::post('/kategori', [AdminController::class, 'storeCategory'])->name('categories.store');
        Route::patch('/kategori/{category}', [AdminController::class, 'updateCategory'])->name('categories.update');
        Route::delete('/kategori/{category}', [AdminController::class, 'deleteCategory'])->name('categories.destroy');
        Route::post('/stok/penyesuaian', [AdminController::class, 'adjustStockBulk'])->name('inventory.bulk-adjust');
        Route::post('/stok/penambahan-massal', [AdminController::class, 'distributeStock'])->name('inventory.distribute');
        Route::post('/stok/{variant}', [AdminController::class, 'adjustStock'])->name('inventory.adjust');
        Route::get('/pembayaran/{payment}/bukti', [AdminController::class, 'paymentProof'])->name('payments.proof');
        Route::post('/pembayaran/{payment}/verifikasi', [AdminController::class, 'verifyPayment'])->name('payments.verify');
        Route::post('/pembayaran/{payment}/tunai-diterima', [AdminController::class, 'collectCash'])->name('payments.collect-cash');
        Route::post('/pembayaran/{payment}/tolak', [AdminController::class, 'rejectPayment'])->name('payments.reject');
        Route::patch('/pesanan/{order}', [AdminController::class, 'updateOrderStatus'])->name('orders.update');
        Route::get('/pelanggan', [AdminController::class, 'customers'])->name('customers.index');
        Route::patch('/pelanggan/{user}', [AdminController::class, 'toggleCustomer'])->name('customers.toggle');
        Route::patch('/cabang/{branch}/pembayaran', [AdminController::class, 'updateBranchPayment'])->name('branches.payment.update');
        Route::patch('/cabang/{branch}/lokasi', [AdminController::class, 'updateBranchLocation'])->name('branches.location.update');
        Route::get('/cabang/{branch}/qris', [AdminController::class, 'branchQris'])->name('branches.qris');
        Route::patch('/pengaturan/ongkir', [AdminController::class, 'updateShippingSettings'])->name('shipping.update');
        Route::post('/voucher', [AdminController::class, 'storeVoucher'])->name('vouchers.store');
        Route::patch('/voucher/{voucher}', [AdminController::class, 'updateVoucher'])->name('vouchers.update');
        Route::delete('/voucher/{voucher}', [AdminController::class, 'deleteVoucher'])->name('vouchers.destroy');
        Route::post('/mutasi', [AdminController::class, 'createTransfer'])->name('transfers.store');
        Route::post('/mutasi/{transfer}/setujui', [AdminController::class, 'approveTransfer'])->name('transfers.approve');
        Route::post('/mutasi/{transfer}/kirim', [AdminController::class, 'shipTransfer'])->name('transfers.ship');
        Route::post('/mutasi/{transfer}/terima', [AdminController::class, 'receiveTransfer'])->name('transfers.receive');
    });
});

<?php

namespace Tests\Feature;

use App\Mail\AdminOtpMail;
use App\Models\AdminOtpChallenge;
use App\Models\Branch;
use App\Models\Category;
use App\Models\CustomerOrder;
use App\Models\Inventory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\VerifyCustomerEmail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoomstockFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.midtrans.server_key' => 'SB-Mid-server-test-key',
            'services.midtrans.signature_secret_key' => 'SB-Mid-signature-test-key',
            'services.midtrans.is_production' => false,
        ]);
    }

    #[DataProvider('invalidIndonesianMobileNumbers')]
    public function test_registration_rejects_phone_numbers_outside_the_indonesian_mobile_format(string $phone): void
    {
        $this->from(route('register'))
            ->post(route('register.submit'), [
                'name' => 'Roomstock Customer',
                'email' => 'invalid-phone@example.com',
                'phone' => $phone,
                'password' => 'password-long',
                'password_confirmation' => 'password-long',
            ])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors([
                'phone' => 'Nomor telepon harus berupa 10–13 angka dan diawali 08.',
            ]);

        $this->assertDatabaseMissing('users', ['email' => 'invalid-phone@example.com']);
    }

    public static function invalidIndonesianMobileNumbers(): array
    {
        return [
            'international prefix' => ['+6281234567890'],
            'punctuation' => ['08123-456-789'],
            'too long' => ['08123456789012'],
            'wrong prefix' => ['07123456789'],
        ];
    }

    #[DataProvider('validIndonesianMobileNumbers')]
    public function test_registration_accepts_indonesian_mobile_numbers_between_ten_and_thirteen_digits(string $phone): void
    {
        Notification::fake();

        $this->post(route('register.submit'), [
            'name' => 'Roomstock Customer',
            'email' => 'Valid-Phone@Example.com',
            'phone' => $phone,
            'password' => 'password-long',
            'password_confirmation' => 'password-long',
        ])->assertRedirect(route('verification.notice'))
            ->assertSessionHas('pending_email_verification', 'valid-phone@example.com');

        $this->assertDatabaseHas('users', [
            'email' => 'valid-phone@example.com',
            'phone' => $phone,
            'role' => 'customer',
            'email_verified_at' => null,
        ]);

        $user = User::where('email', 'valid-phone@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('password-long', $user->password));
        Notification::assertSentTo($user, VerifyCustomerEmail::class);
    }

    public static function validIndonesianMobileNumbers(): array
    {
        return [
            'ten digits' => ['0812345678'],
            'thirteen digits' => ['0812345678901'],
        ];
    }

    public function test_unverified_customer_login_is_redirected_to_verification_and_can_resend_email(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create([
            'email' => 'unverified@example.com',
            'password' => 'password-long',
        ]);

        $this->post(route('login.submit'), [
            'email' => $user->email,
            'password' => 'password-long',
        ])->assertRedirect(route('verification.notice'))
            ->assertSessionHas('pending_email_verification', $user->email);

        $this->get(route('cart.index'))->assertRedirect(route('login'));

        $this->post(route('verification.send'))
            ->assertRedirect()
            ->assertSessionHas('status', 'Tautan verifikasi baru telah dikirim ke email Anda.');

        Notification::assertSentTo($user, VerifyCustomerEmail::class);
    }

    public function test_verified_customer_can_login_using_email_with_different_letter_case(): void
    {
        $user = User::factory()->create([
            'email' => 'verified@example.com',
            'password' => 'password-long',
        ]);

        $this->withSession(['url.intended' => route('admin.transfers.index')])
            ->post(route('login.submit'), [
                'email' => 'Verified@Example.com',
                'password' => 'password-long',
            ])
            ->assertRedirect(route('store.home'))
            ->assertSessionMissing('url.intended');

        $this->assertAuthenticatedAs($user);
    }

    public function test_customer_can_request_and_complete_a_password_reset_by_email(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'email' => 'password-reset@example.com',
            'password' => 'old-password',
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('password.request'), false);

        $this->post(route('password.email'), [
            'email' => 'Password-Reset@Example.com',
        ])->assertRedirect()
            ->assertSessionHas('success', 'Jika email tersebut terdaftar sebagai akun pelanggan, tautan reset akan dikirim.');

        Notification::assertSentTo($user, ResetPassword::class);

        $token = Password::broker()->createToken($user);
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect(route('login'))
            ->assertSessionHas('success', 'Kata sandi berhasil diubah. Silakan masuk.');

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_public_password_reset_does_not_send_reset_links_to_staff_accounts(): void
    {
        Notification::fake();
        $staff = User::factory()->create([
            'email' => 'owner-reset@example.com',
            'role' => 'owner',
        ]);

        $this->post(route('password.email'), [
            'email' => $staff->email,
        ])->assertSessionHas('success', 'Jika email tersebut terdaftar sebagai akun pelanggan, tautan reset akan dikirim.');

        Notification::assertNotSentTo($staff, ResetPassword::class);
    }

    public function test_google_oauth_callback_creates_a_verified_customer_and_links_the_provider_id(): void
    {
        config([
            'services.google.client_id' => 'google-client',
            'services.google.client_secret' => 'google-secret',
            'services.google.redirect' => 'https://roomstock.test/masuk/google/callback',
        ]);
        $socialUser = SocialiteUser::fake([
            'id' => 'google-user-42',
            'name' => 'Google Customer',
            'email' => 'google-customer@example.com',
        ]);
        $socialUser->user['email_verified'] = true;
        $driver = \Mockery::mock(Provider::class);
        $driver->shouldReceive('user')->once()->andReturn($socialUser);
        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($driver);

        $this->withSession(['url.intended' => route('admin.transfers.index')])
            ->get(route('social.callback', 'google'))
            ->assertRedirect(route('store.home'))
            ->assertSessionHas('success', 'Berhasil masuk dengan Google.')
            ->assertSessionMissing('url.intended');

        $user = User::where('email', 'google-customer@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-user-42',
        ]);
    }

    public function test_google_oauth_rejects_an_unverified_email_claim(): void
    {
        config([
            'services.google.client_id' => 'google-client',
            'services.google.client_secret' => 'google-secret',
            'services.google.redirect' => 'https://roomstock.test/masuk/google/callback',
        ]);
        $socialUser = SocialiteUser::fake([
            'id' => 'google-unverified-42',
            'name' => 'Unverified Customer',
            'email' => 'unverified-google@example.com',
        ]);
        $driver = \Mockery::mock(Provider::class);
        $driver->shouldReceive('user')->once()->andReturn($socialUser);
        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($driver);

        $this->get(route('social.callback', 'google'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Penyedia login tidak mengonfirmasi email Anda. Silakan daftar atau masuk menggunakan email dan kata sandi.');

        $this->assertDatabaseMissing('users', ['email' => 'unverified-google@example.com']);
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_google_oauth_links_an_existing_customer_with_the_same_verified_email(): void
    {
        config([
            'services.google.client_id' => 'google-client',
            'services.google.client_secret' => 'google-secret',
            'services.google.redirect' => 'https://roomstock.test/masuk/google/callback',
        ]);
        $existing = User::factory()->create(['email' => 'existing-customer@example.com']);
        $socialUser = SocialiteUser::fake([
            'id' => 'google-existing-42',
            'name' => 'Existing Customer',
            'email' => $existing->email,
        ]);
        $socialUser->user['email_verified'] = true;
        $driver = \Mockery::mock(Provider::class);
        $driver->shouldReceive('user')->once()->andReturn($socialUser);
        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($driver);

        $this->get(route('social.callback', 'google'))
            ->assertRedirect(route('store.home'));

        $this->assertAuthenticatedAs($existing);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('social_accounts', [
            'user_id' => $existing->id,
            'provider' => 'google',
            'provider_user_id' => 'google-existing-42',
        ]);
    }

    public function test_social_login_cannot_authenticate_staff_accounts(): void
    {
        config([
            'services.google.client_id' => 'google-client',
            'services.google.client_secret' => 'google-secret',
            'services.google.redirect' => 'https://roomstock.test/masuk/google/callback',
        ]);
        $staff = User::factory()->create([
            'email' => 'google-owner@example.com',
            'role' => 'owner',
        ]);
        $socialUser = SocialiteUser::fake([
            'id' => 'google-owner-42',
            'name' => 'Roomstock Owner',
            'email' => $staff->email,
        ]);
        $socialUser->user['email_verified'] = true;
        $driver = \Mockery::mock(Provider::class);
        $driver->shouldReceive('user')->once()->andReturn($socialUser);
        Socialite::shouldReceive('driver')->once()->with('google')->andReturn($driver);

        $this->get(route('social.callback', 'google'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Akun ini tidak dapat digunakan untuk login pelanggan.');

        $this->assertGuest();
        $this->assertDatabaseCount('social_accounts', 0);
    }

    public function test_login_page_shows_google_login_when_google_credentials_are_configured(): void
    {
        config([
            'services.google.client_id' => 'google-client',
            'services.google.client_secret' => 'google-secret',
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('social.redirect', 'google'), false)
            ->assertDontSee('Facebook')
            ->assertDontSee('Apple');
    }

    public function test_google_login_redirects_to_the_real_google_authorization_endpoint(): void
    {
        config([
            'services.google.client_id' => 'google-client',
            'services.google.client_secret' => 'google-secret',
            'services.google.redirect' => 'https://roomstock.test/masuk/google/callback',
        ]);

        $response = $this->get(route('social.redirect', 'google'))->assertRedirect();
        $this->assertStringContainsString('accounts.google.com', (string) $response->headers->get('Location'));

        $this->get('/masuk/facebook')->assertNotFound();
        $this->get('/masuk/apple')->assertNotFound();
    }

    public function test_signed_verification_link_marks_customer_email_as_verified(): void
    {
        $user = User::factory()->unverified()->create();
        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $this->get($verificationUrl)->assertRedirect(route('login'));

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_signed_verification_link_cannot_verify_a_different_email_hash(): void
    {
        $user = User::factory()->unverified()->create();
        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1('someone-else@example.com')]
        );

        $this->get($verificationUrl)->assertForbidden();

        $this->assertNull($user->fresh()->email_verified_at);
    }

    #[DataProvider('manualPaymentMethods')]
    public function test_customers_can_checkout_with_local_bank_transfer_and_qris(string $paymentMethod): void
    {
        config(['services.midtrans.server_key' => null]);
        Storage::fake('local');
        $qrisPath = 'branch-qris/1/handil.png';
        Storage::disk('local')->put(
            $qrisPath,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r4UAAAAASUVORK5CYII=')
        );
        $branch = Branch::create([
            'code' => 'HANDIL',
            'name' => 'Handil',
            'address' => 'Jambi',
            'payment_bank_name' => 'Bank Jambi',
            'payment_account_name' => 'Roomstock Handil',
            'payment_account_number' => '1234567890',
            'qris_image_path' => $qrisPath,
        ]);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Local Payment Tee',
            'slug' => 'local-payment-tee',
            'price' => 100000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-LOCAL-PAYMENT-001',
            'cost_price' => 50000,
        ]);
        Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 2,
        ]);
        $customer = User::create([
            'name' => 'Local Payment Customer',
            'email' => 'local-payment-customer@example.com',
            'password' => 'password-long',
        ]);
        $customer->cart()->create()->items()->create([
            'product_variant_id' => $variant->id,
            'branch_id' => $branch->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer)->post(route('checkout.store'), [
            'branch_id' => $branch->id,
            'fulfillment_method' => 'pickup',
            'payment_method' => $paymentMethod,
            'recipient_name' => $customer->name,
            'recipient_phone' => '08123456789',
        ])->assertRedirect(route('orders.index'));

        $order = CustomerOrder::where('user_id', $customer->id)->firstOrFail();
        $payment = $order->payment()->firstOrFail();
        $this->assertSame('manual', $payment->provider);
        $this->assertSame('awaiting_upload', $payment->status);
        $this->assertSame($paymentMethod, $payment->method);

        if ($paymentMethod === 'bank_transfer') {
            $this->assertSame('Bank Jambi', $payment->destination_bank_name);
            $this->assertSame('Roomstock Handil', $payment->destination_account_name);
            $this->assertSame('1234567890', $payment->destination_account_number);
            $this->get(route('orders.index'))->assertOk()->assertSee('1234567890');
        } else {
            $this->assertSame($qrisPath, $payment->destination_qris_image_path);
            $this->get(route('orders.index'))->assertOk()->assertSee('Pindai QRIS cabang');
        }
    }

    public static function manualPaymentMethods(): array
    {
        return [
            'bank transfer' => ['bank_transfer'],
            'QRIS' => ['qris'],
        ];
    }

    public function test_customer_checkout_reserves_stock_for_the_selected_branch(): void
    {
        $branch = Branch::create([
            'code' => 'HANDIL',
            'name' => 'Handil',
            'address' => 'Jambi',
            'payment_bank_name' => 'Bank Jambi',
            'payment_account_name' => 'Roomstock Handil',
            'payment_account_number' => '1234567890',
        ]);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Jambi Boxy Tee',
            'slug' => 'jambi-boxy-tee',
            'price' => 500000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-MNS-101',
            'cost_price' => 300000,
        ]);
        $inventory = Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 4,
        ]);
        $customer = User::create([
            'name' => 'Pelanggan',
            'email' => 'customer@example.com',
            'password' => 'password-long',
            'role' => 'customer',
        ]);
        $this->assertSame('customer', $customer->role);
        $this->assertTrue($customer->is_active);
        $cart = $customer->cart()->create();
        $cart->items()->create(['product_variant_id' => $variant->id, 'branch_id' => $branch->id, 'quantity' => 2]);

        $this->actingAs($customer)->post(route('checkout.store'), [
            'branch_id' => $branch->id,
            'fulfillment_method' => 'pickup',
            'payment_method' => 'bank_transfer',
            'recipient_name' => 'Pelanggan',
            'recipient_phone' => '08123456789',
        ])->assertRedirect(route('orders.index'));

        $this->assertDatabaseHas('orders', ['user_id' => $customer->id, 'status' => 'awaiting_payment', 'total' => 1000000]);
        $this->assertDatabaseHas('payments', ['method' => 'bank_transfer', 'amount' => 1000000]);
        $this->assertDatabaseHas('inventories', ['id' => $inventory->id, 'qty_reserved' => 2, 'qty_on_hand' => 4]);
        $this->assertDatabaseMissing('cart_items', ['cart_id' => $cart->id]);
        $this->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Bayar aman melalui Midtrans')
            ->assertSee('Bayar melalui Midtrans');
    }

    public function test_checkout_rejects_an_invalid_phone_number_without_creating_an_order(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Roomstock Tee',
            'slug' => 'invalid-phone-checkout-tee',
            'price' => 100000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-INVALID-PHONE-001',
            'cost_price' => 50000,
        ]);
        $inventory = Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 2,
        ]);
        $customer = User::create([
            'name' => 'Invalid Phone Customer',
            'email' => 'invalid-phone-checkout@example.com',
            'password' => 'password-long',
        ]);
        $cart = $customer->cart()->create();
        $cart->items()->create([
            'product_variant_id' => $variant->id,
            'branch_id' => $branch->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer)
            ->from(route('checkout.create'))
            ->post(route('checkout.store'), [
                'fulfillment_method' => 'pickup',
                'payment_method' => 'bank_transfer',
                'recipient_name' => $customer->name,
                'recipient_phone' => '08123-456-789',
            ])
            ->assertRedirect(route('checkout.create'))
            ->assertSessionHasErrors([
                'recipient_phone' => 'Nomor telepon harus berupa 10–13 angka dan diawali 08.',
            ]);

        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('inventories', [
            'id' => $inventory->id,
            'qty_reserved' => 0,
            'qty_on_hand' => 2,
        ]);
        $this->assertDatabaseHas('cart_items', ['cart_id' => $cart->id]);
    }

    public function test_staff_dashboard_requires_a_verified_otp_session(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $staff = User::create([
            'name' => 'Owner Roomstock',
            'email' => 'owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($staff)->get(route('admin.dashboard'))->assertForbidden();
        auth()->logout();

        AdminOtpChallenge::create([
            'user_id' => $staff->id,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(3),
        ]);
        $this->withSession(['pending_admin_email' => $staff->email])
            ->post(route('admin.otp.verify'), ['code' => '123456'])
            ->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('OWNER')
            ->assertSee('Panel Admin');
    }

    public function test_admin_otp_is_sent_to_the_staff_email(): void
    {
        Mail::fake();
        User::create([
            'name' => 'Branch Admin',
            'email' => 'admin@example.com',
            'password' => 'password-long',
            'role' => 'branch_admin',
            'branch_id' => Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi'])->id,
        ]);

        $this->post(route('admin.otp.request'), [
            'email' => 'admin@example.com',
            'password' => 'password-long',
        ])->assertRedirect(route('store.home'))->assertSessionHas('pending_admin_email', 'admin@example.com');

        $this->assertDatabaseHas('admin_otp_challenges', ['attempts' => 0, 'consumed_at' => null]);
        Mail::assertSent(AdminOtpMail::class, function (AdminOtpMail $mail): bool {
            return $mail->hasTo('admin@example.com') && preg_match('/^\d{6}$/', $mail->code) === 1;
        });
    }

    public function test_customer_can_complete_admin_otp_login_without_being_redirected_to_the_store(): void
    {
        Mail::fake();
        $customer = User::create([
            'name' => 'Roomstock Customer',
            'email' => 'switch-customer@example.com',
            'password' => 'password-long',
        ]);
        $staff = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'switch-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);
        $otpCode = '';

        $this->actingAs($customer)
            ->from(route('admin.login'))
            ->post(route('admin.otp.request'), [
                'email' => $staff->email,
                'password' => 'password-long',
            ])
            ->assertRedirect(route('admin.login'))
            ->assertSessionHas('pending_admin_email', $staff->email);

        Mail::assertSent(AdminOtpMail::class, function (AdminOtpMail $mail) use (&$otpCode, $staff): bool {
            $otpCode = $mail->code;

            return $mail->hasTo($staff->email);
        });

        $this->post(route('admin.otp.verify'), ['code' => $otpCode])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($staff);
    }

    public function test_branch_manager_role_is_not_accepted_as_staff(): void
    {
        Mail::fake();
        $staff = User::create([
            'name' => 'Legacy Branch Manager',
            'email' => 'legacy-manager@example.com',
            'password' => 'password-long',
            'role' => 'branch_manager',
        ]);

        $this->post(route('admin.otp.request'), [
            'email' => $staff->email,
            'password' => 'password-long',
        ])->assertSessionHasErrors('email');

        Mail::assertNothingSent();
    }

    public function test_staff_can_resend_an_otp_and_previous_code_is_invalidated(): void
    {
        Mail::fake();
        $staff = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'resend-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->post(route('admin.otp.request'), [
            'email' => $staff->email,
            'password' => 'password-long',
        ])->assertSessionHas('pending_admin_email', $staff->email);
        $previousChallenge = AdminOtpChallenge::where('user_id', $staff->id)->firstOrFail();

        $this->post(route('admin.otp.resend'))
            ->assertSessionHas('pending_admin_email', $staff->email)
            ->assertSessionHas('otp_sent', 'Kode verifikasi baru telah dikirim ke email staf Anda.');

        $this->assertDatabaseMissing('admin_otp_challenges', ['id' => $previousChallenge->id]);
        $this->assertSame(
            1,
            AdminOtpChallenge::where('user_id', $staff->id)->whereNull('consumed_at')->count(),
        );
        Mail::assertSent(AdminOtpMail::class, 2);
    }

    public function test_canceling_staff_otp_clears_the_challenge_and_returns_to_credentials_form(): void
    {
        Mail::fake();
        $staff = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'cancel-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->post(route('admin.otp.request'), [
            'email' => $staff->email,
            'password' => 'password-long',
        ]);
        $challenge = AdminOtpChallenge::where('user_id', $staff->id)->firstOrFail();
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('Kirim ulang kode OTP')
            ->assertSee('Kembali ke Halaman masuk');

        $this->post(route('admin.otp.cancel'))
            ->assertRedirect(route('admin.login'))
            ->assertSessionMissing('pending_admin_email');

        $this->assertDatabaseMissing('admin_otp_challenges', ['id' => $challenge->id]);
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('Email Admin')
            ->assertDontSee('name="code"', false);
    }

    public function test_staff_otp_resends_share_the_five_attempt_rate_limit(): void
    {
        Mail::fake();
        $staff = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'limited-resend-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->post(route('admin.otp.request'), [
            'email' => $staff->email,
            'password' => 'password-long',
        ]);
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->post(route('admin.otp.resend'));
        }

        $this->from(route('admin.login'))
            ->post(route('admin.otp.resend'))
            ->assertSessionHasErrors('code');

        Mail::assertSent(AdminOtpMail::class, 5);
    }

    public function test_staff_account_creation_accepts_an_eight_character_password(): void
    {
        $this->artisan('roomstock:create-staff', ['email' => 'owner@example.com'])
            ->expectsQuestion('Nama staf', 'Roomstock Owner')
            ->expectsChoice('Peran staf', 'owner', ['owner', 'branch_admin'], true)
            ->expectsQuestion('Kata sandi (minimal 8 karakter)', 'pass1234')
            ->expectsQuestion('Ulangi kata sandi', 'pass1234')
            ->expectsOutputToContain('Akun owner berhasil dibuat untuk owner@example.com.')
            ->assertExitCode(0);

        $owner = User::where('email', 'owner@example.com')->firstOrFail();
        $this->assertSame('owner', $owner->role);
        $this->assertTrue(Hash::check('pass1234', $owner->password));
    }

    public function test_staff_account_creation_supports_branch_admin_for_a_selected_branch(): void
    {
        $branch = Branch::create([
            'code' => 'HANDIL',
            'name' => 'Handil',
            'address' => 'Jambi',
        ]);

        $this->artisan('roomstock:create-staff', ['email' => 'branch@example.com'])
            ->expectsQuestion('Nama staf', 'Roomstock Branch Admin')
            ->expectsChoice('Peran staf', 'branch_admin', ['owner', 'branch_admin'], true)
            ->expectsChoice('Cabang', 'Handil', ['Handil'], true)
            ->expectsQuestion('Kata sandi (minimal 8 karakter)', 'pass1234')
            ->expectsQuestion('Ulangi kata sandi', 'pass1234')
            ->expectsOutputToContain('Akun branch_admin berhasil dibuat untuk branch@example.com.')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', [
            'email' => 'branch@example.com',
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
        ]);
    }

    public function test_staff_account_creation_rejects_passwords_shorter_than_eight_characters(): void
    {
        $this->artisan('roomstock:create-staff', ['email' => 'owner@example.com'])
            ->expectsQuestion('Nama staf', 'Roomstock Owner')
            ->expectsQuestion('Peran staf', 'owner')
            ->expectsQuestion('Kata sandi (minimal 8 karakter)', 'pass123')
            ->expectsOutputToContain('Kata sandi harus memiliki minimal 8 karakter.')
            ->assertExitCode(1);

        $this->assertDatabaseMissing('users', ['email' => 'owner@example.com']);
    }

    public function test_customer_login_is_limited_after_five_failed_attempts(): void
    {
        $credentials = [
            'email' => 'unknown@example.com',
            'password' => 'incorrect-password',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login.submit'), $credentials)->assertSessionHasErrors('email');
        }

        $this->post(route('login.submit'), $credentials)
            ->assertSessionHasErrors([
                'email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam beberapa menit.',
            ]);
    }

    public function test_disabled_staff_cannot_complete_an_otp_challenge(): void
    {
        $staff = User::create([
            'name' => 'Branch Admin',
            'email' => 'disabled-admin@example.com',
            'password' => 'password-long',
            'role' => 'branch_admin',
            'branch_id' => Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi'])->id,
        ]);
        $challenge = AdminOtpChallenge::create([
            'user_id' => $staff->id,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(3),
        ]);
        $staff->update(['is_active' => false]);

        $this->from(route('admin.login'))
            ->withSession(['pending_admin_email' => $staff->email])
            ->post(route('admin.otp.verify'), ['code' => '123456'])
            ->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertDatabaseHas('admin_otp_challenges', [
            'id' => $challenge->id,
            'consumed_at' => null,
        ]);
    }

    public function test_staff_otp_rejects_correct_code_after_five_wrong_attempts(): void
    {
        $staff = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'locked-otp-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);
        $challenge = AdminOtpChallenge::create([
            'user_id' => $staff->id,
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(3),
        ]);

        $this->withSession(['pending_admin_email' => $staff->email]);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('admin.otp.verify'), ['code' => '999999'])
                ->assertSessionHasErrors('code');
        }

        $this->assertDatabaseHas('admin_otp_challenges', [
            'id' => $challenge->id,
            'attempts' => 5,
            'consumed_at' => null,
        ]);

        $this->post(route('admin.otp.verify'), ['code' => '123456'])
            ->assertSessionHasErrors([
                'code' => 'Kode tidak berlaku. Silakan mulai kembali dari halaman masuk admin.',
            ]);

        $this->assertDatabaseHas('admin_otp_challenges', [
            'id' => $challenge->id,
            'attempts' => 5,
            'consumed_at' => null,
        ]);
    }

    public function test_owner_can_save_branch_bank_details_and_private_qris_image(): void
    {
        Storage::fake('local');
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'payment-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);
        $qrisImage = UploadedFile::fake()->createWithContent(
            'handil-qris.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r4UAAAAASUVORK5CYII=')
        );

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->patch(route('admin.branches.payment.update', $branch), [
                'payment_bank_name' => 'Bank Jambi',
                'payment_account_name' => 'Roomstock Handil',
                'payment_account_number' => '1234567890',
                'qris_image' => $qrisImage,
            ])
            ->assertRedirect();

        $branch->refresh();
        $this->assertSame('Bank Jambi', $branch->payment_bank_name);
        $this->assertSame('Roomstock Handil', $branch->payment_account_name);
        $this->assertSame('1234567890', $branch->payment_account_number);
        $this->assertNotNull($branch->qris_image_path);
        Storage::disk('local')->assertExists($branch->qris_image_path);
        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.branches.qris', $branch))
            ->assertOk();
    }

    public function test_owner_cannot_save_a_bank_account_number_with_symbols(): void
    {
        $branch = Branch::create([
            'code' => 'HANDIL',
            'name' => 'Handil',
            'address' => 'Jambi',
            'payment_bank_name' => 'Bank Jambi',
            'payment_account_name' => 'Roomstock Handil',
            'payment_account_number' => '1234567890',
        ]);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'payment-symbol-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.branches.payment.index'))
            ->patch(route('admin.branches.payment.update', $branch), [
                'payment_bank_name' => 'Bank Jambi',
                'payment_account_name' => 'Roomstock Handil',
                'payment_account_number' => '1234-567890',
            ])
            ->assertRedirect(route('admin.branches.payment.index'))
            ->assertSessionHasErrors([
                'payment_account_number' => 'Nomor rekening hanya boleh berisi angka, maksimal 20 digit.',
            ]);

        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'payment_account_number' => '1234567890',
        ]);
    }

    public function test_branch_staff_cannot_change_payment_details_for_any_branch(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $staff = User::create([
            'name' => 'Handil Admin',
            'email' => 'payment-staff@example.com',
            'password' => 'password-long',
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
        ]);

        $this->actingAs($staff)->withSession(['admin_otp_verified' => true])
            ->patch(route('admin.branches.payment.update', $branch), [
                'payment_bank_name' => 'Unauthorized Bank',
                'payment_account_name' => 'Unauthorized Account',
                'payment_account_number' => '00000000',
            ])
            ->assertForbidden();

        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'payment_bank_name' => null,
            'payment_account_number' => null,
        ]);
    }

    public function test_qris_checkout_shows_the_selected_branch_code_only_to_its_customer(): void
    {
        Storage::fake('local');
        $qrisPath = 'branch-qris/1/handil.png';
        Storage::disk('local')->put(
            $qrisPath,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r4UAAAAASUVORK5CYII=')
        );
        $branch = Branch::create([
            'code' => 'HANDIL',
            'name' => 'Handil',
            'address' => 'Jambi',
            'qris_image_path' => $qrisPath,
        ]);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Jambi Boxy Tee',
            'slug' => 'qris-boxy-tee',
            'price' => 169000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-QRIS-001',
            'cost_price' => 90000,
        ]);
        Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 3,
        ]);
        $customer = User::create([
            'name' => 'QRIS Customer',
            'email' => 'qris-customer@example.com',
            'password' => 'password-long',
        ]);
        $customer->cart()->create()->items()->create([
            'product_variant_id' => $variant->id,
            'branch_id' => $branch->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer)->post(route('checkout.store'), [
            'branch_id' => $branch->id,
            'fulfillment_method' => 'pickup',
            'payment_method' => 'qris',
            'recipient_name' => 'QRIS Customer',
            'recipient_phone' => '08123456789',
        ])->assertRedirect(route('orders.index'));

        $order = CustomerOrder::where('user_id', $customer->id)->firstOrFail();
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'method' => 'qris',
            'provider' => 'midtrans',
        ]);
        $this->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Bayar aman melalui Midtrans')
            ->assertSee('Bayar melalui Midtrans')
            ->assertDontSee(route('orders.qris', $order), false);

        $order->payment()->update([
            'provider' => 'manual',
            'destination_qris_image_path' => $qrisPath,
        ]);
        $this->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Pindai QRIS cabang')
            ->assertSee(route('orders.qris', $order), false);

        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'qris-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);
        $replacementQris = UploadedFile::fake()->createWithContent(
            'replacement-qris.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r4UAAAAASUVORK5CYII=')
        );
        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->patch(route('admin.branches.payment.update', $branch), ['qris_image' => $replacementQris])
            ->assertRedirect();
        Storage::disk('local')->assertExists($qrisPath);

        $this->actingAs($customer)->get(route('orders.qris', $order))->assertOk();
        $qrisResponse = $this->get(route('orders.qris', $order))->assertOk();
        $cacheControl = (string) $qrisResponse->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringNotContainsString('public', $cacheControl);

        $otherCustomer = User::create([
            'name' => 'Other Customer',
            'email' => 'other-customer@example.com',
            'password' => 'password-long',
        ]);
        $this->actingAs($otherCustomer)->get(route('orders.qris', $order))->assertNotFound();
    }

    public function test_admin_payment_proofs_are_private_and_not_cacheable(): void
    {
        Storage::fake('local');
        $proofPath = 'payment-proofs/payment-proof.png';
        Storage::disk('local')->put(
            $proofPath,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r4UAAAAASUVORK5CYII=')
        );
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $customer = User::create([
            'name' => 'Proof Customer',
            'email' => 'proof-customer@example.com',
            'password' => 'password-long',
        ]);
        $order = CustomerOrder::create([
            'order_number' => 'RS-PROOF-001',
            'user_id' => $customer->id,
            'branch_id' => $branch->id,
            'status' => 'payment_review',
            'fulfillment_method' => 'pickup',
            'recipient_name' => $customer->name,
            'recipient_phone' => '08123456789',
            'subtotal' => 100000,
            'shipping_fee' => 0,
            'discount_amount' => 0,
            'total' => 100000,
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'method' => 'bank_transfer',
            'provider' => 'manual',
            'amount' => 100000,
            'status' => 'under_review',
            'proof_path' => $proofPath,
        ]);
        $owner = User::create([
            'name' => 'Proof Owner',
            'email' => 'proof-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $response = $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->get(route('admin.payments.proof', $payment))
            ->assertOk();

        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
    }

    public function test_midtrans_qris_checkout_does_not_require_a_static_branch_qr_code(): void
    {
        $branch = Branch::create([
            'code' => 'HANDIL',
            'name' => 'Handil',
            'address' => 'Jambi',
            'payment_bank_name' => 'Bank Jambi',
            'payment_account_name' => 'Roomstock Handil',
            'payment_account_number' => '1234567890',
        ]);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Jambi Boxy Tee',
            'slug' => 'no-qris-boxy-tee',
            'price' => 169000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-NO-QRIS-001',
            'cost_price' => 90000,
        ]);
        Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 3,
        ]);
        $customer = User::create([
            'name' => 'QRIS Customer',
            'email' => 'no-qris-customer@example.com',
            'password' => 'password-long',
        ]);
        $customer->cart()->create()->items()->create([
            'product_variant_id' => $variant->id,
            'branch_id' => $branch->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer)->post(route('checkout.store'), [
            'branch_id' => $branch->id,
            'fulfillment_method' => 'pickup',
            'payment_method' => 'qris',
            'recipient_name' => 'QRIS Customer',
            'recipient_phone' => '08123456789',
        ])->assertRedirect(route('orders.index'));

        $order = CustomerOrder::where('user_id', $customer->id)->firstOrFail();
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'method' => 'qris',
            'provider' => 'midtrans',
        ]);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_reserved' => 1,
        ]);
    }

    public function test_checkout_does_not_create_an_order_when_stock_is_insufficient(): void
    {
        $branch = Branch::create([
            'code' => 'ARIZONA',
            'name' => 'Arizona',
            'address' => 'Jambi',
            'payment_bank_name' => 'Bank Jambi',
            'payment_account_name' => 'Roomstock Arizona',
            'payment_account_number' => '9876543210',
        ]);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Work Jacket', 'slug' => 'work-jacket', 'price' => 900000]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'sku' => 'RS-MNS-102', 'cost_price' => 500000]);
        Inventory::create(['branch_id' => $branch->id, 'product_variant_id' => $variant->id, 'qty_on_hand' => 1]);
        $customer = User::create(['name' => 'Customer', 'email' => 'stock@example.com', 'password' => 'password-long']);
        $customer->cart()->create()->items()->create(['product_variant_id' => $variant->id, 'branch_id' => $branch->id, 'quantity' => 2]);

        $this->actingAs($customer)->post(route('checkout.store'), [
            'branch_id' => $branch->id,
            'fulfillment_method' => 'pickup',
            'payment_method' => 'bank_transfer',
            'recipient_name' => 'Customer',
            'recipient_phone' => '08123456789',
        ])->assertSessionHasErrors('cart');

        $this->assertDatabaseMissing('orders', ['user_id' => $customer->id]);
        $this->assertDatabaseHas('inventories', ['product_variant_id' => $variant->id, 'qty_reserved' => 0]);
    }

    public function test_cash_checkout_is_limited_to_store_pickup_and_has_a_staff_collection_flow(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Roomstock Boxy Tee',
            'slug' => 'roomstock-boxy-tee',
            'price' => 169000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-CASH-001',
            'cost_price' => 90000,
        ]);
        Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 2,
        ]);
        $customer = User::create([
            'name' => 'Cash Customer',
            'email' => 'cash-customer@example.com',
            'password' => 'password-long',
        ]);
        $customer->cart()->create()->items()->create([
            'product_variant_id' => $variant->id,
            'branch_id' => $branch->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer)->get(route('checkout.create'))
            ->assertOk()
            ->assertSee('Transfer bank')
            ->assertSee('QRIS')
            ->assertSee('Tunai di toko');

        $this->actingAs($customer)->post(route('checkout.store'), [
            'branch_id' => $branch->id,
            'fulfillment_method' => 'delivery',
            'payment_method' => 'cash',
            'recipient_name' => 'Cash Customer',
            'recipient_phone' => '08123456789',
            'shipping_address' => 'Jl. Jambi',
        ])->assertSessionHasErrors([
            'payment_method' => 'Pembayaran tunai hanya tersedia untuk pesanan ambil di toko.',
        ]);
        $this->assertDatabaseMissing('orders', ['user_id' => $customer->id]);

        $this->post(route('checkout.store'), [
            'branch_id' => $branch->id,
            'fulfillment_method' => 'pickup',
            'payment_method' => 'cash',
            'recipient_name' => 'Cash Customer',
            'recipient_phone' => '08123456789',
        ])->assertRedirect(route('orders.index'));

        $order = CustomerOrder::where('user_id', $customer->id)->firstOrFail();
        $payment = $order->payment()->firstOrFail();
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'method' => 'cash',
            'status' => 'awaiting_cash',
        ]);
        $this->get(route('orders.index'))
            ->assertOk()
            ->assertSee('Pembayaran tunai di toko')
            ->assertDontSee('Unggah bukti pembayaran');
        $this->post(route('orders.proof', $order), [
            'proof' => UploadedFile::fake()->createWithContent(
                'cash-payment.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r4UAAAAASUVORK5CYII=')
            ),
        ])->assertStatus(422);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'awaiting_cash']);

        $otherBranch = Branch::create(['code' => 'ARIZONA', 'name' => 'Arizona', 'address' => 'Jambi']);
        $otherBranchStaff = User::create([
            'name' => 'Admin Arizona',
            'email' => 'cash-admin@example.com',
            'password' => 'password-long',
            'role' => 'branch_admin',
            'branch_id' => $otherBranch->id,
        ]);
        $this->actingAs($otherBranchStaff)->withSession(['admin_otp_verified' => true])
            ->post(route('admin.payments.collect-cash', $payment))
            ->assertForbidden();
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'awaiting_cash']);

        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'cash-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);
        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->post(route('admin.payments.collect-cash', $payment))
            ->assertRedirect();
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'verified',
            'verified_by' => $owner->id,
        ]);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'processing']);

        $this->patch(route('admin.orders.update', $order), ['status' => 'ready_pickup'])->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'ready_pickup']);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 1,
            'qty_reserved' => 0,
        ]);

        $this->patch(route('admin.orders.update', $order), ['status' => 'completed'])->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'completed']);
    }

    public function test_branch_staff_cannot_adjust_stock_at_another_branch(): void
    {
        $assigned = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $other = Branch::create(['code' => 'PATTIMURA', 'name' => 'Pattimura', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Aksesoris', 'slug' => 'aksesoris']);
        $product = Product::create(['category_id' => $category->id, 'name' => 'Crossbody Bag', 'slug' => 'crossbody-bag', 'price' => 100000]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'sku' => 'RS-ACC-101', 'cost_price' => 50000]);
        Inventory::create(['branch_id' => $other->id, 'product_variant_id' => $variant->id, 'qty_on_hand' => 5]);
        $staff = User::create([
            'name' => 'Admin Handil',
            'email' => 'staff@example.com',
            'password' => 'password-long',
            'role' => 'branch_admin',
            'branch_id' => $assigned->id,
        ]);

        $this->actingAs($staff)->withSession(['admin_otp_verified' => true])
            ->post(route('admin.inventory.adjust', $variant), [
                'branch_id' => $other->id,
                'quantity' => 10,
                'notes' => 'Tidak boleh lintas cabang',
            ])->assertForbidden();

        $this->assertDatabaseHas('inventories', ['branch_id' => $other->id, 'product_variant_id' => $variant->id, 'qty_on_hand' => 5]);
    }

    public function test_delivery_checkout_splits_orders_by_branch_and_calculates_route_fees(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $request) {
            $distance = str_contains($request->url(), '103.5900000,-1.6200000') ? 4500 : 8000;

            return Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => $distance]],
            ]);
        });

        $branches = collect([
            ['code' => 'HANDIL', 'name' => 'Handil', 'longitude' => 103.5900, 'latitude' => -1.6200],
            ['code' => 'ARIZONA', 'name' => 'Arizona', 'longitude' => 103.6000, 'latitude' => -1.6100],
        ])->map(fn (array $attributes): Branch => Branch::create([
            ...$attributes,
            'address' => 'Jambi',
            'payment_bank_name' => 'Bank Jambi',
            'payment_account_name' => 'Roomstock',
            'payment_account_number' => '1234567890',
        ]));
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Jambi Boxy Tee',
            'slug' => 'jambi-boxy-tee',
            'price' => 100000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-MNS-101',
            'cost_price' => 50000,
        ]);
        foreach ($branches as $branch) {
            Inventory::create([
                'branch_id' => $branch->id,
                'product_variant_id' => $variant->id,
                'qty_on_hand' => 4,
            ]);
        }

        $customer = User::create([
            'name' => 'Pelanggan',
            'email' => 'split-checkout@example.com',
            'password' => 'password-long',
            'role' => 'customer',
        ]);
        $cart = $customer->cart()->create();
        foreach ($branches as $branch) {
            $cart->items()->create([
                'product_variant_id' => $variant->id,
                'branch_id' => $branch->id,
                'quantity' => 1,
            ]);
        }

        $this->actingAs($customer)->post(route('checkout.store'), [
            'fulfillment_method' => 'delivery',
            'payment_method' => 'bank_transfer',
            'recipient_name' => 'Pelanggan',
            'recipient_phone' => '08123456789',
            'shipping_address' => 'Jl. Rahasia Jambi',
            'destination_latitude' => -1.6000,
            'destination_longitude' => 103.6100,
        ])->assertRedirect(route('orders.index'));

        $orders = CustomerOrder::where('user_id', $customer->id)->orderBy('branch_id')->get();
        $this->assertCount(2, $orders);
        $this->assertSame($branches->pluck('id')->sort()->values()->all(), $orders->pluck('branch_id')->all());
        $this->assertSame(['15000.00', '22500.00'], $orders->pluck('shipping_fee')->all());
        $this->assertSame(['115000.00', '122500.00'], $orders->pluck('total')->all());
        $this->assertSame(['awaiting_upload', 'awaiting_upload'], $orders->map(
            fn (CustomerOrder $order): string => $order->payment()->firstOrFail()->status,
        )->all());
        $this->assertDatabaseHas('inventories', [
            'product_variant_id' => $variant->id,
            'qty_reserved' => 1,
        ]);
        $this->assertDatabaseCount('cart_items', 0);
        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), '103.6100000,-1.6000000') &&
            ! str_contains($request->url(), 'Jl.%20Rahasia')
        );
    }

    #[DataProvider('deliveryRouteDistanceCases')]
    public function test_delivery_checkout_enforces_the_fifty_kilometer_route_limit(int $distanceMeters, bool $isAllowed): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'router.project-osrm.org/route/v1/driving/*' => Http::response([
                'code' => 'Ok',
                'routes' => [['distance' => $distanceMeters]],
            ]),
        ]);
        $branch = Branch::create([
            'code' => 'HANDIL',
            'name' => 'Handil',
            'address' => 'Jambi',
            'longitude' => 103.5900,
            'latitude' => -1.6200,
            'payment_bank_name' => 'Bank Jambi',
            'payment_account_name' => 'Roomstock Handil',
            'payment_account_number' => '1234567890',
        ]);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Delivery Radius Tee',
            'slug' => 'delivery-radius-tee',
            'price' => 100000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-DELIVERY-RADIUS-001',
            'cost_price' => 50000,
        ]);
        $inventory = Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 2,
        ]);
        $customer = User::create([
            'name' => 'Radius Customer',
            'email' => 'radius-customer@example.com',
            'password' => 'password-long',
        ]);
        $cart = $customer->cart()->create();
        $cart->items()->create([
            'product_variant_id' => $variant->id,
            'branch_id' => $branch->id,
            'quantity' => 1,
        ]);

        $response = $this->actingAs($customer)->from(route('checkout.create'))->post(route('checkout.store'), [
            'fulfillment_method' => 'delivery',
            'payment_method' => 'bank_transfer',
            'recipient_name' => 'Radius Customer',
            'recipient_phone' => '08123456789',
            'shipping_address' => 'Jl. Tujuan Jambi',
            'destination_latitude' => -1.6000,
            'destination_longitude' => 103.6100,
        ]);

        if ($isAllowed) {
            $response->assertRedirect(route('orders.index'));
            $this->assertDatabaseHas('orders', [
                'user_id' => $customer->id,
                'shipping_distance_km' => '50.00',
            ]);
            $this->assertSame(1, $inventory->fresh()->qty_reserved);
            $this->assertDatabaseCount('cart_items', 0);

            return;
        }

        $response->assertRedirect(route('checkout.create'))
            ->assertSessionHasErrors([
                'shipping_address' => 'Alamat pengiriman berada di luar jangkauan maksimum 50 km dari toko.',
            ]);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, $inventory->fresh()->qty_reserved);
        $this->assertDatabaseCount('cart_items', 1);
    }

    public static function deliveryRouteDistanceCases(): array
    {
        return [
            'exactly at the maximum is allowed' => [50000, true],
            'over the maximum is rejected' => [50001, false],
        ];
    }

    public function test_checkout_finds_coordinates_from_the_address_entered_by_the_customer(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([[
                'lat' => '-1.6027',
                'lon' => '103.6158',
                'display_name' => 'Jalan Jambi, Kota Jambi, Indonesia',
            ]]),
        ]);
        $customer = User::create([
            'name' => 'Address Customer',
            'email' => 'address-customer@example.com',
            'password' => 'password-long',
        ]);

        $this->actingAs($customer)
            ->postJson(route('checkout.shipping-location.address'), ['address' => 'Jalan Jambi'])
            ->assertOk()
            ->assertJsonPath('address', 'Jalan Jambi, Kota Jambi, Indonesia')
            ->assertJsonPath('latitude', -1.6027)
            ->assertJsonPath('longitude', 103.6158);

        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), '/search')
            && str_contains($request->url(), 'countrycodes=id'));
    }

    public function test_checkout_reverse_geocodes_the_device_location_into_its_address(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'nominatim.openstreetmap.org/reverse*' => Http::response([
                'lat' => '-1.6027',
                'lon' => '103.6158',
                'display_name' => 'Jalan Jambi, Kota Jambi, Indonesia',
            ]),
        ]);
        $customer = User::create([
            'name' => 'Device Location Customer',
            'email' => 'device-location-customer@example.com',
            'password' => 'password-long',
        ]);

        $this->actingAs($customer)
            ->postJson(route('checkout.shipping-location.device'), [
                'latitude' => -1.6027,
                'longitude' => 103.6158,
            ])
            ->assertOk()
            ->assertJsonPath('address', 'Jalan Jambi, Kota Jambi, Indonesia')
            ->assertJsonPath('latitude', -1.6027)
            ->assertJsonPath('longitude', 103.6158);

        Http::assertSent(fn (HttpRequest $request): bool => str_contains($request->url(), '/reverse'));
    }

    public function test_checkout_reports_when_the_geocoding_provider_is_unavailable(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'nominatim.openstreetmap.org/search*' => Http::response([], 503),
        ]);
        $customer = User::create([
            'name' => 'Unavailable Map Customer',
            'email' => 'unavailable-map-customer@example.com',
            'password' => 'password-long',
        ]);

        $this->actingAs($customer)
            ->postJson(route('checkout.shipping-location.address'), ['address' => 'Jalan Jambi'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Layanan peta sedang tidak tersedia. Coba lagi sebentar.');
    }

    public function test_delivery_checkout_does_not_create_orders_when_route_estimation_fails(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'router.project-osrm.org/route/v1/driving/*' => Http::response([], 503),
        ]);
        $branch = Branch::create([
            'code' => 'HANDIL',
            'name' => 'Handil',
            'address' => 'Jambi',
            'longitude' => 103.5900,
            'latitude' => -1.6200,
            'payment_bank_name' => 'Bank Jambi',
            'payment_account_name' => 'Roomstock Handil',
            'payment_account_number' => '1234567890',
        ]);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Jambi Boxy Tee',
            'slug' => 'jambi-boxy-tee',
            'price' => 100000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-MNS-101',
            'cost_price' => 50000,
        ]);
        Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 4,
        ]);
        $customer = User::create([
            'name' => 'Pelanggan',
            'email' => 'failed-route@example.com',
            'password' => 'password-long',
            'role' => 'customer',
        ]);
        $cart = $customer->cart()->create();
        $cart->items()->create([
            'product_variant_id' => $variant->id,
            'branch_id' => $branch->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer)->from(route('checkout.create'))->post(route('checkout.store'), [
            'fulfillment_method' => 'delivery',
            'payment_method' => 'bank_transfer',
            'recipient_name' => 'Pelanggan',
            'recipient_phone' => '08123456789',
            'shipping_address' => 'Jl. Jambi',
            'destination_latitude' => -1.6000,
            'destination_longitude' => 103.6100,
        ])->assertRedirect(route('checkout.create'))->assertSessionHasErrors('shipping_address');

        Http::assertSent(fn (HttpRequest $request): bool => $request->hasHeader(
            'User-Agent',
            config('app.name').' ('.config('app.url').')',
        ) && $request->hasHeader('Referer', config('app.url')));
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_reserved' => 0,
        ]);
        $this->assertDatabaseCount('cart_items', 1);
    }

    public function test_midtrans_qris_checkout_uses_the_gopay_channel_for_snap_redirect(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123',
            ], 201),
        ]);
        ['customer' => $customer, 'order' => $order, 'payment' => $payment] = $this->createMidtransOrder();

        $this->actingAs($customer)
            ->post(route('orders.midtrans.start', $order))
            ->assertRedirect('https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'provider' => 'midtrans',
            'status' => 'pending',
            'gateway_order_id' => $order->order_number,
            'gateway_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123',
        ]);
        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            && $request->data()['transaction_details']['gross_amount'] === 10000
            && $request->data()['enabled_payments'] === ['gopay']);
    }

    public function test_midtrans_payment_start_requires_gateway_configuration(): void
    {
        Http::preventStrayRequests();
        config(['services.midtrans.server_key' => null]);
        ['customer' => $customer, 'order' => $order, 'payment' => $payment] = $this->createMidtransOrder();

        $this->actingAs($customer)
            ->from(route('orders.index'))
            ->post(route('orders.midtrans.start', $order))
            ->assertRedirect(route('orders.index'))
            ->assertSessionHas('error', 'Pembayaran otomatis belum siap. Periksa konfigurasi Midtrans dan nominal pesanan.');

        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'awaiting_upload',
            'gateway_order_id' => null,
        ]);
        Http::assertNothingSent();
    }

    public function test_midtrans_notification_with_an_invalid_signature_does_not_mark_order_paid(): void
    {
        Http::preventStrayRequests();
        ['order' => $order, 'payment' => $payment] = $this->createMidtransOrder();
        $payment->update([
            'status' => 'pending',
            'gateway_order_id' => $order->order_number,
            'gateway_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test',
        ]);

        $this->postJson(route('midtrans.notification'), [
            'order_id' => $order->order_number,
            'status_code' => '200',
            'gross_amount' => '10000.00',
            'signature_key' => str_repeat('0', 128),
        ])->assertUnauthorized();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'awaiting_payment']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'pending']);
        Http::assertNothingSent();
    }

    public function test_midtrans_notification_requires_a_signature_secret_before_processing(): void
    {
        config(['services.midtrans.signature_secret_key' => null]);
        Http::preventStrayRequests();
        ['order' => $order, 'payment' => $payment] = $this->createMidtransOrder();
        $payment->update([
            'status' => 'pending',
            'gateway_order_id' => $order->order_number,
            'gateway_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test',
        ]);

        $this->postJson(route('midtrans.notification'), [
            'order_id' => $order->order_number,
            'status_code' => '200',
            'gross_amount' => '10000.00',
            'signature_key' => str_repeat('0', 128),
        ])->assertServiceUnavailable();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'awaiting_payment']);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'pending']);
        Http::assertNothingSent();
    }

    public function test_production_midtrans_settlement_notification_completes_the_order_automatically(): void
    {
        $serverKey = 'Mid-server-production-test-key';
        $signatureSecretKey = 'Mid-signature-production-test-key';
        config([
            'services.midtrans.server_key' => $serverKey,
            'services.midtrans.signature_secret_key' => $signatureSecretKey,
            'services.midtrans.is_production' => true,
        ]);
        Http::preventStrayRequests();
        ['customer' => $customer, 'order' => $order, 'payment' => $payment] = $this->createMidtransOrder();
        Http::fake([
            'app.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'production-snap-token',
                'redirect_url' => 'https://app.midtrans.com/snap/v2/vtweb/production-snap-token',
            ], 201),
            'api.midtrans.com/v2/'.$order->order_number.'/status' => Http::response([
                'order_id' => $order->order_number,
                'gross_amount' => '10000.00',
                'transaction_id' => 'production-transaction-123',
                'transaction_status' => 'settlement',
                'status_code' => '200',
            ]),
        ]);

        $this->actingAs($customer)
            ->post(route('orders.midtrans.start', $order))
            ->assertRedirect('https://app.midtrans.com/snap/v2/vtweb/production-snap-token');

        $notification = [
            'order_id' => $order->order_number,
            'status_code' => '200',
            'gross_amount' => '10000.00',
        ];
        $notification['signature_key'] = hash(
            'sha512',
            $notification['order_id'].$notification['status_code'].$notification['gross_amount'].$signatureSecretKey,
        );

        $this->postJson(route('midtrans.notification'), $notification)->assertOk();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'paid',
            'reserved_until' => null,
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'verified',
            'gateway_transaction_id' => 'production-transaction-123',
        ]);
        Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://api.midtrans.com/v2/'.$order->order_number.'/status');
    }

    public function test_midtrans_notification_marks_payment_paid_only_after_server_status_confirms_settlement(): void
    {
        Http::preventStrayRequests();
        $signatureSecretKey = 'SB-Mid-signature-test-key';
        ['order' => $order, 'payment' => $payment] = $this->createMidtransOrder();
        $payment->update([
            'status' => 'pending',
            'gateway_order_id' => $order->order_number,
            'gateway_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test',
        ]);
        $notification = [
            'order_id' => $order->order_number,
            'status_code' => '200',
            'gross_amount' => '10000.00',
        ];
        $notification['signature_key'] = hash(
            'sha512',
            $notification['order_id'].$notification['status_code'].$notification['gross_amount'].$signatureSecretKey,
        );
        Http::fake([
            'api.sandbox.midtrans.com/v2/'.$order->order_number.'/status' => Http::response([
                'order_id' => $order->order_number,
                'gross_amount' => '10000.00',
                'transaction_id' => 'midtrans-transaction-123',
                'transaction_status' => 'settlement',
                'status_code' => '200',
            ]),
        ]);

        $this->postJson(route('midtrans.notification'), $notification)->assertOk();
        $this->postJson(route('midtrans.notification'), $notification)->assertOk();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'paid',
            'reserved_until' => null,
        ]);
        $this->assertNotNull($order->fresh()->paid_at);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'verified',
            'gateway_transaction_id' => 'midtrans-transaction-123',
        ]);
        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://api.sandbox.midtrans.com/v2/'.$order->order_number.'/status');
    }

    public function test_midtrans_notification_does_not_trust_a_settlement_claim_without_server_confirmation(): void
    {
        Http::preventStrayRequests();
        $signatureSecretKey = 'SB-Mid-signature-test-key';
        ['order' => $order, 'payment' => $payment] = $this->createMidtransOrder();
        $payment->update([
            'status' => 'pending',
            'gateway_order_id' => $order->order_number,
            'gateway_redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/test',
        ]);
        $notification = [
            'order_id' => $order->order_number,
            'status_code' => '200',
            'gross_amount' => '10000.00',
        ];
        $notification['signature_key'] = hash(
            'sha512',
            $notification['order_id'].$notification['status_code'].$notification['gross_amount'].$signatureSecretKey,
        );
        Http::fake([
            'api.sandbox.midtrans.com/v2/'.$order->order_number.'/status' => Http::response([
                'order_id' => $order->order_number,
                'gross_amount' => '10000.00',
                'transaction_id' => 'midtrans-transaction-pending',
                'transaction_status' => 'pending',
                'status_code' => '201',
            ]),
        ]);

        $this->postJson(route('midtrans.notification'), $notification)->assertOk();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'awaiting_payment']);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'pending',
            'gateway_transaction_id' => 'midtrans-transaction-pending',
        ]);
    }

    public function test_midtrans_notification_does_not_downgrade_payment_received_after_cancellation(): void
    {
        Http::preventStrayRequests();
        $signatureSecretKey = 'SB-Mid-signature-test-key';
        ['order' => $order, 'payment' => $payment] = $this->createMidtransOrder();
        $order->update(['status' => 'cancelled']);
        $payment->update([
            'status' => 'paid_after_cancellation',
            'gateway_order_id' => $order->order_number,
        ]);
        $notification = [
            'order_id' => $order->order_number,
            'status_code' => '200',
            'gross_amount' => '10000.00',
        ];
        $notification['signature_key'] = hash(
            'sha512',
            $notification['order_id'].$notification['status_code'].$notification['gross_amount'].$signatureSecretKey,
        );
        Http::fake([
            'api.sandbox.midtrans.com/v2/'.$order->order_number.'/status' => Http::response([
                'order_id' => $order->order_number,
                'gross_amount' => '10000.00',
                'transaction_id' => 'midtrans-transaction-pending',
                'transaction_status' => 'pending',
                'status_code' => '201',
            ]),
        ]);

        $this->postJson(route('midtrans.notification'), $notification)->assertOk();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'cancelled']);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'paid_after_cancellation',
        ]);
    }

    public function test_unpaid_midtrans_delivery_order_is_cancelled_after_its_two_hour_reservation(): void
    {
        ['order' => $order, 'payment' => $payment] = $this->createMidtransOrder();
        $order->update(['reserved_until' => now()->subMinute()]);
        $payment->update(['status' => 'pending']);

        $this->artisan('roomstock:release-expired-reservations')->assertExitCode(0);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'cancelled',
            'reserved_until' => null,
        ]);
        $this->assertDatabaseHas('payments', [
            'id' => $payment->id,
            'status' => 'expired',
        ]);
    }

    public function test_only_owner_can_update_shipping_settings_and_branch_coordinates(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $owner = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'shipping-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $this->actingAs($owner)->withSession(['admin_otp_verified' => true])
            ->patch(route('admin.shipping.update'), [
                'base_fee' => 12000,
                'included_distance_km' => 4,
                'per_kilometer_fee' => 3000,
                'additional_fee' => 500,
            ])->assertRedirect();
        $this->patch(route('admin.branches.location.update', $branch), [
            'latitude' => -1.6200,
            'longitude' => 103.5900,
        ])->assertRedirect();

        $this->assertDatabaseHas('shipping_settings', [
            'id' => 1,
            'base_fee' => 12000,
            'included_distance_km' => 4,
            'per_kilometer_fee' => 3000,
            'additional_fee' => 500,
        ]);
        $this->assertDatabaseHas('branches', [
            'id' => $branch->id,
            'latitude' => -1.6200,
            'longitude' => 103.5900,
        ]);

        $staff = User::create([
            'name' => 'Admin Handil',
            'email' => 'shipping-staff@example.com',
            'password' => 'password-long',
            'role' => 'branch_admin',
            'branch_id' => $branch->id,
        ]);
        $this->actingAs($staff)->withSession(['admin_otp_verified' => true])
            ->patch(route('admin.shipping.update'), [
                'base_fee' => 1,
                'included_distance_km' => 1,
                'per_kilometer_fee' => 1,
                'additional_fee' => 1,
            ])->assertForbidden();
        $this->patch(route('admin.branches.location.update', $branch), [
            'latitude' => -1.6000,
            'longitude' => 103.6000,
        ])->assertForbidden();
    }

    public function test_unpaid_pickup_reservations_expire_after_24_hours_without_cancelling_paid_or_review_orders(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->startOfSecond());
        $branch = Branch::create([
            'code' => 'HANDIL',
            'name' => 'Handil',
            'address' => 'Jambi',
            'payment_bank_name' => 'Bank Jambi',
            'payment_account_name' => 'Roomstock Handil',
            'payment_account_number' => '1234567890',
        ]);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Jambi Boxy Tee',
            'slug' => 'jambi-boxy-tee',
            'price' => 100000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-MNS-101',
            'cost_price' => 50000,
        ]);
        Inventory::create([
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 5,
        ]);
        $customer = User::create([
            'name' => 'Pelanggan',
            'email' => 'pickup-expiry@example.com',
            'password' => 'password-long',
            'role' => 'customer',
        ]);
        $cart = $customer->cart()->create();
        $addItem = static function () use ($cart, $variant, $branch): void {
            $cart->items()->create([
                'product_variant_id' => $variant->id,
                'branch_id' => $branch->id,
                'quantity' => 1,
            ]);
        };
        $checkout = function (string $paymentMethod) use ($customer): void {
            $this->actingAs($customer)->post(route('checkout.store'), [
                'fulfillment_method' => 'pickup',
                'payment_method' => $paymentMethod,
                'recipient_name' => 'Pelanggan',
                'recipient_phone' => '08123456789',
            ])->assertRedirect(route('orders.index'));
        };

        $addItem();
        $checkout('cash');
        $unpaidOrder = CustomerOrder::where('user_id', $customer->id)->latest('id')->firstOrFail();
        $this->assertSame(now()->copy()->addHours(24)->timestamp, $unpaidOrder->reserved_until->timestamp);

        $addItem();
        $checkout('cash');
        $paidOrder = CustomerOrder::where('user_id', $customer->id)->latest('id')->firstOrFail();
        $paidOrder->update(['status' => 'paid', 'paid_at' => now(), 'reserved_until' => null]);
        $paidOrder->payment()->update(['status' => 'verified', 'verified_at' => now()]);

        $addItem();
        $checkout('bank_transfer');
        $reviewOrder = CustomerOrder::where('user_id', $customer->id)->latest('id')->firstOrFail();
        $reviewOrder->payment()->update(['provider' => 'manual']);
        $this->post(route('orders.proof', $reviewOrder), [
            'proof' => UploadedFile::fake()->createWithContent(
                'transfer-proof.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r4UAAAAASUVORK5CYII=')
            ),
        ])->assertRedirect();
        $this->assertDatabaseHas('orders', ['id' => $reviewOrder->id, 'status' => 'payment_review']);

        $this->travel(25)->hours();
        $this->artisan('roomstock:release-expired-reservations')->assertExitCode(0);

        $this->assertDatabaseHas('orders', [
            'id' => $unpaidOrder->id,
            'status' => 'cancelled',
            'reserved_until' => null,
        ]);
        $this->assertDatabaseHas('payments', ['order_id' => $unpaidOrder->id, 'status' => 'expired']);
        $this->assertDatabaseHas('orders', ['id' => $paidOrder->id, 'status' => 'paid']);
        $this->assertDatabaseHas('payments', ['order_id' => $paidOrder->id, 'status' => 'verified']);
        $this->assertDatabaseHas('orders', ['id' => $reviewOrder->id, 'status' => 'payment_review']);
        $this->assertDatabaseHas('payments', ['order_id' => $reviewOrder->id, 'status' => 'under_review']);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $branch->id,
            'product_variant_id' => $variant->id,
            'qty_reserved' => 2,
        ]);
    }

    public function test_roomstock_seeder_creates_system_data_without_demo_products_or_vouchers(): void
    {
        $this->seed();

        $response = $this->get(route('store.home'));

        $response->assertOk()
            ->assertSee('Toko fashion sehari-hari')
            ->assertSee(asset('images/roomstock-logo.png'), false)
            ->assertSee('Belum ada produk')
            ->assertSee('Olahraga')
            ->assertDontSee('Portal staf')
            ->assertDontSee('CURATED STREETWEAR')
            ->assertDontSee('Furniture &amp; Home Living');
        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee(route('admin.login'), false);
        $this->get(route('admin.login'))->assertOk()->assertSee('verifikasi ke email');
        $this->get(route('store.about'))->assertOk()->assertSee('118K+');
        $this->assertDatabaseCount('products', 0);
        $this->assertDatabaseCount('product_variants', 0);
        $this->assertDatabaseCount('inventories', 0);
        $this->assertDatabaseCount('vouchers', 0);
        $this->assertDatabaseHas('categories', ['name' => 'Pria', 'slug' => 'pria', 'is_active' => true]);
        $this->assertDatabaseHas('branches', [
            'code' => 'HANDIL',
            'address' => 'Jl. Sumatera No. 7b, RT. 10, Kel. Kebun Handil, Kec. Jelutung, Kota Jambi 36137',
        ]);
    }

    public function test_staff_can_add_product_color_variant_for_customer_selection(): void
    {
        $branch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Roomstock Tee',
            'slug' => 'roomstock-tee-variants',
            'price' => 169000,
        ]);
        ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-TEE-BLUE-M',
            'size' => 'M',
            'color' => 'Biru',
            'cost_price' => 90000,
        ]);
        $staff = User::create([
            'name' => 'Roomstock Owner',
            'email' => 'variant-owner@example.com',
            'password' => 'password-long',
            'role' => 'owner',
        ]);

        $response = $this->actingAs($staff)->withSession(['admin_otp_verified' => true])
            ->from(route('admin.products.index'))
            ->post(route('admin.products.variants.store', $product), [
                'sku' => 'RS-TEE-RED-M',
                'size' => 'M',
                'color' => 'Merah',
                'cost_price' => 90000,
            ]);

        $redVariant = ProductVariant::where('sku', 'RS-TEE-RED-M')->firstOrFail();
        $response->assertRedirect(route('admin.products.index').'#sku-'.$redVariant->id);
        $this->assertDatabaseHas('product_variants', [
            'id' => $redVariant->id,
            'product_id' => $product->id,
            'size' => 'M',
            'color' => 'Merah',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('inventories', [
            'branch_id' => $branch->id,
            'product_variant_id' => $redVariant->id,
            'qty_on_hand' => 0,
        ]);

        $customer = User::create([
            'name' => 'Roomstock Customer',
            'email' => 'variant-customer@example.com',
            'password' => 'password-long',
        ]);
        $this->actingAs($customer)->get(route('store.product', $product->slug))
            ->assertOk()
            ->assertSee('Pilih ukuran')
            ->assertSee('Pilih warna')
            ->assertSee('id="product-size"', false)
            ->assertSee('id="product-color"', false)
            ->assertDontSee('Pilih kombinasi')
            ->assertSee('Biru')
            ->assertSee('Merah');
    }

    public function test_customer_cart_only_offers_branches_with_available_stock(): void
    {
        $soldOutBranch = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $availableBranch = Branch::create(['code' => 'ARIZONA', 'name' => 'Arizona', 'address' => 'Jambi']);
        $category = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Roomstock Tee',
            'slug' => 'roomstock-tee-cart-stock',
            'price' => 169000,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RS-TEE-STOCK-M',
            'size' => 'M',
            'cost_price' => 90000,
        ]);
        Inventory::create([
            'branch_id' => $soldOutBranch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 0,
        ]);
        Inventory::create([
            'branch_id' => $availableBranch->id,
            'product_variant_id' => $variant->id,
            'qty_on_hand' => 3,
        ]);
        $customer = User::create([
            'name' => 'Roomstock Customer',
            'email' => 'cart-stock-customer@example.com',
            'password' => 'password-long',
        ]);
        $customer->cart()->create()->items()->create([
            'product_variant_id' => $variant->id,
            'branch_id' => $soldOutBranch->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customer)->get(route('cart.index'))
            ->assertOk()
            ->assertSee('Pilih toko tersedia')
            ->assertSee('Handil — stok habis')
            ->assertSee('Arizona')
            ->assertSee('data-cart-auto-update', false)
            ->assertDontSee('Perbarui');
    }

    public function test_success_notifications_render_as_dismissible_toasts(): void
    {
        $this->withSession(['success' => 'Perubahan berhasil disimpan.'])
            ->get(route('store.home'))
            ->assertOk()
            ->assertSee('class="notice notice-success toast"', false)
            ->assertSee('data-auto-dismiss', false)
            ->assertSee('Perubahan berhasil disimpan.');
    }

    public function test_customer_navigation_shows_account_tools_instead_of_guest_actions(): void
    {
        $customer = User::create([
            'name' => 'Roomstock Customer',
            'email' => 'member@example.com',
            'password' => 'password-long',
        ]);

        $this->actingAs($customer)->get(route('store.home'))
            ->assertOk()
            ->assertSee('Favorit')
            ->assertSee('Keranjang')
            ->assertSee('Pesanan')
            ->assertSee('Akun saya')
            ->assertDontSee('Gabung');
    }

    public function test_catalog_filters_by_category_and_available_branch_stock(): void
    {
        $handil = Branch::create(['code' => 'HANDIL', 'name' => 'Handil', 'address' => 'Jambi']);
        $sportsCategory = Category::create(['name' => 'Olahraga', 'slug' => 'olahraga']);
        $mensCategory = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $products = [
            ['name' => 'Dry-Fit Training Performance Tee', 'slug' => 'dry-fit-training-tee', 'category' => $sportsCategory, 'sku' => 'RS-TRAINING', 'stock' => 5],
            ['name' => 'Urban Runner Velocity Sneakers', 'slug' => 'urban-runner-sneakers', 'category' => $sportsCategory, 'sku' => 'RS-SNEAKERS', 'stock' => 0],
            ['name' => 'Jelutung Heavyweight Work Jacket', 'slug' => 'jelutung-work-jacket', 'category' => $mensCategory, 'sku' => 'RS-JACKET', 'stock' => 10],
        ];

        foreach ($products as $item) {
            $product = Product::create([
                'category_id' => $item['category']->id,
                'name' => $item['name'],
                'slug' => $item['slug'],
                'price' => 100000,
            ]);
            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'sku' => $item['sku'],
                'size' => 'M',
                'cost_price' => 50000,
            ]);
            Inventory::create([
                'branch_id' => $handil->id,
                'product_variant_id' => $variant->id,
                'qty_on_hand' => $item['stock'],
            ]);
        }

        $response = $this->get(route('store.catalog', [
            'category' => 'olahraga',
            'branch' => $handil->id,
            'sort' => 'stock-desc',
        ]));

        $response->assertOk()
            ->assertSee('Dry-Fit Training Performance Tee')
            ->assertDontSee('Urban Runner Velocity Sneakers')
            ->assertDontSee('Jelutung Heavyweight Work Jacket');
    }

    public function test_customers_can_filter_products_by_multiple_categories(): void
    {
        $women = Category::create(['name' => 'Wanita', 'slug' => 'wanita']);
        $sports = Category::create(['name' => 'Olahraga', 'slug' => 'olahraga']);
        $men = Category::create(['name' => 'Pria', 'slug' => 'pria']);
        $dualCategoryProduct = Product::create([
            'category_id' => $women->id,
            'name' => 'Women Sports Jacket',
            'slug' => 'women-sports-jacket',
            'price' => 250000,
        ]);
        $dualCategoryProduct->categories()->sync([$women->id, $sports->id]);
        Product::create([
            'category_id' => $women->id,
            'name' => 'Women Only Shirt',
            'slug' => 'women-only-shirt',
            'price' => 150000,
        ]);
        Product::create([
            'category_id' => $men->id,
            'name' => 'Men Only Shirt',
            'slug' => 'men-only-shirt',
            'price' => 150000,
        ]);

        $this->get(route('store.catalog', ['categories' => ['wanita', 'olahraga']]))
            ->assertOk()
            ->assertSee('Women Sports Jacket')
            ->assertSee('Women Only Shirt')
            ->assertDontSee('Men Only Shirt')
            ->assertSee('Olahraga · Wanita')
            ->assertSee('name="categories[]"', false);

        $this->get(route('store.product', $dualCategoryProduct->slug))
            ->assertOk()
            ->assertSee('Wanita · Olahraga');
    }

    /**
     * @return array{customer: User, order: CustomerOrder, payment: Payment}
     */
    private function createMidtransOrder(): array
    {
        $branch = Branch::create([
            'code' => 'MIDTRANS',
            'name' => 'Midtrans Test Branch',
            'address' => 'Jambi',
        ]);
        $customer = User::create([
            'name' => 'Midtrans Test Customer',
            'email' => 'midtrans-customer@example.com',
            'password' => 'password-long',
            'role' => 'customer',
        ]);
        $order = CustomerOrder::create([
            'order_number' => 'RS-MIDTRANS-TEST-1',
            'user_id' => $customer->id,
            'branch_id' => $branch->id,
            'status' => 'awaiting_payment',
            'fulfillment_method' => 'delivery',
            'recipient_name' => 'Midtrans Test Customer',
            'recipient_phone' => '08123456789',
            'shipping_address' => 'Alamat uji Jambi',
            'subtotal' => 10000,
            'shipping_fee' => 0,
            'discount_amount' => 0,
            'total' => 10000,
            'reserved_until' => now()->addHours(2),
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'method' => 'qris',
            'provider' => 'midtrans',
            'amount' => 10000,
            'status' => 'awaiting_upload',
        ]);

        return compact('customer', 'order', 'payment');
    }
}

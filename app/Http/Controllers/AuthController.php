<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\IndonesianMobileNumber;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function loginForm(): View
    {
        return view('guest.auth.login');
    }

    public function registerForm(): View
    {
        return view('guest.auth.register');
    }

    public function passwordRequestForm(): View
    {
        return view('guest.auth.password-request');
    }

    public function sendPasswordResetLink(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);
        $user = User::where('email', $data['email'])
            ->where('role', 'customer')
            ->where('is_active', true)
            ->first();

        if ($user) {
            Password::sendResetLink(['email' => $user->email]);
        }

        return back()->with('success', 'Jika email tersebut terdaftar sebagai akun pelanggan, tautan reset akan dikirim.');
    }

    public function passwordResetForm(string $token): View
    {
        return view('guest.auth.password-reset', [
            'token' => $token,
            'email' => request()->query('email', ''),
        ]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $customer = User::where('email', $data['email'])
            ->where('role', 'customer')
            ->where('is_active', true)
            ->exists();

        if (! $customer) {
            throw ValidationException::withMessages([
                'email' => 'Tautan reset tidak valid atau sudah kedaluwarsa.',
            ]);
        }

        $status = Password::reset($data, function (User $user, string $password): void {
            if ($user->role !== 'customer' || ! $user->is_active) {
                throw ValidationException::withMessages([
                    'email' => 'Tautan reset tidak valid atau sudah kedaluwarsa.',
                ]);
            }

            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60),
            ])->save();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'Tautan reset tidak valid atau sudah kedaluwarsa.',
            ]);
        }

        return redirect()->route('login')->with('success', 'Kata sandi berhasil diubah. Silakan masuk.');
    }

    public function register(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', new IndonesianMobileNumber],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
        $data['role'] = 'customer';

        $user = User::create($data);
        $request->session()->put('pending_email_verification', $user->email);
        $user->sendEmailVerificationNotification();

        return redirect()->route('verification.notice')
            ->with('status', 'Tautan verifikasi telah dikirim ke email Anda. Periksa kotak masuk atau folder spam.');
    }

    public function verificationNotice(): View
    {
        return view('guest.auth.verify-email', [
            'email' => session('pending_email_verification'),
        ]);
    }

    public function resendVerificationEmail(Request $request): RedirectResponse
    {
        $email = $request->session()->get('pending_email_verification');
        $user = is_string($email) ? User::where('email', $email)->first() : null;

        if (! $user || $user->isStaff() || ! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => 'Sesi verifikasi tidak berlaku. Silakan daftar atau masuk kembali.',
            ]);
        }

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('login')->with('success', 'Email Anda sudah diverifikasi. Silakan masuk.');
        }

        $user->sendEmailVerificationNotification();

        return back()->with('status', 'Tautan verifikasi baru telah dikirim ke email Anda.');
    }

    public function verifyEmail(Request $request, int $id, string $hash): RedirectResponse
    {
        $user = User::findOrFail($id);
        abort_unless($user->role === 'customer' && $user->is_active, 404);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $request->session()->forget('pending_email_verification');

        return redirect()->route('login')->with('success', 'Email berhasil diverifikasi. Silakan masuk.');
    }

    public function login(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }

        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);
        $rateLimitKey = 'customer-login:'.Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($rateLimitKey, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam beberapa menit.',
            ]);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($rateLimitKey, 300);

            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak sesuai.']);
        }

        $request->session()->regenerate();
        $user = $request->user();

        if (! $user->is_active || $user->isStaff()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            RateLimiter::hit($rateLimitKey, 300);

            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak sesuai.']);
        }

        RateLimiter::clear($rateLimitKey);

        if (! $user->hasVerifiedEmail()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->put('pending_email_verification', $user->email);

            return redirect()->route('verification.notice')
                ->with('status', 'Verifikasi email Anda sebelum menggunakan akun Roomstock.');
        }

        $request->session()->forget('pending_email_verification');

        return $this->redirectCustomerAfterLogin($request)->with('success', 'Berhasil masuk.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('store.home')->with('success', 'Anda telah keluar.');
    }
}

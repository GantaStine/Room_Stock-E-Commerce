<?php

namespace App\Http\Controllers;

use App\Mail\AdminOtpMail;
use App\Models\AdminOtpChallenge;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminAuthController extends Controller
{
    public function form(): View
    {
        return view('admin.login');
    }

    public function requestOtp(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $key = 'admin-otp:'.strtolower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi dalam beberapa menit.']);
        }

        RateLimiter::hit($key, 300);
        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! $user->is_active || ! $user->isStaff() || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Kredensial staf tidak valid.']);
        }

        $this->sendOtp($user);
        $request->session()->put('pending_admin_email', $user->email);

        return back()->with('otp_sent', 'Kode verifikasi telah dikirim ke email staf Anda.');
    }

    public function resendOtp(Request $request): RedirectResponse
    {
        $email = $request->session()->get('pending_admin_email');
        $user = $email ? User::where('email', $email)->first() : null;

        if (! $user || ! $user->is_active || ! $user->isStaff()) {
            $request->session()->forget('pending_admin_email');

            throw ValidationException::withMessages([
                'email' => 'Sesi masuk staf tidak berlaku. Silakan mulai kembali.',
            ]);
        }

        $key = 'admin-otp:'.strtolower($user->email).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'code' => 'Terlalu banyak permintaan OTP. Coba lagi dalam beberapa menit.',
            ]);
        }

        RateLimiter::hit($key, 300);
        $this->sendOtp($user);

        return back()->with('otp_sent', 'Kode verifikasi baru telah dikirim ke email staf Anda.');
    }

    public function cancelOtp(Request $request): RedirectResponse
    {
        $email = $request->session()->get('pending_admin_email');
        $user = $email ? User::where('email', $email)->first() : null;

        if ($user) {
            AdminOtpChallenge::where('user_id', $user->id)
                ->whereNull('consumed_at')
                ->delete();
        }

        $request->session()->forget('pending_admin_email');

        return redirect()->route('admin.login')->with('success', 'Proses verifikasi dibatalkan. Silakan masuk kembali.');
    }

    public function verifyOtp(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $failureMessage = 'Kode tidak berlaku. Silakan mulai kembali dari halaman masuk admin.';
        $user = DB::transaction(function () use ($request, $data, &$failureMessage): ?User {
            $email = $request->session()->get('pending_admin_email');
            $user = $email ? User::where('email', $email)->lockForUpdate()->first() : null;
            $challenge = $user
                ? AdminOtpChallenge::where('user_id', $user->id)
                    ->whereNull('consumed_at')
                    ->latest()
                    ->lockForUpdate()
                    ->first()
                : null;

            if (! $user || ! $user->is_active || ! $user->isStaff() || ! $challenge ||
                $challenge->expires_at->isPast() || $challenge->attempts >= 5) {
                return null;
            }

            if (! Hash::check($data['code'], $challenge->code_hash)) {
                $challenge->increment('attempts');
                $failureMessage = 'Kode verifikasi salah.';

                return null;
            }

            $challenge->update(['consumed_at' => now()]);

            return $user;
        });

        if (! $user) {
            throw ValidationException::withMessages(['code' => $failureMessage]);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget('pending_admin_email');
        $request->session()->put('admin_otp_verified', true);
        RateLimiter::clear('admin-otp:'.strtolower($user->email).'|'.$request->ip());

        return redirect()->route('admin.dashboard')->with('success', 'Selamat datang di panel Roomstock.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login')->with('success', 'Sesi admin telah berakhir.');
    }

    private function sendOtp(User $user): void
    {
        $code = (string) random_int(100000, 999999);
        AdminOtpChallenge::where('user_id', $user->id)->whereNull('consumed_at')->delete();
        AdminOtpChallenge::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(3),
        ]);

        Mail::to($user->email)->send(new AdminOtpMail($code));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class SocialAuthController extends Controller
{
    private const PROVIDERS = ['google'];

    public function redirect(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);

        if (! $this->isConfigured($provider)) {
            return redirect()->route('login')->with('error', 'Login '.$this->providerName($provider).' belum dikonfigurasi untuk website ini.');
        }

        $driver = Socialite::driver($provider);

        $driver->scopes(['openid', 'email', 'profile']);

        return $driver->redirect();
    }

    public function callback(Request $request, string $provider): RedirectResponse
    {
        abort_unless(in_array($provider, self::PROVIDERS, true), 404);

        if ($request->filled('error') || ! $this->isConfigured($provider)) {
            return redirect()->route('login')->with('error', 'Login '.$this->providerName($provider).' dibatalkan atau belum dikonfigurasi.');
        }

        try {
            $driver = Socialite::driver($provider);
            $socialUser = $driver->user();
        } catch (InvalidStateException) {
            return redirect()->route('login')->with('error', 'Sesi login sosial tidak valid atau sudah kedaluwarsa. Silakan coba lagi.');
        }

        $providerUserId = trim((string) $socialUser->getId());

        if ($providerUserId === '') {
            return redirect()->route('login')->with('error', 'Penyedia login tidak mengirim identitas akun yang valid.');
        }

        $account = SocialAccount::with('user')
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->first();

        if ($account) {
            $user = $account->user;
        } else {
            $email = Str::lower(trim((string) $socialUser->getEmail()));

            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $this->hasVerifiedProviderEmail($provider, $socialUser)) {
                return redirect()->route('login')->with(
                    'error',
                    'Penyedia login tidak mengonfirmasi email Anda. Silakan daftar atau masuk menggunakan email dan kata sandi.'
                );
            }

            $user = DB::transaction(function () use ($email, $provider, $providerUserId, $socialUser): ?User {
                $account = SocialAccount::with('user')
                    ->where('provider', $provider)
                    ->where('provider_user_id', $providerUserId)
                    ->lockForUpdate()
                    ->first();

                if ($account) {
                    return $account->user;
                }

                $user = User::where('email', $email)->lockForUpdate()->first();

                if ($user && ($user->role !== 'customer' || ! $user->is_active)) {
                    return null;
                }

                if ($user && SocialAccount::where('user_id', $user->id)->where('provider', $provider)->exists()) {
                    return null;
                }

                if (! $user) {
                    $user = User::create([
                        'name' => $socialUser->getName() ?: Str::before($email, '@'),
                        'email' => $email,
                        'password' => Str::random(64),
                        'role' => 'customer',
                    ]);
                }

                if (! $user->hasVerifiedEmail()) {
                    $user->markEmailAsVerified();
                    event(new Verified($user));
                }

                SocialAccount::create([
                    'user_id' => $user->id,
                    'provider' => $provider,
                    'provider_user_id' => $providerUserId,
                ]);

                return $user;
            });
        }

        if (! $user || $user->role !== 'customer' || ! $user->is_active) {
            return redirect()->route('login')->with('error', 'Akun ini tidak dapat digunakan untuk login pelanggan.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return $this->redirectCustomerAfterLogin($request)->with('success', 'Berhasil masuk dengan '.$this->providerName($provider).'.');
    }

    private function isConfigured(string $provider): bool
    {
        $service = config('services.'.$provider, []);
        $hasClient = filled($service['client_id'] ?? null) && filled($service['redirect'] ?? null);

        return $hasClient && filled($service['client_secret'] ?? null);
    }

    private function hasVerifiedProviderEmail(string $provider, SocialiteUser $socialUser): bool
    {
        $rawUser = method_exists($socialUser, 'getRaw') ? $socialUser->getRaw() : [];

        return match ($provider) {
            'google' => filter_var($rawUser['email_verified'] ?? $rawUser['verified_email'] ?? false, FILTER_VALIDATE_BOOLEAN),
            default => false,
        };
    }

    private function providerName(string $provider): string
    {
        return 'Google';
    }
}

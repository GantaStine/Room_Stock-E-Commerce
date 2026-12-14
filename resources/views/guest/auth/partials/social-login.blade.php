@php
    $socialProviders = [];
    if (filled(config('services.google.client_id'))
        && filled(config('services.google.client_secret'))
        && filled(config('services.google.redirect'))) {
        $socialProviders['google'] = ['Google', 'G'];
    }
@endphp

@if($socialProviders)
    <div class="social-divider"><span>atau lanjutkan dengan</span></div>
    <div class="social-login-list">
        @foreach($socialProviders as $provider => [$label, $mark])
            <a class="social-login-button social-login-{{ $provider }}" href="{{ route('social.redirect', $provider) }}">
                <span class="social-login-mark" aria-hidden="true">{{ $mark }}</span>
                <span>Lanjutkan dengan {{ $label }}</span>
            </a>
        @endforeach
    </div>
@else
    <p class="social-login-note">Login Google tersedia setelah OAuth dikonfigurasi untuk website ini.</p>
@endif

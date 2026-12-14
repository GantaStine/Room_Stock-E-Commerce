@extends('layouts.app')
@section('title', 'Masuk')
@section('content')
<div class="auth-wrap"><div class="auth-card">
    <span class="eyebrow">Senang bertemu kembali</span><h1>Masuk ke akun</h1><p class="muted">Gunakan email terverifikasi dan kata sandi Roomstock Anda, atau lanjutkan dengan akun sosial.</p>
    <form method="post" action="{{ route('login.submit') }}">@csrf
        <label class="field"><span>Email</span><input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
        <div class="field">
            <div class="auth-field-heading"><label for="login-password">Kata sandi</label><a href="{{ route('password.request') }}">Lupa kata sandi?</a></div>
            <input id="login-password" type="password" name="password" autocomplete="current-password" required>
        </div>
        <label style="display:flex;align-items:center;gap:.5rem;font-size:.84rem;margin:0 0 1rem"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
        <button class="button" type="submit" style="width:100%">Masuk →</button>
    </form>
    @include('guest.auth.partials.social-login')
    <p class="auth-switch">Belum punya akun? <a href="{{ route('register') }}">Daftar sekarang</a></p>
</div></div>
@endsection

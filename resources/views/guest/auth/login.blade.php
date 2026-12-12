@extends('layouts.app')
@section('title', 'Masuk')
@section('content')
<div class="auth-wrap"><div class="auth-card">
    <span class="eyebrow">Senang bertemu kembali</span><h1>Masuk ke akun</h1><p class="muted">Lanjutkan belanja dan lacak pesanan Roomstock Anda.</p>
    <form method="post" action="{{ route('login.submit') }}">@csrf
        <label class="field"><span>Email</span><input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
        <label class="field"><span>Kata sandi</span><input type="password" name="password" autocomplete="current-password" required></label>
        <label style="display:flex;align-items:center;gap:.5rem;font-size:.84rem;margin:0 0 1rem"><input type="checkbox" name="remember" value="1"> Ingat saya</label>
        <button class="button" type="submit" style="width:100%">Masuk →</button>
    </form>
    <p class="auth-switch">Belum punya akun? <a href="{{ route('register') }}">Daftar sekarang</a></p>
</div></div>
@endsection

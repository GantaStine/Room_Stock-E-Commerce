@extends('layouts.app')
@section('title', 'Masuk staf')
@section('content')
<div class="auth-wrap admin-auth-wrap"><div class="auth-card">
    <span class="eyebrow">Ruang kerja internal</span><h1>Masuk Admin</h1>
    @if(session('pending_admin_email'))
        <p class="muted">Kode enam digit telah dikirim ke <strong>{{ session('pending_admin_email') }}</strong>. Kode berlaku tiga menit, Jangan beritahu kode OTP yang dikirimkan kesiapapun.</p>
        <form method="post" action="{{ route('admin.otp.verify') }}">@csrf
            <label class="field"><span>Kode OTP</span><input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required autofocus></label>
            <button class="button" type="submit" style="width:100%">Verifikasi</button>
        </form>
        <div class="auth-actions">
            <form method="post" action="{{ route('admin.otp.resend') }}">@csrf<button class="auth-text-button" type="submit">Kirim ulang kode OTP</button></form>
            <form method="post" action="{{ route('admin.otp.cancel') }}">@csrf<button class="auth-text-button" type="submit">Kembali ke Halaman masuk</button></form>
        </div>
    @else
        <p class="muted">Masuk dengan kredensial Admin. Sistem akan mengirim kode verifikasi ke email terdaftar.</p>
        <form method="post" action="{{ route('admin.otp.request') }}">@csrf
            <label class="field"><span>Email Admin</span><input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required></label>
            <label class="field"><span>Kata sandi</span><input type="password" name="password" autocomplete="current-password" required></label>
            <button class="button" type="submit" style="width:100%">Kirim kode OTP</button>
        </form>
    @endif
    <p class="auth-switch"><a href="{{ route('store.home') }}">Kembali ke toko</a></p>
</div></div>
@endsection

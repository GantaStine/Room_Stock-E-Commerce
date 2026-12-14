@extends('layouts.app')
@section('title', 'Daftar pelanggan')
@section('content')
<div class="auth-wrap"><div class="auth-card">
    <span class="eyebrow">Gaya sehari-hari dimulai di sini</span><h1>Buat akun Roomstock</h1><p class="muted">Gunakan email yang aktif dan kata sandi khusus Roomstock. Kami akan mengirim tautan untuk memverifikasi email Anda.</p>
    <form method="post" action="{{ route('register.submit') }}">@csrf
        <label class="field"><span>Nama lengkap</span><input name="name" value="{{ old('name') }}" autocomplete="name" required></label>
        <label class="field"><span>Email</span><input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
        <label class="field"><span>Nomor telepon (opsional)</span><input name="phone" value="{{ old('phone') }}" inputmode="numeric" pattern="08[0-9]{8,11}" maxlength="13" autocomplete="tel-national"><small>Isi 10–13 angka tanpa simbol, diawali 08.</small></label>
        <label class="field"><span>Kata sandi (minimal 8 karakter)</span><input type="password" name="password" autocomplete="new-password" required></label>
        <label class="field"><span>Ulangi kata sandi</span><input type="password" name="password_confirmation" autocomplete="new-password" required></label>
        <button class="button" type="submit" style="width:100%">Buat akun →</button>
    </form>
    @include('guest.auth.partials.social-login')
    <p class="auth-switch">Sudah terdaftar? <a href="{{ route('login') }}">Masuk</a></p>
</div></div>
@endsection

@extends('layouts.app')
@section('title', 'Atur ulang kata sandi')
@section('content')
<div class="auth-wrap"><div class="auth-card">
    <span class="eyebrow">Keamanan akun</span>
    <h1>Buat kata sandi baru</h1>
    <p class="muted">Gunakan kata sandi baru yang kuat dan belum pernah dipakai untuk akun Roomstock.</p>
    <form method="post" action="{{ route('password.update') }}">@csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label class="field"><span>Email</span><input type="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" required></label>
        <label class="field"><span>Kata sandi baru (minimal 8 karakter)</span><input type="password" name="password" autocomplete="new-password" required></label>
        <label class="field"><span>Ulangi kata sandi baru</span><input type="password" name="password_confirmation" autocomplete="new-password" required></label>
        <button class="button" type="submit" style="width:100%">Simpan kata sandi</button>
    </form>
    <p class="auth-switch"><a href="{{ route('login') }}">Kembali ke halaman masuk</a></p>
</div></div>
@endsection

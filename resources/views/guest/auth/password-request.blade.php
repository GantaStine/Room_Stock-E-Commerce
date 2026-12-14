@extends('layouts.app')
@section('title', 'Lupa kata sandi')
@section('content')
<div class="auth-wrap"><div class="auth-card">
    <span class="eyebrow">Bantuan akun</span>
    <h1>Lupa kata sandi?</h1>
    <p class="muted">Masukkan email akun pelanggan. Kami akan mengirim tautan untuk membuat kata sandi baru.</p>
    <form method="post" action="{{ route('password.email') }}">@csrf
        <label class="field"><span>Email</span><input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required></label>
        <button class="button" type="submit" style="width:100%">Kirim tautan reset</button>
    </form>
    <p class="auth-switch"><a href="{{ route('login') }}">Kembali ke halaman masuk</a></p>
</div></div>
@endsection

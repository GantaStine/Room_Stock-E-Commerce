@extends('layouts.app')
@section('title', 'Verifikasi email')
@section('content')
<div class="auth-wrap"><div class="auth-card">
    <span class="eyebrow">Satu langkah lagi</span><h1>Verifikasi email Anda</h1>
    <p class="muted">Kami perlu memastikan alamat email ini milik Anda sebelum akun dapat digunakan.</p>
    @if($email)
        <p class="muted">Tautan verifikasi dikirim ke <strong>{{ $email }}</strong>. Periksa juga folder spam.</p>
        <form method="post" action="{{ route('verification.send') }}">@csrf
            <button class="button" type="submit" style="width:100%">Kirim ulang tautan</button>
        </form>
    @else
        <p class="muted">Daftar atau masuk dengan email dan kata sandi Roomstock untuk menerima tautan verifikasi.</p>
    @endif
    @if(session('status'))
        <p class="muted" role="status">{{ session('status') }}</p>
    @endif
    @if($errors->any())
        <p class="muted" role="alert">{{ $errors->first() }}</p>
    @endif
    <p class="auth-switch"><a href="{{ route('login') }}">Kembali ke halaman masuk</a></p>
</div></div>
@endsection

@extends('layouts.app')
@section('title', 'Profil pelanggan')
@section('content')
<div class="store-intro"><div><span class="eyebrow">AKUN PELANGGAN · PENGATURAN</span><h1>Profil saya</h1><p class="muted">Kelola informasi kontak dan alamat pengiriman.</p></div></div>
<form class="auth-card" method="post" action="{{ route('profile.update') }}" autocomplete="off" style="max-width:760px;margin:0 auto">@csrf @method('PATCH')
    <h2>Informasi akun</h2>
    <div class="form-grid"><label class="field"><span>Nama lengkap</span><input name="name" value="{{ old('name',$user->name) }}" required></label><label class="field"><span>Email</span><input type="email" name="email" value="{{ old('email',$user->email) }}" required></label></div>
    <label class="field"><span>Nomor telepon</span><input name="phone" value="{{ old('phone',$user->phone) }}"></label>
    <label class="field"><span>Alamat utama</span><textarea name="address">{{ old('address',$user->address) }}</textarea></label>
    <hr style="border:0;border-top:1px solid var(--line);margin:1.5rem 0"><h3>Ganti kata sandi (opsional)</h3>
    <label class="field"><span>Kata sandi saat ini</span><input type="password" name="current_password" autocomplete="new-password"></label>
    <div class="form-grid"><label class="field"><span>Kata sandi baru</span><input type="password" name="password" autocomplete="new-password"></label><label class="field"><span>Ulangi kata sandi baru</span><input type="password" name="password_confirmation" autocomplete="new-password"></label></div>
    <button class="button">Simpan perubahan</button>
</form>
@endsection

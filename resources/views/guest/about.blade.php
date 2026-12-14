@extends('layouts.app')
@section('title', 'Tentang Roomstock Store Jambi')
@section('content')
<section class="about-hero">
    <div><span class="eyebrow">TENTANG ROOMSTOCK STORE JAMBI</span><h1>Toko streetwear dan fashion lokal terpercaya di Kota Jambi sejak 2014.</h1><p>Roomstock hadir untuk memenuhi kebutuhan gaya harian masyarakat Kota Jambi melalui kurasi produk <strong>Pria, Wanita, Olahraga, dan Aksesoris</strong>. Didukung komunitas lebih dari 118.000 pengikut media sosial dan tiga toko fisik, kini koleksi serta stok cabang terhubung dalam satu platform.</p><a class="button" href="{{ route('store.catalog') }}">Lihat koleksi kami →</a></div>
    <div class="about-stats"><div><strong>3 Toko</strong><span>Handil, Arizona &amp; Pattimura</span></div><div><strong>118K+</strong><span>Komunitas Instagram Jambi</span></div><div><strong>100%</strong><span>Sinkronisasi stok antar cabang</span></div></div>
</section>
<section class="section"><div class="section-head"><div><span class="eyebrow">ROOMSTOCK DI KOTA JAMBI</span><h2>Lokasi toko</h2></div></div><div class="branch-strip">
    @foreach($branches as $branch)<article class="panel branch-card"><span class="eyebrow">{{ $branch->code }}</span><h3>Roomstock Store {{ $branch->name }}</h3><p class="muted">{{ $branch->address }}</p><strong>{{ $branch->opening_hours }}</strong>@if($branch->instagram_handle)<span class="footer-note">{{ $branch->instagram_handle }}@if($branch->code === 'HANDIL') · 61K+ followers @elseif($branch->code === 'ARIZONA') · 57K+ followers @endif</span>@endif</article>@endforeach
</div></section>
@endsection

@extends('layouts.app')

@section('title', 'Streetwear & Everyday Essentials')

@section('content')
<section class="hero-editorial">
    <div class="hero-copy">
        <span class="hero-kicker">HANDIL · ARIZONA · PATTIMURA — KOTA JAMBI</span>
        <h1>Toko fashion sehari-hari <em> Jambi.</em></h1>
        <p>Pilihan streetwear dan fashion untuk jadi bagian dari gayamu. Temukan koleksi, pilih ukuran, lalu cek stok di toko terdekat.</p>
        <div class="hero-buttons"><a class="button" href="{{ route('store.catalog') }}">Belanja koleksi</a><a class="button button-dark" href="#section-toko-cabang">Temukan toko</a></div>
    </div>
    <div class="lookbook">
        <div class="lookbook-top"><span>ROOMSTOCK / EDITION 04</span><span>KOTA JAMBI · IN STORE</span></div>
        <div class="lookbook-image">
            <img class="lookbook-photo" src="{{ asset('images/hero-lookbook.jpg') }}" alt="Streetwear untuk gaya sehari-hari" fetchpriority="high">
        </div>
        <div class="lookbook-stocks">@foreach($branches as $branch)<div><span>{{ $branch->name }}</span><strong>{{ number_format($branch->available_stock) }} unit</strong></div>@endforeach</div>
    </div>
</section>

<section class="section">
    <div class="section-head"><div><span class="eyebrow">PILIHAN MUSIM INI</span><h2>Temukan gayamu.</h2></div><a class="text-link" href="{{ route('store.catalog') }}">Lihat semua koleksi →</a></div>
    <div class="product-grid">
        @forelse($products as $product)
            @include('guest.partials.product-card', ['product' => $product])
        @empty
            <div class="empty-state" style="grid-column:1/-1">Belum ada produk. Koleksi baru akan hadir segera.</div>
        @endforelse
    </div>
</section>

<section class="section">
    <div class="section-head"><div><span class="eyebrow">PILIH SESUAI GAYAMU</span><h2>Eksplorasi kategori.</h2></div></div>
    <div class="category-row category-row-four">
        @foreach($categories as $category)
        @php($categoryImage = in_array($category->slug, ['pria', 'wanita', 'olahraga', 'aksesoris'], true) ? $category->slug : 'default')
        <a class="category-card category-fashion category-{{ $category->slug }}" href="{{ route('store.catalog', ['category' => $category->slug]) }}">
            <img class="category-photo" src="{{ asset('images/categories/'.$categoryImage.'.jpg') }}" alt="" aria-hidden="true" loading="lazy">
            <span class="category-index">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><strong>{{ $category->name }}</strong><span>{{ $category->description }} ↗</span>
        </a>
        @endforeach
    </div>
</section>

<section class="section branch-section" id="section-toko-cabang">
    <div class="section-head"><div><span class="eyebrow">KUNJUNGI KAMI</span><h2>Temukan toko terdekat.</h2></div><p class="muted">Cek ketersediaan koleksi dan pilih toko tujuanmu.</p></div>
    <div class="branch-strip">
        @foreach($branches as $branch)
            <a class="panel branch-card" href="{{ route('store.catalog', ['branch' => $branch->id]) }}"><span class="eyebrow">{{ $branch->code }}</span><h3>{{ $branch->name }}</h3><span class="muted">{{ $branch->address }}</span><span class="branch-stock">{{ number_format($branch->available_stock) }} unit tersedia <b>→</b></span><span class="footer-note">{{ $branch->opening_hours }}</span></a>
        @endforeach
    </div>
</section>
@endsection

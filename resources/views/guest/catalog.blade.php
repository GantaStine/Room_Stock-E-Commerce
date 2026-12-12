@extends('layouts.app')
@section('title', 'Katalog')
@section('content')
<div class="store-intro"><div><span class="eyebrow">DIPILIH UNTUKMU · ROOMSTOCK STORE</span><h1>{{ request('category') ? $categories->firstWhere('slug', request('category'))?->name : 'Temukan koleksi pilihan.' }}</h1><p class="muted">Pilih gaya dan ukuranmu. Ketersediaan stok diperbarui dari toko Handil, Arizona, dan Pattimura.</p></div><span class="catalog-count">{{ $products->total() }} item</span></div>
<form class="filter-bar" method="get" action="{{ route('store.catalog') }}">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Sneakers, Boxy Tee, Jaket, SKU..." aria-label="Cari produk atau SKU">
    <select name="category" aria-label="Filter kategori"><option value="">Kategori: Semua</option>@foreach($categories as $category)<option value="{{ $category->slug }}" @selected(request('category') === $category->slug)>Kategori: {{ $category->name }}</option>@endforeach</select>
    <select name="branch" aria-label="Filter cabang"><option value="">Cabang: Semua toko (gabungan)</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(request('branch') == $branch->id)>Cabang: {{ $branch->name }}</option>@endforeach</select>
    <select name="sort" aria-label="Urutkan produk"><option value="featured" @selected(request('sort', 'featured') === 'featured')>Urutkan: Unggulan</option><option value="price-asc" @selected(request('sort') === 'price-asc')>Harga: Terendah → Tertinggi</option><option value="price-desc" @selected(request('sort') === 'price-desc')>Harga: Tertinggi → Terendah</option><option value="stock-desc" @selected(request('sort') === 'stock-desc')>Stok terbanyak</option></select>
    <button class="button button-small" type="submit">Terapkan filter</button>
    @if(request()->hasAny(['q', 'category', 'branch', 'sort']))<a class="text-link" href="{{ route('store.catalog') }}">Hapus filter</a>@endif
</form>
<div class="product-grid">
    @forelse($products as $product)
        @include('guest.partials.product-card', ['product' => $product])
    @empty
        <div class="empty-state" style="grid-column:1/-1">Produk tidak ditemukan. Coba kata kunci atau kategori lain.</div>
    @endforelse
</div>
<div class="pagination">{{ $products->links() }}</div>
@endsection

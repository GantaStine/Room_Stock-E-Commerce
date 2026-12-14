@extends('layouts.app')
@section('title', 'Katalog')
@section('content')
<div class="store-intro"><div><span class="eyebrow">DIPILIH UNTUKMU · ROOMSTOCK STORE</span><h1>{{ $selectedCategoryNames ? implode(' · ', $selectedCategoryNames) : 'Temukan koleksi pilihan.' }}</h1><p class="muted">Pilih satu atau beberapa kategori, lalu temukan produk yang sesuai. Ketersediaan stok diperbarui dari toko Handil, Arizona, dan Pattimura.</p></div><span class="catalog-count">{{ $products->total() }} item</span></div>
<form class="filter-bar" method="get" action="{{ route('store.catalog') }}">
    <input type="search" name="q" value="{{ request('q') }}" placeholder="Sneakers, Boxy Tee, Jaket, SKU..." aria-label="Cari produk atau SKU">
    <fieldset class="catalog-category-filters">
        <legend>Kategori (bisa memilih beberapa)</legend>
        <div class="catalog-category-options">
            @foreach($categories as $category)
                <label><input type="checkbox" name="categories[]" value="{{ $category->slug }}" @checked(in_array($category->slug, $selectedCategories, true))><span>{{ $category->name }}</span></label>
            @endforeach
        </div>
    </fieldset>
    <select name="branch" aria-label="Filter cabang"><option value="">Cabang: Semua toko (gabungan)</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(request('branch') == $branch->id)>Cabang: {{ $branch->name }}</option>@endforeach</select>
    <select name="sort" aria-label="Urutkan produk"><option value="featured" @selected(request('sort', 'featured') === 'featured')>Urutkan: Unggulan</option><option value="price-asc" @selected(request('sort') === 'price-asc')>Harga: Terendah → Tertinggi</option><option value="price-desc" @selected(request('sort') === 'price-desc')>Harga: Tertinggi → Terendah</option><option value="stock-desc" @selected(request('sort') === 'stock-desc')>Stok terbanyak</option></select>
    <button class="button button-small" type="submit">Terapkan filter</button>
    @if(request()->hasAny(['q', 'category', 'categories', 'branch', 'sort']))<a class="text-link" href="{{ route('store.catalog') }}">Hapus filter</a>@endif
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

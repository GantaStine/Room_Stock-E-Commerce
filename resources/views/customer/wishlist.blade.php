@extends('layouts.app')
@section('title', 'Favorit')
@section('content')
<div class="store-intro"><div><span class="eyebrow">AKUN PELANGGAN · FAVORIT</span><h1>Disimpan untuk nanti.</h1><p class="muted">Koleksi yang kamu suka, terkumpul di satu tempat.</p></div></div>
<div class="product-grid">@forelse($products as $product)@include('guest.partials.product-card', ['product' => $product])@empty<div class="empty-state" style="grid-column:1/-1"><h2>Belum ada produk favorit</h2><a class="button" href="{{ route('store.catalog') }}">Jelajahi katalog</a></div>@endforelse</div>
<div class="pagination">{{ $products->links() }}</div>
@endsection

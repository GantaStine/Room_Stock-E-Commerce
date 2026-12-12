@extends('layouts.app')
@section('title', 'Keranjang')
@section('content')
<div class="store-intro"><div><span class="eyebrow">AKUN PELANGGAN · KERANJANG</span><h1>Keranjang belanja</h1><p class="muted">Periksa ukuran dan jumlah koleksi pilihanmu sebelum checkout.</p></div><a class="text-link" href="{{ route('store.catalog') }}">← Lanjut belanja</a></div>
@if($cart->items->isEmpty())
    <div class="empty-state"><h2>Belum ada pilihan di sini.</h2><p class="muted">Jelajahi koleksi Roomstock dan temukan item favoritmu.</p><a class="button" href="{{ route('store.catalog') }}">Jelajahi koleksi <span aria-hidden="true">→</span></a></div>
@else
    @php($subtotal = $cart->items->sum(fn($item) => (float)($item->variant->price_override ?? $item->variant->product->price) * $item->quantity))
    @php($hasUnassignedBranch = $cart->items->contains(fn($item) => !$item->branch || !$item->branch->is_active))
    <div class="cart-layout">
        <div>
            @foreach($cart->items as $item)
                @php($product = $item->variant->product)
                @php($availableBranchIds = $item->variant->inventories->filter(fn ($inventory) => $inventory->qty_available > 0 && $inventory->branch?->is_active)->pluck('branch_id')->map(fn ($branchId) => (int) $branchId)->all())
                <article class="cart-item">
                    <a class="product-image" href="{{ route('store.product', $product->slug) }}">
                        @if($product->image_url)<img src="{{ $product->image_url }}" alt="{{ $product->name }}">@else<span class="product-placeholder">{{ strtoupper(mb_substr($product->name, 0, 1)) }}</span>@endif
                    </a>
                    <div class="cart-item-details">
                        <h3>{{ $product->name }}</h3>
                        <div class="muted">{{ $item->variant->size ?: 'Ukuran standar' }}{{ $item->variant->color ? ' · '.$item->variant->color : '' }}</div>
                        <div class="cart-item-branch">Toko: <strong>{{ $item->branch?->name ?: 'Pilih toko' }}</strong></div>
                        <strong>Rp {{ number_format((float)($item->variant->price_override ?? $product->price), 0, ',', '.') }}</strong>
                    </div>
                    <div class="cart-item-controls">
                        <form method="post" action="{{ route('cart.update', $item->id) }}" class="cart-update-form" data-cart-auto-update>
                            @csrf @method('PATCH')
                            <label class="cart-control-field"><span>Toko</span><select name="branch_id" required data-cart-auto-submit><option value="" disabled @selected(!in_array($item->branch_id, $availableBranchIds, true))>Pilih toko tersedia</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected($item->branch_id === $branch->id && in_array($branch->id, $availableBranchIds, true)) @disabled(!in_array($branch->id, $availableBranchIds, true))>{{ $branch->name }}{{ in_array($branch->id, $availableBranchIds, true) ? '' : ' — stok habis' }}</option>@endforeach</select></label>
                            <label class="cart-control-field cart-quantity-field"><span>Jumlah</span><input type="number" name="quantity" min="1" max="20" value="{{ $item->quantity }}" required data-cart-auto-submit></label>
                        </form>
                        <form method="post" action="{{ route('cart.remove', $item->id) }}">@csrf @method('DELETE')<button class="button button-danger button-small">Hapus</button></form>
                    </div>
                </article>
            @endforeach
            <form method="post" action="{{ route('cart.clear') }}">@csrf @method('DELETE')<button class="button button-light button-small">Kosongkan keranjang</button></form>
        </div>
        <aside class="summary-card">
            <span class="eyebrow">Ringkasan</span><h2>Pesananmu</h2>
            <div class="summary-row"><span>{{ $cart->items->sum('quantity') }} item</span><strong>Rp {{ number_format($subtotal, 0, ',', '.') }}</strong></div>
            <div class="summary-row"><span>Pengiriman</span><span>Dihitung dari rute saat checkout</span></div>
            <div class="summary-row summary-total"><span>Subtotal</span><span>Rp {{ number_format($subtotal, 0, ',', '.') }}</span></div>
            @if($hasUnassignedBranch)
                <p class="notice notice-error">Pilih toko untuk setiap produk sebelum checkout.</p>
            @else
                <a class="button" href="{{ route('checkout.create') }}">Lanjut ke checkout</a>
            @endif
            <p class="footer-note" style="margin-top:.8rem">Stok ditahan saat checkout. Batas pembayaran 2 jam untuk kurir dan 24 jam untuk ambil di toko.</p>
        </aside>
    </div>
@endif
    <script>
    document.querySelectorAll('[data-cart-auto-update]').forEach((form) => {
        form.querySelectorAll('[data-cart-auto-submit]').forEach((input) => {
            input.addEventListener('change', () => form.requestSubmit());
        });
    });
    </script>
@endsection

<article class="product-card">
    <a href="{{ route('store.product', $product->slug) }}" class="product-image">
        @if($product->image_url)
            <img src="{{ $product->image_url }}" alt="{{ $product->name }}" loading="lazy">
        @else
            @include('guest.partials.garment-illustration', ['product' => $product])
        @endif
    </a>
    <div class="product-info">
        <h3><a href="{{ route('store.product', $product->slug) }}">{{ $product->name }}</a></h3>
        <span class="product-sizes">{{ $product->variants->where('is_active', true)->map(fn ($variant) => trim(($variant->size ?: 'All Size').($variant->color ? ' · '.$variant->color : '')))->unique()->join(' · ') }}</span>
        <div class="price">Rp {{ number_format((float) $product->price, 0, ',', '.') }}</div>
        <div class="product-actions">
            <a class="text-link" href="{{ route('store.product', $product->slug) }}">Detail produk</a>
            @auth
                @if(auth()->user()->role === 'customer')
                    <form method="post" action="{{ route('wishlist.toggle', $product->slug) }}">@csrf<button class="button button-light button-small" type="submit" aria-label="Simpan ke favorit"><svg class="action-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 8.7c0 5.2-8.8 10.1-8.8 10.1S3.2 13.9 3.2 8.7a4.2 4.2 0 0 1 7.3-2.8L12 7.5l1.5-1.6a4.2 4.2 0 0 1 7.3 2.8Z"/></svg></button></form>
                @endif
            @endauth
        </div>
    </div>
</article>

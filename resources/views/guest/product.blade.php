@extends('layouts.app')
@section('title', $product->name)
@section('content')
@php
    $activeVariants = $product->variants->where('is_active', true);
    $initialVariant = $activeVariants->first();
    $hasSizeOptions = $activeVariants->contains(fn ($variant) => filled($variant->size));
    $colorOptions = $activeVariants->pluck('color')->filter(fn ($color) => filled($color))->unique()->values();
    $hasColorOptions = $colorOptions->isNotEmpty();
    $sizeOptions = $activeVariants->map(fn ($variant) => $variant->size ?: 'All Size')->unique()->values();
    $galleryImages = $product->gallery_urls;
    $initialAvailableBranchIds = $initialVariant
        ? $initialVariant->inventories
            ->filter(fn ($inventory) => $inventory->qty_available > 0 && $inventory->branch?->is_active)
            ->pluck('branch_id')
            ->map(fn ($branchId) => (int) $branchId)
            ->all()
        : [];
@endphp
<div class="product-detail">
    <div>
        @if($galleryImages)
            <div class="product-gallery" data-product-gallery>
                <div class="product-gallery-stage">
                    <img data-gallery-main src="{{ $galleryImages[0]['url'] }}" alt="{{ $product->name }}">
                    @if(count($galleryImages) > 1)
                        <button class="product-gallery-arrow product-gallery-previous" type="button" data-gallery-previous aria-label="Foto sebelumnya">‹</button>
                        <button class="product-gallery-arrow product-gallery-next" type="button" data-gallery-next aria-label="Foto berikutnya">›</button>
                    @endif
                </div>
                @if(count($galleryImages) > 1)
                    <div class="product-gallery-thumbnails" role="group" aria-label="Foto produk">
                        @foreach($galleryImages as $index => $image)
                            <button
                                type="button"
                                data-gallery-item
                                data-image-url="{{ $image['url'] }}"
                                data-image-alt="{{ $product->name }} - Foto {{ $index + 1 }}"
                                aria-label="Lihat foto {{ $index + 1 }}"
                                aria-pressed="{{ $index === 0 ? 'true' : 'false' }}"
                            >
                                <img src="{{ $image['url'] }}" alt="" loading="lazy">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        @else
            <div class="product-image product-image-detail">
                @include('guest.partials.garment-illustration', ['product' => $product])
            </div>
        @endif
    </div>
    <div>
        <span class="eyebrow">{{ $product->categories->where('is_active', true)->pluck('name')->join(' · ') }} @if($product->brand) · {{ $product->brand }} @endif</span>
        <h1>{{ $product->name }}</h1>
        <div class="price">Mulai Rp {{ number_format((float) $product->price, 0, ',', '.') }}</div>
        <p class="muted" style="margin-top:1.2rem">{{ $product->description ?: 'Pilihan fashion terkurasi untuk melengkapi gaya sehari-hari Anda.' }}</p>

        @if($activeVariants->isNotEmpty())
            <select id="product-variant" aria-label="Data varian produk" hidden>
                @foreach($activeVariants as $variant)
                    @php
                        $availableBranchIds = $variant->inventories
                            ->filter(fn ($inventory) => $inventory->qty_available > 0 && $inventory->branch?->is_active)
                            ->pluck('branch_id')
                            ->implode(',');
                    @endphp
                    <option
                        value="{{ $variant->id }}"
                        data-size="{{ $variant->size ?: 'All Size' }}"
                        data-color="{{ $variant->color ?: 'Tanpa warna' }}"
                        data-available-branches="{{ $availableBranchIds }}"
                    >{{ $variant->size ?: 'All Size' }}{{ $variant->color ? ' · '.$variant->color : '' }}</option>
                @endforeach
            </select>
            <div class="product-variant-choices">
                @if($hasSizeOptions)
                    <label class="field">
                        <span>Pilih ukuran</span>
                        <select id="product-size">
                            @foreach($sizeOptions as $size)
                                <option value="{{ $size }}" @selected(($initialVariant->size ?: 'All Size') === $size)>{{ $size }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if($hasColorOptions)
                    <label class="field">
                        <span>Pilih warna</span>
                        <select id="product-color" aria-label="Pilihan warna">
                            @foreach($colorOptions as $color)
                                <option value="{{ $color }}" @selected($initialVariant->color === $color)>{{ $color }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
            </div>
        @endif

        @auth
            @if(auth()->user()->role === 'customer')
                @if($activeVariants->isNotEmpty())
                    <form method="post" action="{{ route('cart.add') }}" class="product-purchase-form">
                        @csrf
                        <input type="hidden" name="variant_id" id="cart-variant-id" value="{{ $initialVariant->id }}">
                        <label class="field">
                            <span>Pilih toko</span>
                            <select name="branch_id" id="product-branch" required>
                                @foreach($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected($branch->id === ($initialAvailableBranchIds[0] ?? null)) @disabled(!in_array($branch->id, $initialAvailableBranchIds, true))>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <p class="field-hint" id="product-stock-message" role="status" aria-live="polite"></p>
                        <div class="product-purchase-row">
                            <label class="field"><span>Jumlah</span><input name="quantity" type="number" min="1" max="20" value="1" required></label>
                            <button class="button" id="add-to-cart-button" type="submit" @disabled(empty($initialAvailableBranchIds))>Tambah ke keranjang</button>
                        </div>
                    </form>
                @else
                    <p class="notice notice-error">Varian produk sedang tidak tersedia.</p>
                @endif
                <form method="post" action="{{ route('wishlist.toggle', $product->slug) }}" style="margin-top:.7rem">
                    @csrf
                    <button class="button button-light" type="submit"><svg class="action-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 8.7c0 5.2-8.8 10.1-8.8 10.1S3.2 13.9 3.2 8.7a4.2 4.2 0 0 1 7.3-2.8L12 7.5l1.5-1.6a4.2 4.2 0 0 1 7.3 2.8Z"/></svg>Simpan ke favorit</button>
                </form>
            @endif
        @else
            <a class="button" href="{{ route('login') }}">Masuk untuk berbelanja</a>
        @endauth
        @if($product->reviews->isNotEmpty())
            <section class="section"><h2>Ulasan pelanggan</h2>@foreach($product->reviews as $review)<div class="order-card"><strong>{{ $review->user->name }}</strong> · {{ str_repeat('★', $review->rating) }}<p>{{ $review->body }}</p></div>@endforeach</section>
        @endif
    </div>
</div>
<script>
const productGallery=document.querySelector('[data-product-gallery]');
const galleryMain=productGallery?.querySelector('[data-gallery-main]');
const galleryItems=[...(productGallery?.querySelectorAll('[data-gallery-item]')||[])];
const previousGalleryButton=productGallery?.querySelector('[data-gallery-previous]');
const nextGalleryButton=productGallery?.querySelector('[data-gallery-next]');
const productVariantSelect=document.getElementById('product-variant');
const productSizeSelect=document.getElementById('product-size');
const productColorSelect=document.getElementById('product-color');
const productBranchSelect=document.getElementById('product-branch');
const cartVariantInput=document.getElementById('cart-variant-id');
const stockMessage=document.getElementById('product-stock-message');
const addToCartButton=document.getElementById('add-to-cart-button');
let activeGalleryItem=galleryItems[0]||null;

function showGalleryItem(item){
    if(!item||!galleryMain)return;
    activeGalleryItem=item;
    galleryMain.src=item.dataset.imageUrl;
    galleryMain.alt=item.dataset.imageAlt;
    for(const galleryItem of galleryItems){
        galleryItem.setAttribute('aria-pressed',galleryItem===item?'true':'false');
    }
}

function moveGallery(direction){
    if(galleryItems.length<2)return;
    const currentIndex=galleryItems.indexOf(activeGalleryItem);
    const nextIndex=(currentIndex+direction+galleryItems.length)%galleryItems.length;
    showGalleryItem(galleryItems[nextIndex]);
}

previousGalleryButton?.addEventListener('click',()=>moveGallery(-1));
nextGalleryButton?.addEventListener('click',()=>moveGallery(1));
for(const item of galleryItems){item.addEventListener('click',()=>showGalleryItem(item))}
const galleryStage=productGallery?.querySelector('.product-gallery-stage');
let galleryPointerStart=null;
galleryStage?.addEventListener('pointerdown',(event)=>{
    if(event.target.closest('button'))return;
    galleryPointerStart=event.clientX;
});
galleryStage?.addEventListener('pointerup',(event)=>{
    if(galleryPointerStart===null)return;
    const distance=event.clientX-galleryPointerStart;
    galleryPointerStart=null;
    if(Math.abs(distance)>45)moveGallery(distance<0?1:-1);
});
galleryStage?.addEventListener('pointercancel',()=>{galleryPointerStart=null});

function syncProductVariants(){
    if(!productVariantSelect)return;
    const variants=[...productVariantSelect.options];
    if(productSizeSelect){
        const availableSizes=variants
            .filter((variant)=>!productColorSelect||variant.dataset.color===productColorSelect.value)
            .map((variant)=>variant.dataset.size);
        for(const option of productSizeSelect.options){option.disabled=!availableSizes.includes(option.value)}
        if(productSizeSelect.selectedOptions[0]?.disabled){
            productSizeSelect.value=[...productSizeSelect.options].find((option)=>!option.disabled)?.value||'';
        }
    }

    if(productColorSelect){
        const availableColors=variants
            .filter((variant)=>!productSizeSelect||variant.dataset.size===productSizeSelect.value)
            .map((variant)=>variant.dataset.color);
        for(const option of productColorSelect.options){option.disabled=!availableColors.includes(option.value)}
        if(productColorSelect.selectedOptions[0]?.disabled){
            productColorSelect.value=[...productColorSelect.options].find((option)=>!option.disabled)?.value||'';
        }
    }

    const selectedSize=productSizeSelect?.value;
    const selectedColor=productColorSelect?.value;
    const selectedVariant=variants.find((variant)=>
        (!selectedSize||variant.dataset.size===selectedSize)&&
        (!selectedColor||variant.dataset.color===selectedColor)
    );
    if(!selectedVariant){
        productVariantSelect.value='';
        if(cartVariantInput)cartVariantInput.value='';
        if(productBranchSelect){
            for(const option of productBranchSelect.options){option.disabled=true}
            productBranchSelect.value='';
        }
        if(addToCartButton)addToCartButton.disabled=true;
        if(stockMessage)stockMessage.textContent='Kombinasi ukuran dan warna ini tidak tersedia.';
        return;
    }

    productVariantSelect.value=selectedVariant.value;
    if(cartVariantInput)cartVariantInput.value=selectedVariant.value;
    if(productBranchSelect){
        const availableBranches=(selectedVariant.dataset.availableBranches||'').split(',').filter(Boolean);
        let firstAvailable='';
        for(const option of productBranchSelect.options){
            option.disabled=!availableBranches.includes(option.value);
            if(!option.disabled&&!firstAvailable)firstAvailable=option.value;
        }
        if(productBranchSelect.selectedOptions[0]?.disabled||!firstAvailable)productBranchSelect.value=firstAvailable;
        if(addToCartButton)addToCartButton.disabled=!firstAvailable;
        if(stockMessage)stockMessage.textContent=firstAvailable?'Pilih toko untuk memeriksa stok yang tersedia.':'Varian ini sedang tidak tersedia di toko mana pun.';
    }
}

productSizeSelect?.addEventListener('change',syncProductVariants);
productColorSelect?.addEventListener('change',syncProductVariants);
if(productVariantSelect)syncProductVariants();
</script>
@endsection

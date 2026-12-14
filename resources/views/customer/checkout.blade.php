@extends('layouts.app')
@section('title', 'Checkout')
@section('content')
@php($subtotal = $cart->items->sum(fn($item) => (float)($item->variant->price_override ?? $item->variant->product->price) * $item->quantity))
<div class="store-intro"><div><span class="eyebrow">Satu langkah lagi</span><h1>Checkout</h1><p class="muted">Tentukan cara menerima pesanan dan pembayaran.</p></div></div>
<form method="post" action="{{ route('checkout.store') }}" class="checkout-layout" id="checkout-form">
    @csrf
    <div class="form-card">
        <h2>Informasi penerima</h2>
        <div class="form-grid">
            <label class="field"><span>Nama penerima</span><input name="recipient_name" value="{{ old('recipient_name', auth()->user()->name) }}" required></label>
            <label class="field"><span>Nomor telepon</span><input name="recipient_phone" value="{{ old('recipient_phone', auth()->user()->phone) }}" inputmode="numeric" pattern="08[0-9]{8,11}" maxlength="13" autocomplete="tel-national" required><small>Gunakan 10–13 angka, diawali 08.</small></label>
        </div>

        <section class="checkout-branch-list" aria-labelledby="checkout-branches-heading">
            <h2 id="checkout-branches-heading">Toko pemenuhan</h2>
            <p class="muted">Keranjang dikelompokkan per toko. Setiap toko akan menerima pesanan dan pembayaran terpisah.</p>
            @foreach($branches as $branch)
                @php($branchItems = $cart->items->where('branch_id', $branch->id))
                @php($branchSubtotal = $branchItems->sum(fn($item) => (float)($item->variant->price_override ?? $item->variant->product->price) * $item->quantity))
                <article class="checkout-branch">
                    <div class="checkout-branch-heading"><strong>{{ $branch->name }}</strong><span>Subtotal Rp {{ number_format($branchSubtotal, 0, ',', '.') }}</span></div>
                    @foreach($branchItems as $item)
                        <div class="checkout-branch-item"><span>{{ $item->variant->product->name }} · {{ $item->variant->size ?: 'Standar' }} × {{ $item->quantity }}</span><strong>Rp {{ number_format((float)($item->variant->price_override ?? $item->variant->product->price) * $item->quantity, 0, ',', '.') }}</strong></div>
                    @endforeach
                </article>
            @endforeach
        </section>

        <label class="field"><span>Metode penerimaan</span>
            <select name="fulfillment_method" id="fulfillment-method" required>
                <option value="delivery" @selected(old('fulfillment_method', 'delivery') === 'delivery')>Kurir kota Jambi — ongkir berdasarkan jarak rute</option>
                <option value="pickup" @selected(old('fulfillment_method') === 'pickup')>Ambil di toko — gratis</option>
            </select>
        </label>

        <div id="delivery-fields">
            <label class="field" id="address-field"><span>Alamat pengiriman lengkap</span><textarea name="shipping_address" id="shipping-address" placeholder="Jalan, nomor rumah, kelurahan, kecamatan, Kota Jambi">{{ old('shipping_address', auth()->user()->address) }}</textarea><small>Lokasi ongkir akan dicari dari alamat ini. Lengkapi alamat agar hasilnya tepat.</small></label>
            <div class="shipping-location-actions">
                <button type="button" class="button button-light location-button" id="search-shipping-address">Cari lokasi dari alamat</button>
                <button type="button" class="button button-light location-button" id="use-device-location">Gunakan lokasi perangkat</button>
            </div>
            <p class="footer-note">Pengantaran tersedia maksimal 50 km melalui rute jalan dari setiap toko. Alamat atau koordinat perangkat dikirim ke Nominatim (OpenStreetMap) untuk mencari lokasi. Koordinat tujuan dikirim ke OSRM untuk menghitung rute dan tidak disimpan dalam pesanan. Data peta: <a href="https://www.openstreetmap.org/copyright" rel="noopener noreferrer">© OpenStreetMap contributors</a>; rute dihitung oleh OSRM.</p>
            <input type="hidden" name="destination_latitude" id="destination-latitude" value="{{ old('destination_latitude') }}">
            <input type="hidden" name="destination_longitude" id="destination-longitude" value="{{ old('destination_longitude') }}">
            <div class="shipping-estimate" id="shipping-estimate" role="status" aria-live="polite">
                <strong>Estimasi ongkir per toko</strong>
                <p id="shipping-estimate-status">Cari lokasi dari alamat atau gunakan lokasi perangkat untuk menghitung rute.</p>
                <ul id="shipping-estimate-list"></ul>
                <div class="summary-row"><span>Total estimasi ongkir</span><strong id="shipping-estimate-total">—</strong></div>
            </div>
        </div>

        <label class="field"><span>Metode pembayaran</span>
            <select id="payment-method" name="payment_method" required>
                <option value="">Pilih metode pembayaran</option>
                <option value="bank_transfer" @selected(old('payment_method') === 'bank_transfer')>Transfer bank</option>
                <option value="qris" @selected(old('payment_method') === 'qris')>QRIS</option>
                <option value="cash" @selected(old('payment_method') === 'cash')>Tunai di toko (ambil di toko)</option>
            </select>
        </label>
        <p id="payment-method-status" class="payment-method-status" role="status" aria-live="polite"></p>
        <p class="footer-note">
            @if($midtransReady)
                Pembayaran transfer bank dan QRIS diproses melalui Midtrans.
            @else
                Pembayaran transfer bank dan QRIS dilakukan langsung ke rekening atau QRIS cabang. Unggah bukti pembayaran pada halaman pesanan.
            @endif
        </p>
        <label class="field"><span>Kode voucher (opsional)</span><input name="voucher_code" value="{{ old('voucher_code') }}" placeholder="Masukkan kode voucher"></label>
        <p class="footer-note">Tunai hanya tersedia untuk ambil di toko.</p>
    </div>

    <aside class="summary-card">
        <span class="eyebrow">Ringkasan</span><h2>Barang dipilih</h2>
        <div class="summary-row"><span>{{ $cart->items->sum('quantity') }} item</span><strong>Rp {{ number_format($subtotal, 0, ',', '.') }}</strong></div>
        <div class="summary-row"><span>Subtotal</span><strong>Rp {{ number_format($subtotal, 0, ',', '.') }}</strong></div>
        <div class="summary-row"><span>Ongkir</span><strong id="summary-shipping-fee">Dihitung berdasarkan rute</strong></div>
        <button class="button" id="checkout-submit" type="submit">Buat pesanan per toko</button>
        <a class="text-link" href="{{ route('cart.index') }}" style="display:inline-block;margin-top:1rem">Kembali ke keranjang</a>
        <p class="footer-note" style="margin-top:.8rem">Pesanan ambil-toko yang belum dibayar dibatalkan otomatis setelah 24 jam. Pesanan kurir yang belum dibayar memiliki batas 2 jam.</p>
    </aside>
</form>
<script>
const methodSelect=document.getElementById('fulfillment-method');
const deliveryFields=document.getElementById('delivery-fields');
const paymentSelect=document.getElementById('payment-method');
const paymentStatus=document.getElementById('payment-method-status');
const checkoutButton=document.getElementById('checkout-submit');
const checkoutForm=document.getElementById('checkout-form');
const branchCards=[...document.querySelectorAll('.checkout-branch')];
const addressInput=document.getElementById('shipping-address');
const searchAddressButton=document.getElementById('search-shipping-address');
const deviceLocationButton=document.getElementById('use-device-location');
const latitudeInput=document.getElementById('destination-latitude');
const longitudeInput=document.getElementById('destination-longitude');
const estimateStatus=document.getElementById('shipping-estimate-status');
const estimateList=document.getElementById('shipping-estimate-list');
const estimateTotal=document.getElementById('shipping-estimate-total');
const summaryShippingFee=document.getElementById('summary-shipping-fee');
const quoteUrl={{ \Illuminate\Support\Js::from(route('checkout.shipping-estimate')) }};
const addressLocationUrl={{ \Illuminate\Support\Js::from(route('checkout.shipping-location.address')) }};
const deviceLocationUrl={{ \Illuminate\Support\Js::from(route('checkout.shipping-location.device')) }};
const midtransReady={{ \Illuminate\Support\Js::from($midtransReady) }};
const manualBankTransferReady={{ \Illuminate\Support\Js::from($manualBankTransferReady) }};
const manualQrisReady={{ \Illuminate\Support\Js::from($manualQrisReady) }};
let shippingEstimateReady=false;

function syncPaymentMethods(){
    const isPickup=methodSelect.value==='pickup';
    const available=[];
    for(const option of paymentSelect.options){
        if(!option.value){continue}
        const ready=option.value==='cash'
            ?isPickup
            :midtransReady||(option.value==='bank_transfer'?manualBankTransferReady:manualQrisReady);
        option.disabled=!ready;
        if(ready){available.push(option.textContent)}
    }
    if(paymentSelect.value&&paymentSelect.selectedOptions[0].disabled){paymentSelect.value=''}
    const unavailable=[];
    if(!midtransReady&&!manualBankTransferReady){unavailable.push('Transfer bank belum tersedia karena rekening cabang belum diatur.')}
    if(!midtransReady&&!manualQrisReady){unavailable.push('QRIS belum tersedia karena kode QR cabang belum diatur.')}
    if(!isPickup){unavailable.push('Tunai hanya tersedia untuk ambil di toko.')}
    paymentStatus.textContent=(available.length?`Metode aktif: ${available.join(' atau ')}. `:'Belum ada metode pembayaran aktif untuk pilihan ini. ')+unavailable.join(' ');
    syncCheckoutButton();
}

function syncCheckoutButton(){
    const readyPayment=paymentSelect.value&&!paymentSelect.selectedOptions[0].disabled;
    checkoutButton.disabled=!readyPayment||(methodSelect.value==='delivery'&&!shippingEstimateReady);
}

function toggleDeliveryFields(){
    const isPickup=methodSelect.value==='pickup';
    deliveryFields.hidden=isPickup;
    if(isPickup){
        shippingEstimateReady=true;
        summaryShippingFee.textContent='Gratis';
    }else{
        shippingEstimateReady=false;
        summaryShippingFee.textContent='Dihitung berdasarkan rute';
        if(latitudeInput.value&&longitudeInput.value&&addressInput.value.trim()){estimateShipping()}
    }
    syncPaymentMethods();
}

function invalidateShippingEstimate(message='Alamat berubah. Cari lokasi alamat kembali untuk menghitung ongkir.'){
    latitudeInput.value='';
    longitudeInput.value='';
    shippingEstimateReady=false;
    estimateList.replaceChildren();
    estimateTotal.textContent='—';
    summaryShippingFee.textContent='Dihitung berdasarkan rute';
    estimateStatus.textContent=message;
    syncCheckoutButton();
}

async function postLocation(url,payload){
    const response=await fetch(url,{
        method:'POST',
        headers:{
            Accept:'application/json',
            'Content-Type':'application/json',
            'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content
        },
        body:JSON.stringify(payload)
    });
    const data=await response.json();
    if(!response.ok){throw new Error(data.message||'Lokasi tidak dapat dicari.')}
    return data;
}

async function estimateShipping(){
    if(!addressInput.value.trim()||!latitudeInput.value||!longitudeInput.value){
        invalidateShippingEstimate('Cari lokasi alamat terlebih dahulu untuk menghitung ongkir.');
        return;
    }
    shippingEstimateReady=false;
    syncCheckoutButton();
    estimateStatus.textContent='Menghitung jarak rute untuk setiap toko...';
    estimateList.replaceChildren();
    estimateTotal.textContent='—';
    summaryShippingFee.textContent='Sedang dihitung...';
    const url=new URL(quoteUrl,window.location.origin);
    const currentAddress=addressInput.value.trim();
    const currentLatitude=latitudeInput.value;
    const currentLongitude=longitudeInput.value;
    url.searchParams.set('latitude',currentLatitude);
    url.searchParams.set('longitude',currentLongitude);
    try{
        const response=await fetch(url,{headers:{Accept:'application/json'}});
        const data=await response.json();
        if(!response.ok){throw new Error(data.message||'Rute tidak dapat dihitung.')}
        if(currentAddress!==addressInput.value.trim()||currentLatitude!==latitudeInput.value||currentLongitude!==longitudeInput.value){return}
        const formatter=new Intl.NumberFormat('id-ID',{maximumFractionDigits:0});
        const distanceFormatter=new Intl.NumberFormat('id-ID',{minimumFractionDigits:2,maximumFractionDigits:2});
        for(const quote of data.branches){
            const item=document.createElement('li');
            item.textContent=`${quote.name}: ${distanceFormatter.format(quote.distance_km)} km · Rp ${formatter.format(quote.shipping_fee)}`;
            estimateList.append(item);
        }
        estimateTotal.textContent=`Rp ${formatter.format(data.total_shipping_fee)}`;
        summaryShippingFee.textContent=`Rp ${formatter.format(data.total_shipping_fee)}`;
        estimateStatus.textContent='Jarak dihitung melalui rute jalan dari setiap toko.';
        shippingEstimateReady=true;
    }catch(error){
        estimateStatus.textContent=error instanceof Error?error.message:'Rute tidak dapat dihitung. Periksa koneksi lalu coba lagi.';
        summaryShippingFee.textContent='Belum tersedia';
    }
    syncCheckoutButton();
}

searchAddressButton.addEventListener('click',async()=>{
    const requestedAddress=addressInput.value.trim();
    if(!requestedAddress){
        estimateStatus.textContent='Tulis alamat pengiriman lengkap terlebih dahulu.';
        addressInput.focus();
        return;
    }
    searchAddressButton.disabled=true;
    deviceLocationButton.disabled=true;
    invalidateShippingEstimate('Mencari lokasi dari alamat yang ditulis...');
    try{
        const location=await postLocation(addressLocationUrl,{address:requestedAddress});
        if(requestedAddress!==addressInput.value.trim()){return}
        latitudeInput.value=String(location.latitude);
        longitudeInput.value=String(location.longitude);
        estimateStatus.textContent='Lokasi alamat ditemukan. Menghitung ongkir...';
        await estimateShipping();
    }catch(error){
        estimateStatus.textContent=error instanceof Error?error.message:'Lokasi alamat tidak dapat dicari. Coba lagi.';
    }finally{
        searchAddressButton.disabled=false;
        deviceLocationButton.disabled=false;
        syncCheckoutButton();
    }
});

deviceLocationButton.addEventListener('click',()=>{
    if(!navigator.geolocation){
        estimateStatus.textContent='Browser ini tidak mendukung akses lokasi. Coba gunakan browser lain.';
        return;
    }
    searchAddressButton.disabled=true;
    deviceLocationButton.disabled=true;
    estimateStatus.textContent='Meminta izin lokasi...';
    navigator.geolocation.getCurrentPosition((position)=>{
        const requestedAddress=addressInput.value.trim();
        postLocation(deviceLocationUrl,{
            latitude:position.coords.latitude,
            longitude:position.coords.longitude
        }).then(async(location)=>{
            if(requestedAddress!==addressInput.value.trim()){
                estimateStatus.textContent='Alamat berubah saat lokasi dicari. Cari lokasi dari alamat terbaru.';
                return;
            }
            addressInput.value=location.address;
            latitudeInput.value=String(location.latitude);
            longitudeInput.value=String(location.longitude);
            estimateStatus.textContent='Alamat dan lokasi perangkat sudah disamakan. Menghitung ongkir...';
            await estimateShipping();
        }).catch((error)=>{
            estimateStatus.textContent=error instanceof Error?error.message:'Lokasi perangkat tidak dapat diproses.';
        }).finally(()=>{
            searchAddressButton.disabled=false;
            deviceLocationButton.disabled=false;
            syncCheckoutButton();
        });
    },(error)=>{
        searchAddressButton.disabled=false;
        deviceLocationButton.disabled=false;
        estimateStatus.textContent=error.code===error.PERMISSION_DENIED?'Izin lokasi ditolak. Izinkan lokasi di browser untuk menghitung ongkir.':'Lokasi tidak berhasil dibaca. Coba lagi atau pilih ambil di toko.';
    },{enableHighAccuracy:true,timeout:10000,maximumAge:0});
});

addressInput.addEventListener('input',()=>invalidateShippingEstimate());
methodSelect.addEventListener('change',toggleDeliveryFields);
paymentSelect.addEventListener('change',syncCheckoutButton);
checkoutForm.addEventListener('submit',(event)=>{
    if(methodSelect.value==='delivery'&&!shippingEstimateReady){
        event.preventDefault();
        estimateStatus.textContent='Hitung ongkir terlebih dahulu sebelum membuat pesanan.';
    }
});
toggleDeliveryFields();
</script>
@endsection

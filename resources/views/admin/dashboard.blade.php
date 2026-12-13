@extends('layouts.app')
@php
    $pageTitles = [
        'overview' => 'Dashboard operasional',
        'stock' => 'Stok per cabang',
        'orders' => 'Pesanan & pembayaran',
        'products' => 'Produk & SKU',
        'categories' => 'Kategori',
        'branch-payment' => 'Pembayaran cabang',
        'shipping' => 'Ongkir & lokasi',
        'transfers' => 'Mutasi stok antar cabang',
        'vouchers' => 'Voucher promosi',
    ];
@endphp
@section('title', $pageTitles[$page])
@section('content')
<div class="admin-page admin-dashboard">
<div class="admin-head">
    <div><span class="eyebrow">ROOMSTOCK · {{ auth()->user()->role === 'owner' ? 'OWNER' : 'ADMIN CABANG' }}</span><h1>{{ $pageTitles[$page] }}</h1></div>
</div>
@include('admin.partials.navigation')

@if($page === 'overview')
<section id="ringkasan">
    @if(auth()->user()->role === 'owner')
        <form method="get" class="filter-bar"><select name="branch_id"><option value="">Gabungan semua cabang</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected($branchId === $branch->id)>{{ $branch->name }}</option>@endforeach</select><button class="button button-small">Terapkan</button></form>
    @endif
    <div class="stats-grid">
        <div class="stat"><span>Unit stok fisik {{ $branchId ? 'terfilter' : 'seluruh cabang' }}</span><strong>{{ number_format($inventory->sum('qty_on_hand')) }}</strong></div>
        <div class="stat"><span>Unit tersedia</span><strong>{{ number_format($inventory->sum(fn($stock) => $stock->qty_available)) }}</strong></div>
        <div class="stat"><span>Penjualan terverifikasi</span><strong>Rp {{ number_format((float)$sales, 0, ',', '.') }}</strong></div>
        <div class="stat"><span>Estimasi laba pesanan selesai</span><strong>Rp {{ number_format((float)$profit, 0, ',', '.') }}</strong></div>
    </div>
    <p class="footer-note">Penjualan mencakup pesanan dengan pembayaran terverifikasi. Laba dihitung dari pesanan selesai menggunakan harga pokok SKU saat checkout.</p>
    @if(!$branchId)
        <div class="branch-strip" style="margin-top:1rem">@foreach($branchStats as $branch)<div class="panel"><span class="eyebrow">{{ $branch->code }}</span><h3>{{ $branch->name }}</h3><strong>{{ number_format((int)$branch->inventories_sum_qty_on_hand) }} unit fisik</strong></div>@endforeach</div>
    @endif
</section>
@endif

@if($page === 'stock')
<section class="admin-section" id="stok">
    <h2>Stok per cabang</h2>
    <div class="table-wrap"><table><thead><tr><th>Cabang</th><th>Produk / SKU</th><th>Fisik</th><th>Ditahan</th><th>Transit masuk</th><th>Tersedia</th><th>Penyesuaian stok</th></tr></thead><tbody>
    @forelse($inventory as $stock)
        <tr><td>{{ $stock->branch->name }}</td><td><strong>{{ $stock->variant->product?->name ?? 'Produk diarsipkan' }}</strong><br><span class="muted">{{ $stock->variant->sku }}</span></td><td>{{ $stock->qty_on_hand }}</td><td>{{ $stock->qty_reserved }}</td><td>{{ $stock->qty_transit }}</td><td><strong>{{ $stock->qty_available }}</strong></td><td><form class="tiny-form" method="post" action="{{ route('admin.inventory.adjust', $stock->variant) }}">@csrf<input type="hidden" name="branch_id" value="{{ $stock->branch_id }}"><input type="number" name="quantity" placeholder="+/- unit" min="-10000" max="10000" required><input name="notes" placeholder="Alasan penyesuaian (opsional)"><button class="button button-small">Simpan</button></form></td></tr>
    @empty<tr><td colspan="7">Belum ada data stok. Tambahkan produk dan SKU terlebih dahulu.</td></tr>@endforelse
    </tbody></table></div>
</section>
@endif

@if($page === 'orders')
<section class="admin-section" id="pesanan">
    <h2>Pesanan terbaru & verifikasi pembayaran</h2>
    <div class="table-wrap"><table><thead><tr><th>Pesanan</th><th>Produk & SKU</th><th>Pelanggan</th><th>Cabang</th><th>Total</th><th>Status</th><th>Pembayaran / tindakan</th></tr></thead><tbody>
    @forelse($orders as $order)
        <tr><td><strong>{{ $order->order_number }}</strong><br><span class="muted">{{ $order->created_at->format('d M Y H:i') }}</span></td><td><div class="admin-order-items">@forelse($order->items as $item)<div class="admin-order-item"><strong>{{ $item->product_name }}</strong><span class="muted">{{ $item->sku }}@if($item->size) · {{ $item->size }}@endif @if($item->color) · {{ $item->color }}@endif · {{ $item->quantity }} pcs</span></div>@empty<span class="muted">Detail produk tidak tersedia.</span>@endforelse</div></td><td>{{ $order->user->name }}<br><span class="muted">{{ $order->user->email }}</span></td><td>{{ $order->branch->name }}</td><td>Rp {{ number_format((float)$order->total,0,',','.') }}</td><td><span class="badge">{{ str_replace('_',' ',$order->status) }}</span></td><td>
            @if($order->payment?->status === 'under_review')
                <div class="table-actions"><a class="button button-light button-small" target="_blank" href="{{ route('admin.payments.proof',$order->payment) }}">Lihat bukti</a><form method="post" action="{{ route('admin.payments.verify',$order->payment) }}">@csrf<button class="button button-small">Verifikasi</button></form><form method="post" action="{{ route('admin.payments.reject',$order->payment) }}">@csrf<button class="button button-danger button-small">Tolak</button></form></div>
            @elseif($order->payment?->status === 'awaiting_cash' && $order->payment?->method === 'cash' && $order->fulfillment_method === 'pickup')
                <form method="post" action="{{ route('admin.payments.collect-cash',$order->payment) }}">@csrf<button class="button button-small">Konfirmasi tunai diterima</button></form>
            @elseif($order->status === 'paid')
                <form method="post" action="{{ route('admin.orders.update',$order) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="processing"><button class="button button-small">Mulai proses</button></form>
            @elseif($order->status === 'processing')
                <form method="post" action="{{ route('admin.orders.update',$order) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="{{ $order->fulfillment_method === 'pickup' ? 'ready_pickup' : 'shipped' }}"><button class="button button-small">{{ $order->fulfillment_method === 'pickup' ? 'Siapkan untuk diambil' : 'Tandai dikirim' }}</button></form>
            @elseif(in_array($order->status,['shipped','ready_pickup'],true))
                <form method="post" action="{{ route('admin.orders.update',$order) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="completed"><button class="button button-small">{{ $order->status === 'ready_pickup' ? 'Tandai diserahkan' : 'Tandai selesai' }}</button></form>
            @else
                <span class="muted">{{ $order->payment?->status ?? '—' }}</span>
            @endif
        </td></tr>
    @empty<tr><td colspan="7">Belum ada pesanan.</td></tr>@endforelse
    </tbody></table></div>
</section>
@endif

@if($page === 'products')
<section class="admin-section" id="produk">
    <div class="admin-section-heading"><div><h2>Produk</h2><p class="muted">Kelola informasi produk dan setiap kombinasi SKU dari kartu produk.</p></div></div>
    <details class="admin-create-panel">
        <summary>Tambah produk dan SKU pertama</summary>
        <form class="form-card" method="post" action="{{ route('admin.products.store') }}" enctype="multipart/form-data">
            @csrf
            <div class="admin-form-grid">
                <label class="field"><span>Nama produk</span><input name="name" value="{{ old('name') }}" required></label>
                <label class="field"><span>Kategori</span><select name="category_id" required>@foreach($categories as $category)<option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>@endforeach</select></label>
                <label class="field"><span>Merek (opsional)</span><input name="brand" value="{{ old('brand') }}"></label>
                <label class="field"><span>Harga jual (Rp)</span><input name="price" type="number" min="0" step="1000" value="{{ old('price') }}" required></label>
                <label class="field"><span>Deskripsi (opsional)</span><textarea name="description">{{ old('description') }}</textarea></label>
                <label class="field"><span>Foto (opsional, maks 5 MB)</span><input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
            </div>
            <fieldset class="admin-variant-create">
                <legend>SKU pertama</legend>
                <div class="admin-form-grid">
                    <label class="field"><span>SKU unik</span><input name="sku" value="{{ old('sku') }}" required></label>
                    <label class="field"><span>Ukuran / tipe (opsional)</span><input name="size" value="{{ old('size') }}"></label>
                    <label class="field"><span>Warna (opsional)</span><input name="color" value="{{ old('color') }}"></label>
                    <label class="field"><span>Harga pokok / SKU (Rp)</span><input name="cost_price" type="number" min="0" step="1000" value="{{ old('cost_price') }}" required></label>
                </div>
            </fieldset>
            <p class="field-hint">Tambahkan satu SKU untuk setiap kombinasi ukuran dan warna yang benar-benar tersedia.</p>
            <button class="button">Simpan produk</button>
        </form>
    </details>
    <div class="admin-product-list" id="produk-terkelola">
        <h3>Katalog terkelola <span class="muted">{{ $products->total() }} produk</span></h3>
        @forelse($products as $product)
            <article class="admin-product-card" id="produk-{{ $product->id }}">
                <header class="admin-product-heading">
                    <div><h4>{{ $product->name }}</h4><p>{{ $product->category->name }} · {{ $product->is_active ? 'Aktif' : 'Nonaktif' }}</p></div>
                    <strong>Rp {{ number_format((float) $product->price, 0, ',', '.') }}</strong>
                </header>
                <form class="admin-product-edit" method="post" action="{{ route('admin.products.update', $product) }}">
                    @csrf
                    @method('PATCH')
                    <div class="admin-form-grid">
                        <label class="field"><span>Nama produk</span><input name="name" value="{{ $product->name }}" required></label>
                        <label class="field"><span>Kategori</span><select name="category_id" required>@foreach($categories as $category)<option value="{{ $category->id }}" @selected($product->category_id === $category->id)>{{ $category->name }}</option>@endforeach</select></label>
                        <label class="field"><span>Merek</span><input name="brand" value="{{ $product->brand }}"></label>
                        <label class="field"><span>Harga jual (Rp)</span><input type="number" name="price" value="{{ $product->price }}" min="0" step="1000" required></label>
                        <label class="field"><span>Deskripsi</span><textarea name="description">{{ $product->description }}</textarea></label>
                        <label class="field"><span>Status</span><select name="is_active"><option value="1" @selected($product->is_active)>Aktif</option><option value="0" @selected(!$product->is_active)>Nonaktif</option></select></label>
                    </div>
                    <button class="button button-small">Simpan informasi produk</button>
                </form>
                <section class="admin-variant-list" aria-label="SKU {{ $product->name }}">
                    <h5>Ukuran, warna, dan SKU <span class="muted">{{ $product->variants->count() }} SKU</span></h5>
                    @foreach($product->variants as $variant)
                        <details class="admin-variant-details" id="sku-{{ $variant->id }}">
                            <summary>{{ $variant->sku }} · {{ $variant->size ?: 'All Size' }} · {{ $variant->color ?: 'Tanpa warna' }} · {{ $variant->is_active ? 'Aktif' : 'Nonaktif' }}</summary>
                            <form class="admin-variant-edit" method="post" action="{{ route('admin.variants.update', $variant) }}">
                                @csrf
                                @method('PATCH')
                                <div class="admin-form-grid">
                                    <label class="field"><span>SKU</span><input name="sku" value="{{ $variant->sku }}" required></label>
                                    <label class="field"><span>Ukuran / tipe</span><input name="size" value="{{ $variant->size }}"></label>
                                    <label class="field"><span>Warna</span><input name="color" value="{{ $variant->color }}"></label>
                                    <label class="field"><span>Harga pokok (Rp)</span><input type="number" name="cost_price" min="0" step="1000" value="{{ $variant->cost_price }}" required></label>
                                    <label class="field"><span>Harga khusus (opsional)</span><input type="number" name="price_override" min="0" step="1000" value="{{ $variant->price_override }}"></label>
                                    <label class="field"><span>Status SKU</span><select name="is_active"><option value="1" @selected($variant->is_active)>Aktif</option><option value="0" @selected(!$variant->is_active)>Nonaktif</option></select></label>
                                </div>
                                <button class="button button-small">Simpan SKU</button>
                            </form>
                        </details>
                    @endforeach
                    <details class="admin-add-variant">
                        <summary>Tambah ukuran / warna</summary>
                        <form class="admin-variant-edit" method="post" action="{{ route('admin.products.variants.store', $product) }}">
                            @csrf
                            <div class="admin-form-grid">
                                <label class="field"><span>SKU unik</span><input name="sku" required></label>
                                <label class="field"><span>Ukuran / tipe</span><input name="size"></label>
                                <label class="field"><span>Warna</span><input name="color"></label>
                                <label class="field"><span>Harga pokok (Rp)</span><input type="number" name="cost_price" min="0" step="1000" required></label>
                                <label class="field"><span>Harga khusus (opsional)</span><input type="number" name="price_override" min="0" step="1000"></label>
                            </div>
                            <button class="button button-light button-small">Simpan SKU baru</button>
                        </form>
                    </details>
                </section>
                <form class="admin-product-archive" method="post" action="{{ route('admin.products.destroy', $product) }}">@csrf @method('DELETE')<button class="button button-danger button-small" onclick="return confirm('Arsipkan produk ini?')">Arsipkan produk</button></form>
            </article>
        @empty
            <p class="empty-state">Belum ada produk. Gunakan tombol “Tambah produk dan SKU pertama” untuk memulai.</p>
        @endforelse
        <div class="pagination">{{ $products->links() }}</div>
    </div>
</section>
<script>
const productAnchor=window.location.hash;
if(productAnchor){
    const target=document.querySelector(productAnchor);
    if(target instanceof HTMLDetailsElement){target.open=true}
}
</script>
@endif

@if($page === 'categories')
<section class="admin-section" id="kategori">
    <div class="admin-section-heading"><div><h2>Kategori</h2><p class="muted">Atur nama, deskripsi, dan status kategori produk.</p></div></div>
    <div class="admin-category-layout">
        <form class="form-card admin-category-create" method="post" action="{{ route('admin.categories.store') }}">@csrf
            <h3>Tambah kategori</h3>
            <label class="field"><span>Nama kategori</span><input name="name" value="{{ old('name') }}" required></label>
            <label class="field"><span>Deskripsi (opsional)</span><textarea name="description">{{ old('description') }}</textarea></label>
            <button class="button">Simpan kategori</button>
        </form>
        <div class="admin-category-list" id="kategori-terkelola">
            <h3>Kategori terkelola <span class="muted">{{ $categories->count() }} kategori</span></h3>
            @forelse($categories as $category)
                <article class="admin-category-card" id="kategori-{{ $category->id }}">
                    <header><div><h4>{{ $category->name }}</h4><span class="badge">{{ $category->is_active ? 'Aktif' : 'Nonaktif' }}</span></div><span class="admin-category-count">{{ $category->products_count }} produk</span></header>
                    <form class="admin-category-edit" method="post" action="{{ route('admin.categories.update', $category) }}">
                        @csrf
                        @method('PATCH')
                        <div class="admin-form-grid">
                            <label class="field"><span>Nama kategori</span><input name="name" value="{{ $category->name }}" required></label>
                            <label class="field"><span>Status</span><select name="is_active"><option value="1" @selected($category->is_active)>Aktif</option><option value="0" @selected(!$category->is_active)>Nonaktif</option></select></label>
                            <label class="field"><span>Deskripsi</span><textarea name="description">{{ $category->description }}</textarea></label>
                        </div>
                        <div class="table-actions">
                            <button class="button button-small">Simpan perubahan</button>
                            <button class="button button-danger button-small" type="submit" form="delete-category-{{ $category->id }}" @disabled($category->products_count > 0)>Hapus</button>
                        </div>
                    </form>
                    <form id="delete-category-{{ $category->id }}" method="post" action="{{ route('admin.categories.destroy', $category) }}">@csrf @method('DELETE')</form>
                </article>
            @empty
                <p class="empty-state">Belum ada kategori.</p>
            @endforelse
        </div>
    </div>
</section>
@endif

@if($page === 'branch-payment')
<section class="admin-section" id="pembayaran-cabang">
    <h2>Rekening & QRIS setiap cabang</h2>
    <p class="muted">Rekening dan QRIS ini dipakai untuk pembayaran manual saat Midtrans tidak aktif. Untuk konfirmasi otomatis saat hosting, gunakan Midtrans production dan aktifkan notifikasi pembayaran.</p>
    <div class="branch-payment-grid">
        @foreach($branches as $branch)
            <article class="branch-payment-card">
                <div class="branch-payment-heading"><span class="eyebrow">{{ $branch->code }}</span><h3>{{ $branch->name }}</h3></div>
                <form class="form-card" method="post" action="{{ route('admin.branches.payment.update', $branch) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PATCH')
                    <label class="field"><span>Nama bank</span><select name="payment_bank_name" autocomplete="off"><option value="">Pilih bank</option>@foreach($bankNames as $bankValue => $bankLabel)<option value="{{ $bankValue }}" @selected(old('payment_bank_name', $branch->payment_bank_name) === $bankValue)>{{ $bankLabel }}</option>@endforeach</select></label>
                    <label class="field"><span>Nama pemilik rekening</span><input name="payment_account_name" value="{{ old('payment_account_name', $branch->payment_account_name) }}" autocomplete="off"></label>
                    <label class="field"><span>Nomor rekening</span><input name="payment_account_number" value="{{ old('payment_account_number', $branch->payment_account_number) }}" inputmode="numeric" pattern="[0-9]{1,20}" maxlength="20" autocomplete="off"><small>Angka saja, maksimal 20 digit.</small></label>
                    <label class="field"><span>Unggah gambar QRIS (PNG/JPG/WebP, maks 5 MB)</span><input type="file" name="qris_image" accept="image/png,image/jpeg,image/webp"></label>
                    @if($branch->qris_image_path)
                        <div class="qris-admin-preview"><img class="qris-image" src="{{ route('admin.branches.qris', $branch) }}" alt="QRIS cabang {{ $branch->name }}"><label><input type="checkbox" name="remove_qris" value="1"> Hapus QRIS tersimpan</label></div>
                    @endif
                    <button class="button button-small">Simpan pembayaran {{ $branch->name }}</button>
                </form>
            </article>
        @endforeach
    </div>
</section>
@endif

@if($page === 'shipping')
<section class="admin-section" id="pengaturan-kurir">
    <h2>Tarif kurir & lokasi toko</h2>
    <p class="muted">Jarak dihitung mengikuti rute jalan melalui OSRM/OpenStreetMap. Simpan titik lokasi setiap toko yang tepat agar estimasi dapat digunakan.</p>
    <form class="form-card shipping-settings-form" method="post" action="{{ route('admin.shipping.update') }}">
        @csrf
        @method('PATCH')
        <div class="form-grid">
            <label class="field"><span>Biaya dasar (Rp)</span><input name="base_fee" type="number" min="0" step="1000" value="{{ old('base_fee', (int)$shippingSettings->base_fee) }}" required></label>
            <label class="field"><span>Jarak yang termasuk (km)</span><input name="included_distance_km" type="number" min="0.1" max="100" step="0.1" value="{{ old('included_distance_km', $shippingSettings->included_distance_km) }}" required></label>
            <label class="field"><span>Tarif per km tambahan (Rp)</span><input name="per_kilometer_fee" type="number" min="0" step="1000" value="{{ old('per_kilometer_fee', (int)$shippingSettings->per_kilometer_fee) }}" required></label>
            <label class="field"><span>Biaya tambahan (Rp)</span><input name="additional_fee" type="number" min="0" step="1000" value="{{ old('additional_fee', (int)$shippingSettings->additional_fee) }}" required></label>
        </div>
        <p class="footer-note">Default: Rp 10.000 untuk 3 km pertama, Rp 2.500 per km berikutnya, biaya tambahan Rp 0. Jarak tambahan dibulatkan ke kilometer penuh berikutnya.</p>
        <button class="button">Simpan tarif kurir</button>
    </form>

    <div class="branch-location-grid">
        @foreach($branches as $branch)
            <form class="form-card branch-location-form" method="post" action="{{ route('admin.branches.location.update', $branch) }}">
                @csrf
                @method('PATCH')
                <span class="eyebrow">{{ $branch->code }}</span>
                <h3>{{ $branch->name }}</h3>
                <p class="muted">{{ $branch->address }}</p>
                <div class="form-grid">
                    <label class="field"><span>Latitude</span><input id="branch-latitude-{{ $branch->id }}" name="latitude" type="number" min="-90" max="90" step="0.0000001" value="{{ old('latitude', $branch->latitude) }}" required></label>
                    <label class="field"><span>Longitude</span><input id="branch-longitude-{{ $branch->id }}" name="longitude" type="number" min="-180" max="180" step="0.0000001" value="{{ old('longitude', $branch->longitude) }}" required></label>
                </div>
                <button class="button button-light button-small use-branch-location" type="button" data-latitude-input="branch-latitude-{{ $branch->id }}" data-longitude-input="branch-longitude-{{ $branch->id }}">Gunakan lokasi perangkat</button>
                <p class="field-hint branch-location-status" role="status" aria-live="polite"></p>
                <button class="button button-small">Simpan lokasi {{ $branch->name }}</button>
            </form>
        @endforeach
    </div>
</section>
<script>
document.querySelectorAll('.use-branch-location').forEach((button)=>{
    button.addEventListener('click',()=>{
        const status=button.parentElement.querySelector('.branch-location-status');
        if(!navigator.geolocation){
            status.textContent='Browser ini tidak mendukung akses lokasi.';
            return;
        }
        button.disabled=true;
        status.textContent='Meminta izin lokasi...';
        navigator.geolocation.getCurrentPosition((position)=>{
            document.getElementById(button.dataset.latitudeInput).value=position.coords.latitude.toFixed(7);
            document.getElementById(button.dataset.longitudeInput).value=position.coords.longitude.toFixed(7);
            status.textContent='Lokasi perangkat terisi. Pastikan perangkat berada di toko, lalu simpan.';
            button.disabled=false;
        },(error)=>{
            status.textContent=error.code===error.PERMISSION_DENIED?'Izin lokasi ditolak. Izinkan lokasi di browser atau isi koordinat secara manual.':'Lokasi tidak berhasil dibaca. Coba lagi atau isi koordinat secara manual.';
            button.disabled=false;
        },{enableHighAccuracy:true,timeout:10000,maximumAge:0});
    });
});
</script>
@endif

@if($page === 'transfers')
<section class="admin-section" id="mutasi">
    <h2>Mutasi stok antar cabang</h2>
    <div class="split">
        <form class="form-card" method="post" action="{{ route('admin.transfers.store') }}">@csrf<h3>Ajukan mutasi</h3>
            @if(auth()->user()->role === 'owner')<label class="field"><span>Dari cabang</span><select name="source_branch_id">@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></label>@else<input type="hidden" name="source_branch_id" value="{{ auth()->user()->branch_id }}">@endif
            <label class="field"><span>Ke cabang</span><select name="destination_branch_id" required>@foreach($branches as $branch)@if($branch->id !== auth()->user()->branch_id || auth()->user()->role === 'owner')<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endif @endforeach</select></label>
            <label class="field"><span>SKU / produk</span><select name="product_variant_id" required>@foreach($variants as $variant)<option value="{{ $variant->id }}">{{ $variant->sku }} — {{ $variant->product->name }}</option>@endforeach</select></label>
            <label class="field"><span>Jumlah</span><input type="number" min="1" name="quantity_requested" required></label><label class="field"><span>Catatan</span><input name="notes"></label><button class="button">{{ auth()->user()->role === 'owner' ? 'Kirim mutasi sekarang' : 'Ajukan (perlu persetujuan Owner)' }}</button>
        </form>
        <div class="panel"><h3>Riwayat mutasi</h3>@forelse($transfers as $transfer)<div class="order-card"><strong>{{ $transfer->transfer_number }}</strong><span class="badge">{{ str_replace('_',' ',$transfer->status) }}</span><p class="muted">{{ $transfer->sourceBranch->name }} → {{ $transfer->destinationBranch->name }} · {{ $transfer->items->sum('quantity_requested') }} unit</p>
            <div class="table-actions">
                @if(auth()->user()->role === 'owner' && $transfer->status === 'requested')<form method="post" action="{{ route('admin.transfers.approve',$transfer) }}">@csrf<button class="button button-small">{{ $transfer->requestedBy?->role === 'owner' ? 'Kirim stok sekarang' : 'Setujui & kirim stok' }}</button></form>@endif
                @if(auth()->user()->role !== 'owner' && $transfer->status === 'approved' && auth()->user()->branch_id === $transfer->source_branch_id)<form method="post" action="{{ route('admin.transfers.ship',$transfer) }}">@csrf<button class="button button-small">Konfirmasi kirim stok</button></form>@endif
                @if($transfer->status === 'in_transit' && (auth()->user()->role === 'owner' || auth()->user()->branch_id === $transfer->destination_branch_id))<form method="post" action="{{ route('admin.transfers.receive',$transfer) }}">@csrf<button class="button button-small">Konfirmasi diterima</button></form>@endif
            </div></div>@empty<p class="muted">Belum ada permintaan mutasi.</p>@endforelse</div>
    </div>
</section>
@endif

@if($page === 'vouchers')
<section class="admin-section" id="voucher">
    <h2>Voucher promosi</h2>
    <form class="form-card" method="post" action="{{ route('admin.vouchers.store') }}">@csrf<h3>Buat voucher baru</h3>
        <div class="form-grid"><label class="field"><span>Kode</span><input name="code" placeholder="ROOMSTOCK10" required></label><label class="field"><span>Nama promo</span><input name="name" required></label></div>
        <div class="form-grid"><label class="field"><span>Jenis diskon</span><select name="discount_type"><option value="percent">Persentase (%)</option><option value="amount">Nominal (Rp)</option></select></label><label class="field"><span>Nilai diskon</span><input name="discount_value" type="number" step="1000" min="1" required></label></div>
        <div class="form-grid"><label class="field"><span>Minimum belanja (Rp)</span><input name="minimum_purchase" type="number" min="0" value="0" required></label><label class="field"><span>Batas penggunaan</span><input name="usage_limit" type="number" min="1"></label></div>
        <label class="field"><span>Berakhir pada (opsional)</span><input name="ends_at" type="date"></label><button class="button">Simpan voucher</button>
    </form>
    <div class="panel" style="margin-top:1rem"><h3>Voucher terdaftar</h3>
        @forelse($vouchers as $voucher)<div class="order-card"><div class="order-head"><strong>{{ $voucher->code }} · {{ $voucher->name }}</strong><span class="badge">{{ $voucher->is_active ? 'aktif' : 'nonaktif' }}</span></div>
            <form class="tiny-form" method="post" action="{{ route('admin.vouchers.update',$voucher) }}">@csrf @method('PATCH')
                <input name="name" value="{{ $voucher->name }}" required><select name="discount_type"><option value="percent" @selected($voucher->discount_type === 'percent')>%</option><option value="amount" @selected($voucher->discount_type === 'amount')>Rp</option></select>
                <input type="number" name="discount_value" min="1" step="1000" value="{{ $voucher->discount_value }}" required><input type="number" name="minimum_purchase" min="0" value="{{ $voucher->minimum_purchase }}" required>
                <input type="number" name="usage_limit" min="1" value="{{ $voucher->usage_limit }}" placeholder="Tanpa batas"><input type="date" name="ends_at" value="{{ $voucher->ends_at?->format('Y-m-d') }}">
                <select name="is_active"><option value="1" @selected($voucher->is_active)>Aktif</option><option value="0" @selected(!$voucher->is_active)>Nonaktif</option></select><button class="button button-small">Perbarui</button>
            </form>
            <form method="post" action="{{ route('admin.vouchers.destroy',$voucher) }}" style="margin-top:.4rem">@csrf @method('DELETE')<button class="button button-danger button-small">Hapus voucher</button></form>
        </div>@empty<p class="muted">Belum ada voucher.</p>@endforelse
    </div>
</section>
@endif
</div>
@endsection

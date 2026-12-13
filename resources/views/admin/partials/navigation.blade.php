<nav class="admin-tabs" aria-label="Menu admin">
    <a href="{{ route('admin.dashboard') }}" @if($page === 'overview') aria-current="page" @endif>Ringkasan</a>
    <a href="{{ route('admin.stock.index') }}" @if($page === 'stock') aria-current="page" @endif>Stok cabang</a>
    <a href="{{ route('admin.orders.index') }}" @if($page === 'orders') aria-current="page" @endif>Pesanan</a>
    <a href="{{ route('admin.products.index') }}" @if($page === 'products') aria-current="page" @endif>Produk</a>
    <a href="{{ route('admin.categories.index') }}" @if($page === 'categories') aria-current="page" @endif>Kategori</a>
    @if(auth()->user()->role === 'owner')
        <a href="{{ route('admin.branches.payment.index') }}" @if($page === 'branch-payment') aria-current="page" @endif>Pembayaran cabang</a>
        <a href="{{ route('admin.shipping.index') }}" @if($page === 'shipping') aria-current="page" @endif>Ongkir & lokasi</a>
    @endif
    <a href="{{ route('admin.transfers.index') }}" @if($page === 'transfers') aria-current="page" @endif>Mutasi</a>
    <a href="{{ route('admin.vouchers.index') }}" @if($page === 'vouchers') aria-current="page" @endif>Voucher</a>
    @if(auth()->user()->role === 'owner')
        <a href="{{ route('admin.customers.index') }}" @if($page === 'customers') aria-current="page" @endif>Pelanggan</a>
    @endif
</nav>

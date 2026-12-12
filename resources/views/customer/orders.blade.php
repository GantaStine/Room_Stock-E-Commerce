@extends('layouts.app')
@section('title', 'Pesanan saya')
@section('content')
<div class="store-intro"><div><span class="eyebrow">AKUN PELANGGAN · RIWAYAT</span><h1>Pesanan saya</h1><p class="muted">Pantau status, pembayaran, dan penerimaan pesananmu.</p></div></div>
@forelse($orders as $order)
    <article class="order-card">
        <div class="order-head"><div><span class="eyebrow">{{ $order->order_number }}</span><div>{{ $order->created_at->format('d M Y, H:i') }} · {{ $order->branch->name }}</div></div><div><span class="badge {{ $order->status === 'completed' ? 'badge-green' : '' }}">{{ str_replace('_', ' ', $order->status) }}</span><strong style="display:block">Rp {{ number_format((float)$order->total, 0, ',', '.') }}</strong></div></div>
        @foreach($order->items as $item)<div class="summary-row"><span>{{ $item->product_name }} · {{ $item->sku }} × {{ $item->quantity }}</span><span>Rp {{ number_format((float)$item->unit_price * $item->quantity, 0, ',', '.') }}</span></div>@endforeach
        @if($order->fulfillment_method === 'delivery')
            <div class="summary-row"><span>Ongkir{{ $order->shipping_distance_km ? ' · '.$order->shipping_distance_km.' km' : '' }}</span><strong>Rp {{ number_format((float)$order->shipping_fee, 0, ',', '.') }}</strong></div>
        @endif
        @php($paymentMethodLabel = match($order->payment?->method) { 'qris' => $order->payment?->provider === 'midtrans' ? 'QRIS · Midtrans' : 'QRIS cabang', 'cash' => 'Tunai di toko', default => $order->payment?->provider === 'midtrans' ? 'Transfer bank · Midtrans' : 'Transfer bank' })
        @php($paymentStatusLabel = match($order->payment?->status) { 'awaiting_cash' => 'Menunggu pembayaran tunai', 'awaiting_upload' => 'Menunggu pembayaran', 'pending' => 'Menunggu konfirmasi Midtrans', 'under_review' => 'Bukti sedang diperiksa', 'verified' => 'Lunas', 'rejected' => 'Bukti perlu diperbaiki', 'expired' => 'Pembayaran kedaluwarsa', 'cancelled' => 'Pembayaran dibatalkan', 'failed' => 'Pembayaran gagal', 'paid_after_cancellation' => 'Pembayaran diterima setelah pesanan dibatalkan · hubungi Owner', default => '—' })
        <p class="muted" style="margin:.7rem 0">Pembayaran: {{ $paymentStatusLabel }} · {{ $paymentMethodLabel }} · {{ $order->fulfillment_method === 'delivery' ? 'Kurir' : 'Ambil di toko' }}</p>
        @if($order->status === 'awaiting_payment')
            @if($order->payment?->provider === 'midtrans')
                <section class="payment-instructions" aria-labelledby="payment-instructions-{{ $order->id }}">
                    <span class="eyebrow">Pembayaran · {{ $order->branch->name }}</span>
                    <h3 id="payment-instructions-{{ $order->id }}">Bayar aman melalui Midtrans</h3>
                    <p class="muted">Pilih QRIS atau transfer bank pada halaman pembayaran Midtrans. Pesanan otomatis menjadi lunas setelah Midtrans mengonfirmasi pembayaran.</p>
                    <p class="payment-amount">Jumlah pembayaran <strong>Rp {{ number_format((float) $order->total, 0, ',', '.') }}</strong></p>
                    <p class="footer-note">Selesaikan pembayaran sebelum {{ $order->reserved_until?->format('d M Y, H:i') }}. Pesanan kurir yang belum dibayar dibatalkan otomatis setelah 2 jam.</p>
                    @if(in_array($order->payment?->status, ['awaiting_upload', 'pending'], true))
                        @if($order->payment?->gateway_redirect_url)
                            <a class="button" href="{{ $order->payment->gateway_redirect_url }}">Lanjutkan pembayaran →</a>
                            <form method="post" action="{{ route('orders.midtrans.refresh', $order) }}" style="margin-top:.7rem">@csrf<button class="button button-light button-small">Periksa status pembayaran</button></form>
                        @else
                            <form method="post" action="{{ route('orders.midtrans.start', $order) }}">@csrf<button class="button">Bayar melalui Midtrans →</button></form>
                        @endif
                    @endif
                </section>
            @else
                <section class="payment-instructions" aria-labelledby="payment-instructions-{{ $order->id }}">
                    <span class="eyebrow">Pembayaran · {{ $order->branch->name }}</span>
                    @if($order->payment?->method === 'cash')
                        <h3 id="payment-instructions-{{ $order->id }}">Pembayaran tunai di toko</h3>
                        <p class="muted">Bayar <strong>Rp {{ number_format((float) $order->total, 0, ',', '.') }}</strong> kepada staf di toko {{ $order->branch->name }}. Pesanan akan diproses setelah pembayaran diterima; bukti transfer tidak diperlukan.</p>
                        <p class="footer-note">Lakukan pembayaran dan pengambilan sebelum {{ $order->reserved_until?->format('d M Y, H:i') }}. Pesanan yang belum dibayar setelah 24 jam akan dibatalkan otomatis.</p>
                    @else
                        <h3 id="payment-instructions-{{ $order->id }}">{{ $order->payment?->method === 'qris' ? 'Pindai QRIS cabang' : 'Transfer ke rekening cabang' }}</h3>
                    @endif
                    @if($order->payment?->method === 'qris' && ($order->payment->destination_qris_image_path || $order->branch->qris_image_path))
                        <img class="qris-image" src="{{ route('orders.qris', $order) }}" alt="Kode QRIS resmi cabang {{ $order->branch->name }}">
                    @elseif($order->payment?->method === 'bank_transfer' && ($order->payment->destination_bank_name || $order->branch->payment_bank_name))
                        <dl class="payment-details"><div><dt>Bank</dt><dd>{{ $order->payment->destination_bank_name ?: $order->branch->payment_bank_name }}</dd></div><div><dt>Nama rekening</dt><dd>{{ $order->payment->destination_account_name ?: $order->branch->payment_account_name }}</dd></div><div><dt>Nomor rekening</dt><dd>{{ $order->payment->destination_account_number ?: $order->branch->payment_account_number }}</dd></div></dl>
                    @elseif($order->payment?->method !== 'cash')
                        <p class="muted">Instruksi pembayaran cabang belum tersedia. Hubungi staf Roomstock sebelum melakukan pembayaran.</p>
                    @endif
                    @if($order->payment?->method !== 'cash')
                        <p class="payment-amount">Jumlah pembayaran <strong>Rp {{ number_format((float) $order->total, 0, ',', '.') }}</strong></p>
                        <p class="footer-note">Selesaikan pembayaran sebelum {{ $order->reserved_until?->format('d M Y, H:i') }}. Batasnya 24 jam untuk ambil di toko dan 2 jam untuk kurir.</p>
                    @endif
                </section>
            @endif
        @endif
        @if($order->status === 'awaiting_payment' && $order->payment && $order->payment->provider === 'manual' && $order->payment->method !== 'cash')
            <form method="post" action="{{ route('orders.proof', $order) }}" enctype="multipart/form-data" class="inline-form">@csrf<label class="field" style="margin:0"><span class="muted">Unggah bukti pembayaran (JPG/PNG, maks 5 MB)</span><input type="file" name="proof" accept="image/jpeg,image/png" required></label><button class="button button-small">Kirim bukti</button></form>
        @endif
        @if(in_array($order->status, ['awaiting_payment', 'payment_review'], true) && !($order->payment?->provider === 'midtrans' && $order->payment?->status === 'pending'))
            <form method="post" action="{{ route('orders.cancel', $order) }}" style="margin-top:.7rem">@csrf<button class="button button-danger button-small">Batalkan pesanan</button></form>
        @endif
        @if($order->status === 'shipped')<form method="post" action="{{ route('orders.confirm', $order) }}" style="margin-top:.7rem">@csrf<button class="button button-small">Konfirmasi barang diterima</button></form>@endif
        @if($order->status === 'completed')
            @foreach($order->items as $item)
                @if($item->variant?->product)
                    <form method="post" action="{{ route('reviews.store', $item->variant->product->slug) }}" class="inline-form" style="margin-top:.7rem">@csrf<input type="hidden" name="order_id" value="{{ $order->id }}"><label class="field" style="margin:0"><span>Ulas {{ $item->product_name }}</span><select name="rating"><option value="5">★★★★★</option><option value="4">★★★★</option><option value="3">★★★</option><option value="2">★★</option><option value="1">★</option></select></label><input name="body" placeholder="Bagikan pengalaman (opsional)"><button class="button button-small">Kirim ulasan</button></form>
                @endif
            @endforeach
        @endif
    </article>
@empty
    <div class="empty-state"><h2>Belum ada pesanan.</h2><p class="muted">Koleksi pilihanmu akan muncul di sini setelah checkout.</p><a class="button" href="{{ route('store.catalog') }}">Mulai belanja <span aria-hidden="true">→</span></a></div>
@endforelse
<div class="pagination">{{ $orders->links() }}</div>
@endsection

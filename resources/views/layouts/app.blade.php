<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#111111">
    <meta name="description" content="@yield('meta_description', 'Roomstock Store — kurasi streetwear dan fashion pilihan di Kota Jambi.')">
    <title>@yield('title', 'Roomstock') — Streetwear & Fashion Jambi</title>
    <link rel="icon" type="image/png" href="{{ asset('images/roomstock-logo.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/roomstock.css') }}?v={{ filemtime(public_path('css/roomstock.css')) }}">
</head>
<body class="{{ request()->routeIs('admin.*') ? 'admin-shell' : 'store-shell' }}">
<a class="skip-link" href="#main-content">Lewati ke konten utama</a>
<header class="site-header">
    <div class="header-top">
        <a class="brand" href="{{ route('store.home') }}" aria-label="Roomstock Store, beranda"><img class="brand-logo" src="{{ asset('images/roomstock-logo.png') }}" alt="Roomstock Store"></a>
        <form class="header-search" method="get" action="{{ route('store.catalog') }}" role="search"><label class="sr-only" for="header-search-input">Cari produk</label><input id="header-search-input" type="search" name="q" value="{{ request('q') }}" placeholder="Cari sneakers, kaos, jaket..."><button type="submit" aria-label="Cari produk">⌕</button></form>
        <div class="header-actions">
            @auth
                @if(auth()->user()->role === 'customer')
                    <a class="header-action-link header-action-favorite" href="{{ route('wishlist.index') }}" aria-label="Favorit">
                        <svg class="action-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.8 8.7c0 5.2-8.8 10.1-8.8 10.1S3.2 13.9 3.2 8.7a4.2 4.2 0 0 1 7.3-2.8L12 7.5l1.5-1.6a4.2 4.2 0 0 1 7.3 2.8Z"/></svg>
                        <span>Favorit</span>
                    </a>
                    <a class="header-action-cart" href="{{ route('cart.index') }}" aria-label="Keranjang">
                        <svg class="action-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 4h2l2.1 11.1a2 2 0 0 0 2 1.6h8.5a2 2 0 0 0 1.9-1.4L21 8H6"/><circle cx="10" cy="20" r="1"/><circle cx="18" cy="20" r="1"/></svg>
                        <span>Keranjang</span>
                    </a>
                @elseif(auth()->user()->isStaff() && session('admin_otp_verified'))
                    <a class="header-action-cart" href="{{ route('admin.dashboard') }}">Panel Admin</a>
                @endif
                <form method="post" action="{{ auth()->user()->isStaff() ? route('admin.logout') : route('logout') }}">@csrf<button class="nav-button" type="submit">Keluar</button></form>
            @else
                <a class="header-action-link" href="{{ route('login') }}">Masuk</a><a class="nav-cta" href="{{ route('register') }}">Gabung</a>
            @endauth
        </div>
    </div>
    <div class="header-bottom">
        <nav class="main-nav" aria-label="Navigasi utama">
            <a href="{{ route('store.home') }}" @if(request()->routeIs('store.home')) aria-current="page" @endif>Beranda</a><a href="{{ route('store.catalog') }}" @if(request()->routeIs('store.catalog', 'store.product')) aria-current="page" @endif>Katalog</a>
            @foreach($navCategories as $navCategory)
                <a href="{{ route('store.catalog', ['category' => $navCategory->slug]) }}" @if(request('category') === $navCategory->slug || in_array($navCategory->slug, (array) request('categories', []), true)) aria-current="page" @endif>{{ $navCategory->name }}</a>
            @endforeach
            <a href="{{ route('store.about') }}" @if(request()->routeIs('store.about')) aria-current="page" @endif>Tentang Kami</a>
        </nav>
        @auth
            @if(auth()->user()->role === 'customer')
                <nav class="customer-links" aria-label="Akun pelanggan"><a href="{{ route('orders.index') }}" @if(request()->routeIs('orders.*')) aria-current="page" @endif>Pesanan</a><a href="{{ route('profile.edit') }}" @if(request()->routeIs('profile.*')) aria-current="page" @endif>Akun saya</a></nav>
            @endif
        @endauth
        <form class="mobile-search" method="get" action="{{ route('store.catalog') }}" role="search"><label class="sr-only" for="mobile-search-input">Cari produk</label><input id="mobile-search-input" type="search" name="q" placeholder="Cari sneakers, kaos, jaket..." value="{{ request('q') }}"><button type="submit">Cari</button></form>
    </div>
</header>

<main class="page-shell" id="main-content">
    <div class="toast-stack" aria-live="off">
    @if(session('success'))
        <div class="notice notice-success toast" role="status" data-auto-dismiss data-dismiss-delay="4500">{{ session('success') }}</div>
    @endif
    @if(session('otp_sent'))
        <div class="notice notice-success toast" role="status" data-auto-dismiss data-dismiss-delay="4500">{{ session('otp_sent') }}</div>
    @endif
    @if(session('error'))
        <div class="notice notice-error toast" role="alert" data-auto-dismiss data-dismiss-delay="8000">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="notice notice-error toast" role="alert" data-auto-dismiss data-dismiss-delay="8000">
            <strong>Periksa kembali:</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    </div>
    @yield('content')
</main>

<footer class="site-footer">
    <div class="footer-grid">
        <div class="footer-brand-block">
            <a class="brand brand-footer" href="{{ route('store.home') }}" aria-label="Roomstock Store, beranda"><img class="brand-logo" src="{{ asset('images/roomstock-logo.png') }}" alt="Roomstock Store"></a>
            <p>Pilihan streetwear dan fashion terbaik di Jambi.</p>
            <span class="footer-note">HANDIL <span>·</span> ARIZONA <span>·</span> PATTIMURA</span>
        </div>
        <div class="footer-locations">
            <h2>Alamat toko</h2>
            @foreach($footerBranches as $branch)
                <address class="footer-location">
                    <strong>Roomstock Store {{ $branch->name }}</strong>
                    <span>{{ $branch->address }}</span>
                    @if($branch->opening_hours)<span>{{ $branch->opening_hours }}</span>@endif
                    @if($branch->instagram_handle)
                        <a href="https://www.instagram.com/{{ rawurlencode(ltrim($branch->instagram_handle, '@')) }}/" target="_blank" rel="noopener noreferrer" aria-label="Instagram Roomstock {{ $branch->name }}">
                            <svg class="instagram-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="18" cy="6" r="1"/></svg>
                            {{ $branch->instagram_handle }}
                        </a>
                    @endif
                </address>
            @endforeach
        </div>
        <nav class="footer-links" aria-label="Tautan footer">
            <h2>Jelajahi</h2>
            <a href="{{ route('store.catalog') }}">Belanja koleksi</a>
            <a href="{{ route('store.about') }}">Tentang Roomstock</a>
            <span>© {{ date('Y') }} Roomstock Store</span>
        </nav>
    </div>
</footer>
<script>
document.querySelectorAll('[data-auto-dismiss]').forEach((notice) => {
    const dismissDelay = Number(notice.dataset.dismissDelay || 4500);
    window.setTimeout(() => {
        notice.classList.add('notice-dismissed');
        window.setTimeout(() => notice.remove(), 300);
    }, dismissDelay);
});
</script>
</body>
</html>

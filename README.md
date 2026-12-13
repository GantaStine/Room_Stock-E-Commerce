# Roomstock

Web e-commerce Roomstock berbasis Laravel untuk streetwear dan fashion. Melayani pengunjung, pelanggan, dan staf di toko Handil, Arizona, dan Pattimura, Kota Jambi.

## Menjalankan aplikasi

1. Pastikan koneksi database dan email sudah diatur di `.env`.
2. Buat/perbarui skema dan data awal:

   ```sh
   php artisan migrate
   php artisan db:seed
   php artisan storage:link
   ```

   Seed membuat tiga toko, kategori Pria/Wanita/Olahraga/Aksesoris, delapan contoh produk dari wireframe, ukuran/SKU beserta stok cabang, serta voucher `ROOMSTOCK10` dan `JAMBI15`. Seed dapat dijalankan ulang tanpa menggandakan contoh produk atau stok.
3. Buat akun Owner pertama; perintah akan meminta nama, peran, dan kata sandi secara interaktif:

   ```sh
   php artisan roomstock:create-staff owner@roomstock.local
   ```

   Pilih peran `owner` atau `branch_admin`; kata sandi minimal 8 karakter. Akun Admin Cabang wajib ditautkan ke cabang.
4. Jalankan aplikasi:

   ```sh
   php artisan serve
   ```

   Buka `/` untuk storefront dan `/masuk` untuk akun pelanggan. Admin/staf dapat masuk melalui tautan OTP di halaman masuk atau langsung di `/admin/masuk`. CSS aplikasi disajikan langsung dari `public/css`, sehingga proses build frontend tidak diperlukan.
5. Atur mailer Laravel agar OTP admin dapat dikirim ke alamat email staf. Untuk lingkungan pengembangan, gunakan mail catcher seperti Mailpit.
6. Untuk pembayaran otomatis, isi `MIDTRANS_SERVER_KEY` dengan Server Key Sandbox selama pengembangan dan biarkan `MIDTRANS_IS_PRODUCTION=false`. Tambahkan URL notifikasi `https://domain-kamu/midtrans/notifications` pada konfigurasi Midtrans. Notifikasi harus dapat diakses dari internet; localhost tidak dapat menerima webhook Midtrans. Pengujian lokal dapat memakai tunnel HTTPS. Aktifkan QRIS dan Virtual Account yang dibutuhkan pada akun merchant Midtrans.
7. Jalankan scheduler agar reservasi pesanan tanpa pembayaran dilepas otomatis (24 jam untuk pickup, 2 jam untuk kurir):

   ```sh
   php artisan schedule:work
   ```

   Pada server, jalankan `php artisan schedule:run` setiap menit melalui cron atau Windows Task Scheduler.

## Fitur utama

- Storefront editorial streetwear, katalog fashion, pencarian produk, kategori Pria/Wanita/Olahraga/Aksesoris, filter cabang, ketersediaan ukuran, dan informasi tiga toko.
- Akun pelanggan, profil, keranjang CRUD, favorit, checkout, unggah bukti pembayaran, pelacakan pesanan, dan ulasan.
- Checkout dapat menggabungkan barang dari beberapa toko dan membuat pesanan serta pembayaran terpisah per toko. QRIS dinamis dan transfer bank diproses melalui Midtrans; pembayaran berubah menjadi lunas setelah konfirmasi server Midtrans. Ambil di toko juga mendukung pembayaran tunai.
- Ongkir kurir dihitung per toko dari jarak rute OSRM; setiap toko hanya melayani tujuan dengan rute maksimal 50 km. Tarif awal Rp10.000 untuk 3 km pertama, lalu Rp2.500 per km tambahan (dibulatkan ke kilometer berikutnya), ditambah biaya tambahan Owner yang awalnya Rp0.
- OTP enam digit melalui email untuk Owner dan staf cabang; masa berlaku 3 menit dan maksimal 5 percobaan per kode.
- Pembatasan percobaan login pelanggan dan permintaan OTP staf: maksimal 5 percobaan per email dan alamat IP dalam 5 menit.
- Status pembayaran QRIS dan transfer bank diperbarui melalui notifikasi Midtrans tervalidasi. Pelanggan dapat meminta pemeriksaan status langsung ke API Midtrans; bukti pembayaran manual tetap hanya untuk pembayaran lama.
- CRUD produk, SKU, kategori, pelanggan, voucher, penyesuaian stok serta riwayat mutasi stok.
- Stok fisik, reservasi dan stok transit per SKU/cabang; permintaan mutasi menunggu persetujuan Owner.
- Dashboard Owner gabungan/per cabang untuk stok, penjualan terverifikasi, dan laba kotor pesanan yang selesai. Harga pokok disimpan per SKU dan dibekukan pada item pesanan.

## Alur pembayaran dan batasan versi awal

Pesanan kurir dibayar melalui halaman Midtrans dengan QRIS dinamis atau transfer bank/Virtual Account. Midtrans mengirim notifikasi pembayaran ke endpoint aplikasi; aplikasi memverifikasi signature lalu meminta status transaksi ke API Midtrans sebelum mengubah pesanan menjadi lunas. Setelah lunas, staf cabang memperbarui status pemenuhan menjadi diproses dan dikirim; pelanggan dapat memantau status tersebut di halaman Pesanan. Ambil di toko juga mendukung pembayaran tunai kepada staf sebelum pesanan diproses. Pembayaran transfer manual dan QRIS statis hanya dipertahankan untuk pesanan lama.

Untuk kurir, pelanggan perlu mengizinkan lokasi pada browser atau mencari alamat agar aplikasi dapat menghitung jarak rute. Saat pencarian alamat digunakan, teks alamat dikirim ke Nominatim (OpenStreetMap); koordinat tujuan dikirim ke OSRM untuk estimasi rute. Koordinat tujuan tidak disimpan dalam pesanan. Checkout menampilkan pemberitahuan pemrosesan data lokasi dan atribusi OpenStreetMap/OSRM. Estimasi ongkir gagal secara eksplisit bila rute tidak tersedia; pesanan tidak dibuat dengan tarif tebakan. Atur `OSRM_ROUTER_URL` dan `NOMINATIM_URL` di `.env` bila menggunakan layanan lain. Endpoint publik bawaan bersifat best-effort, tidak memiliki SLA, dan tunduk pada kebijakan penggunaan penyedianya; gunakan penyedia terkelola atau layanan sendiri untuk produksi bila trafik/bisnis memerlukannya. Owner perlu mengisi koordinat akurat setiap toko melalui dashboard sebelum checkout kurir dapat digunakan. Pickup yang belum dibayar kedaluwarsa setelah 24 jam; pesanan yang sudah dibayar atau bukti pembayarannya sedang ditinjau tidak dibatalkan otomatis.

Jangan gunakan akun staf atau konfigurasi mail pengembangan di produksi.

## Demo sementara di Render Free

Repository menyediakan `Dockerfile` dan `render.yaml` untuk membuat demo Laravel di Render. Blueprint membuat web service Docker dan database PostgreSQL gratis; konfigurasi aplikasi demo menggunakan PostgreSQL, bukan database MySQL lokal.

1. Pastikan perubahan deployment sudah di-commit dan di-push ke branch `main` di GitHub. Jangan commit `.env` atau kredensial.
2. Di Render, pilih **New > Blueprint**, hubungkan repository ini, lalu pilih `render.yaml`.
3. Saat diminta, isi `APP_KEY` dengan hasil `php artisan key:generate --show` dari terminal lokal. Masukkan email dan kata sandi Owner demo yang kuat, serta API key Resend dan alamat pengirim yang diizinkan Resend untuk OTP admin. Render Free memblokir SMTP keluar pada port 25/465/587; jangan isi Gmail SMTP. Jangan membagikan nilai-nilai rahasia ini di chat atau menyimpannya di Git.
4. Buat resource yang diminta Blueprint dan tunggu deploy selesai. Buka URL web service Render; konfigurasi mengambil URL HTTPS dari Render secara otomatis. Seeder menambahkan katalog contoh dan akun Owner demo.
5. Untuk menguji Midtrans, tambahkan **Sandbox** Server Key dan Signature Secret Key di Environment service Render, pastikan `MIDTRANS_IS_PRODUCTION=false`, dan daftarkan notifikasi sandbox ke `https://<domain-render>/midtrans/notifications`. Jangan masukkan kredensial Production.

**Demo ini bukan hosting produksi dan jangan digunakan untuk menerima pesanan atau pembayaran sungguhan.** Render Free menidurkan web service yang tidak menerima trafik dan service dapat memerlukan sekitar satu menit untuk bangun. Database PostgreSQL Free hanya tersedia selama 30 hari. Disk aplikasi bersifat sementara, sehingga unggahan seperti bukti pembayaran atau QRIS dapat hilang saat restart/deploy. Cron Render berbayar; pelepasan reservasi pesanan kedaluwarsa tidak berjalan otomatis di paket gratis. Email OTP demo memakai Resend melalui HTTPS API; SMTP keluar di Render Free diblokir. Jangan menyimpan data pelanggan atau data operasional nyata di demo ini. Untuk produksi, pindah ke paket/hosting dengan database dan penyimpanan persisten serta cron.

## Gambar katalog

Foto seed pada `public/images/products` dan `public/images/categories` adalah foto fashion nyata yang diunduh dari Unsplash untuk menggantikan ilustrasi wireframe. Foto-foto tersebut adalah gambar contoh, bukan foto inventaris Roomstock. Tinjau kecocokan produk dan lisensi Unsplash sebelum produksi, lalu ganti dengan foto produk milik toko bila tersedia. Lisensi: [Unsplash License](https://unsplash.com/license).

## Pemeriksaan sebelum produksi

- Atur `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` HTTPS, `APP_KEY`, dan `SESSION_SECURE_COOKIE=true` pada `.env` hosting. Biarkan `SESSION_HTTP_ONLY=true` dan `SESSION_SAME_SITE=lax`.
- Gunakan database produksi tersendiri, jalankan migrasi melalui proses deployment, dan buat akun Owner dengan `roomstock:create-staff`.
- Konfigurasikan SMTP produksi untuk OTP; mailer `log` hanya cocok untuk pengembangan.
- Atur Server Key Midtrans dan mode produksi hanya setelah aktivasi merchant. Daftarkan URL notifikasi HTTPS publik `/midtrans/notifications`; jangan pernah menaruh Server Key di kode frontend atau repository.
- Owner harus mengisi koordinat akurat setiap toko dan mengaktifkan metode QRIS/Virtual Account pada akun merchant Midtrans; lengkapi juga foto produk milik toko, kontak toko, dan alamat operasional sebelum menerima pesanan publik.
- Aktifkan HTTPS, jadwalkan `schedule:run` setiap menit, dan siapkan backup database serta file produk.
- Pastikan hosting mengarahkan document root ke `public` atau gunakan aturan rewrite yang sudah disiapkan; uji bahwa `.env`, `.git`, `vendor`, `storage` privat, dan source PHP tidak dapat diakses melalui web.

## Pengujian

```sh
php artisan test
```

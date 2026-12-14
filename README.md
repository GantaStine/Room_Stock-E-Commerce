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

   Seed membuat tiga toko, kategori Pria/Wanita/Olahraga/Aksesoris, serta pengaturan awal pengiriman. Produk, varian, stok, voucher, dan transaksi tidak dibuat otomatis agar dapat diisi sendiri oleh admin.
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
5. Atur SMTP Laravel agar email verifikasi pelanggan dan OTP admin dapat dikirim. Pelanggan harus memakai alamat email yang dapat diakses dan memverifikasinya sebelum masuk; kata sandi Roomstock terpisah dari kata sandi email. Untuk lingkungan pengembangan, gunakan mail catcher seperti Mailpit.
6. Untuk pembayaran otomatis, isi `MIDTRANS_SERVER_KEY` dengan Server Key Sandbox selama pengembangan dan biarkan `MIDTRANS_IS_PRODUCTION=false`. Tambahkan URL notifikasi `https://domain-kamu/midtrans/notifications` pada konfigurasi Midtrans. Notifikasi harus dapat diakses dari internet; localhost tidak dapat menerima webhook Midtrans. Pengujian lokal dapat memakai tunnel HTTPS. Aktifkan QRIS dan Virtual Account yang dibutuhkan pada akun merchant Midtrans.
7. Jalankan scheduler agar reservasi pesanan tanpa pembayaran dilepas otomatis (24 jam untuk pickup, 2 jam untuk kurir):

   ```sh
   php artisan schedule:work
   ```

   Pada server, jalankan `php artisan schedule:run` setiap menit melalui cron atau Windows Task Scheduler.

## Fitur utama

- Storefront editorial streetwear, katalog fashion, pencarian produk, kategori Pria/Wanita/Olahraga/Aksesoris, filter cabang, ketersediaan ukuran, dan informasi tiga toko.
- Akun pelanggan, profil, keranjang CRUD, favorit, checkout, unggah bukti pembayaran, pelacakan pesanan, dan ulasan.
- Verifikasi alamat email pelanggan melalui tautan bertanda tangan yang kedaluwarsa; password Roomstock disimpan dengan hashing.
- Login pelanggan menyediakan email/kata sandi, reset kata sandi lewat email, dan OAuth Google setelah kredensial penyedia dikonfigurasi.
- Checkout dapat menggabungkan barang dari beberapa toko dan membuat pesanan serta pembayaran terpisah per toko. QRIS dinamis dan transfer bank diproses melalui Midtrans; pembayaran berubah menjadi lunas setelah konfirmasi server Midtrans. Ambil di toko juga mendukung pembayaran tunai.
- Ongkir kurir dihitung per toko dari jarak rute OSRM; setiap toko hanya melayani tujuan dengan rute maksimal 50 km. Tarif awal Rp10.000 untuk 3 km pertama, lalu Rp2.500 per km tambahan (dibulatkan ke kilometer berikutnya), ditambah biaya tambahan Owner yang awalnya Rp0.
- OTP enam digit melalui email untuk Owner dan staf cabang; masa berlaku 3 menit dan maksimal 5 percobaan per kode.
- Pembatasan percobaan login pelanggan dan permintaan OTP staf: maksimal 5 percobaan per email dan alamat IP dalam 5 menit.
- Status pembayaran QRIS dan transfer bank diperbarui melalui notifikasi Midtrans tervalidasi. Pelanggan dapat meminta pemeriksaan status langsung ke API Midtrans; bukti pembayaran manual tetap hanya untuk pembayaran lama.
- CRUD produk, SKU, kategori, pelanggan, voucher, penyesuaian stok serta riwayat mutasi stok. Satu produk dapat ditautkan ke beberapa kategori; admin dapat memilih beberapa kategori saat membuat atau mengedit produk, dan pelanggan dapat memfilter katalog berdasarkan satu atau beberapa kategori sekaligus. Form produk dapat membuat kombinasi ukuran/warna massal dengan preset pakaian, sepatu, aksesori, atau ukuran khusus; SKU dibuat otomatis dari kode dasar. Admin dapat mengunggah hingga tiga foto produk; pelanggan dapat menggeser galeri secara terpisah dari pilihan warna. Daftar ukuran tidak ditampilkan pada kartu katalog, tetapi tetap tersedia di detail produk untuk dipilih sebelum membeli. Tidak perlu CSV untuk input manual.
- Pencarian stok cabang mendukung nama produk, merek, SKU, ukuran, dan warna. Admin dapat memasukkan total stok sekali untuk satu produk atau semua produk aktif; total dibagi rata ke ukuran/warna dan cabang yang dipilih. Penyesuaian setiap SKU/cabang tetap tersedia. Penyesuaian beberapa SKU diproses atomik dan dicatat beserta alasannya.
- Hapus SKU/produk tanpa stok atau riwayat akan menghapusnya permanen. SKU/produk yang sudah memiliki stok, mutasi, transfer, atau pesanan akan dinonaktifkan/diarsipkan agar riwayat transaksi tetap utuh, dan tidak lagi ditampilkan pada daftar stok cabang.
- Stok fisik, reservasi dan stok transit per SKU/cabang; permintaan mutasi menunggu persetujuan Owner.
- Dashboard Owner gabungan/per cabang untuk stok, penjualan terverifikasi, dan laba kotor pesanan yang selesai. Harga pokok disimpan per SKU dan dibekukan pada item pesanan.

## Alur pembayaran dan batasan versi awal

Pesanan kurir dibayar melalui halaman Midtrans dengan QRIS dinamis atau transfer bank/Virtual Account. Midtrans mengirim notifikasi pembayaran ke endpoint aplikasi; aplikasi memverifikasi signature lalu meminta status transaksi ke API Midtrans sebelum mengubah pesanan menjadi lunas. Setelah lunas, staf cabang memperbarui status pemenuhan menjadi diproses dan dikirim; pelanggan dapat memantau status tersebut di halaman Pesanan. Ambil di toko juga mendukung pembayaran tunai kepada staf sebelum pesanan diproses. Pembayaran transfer manual dan QRIS statis hanya dipertahankan untuk pesanan lama.

Untuk kurir, pelanggan perlu mengizinkan lokasi pada browser atau mencari alamat agar aplikasi dapat menghitung jarak rute. Saat pencarian alamat digunakan, teks alamat dikirim ke Nominatim (OpenStreetMap); koordinat tujuan dikirim ke OSRM untuk estimasi rute. Koordinat tujuan tidak disimpan dalam pesanan. Checkout menampilkan pemberitahuan pemrosesan data lokasi dan atribusi OpenStreetMap/OSRM. Estimasi ongkir gagal secara eksplisit bila rute tidak tersedia; pesanan tidak dibuat dengan tarif tebakan. Atur `OSRM_ROUTER_URL` dan `NOMINATIM_URL` di `.env` bila menggunakan layanan lain. Endpoint publik bawaan bersifat best-effort, tidak memiliki SLA, dan tunduk pada kebijakan penggunaan penyedianya; gunakan penyedia terkelola atau layanan sendiri untuk produksi bila trafik/bisnis memerlukannya. Owner perlu mengisi koordinat akurat setiap toko melalui dashboard sebelum checkout kurir dapat digunakan. Pickup yang belum dibayar kedaluwarsa setelah 24 jam; pesanan yang sudah dibayar atau bukti pembayarannya sedang ditinjau tidak dibatalkan otomatis.

Jangan gunakan akun staf atau konfigurasi mail pengembangan di produksi.

## Hosting di Alwaysdata

Roomstock saat ini diakses melalui `https://roomstock.alwaysdata.net`. Pilih PHP 8.4 (proyek memerlukan PHP 8.3 atau lebih baru), buat database MariaDB/MySQL dari panel Alwaysdata, lalu atur situs agar document root-nya menunjuk ke folder `public` aplikasi. Simpan `.env`, `vendor`, `storage`, dan source aplikasi di luar document root.

Atur environment di server tanpa menaruh rahasia di Git:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://roomstock.alwaysdata.net
APP_TIMEZONE=Asia/Jakarta
APP_KEY=<key-unik-khusus-server>

DB_CONNECTION=mysql
DB_HOST=<host-database-dari-panel>
DB_PORT=3306
DB_DATABASE=<nama-database>
DB_USERNAME=<user-database>
DB_PASSWORD=<password-database>

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
CACHE_STORE=database

MAIL_MAILER=smtp
MAIL_HOST=<host-smtp>
MAIL_PORT=587
MAIL_USERNAME=<akun-smtp>
MAIL_PASSWORD=<password-smtp>
MAIL_SCHEME=smtp
MAIL_FROM_ADDRESS=<alamat-pengirim-terverifikasi>
MAIL_FROM_NAME="${APP_NAME}"

GOOGLE_CLIENT_ID=<client-id>
GOOGLE_CLIENT_SECRET=<client-secret>
GOOGLE_REDIRECT_URI="${APP_URL}/masuk/google/callback"

```

Daftarkan URL callback yang persis sama pada Google Cloud OAuth. Tautan reset kata sandi menggunakan konfigurasi SMTP di atas.

Jangan menyalin `.env` lokal ke repository atau membagikan nilai `APP_KEY`/kredensial. Buat `APP_KEY` produksi yang berbeda dari key lokal dan simpan tetap sama selama data terenkripsi masih diperlukan.

Deploy melalui SSH/SFTP, kemudian dari folder aplikasi jalankan `composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader`, `php artisan migrate --force`, dan `php artisan storage:link`. Paket update tidak menyertakan `.env`, database SQLite, atau `storage`; pertahankan konfigurasi dan unggahan produksi saat menyalin source. Hapus foto katalog lama secara manual dari `public/images/products` dan `storage/app/public/products` pada hosting karena mengekstrak ZIP tidak menghapus berkas lama. Jalankan `php artisan db:seed --force` hanya jika ingin memastikan cabang, kategori, dan pengaturan awal tersedia; seeder tidak membuat katalog contoh atau voucher. Buat akun Owner dengan `php artisan roomstock:create-staff owner@alamat-kamu`; perintah ini meminta kata sandi secara interaktif.

Pastikan folder `storage` dan `bootstrap/cache` dapat ditulis oleh PHP. Atur scheduled task di panel untuk menjalankan `php artisan schedule:run` setiap menit agar reservasi pesanan kedaluwarsa dilepas otomatis. Uji `/up`, login, alur OTP, upload bukti, dan checkout dengan kredensial Midtrans **Sandbox** sebelum membuka layanan.

Paket Alwaysdata Free ditujukan untuk penggunaan personal dan memiliki batas sumber daya/backup; gunakan hanya untuk demo atau portofolio. Jangan menerima transaksi bisnis atau menyimpan data pelanggan sungguhan di paket gratis. Simpan backup database dan file unggahan di lokasi terpisah.

## Gambar kategori

Gambar kategori pada `public/images/categories` adalah gambar dekoratif situs, bukan foto inventaris. Foto produk ditambahkan oleh admin melalui panel.

## Pemeriksaan sebelum produksi

- Atur `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` HTTPS, `APP_KEY`, dan `SESSION_SECURE_COOKIE=true` pada `.env` hosting. Biarkan `SESSION_HTTP_ONLY=true` dan `SESSION_SAME_SITE=lax`.
- Gunakan database produksi tersendiri, jalankan migrasi melalui proses deployment, dan buat akun Owner dengan `roomstock:create-staff`.
- Konfigurasikan SMTP produksi untuk verifikasi email pelanggan dan OTP admin; mailer `log` hanya cocok untuk pengembangan. Alamat pengirim harus diizinkan penyedia SMTP.
- Atur Server Key Midtrans dan mode produksi hanya setelah aktivasi merchant. Daftarkan URL notifikasi HTTPS publik `/midtrans/notifications`; jangan pernah menaruh Server Key di kode frontend atau repository.
- Owner harus mengisi koordinat akurat setiap toko dan mengaktifkan metode QRIS/Virtual Account pada akun merchant Midtrans; lengkapi juga foto produk milik toko, kontak toko, dan alamat operasional sebelum menerima pesanan publik.
- Aktifkan HTTPS, jadwalkan `schedule:run` setiap menit, dan siapkan backup database serta file produk.
- Pastikan hosting mengarahkan document root ke `public` atau gunakan aturan rewrite yang sudah disiapkan; uji bahwa `.env`, `.git`, `vendor`, `storage` privat, dan source PHP tidak dapat diakses melalui web.

## Pengujian

```sh
php artisan test
```

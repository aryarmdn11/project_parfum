# KELOMPOK 9

1. **Arya Ramadhan** — 2522105023  
   GitHub: [aryarmdn11](https://github.com/aryarmdn11)  
   Branch: `arya`

2. **Andika Syaifullah Yusuf** — 2522105049   
   GitHub: [andika-syfllh](https://github.com/andika-syfllh)  
   Branch: `andika`

3. **Tegar Maulida Dias** — 2522105014  
   GitHub: [tegarmaulidadias-droid](https://github.com/tegarmaulidadias-droid)  
   Branch: `tegar`

4. **Evan Havillah Dwika Putra** — 2522105047   
   GitHub: [evanhavillahdwikaputra-bot](https://github.com/evanhavillahdwikaputra-bot)  
   Branch: `evan`

---

# ATEA Parfums — Website & Backend PHP (XAMPP)

Website e-commerce parfum ATEA Parfums yang menggunakan PHP sebagai backend dan MySQL sebagai database. Website menyediakan katalog produk, akun pelanggan, keranjang belanja, checkout, pengelolaan pesanan, serta dashboard administrator.

## Teknologi

- PHP 8.1 atau lebih baru
- MySQL / MariaDB
- PDO
- XAMPP
- AdminLTE 4
- HTML, CSS, dan JavaScript

Database yang digunakan: `atea_parfums`.

## Cara Menjalankan (XAMPP — Windows)

1. Buka **XAMPP Control Panel**.
2. Jalankan **Apache** dan **MySQL**.
3. Buka `http://localhost/phpmyadmin`.
4. Buat database bernama `atea_parfums` jika belum tersedia.
5. Pilih database tersebut, buka tab **Import**, lalu impor `database/atea_parfums.sql`.
6. Letakkan folder project dengan nama `project-k9` di:

   `C:\xampp\htdocs\project-k9`

7. Buka website melalui:

   `http://localhost/project-k9/`

8. Buat akun administrator pertama melalui:

   `http://localhost/project-k9/setup_admin.php`

9. Setelah akun admin berhasil dibuat, **hapus file `setup_admin.php` dari folder project**.

Admin dan customer menggunakan halaman login yang sama. Role admin diarahkan ke dashboard administrator, sedangkan customer tetap menggunakan website toko.

## Pengaturan Database dan Konfigurasi

Salin file `config.example.php` menjadi `config.local.php`, kemudian sesuaikan konfigurasi lokal:

- `DB_USER`
- `DB_PASS`
- Informasi pembayaran
- `WHATSAPP_NUMBER`
- `MIDTRANS_IS_PRODUCTION` (gunakan `false` selama Sandbox)
- `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_SIGNATURE_KEY`
- `MIDTRANS_EXPIRY_MINUTES`

File `config.local.php` berisi konfigurasi pribadi dan tidak boleh diunggah ke GitHub.

Jika `config.local.php` belum tersedia, website menggunakan konfigurasi default yang terdapat di `config.example.php`.

## Struktur Project

- `index.php`, `lineup.php`, `about.php`: halaman publik website.
- `login.php`, `register.php`, `logout.php`: autentikasi akun pelanggan.
- `checkout.php`, `order_success.php`, `orders.php`: proses checkout dan pengelolaan pesanan pelanggan.
- `api/`: endpoint API keranjang dan review.
- `admin/`: dashboard dan pengelolaan toko.
- `includes/`: koneksi database, helper, katalog, keranjang, dan pesanan.
- `assets/`: gambar produk, logo, ikon, dan aset website.
- `database/atea_parfums.sql`: struktur database dan data awal.
- `database/migrations/`: perubahan struktur database secara bertahap.
- `config.example.php`: contoh konfigurasi.
- `config.local.php`: konfigurasi lokal yang tidak di-commit.
- `config.php`: pemuat konfigurasi.

## Alur Pesanan

1. Pelanggan login untuk menggunakan keranjang belanja.
2. Keranjang disimpan di database berdasarkan akun pelanggan.
3. Checkout membuat data pada tabel `orders`, `order_items`, dan `payments`.
4. Harga produk disimpan sebagai snapshot pada saat transaksi.
5. Stok varian produk dikurangi dalam transaksi checkout.
6. Customer membayar melalui Midtrans Snap. Webhook Midtrans memverifikasi signature dan memperbarui status pembayaran secara otomatis.
7. Pesanan yang dibatalkan akan mengembalikan stok sesuai mekanisme pembatalan. Pembayaran yang masuk setelah pesanan dibatalkan ditandai untuk refund manual.

## Cara Sinkron Database Antar Anggota Tim

Agar database setiap anggota kelompok tetap konsisten, gunakan prosedur berikut.

### A. Export Database melalui phpMyAdmin

Anggota yang membagikan perubahan database:

1. Jalankan MySQL melalui XAMPP.
2. Buka phpMyAdmin.
3. Pilih database `atea_parfums`.
4. Pilih menu **Export**.
5. Gunakan metode **Custom** jika ingin mengatur tabel dan opsi export.
6. Pilih format **SQL**.
7. Export struktur dan data awal yang diperlukan.
8. Bagikan file SQL kepada anggota kelompok.

**Penting:** Jangan membagikan atau mengunggah backup yang berisi data asli pelanggan, password, alamat, nomor telepon, atau transaksi pribadi ke repository publik.

### B. Import Database melalui phpMyAdmin

Anggota yang menerima perubahan:

1. Jalankan Apache dan MySQL melalui XAMPP.
2. Buka phpMyAdmin.
3. Buat atau pilih database `atea_parfums`.
4. Lakukan backup database lokal terlebih dahulu.
5. Jika file merupakan dump database lengkap, impor sesuai petunjuk pembuatnya. Perhatikan bahwa import dapat menimpa atau mengubah data yang sudah ada.
6. Jika file merupakan migrasi, jalankan sesuai urutan migrasinya.

### C. Urutan Menjalankan Migrasi

File migrasi harus dijalankan berdasarkan urutan nomor dan nama file.

Contoh:

```text
database/
├── atea_parfums.sql
└── migrations/
    ├── 001_nama_migrasi.sql
    ├── 002_login_attempts.sql
    └── 003_nama_migrasi.sql
```

Urutan sinkronisasi:

1. Import database dasar `atea_parfums.sql` untuk instalasi baru.
2. Jalankan file migrasi dari nomor terkecil ke terbesar.
3. Jalankan seed jika tersedia dan memang diperlukan.
4. Periksa tabel dan data melalui phpMyAdmin.
5. Uji website setelah sinkronisasi.

**Catatan penting:**

- Jangan menjalankan migrasi yang sama berulang kali jika tidak dirancang untuk dijalankan ulang.
- Jangan menghapus atau mengganti nama file migrasi yang sudah digunakan anggota lain.
- Jika ada perubahan database, sertakan file migrasi SQL dan informasikan kepada seluruh anggota.
- Setiap anggota sebaiknya melakukan backup sebelum menjalankan migrasi.

## Kolaborasi GitHub

Setiap anggota menggunakan branch masing-masing:

- `arya`
- `andika`
- `tegar`
- `evan`

Sebelum menggabungkan perubahan ke branch utama, lakukan pemeriksaan kode dan pengujian terlebih dahulu agar perubahan antaranggota tidak saling bertabrakan.

## Integrasi Midtrans Snap (Sandbox)

1. Backup database `atea_parfums`.
2. Jalankan `database/migrations/003_midtrans_snap.sql` satu kali.
3. Jalankan `composer require midtrans/midtrans-php` dari root project.
4. Isi `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, dan `MIDTRANS_SIGNATURE_KEY` pada `config.local.php`. Ambil key dari MAP > Settings > Access Keys dengan environment Sandbox aktif.
5. Set `MIDTRANS_IS_PRODUCTION = false`.
6. Pastikan website dapat diakses Midtrans melalui URL HTTPS publik untuk webhook. Untuk localhost, gunakan tunnel HTTPS sementara saat pengujian webhook; jangan memakai alamat localhost sebagai Notification URL.
7. Atur Payment Notification URL ke `https://domain-kamu/payment/notification.php` di MAP > Settings > Configuration.
8. Buat pesanan uji. Checkout menggunakan total produk saja karena ongkos kirim gratis. Klik tombol pembayaran dan selesaikan transaksi menggunakan simulator Sandbox.
9. Pastikan `payments.status_pembayaran` menjadi `berhasil` dan `orders.status_pesanan` menjadi `diproses` setelah webhook diterima.

Jangan pernah mengirim Server Key atau Signature Secret Key melalui chat, screenshot, JavaScript, atau repository. Untuk pindah Production, gunakan API Keys Production yang berbeda dan ubah `MIDTRANS_IS_PRODUCTION` menjadi `true` setelah seluruh tes Sandbox lolos.

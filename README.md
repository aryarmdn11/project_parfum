KELOMPOK 9
1. Arya Ramadhan (2522105023), Github: aryarmdn11, Branch: arya
2. Andika Syaifullah Yusuf (2522105049), Github: andika-syfllh, Branch: andika
3. Tegar Maulida Dias (2522105014), Github: tegarmaulidadias-droid, Branch: tegar 
4. Evan Havillah Dwika Putra (2522105049), Github: evanhavillahdwikaputra-bot, Branch: evan

# ATEA Parfums — Website + Backend PHP (XAMPP)

Frontend toko parfum yang sekarang tersambung ke database MySQL (`atea_parfums`) lewat PHP (PDO).

## Cara menjalankan (XAMPP, Windows)
1. Buka **XAMPP Control Panel**, klik **Start** pada **Apache** dan **MySQL**.
2. Buka `http://localhost/phpmyadmin` → tab **Import** → pilih `database/atea_parfums.sql` → **Go**.
3. Salin folder `project_parfum-main` ke `C:\xampp\htdocs\`.
4. Buka `http://localhost/project_parfum-main/` di browser.
5. Buat akun admin pertama: buka `http://localhost/project_parfum-main/setup_admin.php`, isi nama/email/password.
   **Setelah itu hapus file `setup_admin.php`.** (Halaman ini otomatis menolak kalau admin sudah ada.)
6. Admin dan customer menggunakan halaman login yang sama melalui ikon akun di kanan atas. Setelah login, role `admin` otomatis diarahkan ke Dashboard AdminLTE; role `customer` tetap ke website.

Kebutuhan: PHP 8.1 atau lebih baru (XAMPP versi terbaru sudah memenuhi).

## Pengaturan (database, rekening, WhatsApp)
Salin `config.example.php` menjadi `config.local.php`, lalu isi data aslimu di sana (`DB_USER`, `DB_PASS`, info pembayaran, `WHATSAPP_NUMBER`).
`config.local.php` sudah ada di `.gitignore`, jadi tidak ikut ke GitHub. Kalau file itu belum ada, website memakai default XAMPP (user `root`, password kosong).

## Struktur
- `index.php`, `lineup.php`, `about.php`: halaman publik (produk, harga, stok, notes diambil dari database)
- `login.php`, `register.php`, `logout.php`: akun pelanggan (password di-hash dengan `password_hash`)
- `checkout.php`, `order_success.php`, `orders.php`: checkout, instruksi bayar, riwayat & pembatalan pesanan
- `api/cart.php`: keranjang (tabel `carts`, `cart_items`); `api/review.php`: review (tabel `reviews`)
- `admin/dashboard.php`: ringkasan toko; `admin/index.php`: kelola pesanan & konfirmasi pembayaran; `admin/products.php`: edit deskripsi, harga, stok, status; `admin/customers.php`: daftar pelanggan
- `includes/`: koneksi database, helper, katalog, fungsi keranjang & pesanan; layout admin menggunakan AdminLTE 4
- `config.example.php`: contoh pengaturan (ikut GitHub); `config.local.php`: pengaturan asli (tidak ikut GitHub); `config.php`: pemuat
- `database/atea_parfums.sql`: skema + data awal

## Alur pesanan
Keranjang disimpan di database per akun, jadi pelanggan harus login untuk menambah ke keranjang.
Checkout membuat baris di `orders`, `order_items` (harga_satuan = snapshot harga saat itu), dan `payments` (status `pending`),
mengurangi stok varian, lalu mengosongkan keranjang, semuanya dalam satu transaksi.
Admin mengonfirmasi pembayaran → status pesanan jadi `diproses`. Pesanan yang dibatalkan mengembalikan stok.

<?php
// Memuat pengaturan. Data asli (password DB, rekening, WhatsApp) taruh di config.local.php,
// file itu di-ignore oleh git sehingga tidak ikut terupload ke GitHub.
// Lihat config.example.php untuk daftar pengaturan.
require is_file(__DIR__ . '/config.local.php') ? __DIR__ . '/config.local.php' : __DIR__ . '/config.example.php';

// Default aman agar instalasi lama yang config.local.php-nya belum diperbarui tetap dapat membuka halaman.
if (!defined('MIDTRANS_IS_PRODUCTION')) define('MIDTRANS_IS_PRODUCTION', false);
if (!defined('MIDTRANS_SERVER_KEY')) define('MIDTRANS_SERVER_KEY', '');
if (!defined('MIDTRANS_CLIENT_KEY')) define('MIDTRANS_CLIENT_KEY', '');
if (!defined('MIDTRANS_SIGNATURE_KEY')) define('MIDTRANS_SIGNATURE_KEY', '');
if (!defined('MIDTRANS_EXPIRY_MINUTES')) define('MIDTRANS_EXPIRY_MINUTES', 1440);

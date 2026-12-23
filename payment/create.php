<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/midtrans.php';

$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method tidak diizinkan.');
}
csrf_require();

$orderId = (int) ($_POST['id_order'] ?? 0);
if ($orderId <= 0) {
    flash('err', 'Nomor pesanan tidak valid.');
    redirect(url('orders.php'));
}

try {
    $newAttempt = ($_POST['new_attempt'] ?? '') === '1';

$result = midtrans_create_order_token(
    $orderId,
    (int) $user['id_user'],
    $newAttempt
);
    redirect(url('order_success.php?id=' . $orderId . '&open_snap=1'));
} catch (Throwable $e) {
    error_log('[ATEA MIDTRANS CREATE] ' . $e->getMessage());
    flash('err', 'Belum bisa membuka pembayaran. Periksa konfigurasi Midtrans atau coba lagi.');
    redirect(url('order_success.php?id=' . $orderId));
}

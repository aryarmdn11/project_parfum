<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

function midtrans_is_configured(): bool
{
    return defined('MIDTRANS_SERVER_KEY') && MIDTRANS_SERVER_KEY !== ''
        && defined('MIDTRANS_CLIENT_KEY') && MIDTRANS_CLIENT_KEY !== ''
        && defined('MIDTRANS_SIGNATURE_KEY') && MIDTRANS_SIGNATURE_KEY !== '';
}

function midtrans_boot(): void
{
    static $booted = false;

    if ($booted) {
        return;
    }

    $autoload = __DIR__ . '/../vendor/autoload.php';

    if (!is_file($autoload)) {
        throw new RuntimeException(
            'Library Midtrans belum terpasang. Jalankan composer require midtrans/midtrans-php.'
        );
    }

    if (!midtrans_is_configured()) {
        throw new RuntimeException(
            'API Keys Midtrans belum diatur di config.local.php.'
        );
    }

    require_once $autoload;

    \Midtrans\Config::$serverKey = MIDTRANS_SERVER_KEY;
    \Midtrans\Config::$clientKey = MIDTRANS_CLIENT_KEY;
    \Midtrans\Config::$isProduction = (bool) MIDTRANS_IS_PRODUCTION;
    \Midtrans\Config::$isSanitized = true;
    \Midtrans\Config::$is3ds = true;

    $booted = true;
}

/**
 * Memeriksa dan membatalkan percobaan pembayaran sebelumnya.
 */
function midtrans_replace_old_attempt(string $orderId): void
{
    try {
        $status = \Midtrans\Transaction::status($orderId);
    } catch (Throwable $e) {
    error_log(
        '[ATEA MIDTRANS STATUS DETAIL] '
        . get_class($e)
        . ' | '
        . $e->getMessage()
    );

    if (preg_match('/\b404\b|not found/i', $e->getMessage())) {
        return;
    }

    throw new RuntimeException(
        'Status pembayaran sebelumnya tidak dapat diperiksa.'
    );
}

    $transactionStatus = strtolower(
        (string) ($status->transaction_status ?? '')
    );

    if ($transactionStatus === 'pending') {
        $cancel = \Midtrans\Transaction::cancel($orderId);
        $cancelCode = (string) ($cancel->status_code ?? '');

        if ($cancelCode !== '200') {
    throw new RuntimeException(
        'Pembayaran sebelumnya belum berhasil dibatalkan.'
    );
}

        return;
    }

    if (in_array(
        $transactionStatus,
        ['cancel', 'expire', 'deny', 'failure'],
        true
    )) {
        return;
    }

    throw new RuntimeException(
        'Pembayaran sebelumnya sudah diproses atau berhasil. '
        . 'Tidak dapat membuat percobaan pembayaran baru.'
    );
}

/**
 * Membuat atau mengambil Snap Token.
 *
 * $newAttempt = false:
 * Menggunakan token aktif jika masih tersedia.
 *
 * $newAttempt = true:
 * Membatalkan percobaan lama jika memungkinkan,
 * lalu membuat percobaan pembayaran baru.
 */

function midtrans_create_order_token(
    int $orderId,
    int $userId,
    bool $newAttempt = false
): array {
    midtrans_boot();

$pdo = db();

$attemptId = 0;
$oldAttemptId = 0;
$oldMidtransOrderId = '';
$originalPaymentOrderId = '';
$midtransOrderId = '';

/*
 * TAHAP 1:
 * Kunci pesanan, pembayaran, dan percobaan pembayaran.
 * Semua perubahan database awal dilakukan dalam satu transaksi.
 */
$pdo->beginTransaction();

    try {
        $orderQ = $pdo->prepare(
            'SELECT *
             FROM orders
             WHERE id_order = ?
               AND id_user = ?
             LIMIT 1' . for_update()
        );
        $orderQ->execute([$orderId, $userId]);
        $order = $orderQ->fetch();

        if (!$order) {
            throw new RuntimeException('Pesanan tidak ditemukan.');
        }

        if ($order['status_pesanan'] !== 'menunggu_pembayaran') {
            throw new RuntimeException(
                'Pesanan ini tidak lagi menunggu pembayaran.'
            );
        }

        $paymentQ = $pdo->prepare(
            'SELECT *
             FROM payments
             WHERE id_order = ?
             ORDER BY id_payment DESC
             LIMIT 1' . for_update()
        );
        $paymentQ->execute([$orderId]);
        $payment = $paymentQ->fetch();

        if (!$payment || $payment['status_pembayaran'] !== 'pending') {
            throw new RuntimeException(
                'Data pembayaran tidak ditemukan atau sudah diproses.'
            );
        }

        // Periksa batas waktu checkout.
        $hours = defined('ORDER_EXPIRE_HOURS')
            ? max(1, (int) ORDER_EXPIRE_HOURS)
            : 24;

        $checkoutTimestamp = strtotime(
            (string) $order['tanggal_pesanan']
        );

        if ($checkoutTimestamp === false) {
            throw new RuntimeException('Tanggal checkout tidak valid.');
        }

        $deadlineTimestamp = $checkoutTimestamp + ($hours * 3600);
        $remainingSeconds = $deadlineTimestamp - time();

        if ($remainingSeconds <= 0) {
            throw new RuntimeException(
                'Batas pembayaran pesanan sudah berakhir.'
            );
        }

        $remainingMinutes = (int) ceil($remainingSeconds / 60);

        if ($remainingMinutes < 5) {
            throw new RuntimeException(
                'Sisa waktu pembayaran kurang dari 5 menit. Silakan hubungi admin.'
            );
        }

        // Ambil percobaan pembayaran yang sedang aktif.
        $currentAttempt = null;

        if (!empty($payment['midtrans_order_id'])) {
            $attemptQ = $pdo->prepare(
                'SELECT *
                 FROM payment_attempts
                 WHERE id_payment = ?
                   AND midtrans_order_id = ?
                 LIMIT 1' . for_update()
            );

            $attemptQ->execute([
                $payment['id_payment'],
                $payment['midtrans_order_id'],
            ]);

            $currentAttempt = $attemptQ->fetch();
        }

        if (!$currentAttempt) {
            $attemptQ = $pdo->prepare(
                'SELECT *
                 FROM payment_attempts
                 WHERE id_payment = ?
                 ORDER BY id_attempt DESC
                 LIMIT 1' . for_update()
            );

            $attemptQ->execute([$payment['id_payment']]);
            $currentAttempt = $attemptQ->fetch();
        }

        // Cegah request kedua ketika pembuatan token masih berlangsung.
        if (
            $currentAttempt
            && $currentAttempt['status_percobaan'] === 'pending'
            && empty($currentAttempt['snap_token'])
            && !$newAttempt
        ) {
            throw new RuntimeException(
                'Pembayaran sedang dibuat. Silakan coba beberapa saat lagi.'
            );
        }

        // Gunakan token aktif jika tidak meminta percobaan baru.
        if (
            !$newAttempt
            && $currentAttempt
            && $currentAttempt['status_percobaan'] === 'pending'
            && !empty($currentAttempt['snap_token'])
            && !empty($currentAttempt['snap_redirect_url'])
        ) {
            $result = [
                'token' => $currentAttempt['snap_token'],
                'redirect_url' => $currentAttempt['snap_redirect_url'],
            ];

            $pdo->commit();

            return $result;
        }

        if (
            $currentAttempt
            && $currentAttempt['status_percobaan'] === 'berhasil'
        ) {
            throw new RuntimeException(
                'Pembayaran sebelumnya sudah berhasil.'
            );
        }

        // Simpan identitas pembayaran lama untuk diproses di luar transaksi.
        $originalPaymentOrderId = (string) (
            $payment['midtrans_order_id'] ?? ''
        );

        if (
            $currentAttempt
            && $currentAttempt['status_percobaan'] === 'pending'
            && !empty($currentAttempt['midtrans_order_id'])
        ) {
            $oldMidtransOrderId = (string) $currentAttempt['midtrans_order_id'];
            $oldAttemptId = (int) $currentAttempt['id_attempt'];
        }

        $pdo->commit();

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }
        /*
     * TAHAP 2:
     * Batalkan transaksi Midtrans lama di luar transaksi database.
     */
    if ($oldMidtransOrderId !== '') {
        midtrans_replace_old_attempt($oldMidtransOrderId);
    }

    /*
     * TAHAP 3:
     * Buat percobaan baru setelah transaksi lama berhasil diproses.
     */
    $pdo->beginTransaction();

    try {
        $lockOrder = $pdo->prepare(
            'SELECT id_order, status_pesanan
             FROM orders
             WHERE id_order = ?
               AND id_user = ?
             LIMIT 1' . for_update()
        );

        $lockOrder->execute([$orderId, $userId]);
        $lockedOrder = $lockOrder->fetch();

        if (
            !$lockedOrder
            || $lockedOrder['status_pesanan'] !== 'menunggu_pembayaran'
        ) {
            throw new RuntimeException('Status pesanan sudah berubah.');
        }

        $lockPayment = $pdo->prepare(
            'SELECT *
             FROM payments
             WHERE id_payment = ?
               AND id_order = ?
             LIMIT 1' . for_update()
        );

        $lockPayment->execute([
            $payment['id_payment'],
            $orderId,
        ]);

        $lockedPayment = $lockPayment->fetch();

        if (
            !$lockedPayment
            || $lockedPayment['status_pembayaran'] !== 'pending'
            || (string) ($lockedPayment['midtrans_order_id'] ?? '')
                !== $originalPaymentOrderId
        ) {
            throw new RuntimeException(
                'Data pembayaran berubah. Silakan muat ulang halaman.'
            );
        }

        if ($oldAttemptId > 0) {
            $oldQ = $pdo->prepare(
                "UPDATE payment_attempts
                 SET status_percobaan = 'diganti'
                 WHERE id_attempt = ?
                   AND status_percobaan = 'pending'"
            );

            $oldQ->execute([$oldAttemptId]);

            if ($oldQ->rowCount() !== 1) {
                throw new RuntimeException(
                    'Percobaan pembayaran lama sudah berubah.'
                );
            }
        }

        $midtransOrderId = 'ATEA-' . $orderId . '-'
            . strtoupper(bin2hex(random_bytes(4)));

        $insert = $pdo->prepare(
            "INSERT INTO payment_attempts
                (id_payment, midtrans_order_id, status_percobaan)
             VALUES (?, ?, 'pending')"
        );

        $insert->execute([
            $payment['id_payment'],
            $midtransOrderId,
        ]);

        $attemptId = (int) $pdo->lastInsertId();

        $update = $pdo->prepare(
            'UPDATE payments
             SET midtrans_order_id = ?,
                 snap_token = NULL,
                 snap_redirect_url = NULL,
                 midtrans_transaction_id = NULL,
                 midtrans_transaction_status = NULL,
                 midtrans_payment_type = NULL,
                 midtrans_fraud_status = NULL
             WHERE id_payment = ?
               AND status_pembayaran = ?'
        );

        $update->execute([
            $midtransOrderId,
            $payment['id_payment'],
            'pending',
        ]);

        if ($update->rowCount() !== 1) {
            throw new RuntimeException(
                'Gagal memperbarui data pembayaran.'
            );
        }

        $pdo->commit();

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $e;
    }

    /*
     * TAHAP 2:
     * Buat Snap Token setelah transaksi awal selesai.
     */
    try {
        $itemsQ = $pdo->prepare(
            'SELECT
                oi.id_order_item,
                p.nama_produk,
                v.ukuran_ml,
                oi.jumlah,
                oi.harga_satuan
             FROM order_items oi
             JOIN produk_variants v ON v.id_variant = oi.id_variant
             JOIN produk p ON p.id_produk = v.id_produk
             WHERE oi.id_order = ?'
        );

        $itemsQ->execute([$orderId]);

        $items = [];

        foreach ($itemsQ->fetchAll() as $item) {
            $items[] = [
                'id' => 'ITEM-' . (int) $item['id_order_item'],
                'price' => (int) round((float) $item['harga_satuan']),
                'quantity' => (int) $item['jumlah'],
                'name' => mb_substr(
                    $item['nama_produk'] . ' '
                    . (int) $item['ukuran_ml'] . ' ml',
                    0,
                    50
                ),
            ];
        }

        if (!$items) {
            throw new RuntimeException('Item pesanan tidak ditemukan.');
        }

        $userQ = $pdo->prepare(
            'SELECT nama, email, no_telepon
             FROM `user`
             WHERE id_user = ?
             LIMIT 1'
        );

        $userQ->execute([$userId]);
        $customer = $userQ->fetch();

        if (!$customer) {
            throw new RuntimeException('Data customer tidak ditemukan.');
        }

        $grossAmount = (int) round(
            (float) $order['total_harga']
        );

        if ($grossAmount < 1) {
            throw new RuntimeException('Total pembayaran tidak valid.');
        }

        $startTime = date(
            'Y-m-d H:i:s O',
            $checkoutTimestamp
        );

        $params = [
            'transaction_details' => [
                'order_id' => $midtransOrderId,
                'gross_amount' => $grossAmount,
            ],
            'item_details' => $items,
            'customer_details' => [
                'first_name' => mb_substr(
                    (string) $customer['nama'],
                    0,
                    50
                ),
                'email' => (string) $customer['email'],
                'phone' => (string) ($customer['no_telepon'] ?? ''),
            ],
            'expiry' => [
                'start_time' => $startTime,
                'unit' => 'minute',
                'duration' => $remainingMinutes,
            ],
        ];

        $snap = \Midtrans\Snap::createTransaction($params);

        $token = (string) ($snap->token ?? '');
        $redirectUrl = (string) ($snap->redirect_url ?? '');

        if ($token === '' || $redirectUrl === '') {
            throw new RuntimeException(
                'Midtrans tidak mengembalikan token pembayaran yang valid.'
            );
        }

        /*
         * TAHAP 3:
         * Simpan token dengan penguncian ulang.
         * Pastikan pesanan dan pointer pembayaran belum berubah.
         */
        $pdo->beginTransaction();

        try {
            $lockOrder = $pdo->prepare(
                'SELECT id_order, status_pesanan
                 FROM orders
                 WHERE id_order = ?
                   AND id_user = ?
                 LIMIT 1' . for_update()
            );

            $lockOrder->execute([$orderId, $userId]);
            $lockedOrder = $lockOrder->fetch();

            if (
                !$lockedOrder
                || $lockedOrder['status_pesanan'] !== 'menunggu_pembayaran'
            ) {
                throw new RuntimeException(
                    'Status pesanan berubah saat token dibuat.'
                );
            }

            $lockPayment = $pdo->prepare(
                'SELECT id_payment
                 FROM payments
                 WHERE id_payment = ?
                   AND midtrans_order_id = ?
                   AND status_pembayaran = ?
                 LIMIT 1' . for_update()
            );

            $lockPayment->execute([
                $payment['id_payment'],
                $midtransOrderId,
                'pending',
            ]);

            if (!$lockPayment->fetch()) {
                throw new RuntimeException(
                    'Data pembayaran berubah saat token dibuat.'
                );
            }

            $lockAttempt = $pdo->prepare(
                'SELECT id_attempt
                 FROM payment_attempts
                 WHERE id_attempt = ?
                   AND midtrans_order_id = ?
                   AND status_percobaan = ?
                 LIMIT 1' . for_update()
            );

            $lockAttempt->execute([
                $attemptId,
                $midtransOrderId,
                'pending',
            ]);

            if (!$lockAttempt->fetch()) {
                throw new RuntimeException(
                    'Percobaan pembayaran sudah berubah.'
                );
            }

            $saveAttempt = $pdo->prepare(
                'UPDATE payment_attempts
                 SET snap_token = ?,
                     snap_redirect_url = ?
                 WHERE id_attempt = ?
                   AND status_percobaan = ?'
            );

            $saveAttempt->execute([
                $token,
                $redirectUrl,
                $attemptId,
                'pending',
            ]);

            if ($saveAttempt->rowCount() !== 1) {
                throw new RuntimeException(
                    'Token percobaan pembayaran gagal disimpan.'
                );
            }

            $savePayment = $pdo->prepare(
                "UPDATE payments
                 SET snap_token = ?,
                     snap_redirect_url = ?,
                     metode_pembayaran = ?
                 WHERE id_payment = ?
                   AND midtrans_order_id = ?
                   AND status_pembayaran = 'pending'"
            );

            $savePayment->execute([
                $token,
                $redirectUrl,
                'Midtrans Snap',
                $payment['id_payment'],
                $midtransOrderId,
            ]);

            if ($savePayment->rowCount() !== 1) {
                throw new RuntimeException(
                    'Token pembayaran utama gagal disimpan.'
                );
            }

            $pdo->commit();

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }

            /*
             * TAHAP 4:
             * Simpan token setelah transaksi database selesai.
             */
            return [
                'token' => $token,
                'redirect_url' => $redirectUrl,
            ];

        } catch (Throwable $e) {
    error_log(
        '[ATEA MIDTRANS DETAIL] '
        . get_class($e)
        . ' | '
        . $e->getMessage()
        . ' | File: '
        . $e->getFile()
        . ' | Line: '
        . $e->getLine()
    );

    if ($attemptId > 0) {
        try {
            $failed = $pdo->prepare(
                "UPDATE payment_attempts
                 SET status_percobaan = 'gagal'
                 WHERE id_attempt = ?
                   AND status_percobaan = 'pending'"
            );

            $failed->execute([$attemptId]);
        } catch (Throwable $cleanupError) {
            error_log(
                '[ATEA MIDTRANS CLEANUP] '
                . $cleanupError->getMessage()
            );
        }
    }

    throw $e;
}
}
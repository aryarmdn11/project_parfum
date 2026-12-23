<?php
declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/cart.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'method_not_allowed']);
    exit;
}

if (!defined('MIDTRANS_SIGNATURE_KEY') || MIDTRANS_SIGNATURE_KEY === '') {
    http_response_code(500);
    echo json_encode(['status' => 'signature_key_not_configured']);
    exit;
}

$raw = file_get_contents('php://input');
$payload = json_decode($raw ?: '', true);

if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['status' => 'invalid_payload']);
    exit;
}

$orderRef = (string) ($payload['order_id'] ?? '');
$statusCode = (string) ($payload['status_code'] ?? '');
$grossAmount = (string) ($payload['gross_amount'] ?? '');
$receivedSignature = (string) ($payload['signature_key'] ?? '');

$expectedSignature = hash(
    'sha512',
    $orderRef . $statusCode . $grossAmount . MIDTRANS_SIGNATURE_KEY
);

if (
    $orderRef === ''
    || $statusCode === ''
    || $grossAmount === ''
    || $receivedSignature === ''
    || !hash_equals($expectedSignature, $receivedSignature)
) {
    http_response_code(403);
    echo json_encode(['status' => 'invalid_signature']);
    exit;
}

$transactionStatus = (string) ($payload['transaction_status'] ?? '');
$fraudStatus = (string) ($payload['fraud_status'] ?? '');
$paymentType = (string) ($payload['payment_type'] ?? '');
$transactionId = (string) ($payload['transaction_id'] ?? '');

$success = (
    $statusCode === '200'
    && $transactionStatus === 'settlement'
) || (
    $statusCode === '200'
    && $transactionStatus === 'capture'
    && $fraudStatus === 'accept'
);

$failed = in_array(
    $transactionStatus,
    ['deny', 'cancel', 'expire'],
    true
);

$pdo = db();

try {
    $pdo->beginTransaction();

    /*
     * Cari ID pesanan dan pembayaran terlebih dahulu.
     * Query ini tidak mengunci tabel.
     */
    $lookup = $pdo->prepare(
        'SELECT
            o.id_order,
            p.id_payment
         FROM payment_attempts pa
         JOIN payments p ON p.id_payment = pa.id_payment
         JOIN orders o ON o.id_order = p.id_order
         WHERE pa.midtrans_order_id = ?
         LIMIT 1'
    );

    $lookup->execute([$orderRef]);
    $reference = $lookup->fetch();

    if (!$reference) {
        $pdo->rollBack();

        http_response_code(404);
        echo json_encode(['status' => 'attempt_not_found']);
        exit;
    }

    /*
     * Urutan penguncian:
     * 1. orders
     * 2. payments
     * 3. payment_attempts
     */

    $orderQ = $pdo->prepare(
        'SELECT
            id_order,
            tanggal_pesanan,
            status_pesanan
         FROM orders
         WHERE id_order = ?
         LIMIT 1' . for_update()
    );

    $orderQ->execute([$reference['id_order']]);
    $order = $orderQ->fetch();

    if (!$order) {
        throw new RuntimeException('Order not found.');
    }

    $paymentQ = $pdo->prepare(
        'SELECT *
         FROM payments
         WHERE id_payment = ?
         LIMIT 1' . for_update()
    );

    $paymentQ->execute([$reference['id_payment']]);
    $payment = $paymentQ->fetch();

    if (!$payment) {
        throw new RuntimeException('Payment not found.');
    }

    $attemptQ = $pdo->prepare(
        'SELECT *
         FROM payment_attempts
         WHERE id_payment = ?
           AND midtrans_order_id = ?
         LIMIT 1' . for_update()
    );

    $attemptQ->execute([
        $payment['id_payment'],
        $orderRef,
    ]);

    $attempt = $attemptQ->fetch();

    if (!$attempt) {
        throw new RuntimeException('Payment attempt not found.');
    }

    // Validasi nominal pembayaran.
    $expectedAmount = number_format(
        (float) $payment['jumlah_pembayaran'],
        2,
        '.',
        ''
    );

    $receivedAmount = number_format(
        (float) $grossAmount,
        2,
        '.',
        ''
    );

    if ($expectedAmount !== $receivedAmount) {
        $pdo->rollBack();

        http_response_code(422);
        echo json_encode(['status' => 'amount_mismatch']);
        exit;
    }

    $orderStatus = (string) $order['status_pesanan'];
    $paymentStatus = (string) $payment['status_pembayaran'];
    $attemptStatus = (string) $attempt['status_percobaan'];

    $isCurrentAttempt = (
        (string) ($payment['midtrans_order_id'] ?? '') === $orderRef
    );

    // Simpan metadata transaksi pada percobaan terkait.
    $metadata = $pdo->prepare(
        'UPDATE payment_attempts
         SET midtrans_transaction_status = ?,
             midtrans_payment_type = ?,
             midtrans_fraud_status = ?,
             midtrans_transaction_id = ?
         WHERE id_attempt = ?'
    );

    $metadata->execute([
        $transactionStatus,
        $paymentType ?: null,
        $fraudStatus ?: null,
        $transactionId ?: null,
        $attempt['id_attempt'],
    ]);

    $hours = defined('ORDER_EXPIRE_HOURS')
        ? max(1, (int) ORDER_EXPIRE_HOURS)
        : 24;

    $checkoutTimestamp = strtotime(
        (string) $order['tanggal_pesanan']
    );

    if ($checkoutTimestamp === false) {
        throw new RuntimeException('Tanggal checkout tidak valid.');
    }

    $deadline = $checkoutTimestamp + ($hours * 3600);
    $isExpired = time() >= $deadline;

    /*
     * PEMBAYARAN BERHASIL
     */
    if ($success) {
    $wasAlreadySuccessful = ($attemptStatus === 'berhasil');

    // Tandai percobaan terkait sebagai berhasil.
    $attemptSuccess = $pdo->prepare(
        "UPDATE payment_attempts
         SET status_percobaan = 'berhasil',
             tanggal_pembayaran = COALESCE(tanggal_pembayaran, ?)
         WHERE id_attempt = ?"
    );

    $attemptSuccess->execute([
        now(),
        $attempt['id_attempt'],
    ]);

    /*
     * Percobaan lama berhasil setelah diganti.
     * Jangan mengubah status pesanan atau pointer pembayaran utama.
     */
    if (!$isCurrentAttempt) {
        $pdo->prepare(
            'UPDATE payments
             SET needs_manual_refund = 1
             WHERE id_payment = ?'
        )->execute([$payment['id_payment']]);

    /*
     * Pesanan sudah dibatalkan.
     */
    } elseif ($orderStatus === 'dibatalkan') {
        $pdo->prepare(
            "UPDATE payments
             SET status_pembayaran = 'berhasil',
                 tanggal_pembayaran = COALESCE(tanggal_pembayaran, ?),
                 needs_manual_refund = 1,
                 midtrans_transaction_status = ?,
                 midtrans_payment_type = ?,
                 midtrans_fraud_status = ?,
                 midtrans_transaction_id = ?
             WHERE id_payment = ?"
        )->execute([
            now(),
            $transactionStatus,
            $paymentType ?: null,
            $fraudStatus ?: null,
            $transactionId ?: null,
            $payment['id_payment'],
        ]);

    /*
     * Pembayaran utama sudah berhasil.
     */
    } elseif ($paymentStatus === 'berhasil') {
        if (!$wasAlreadySuccessful) {
            $pdo->prepare(
                'UPDATE payments
                 SET needs_manual_refund = 1
                 WHERE id_payment = ?'
            )->execute([$payment['id_payment']]);
        }

    /*
     * Pembayaran berhasil setelah batas waktu.
     */
    } elseif (
        $orderStatus === 'menunggu_pembayaran'
        && $isExpired
    ) {
        $cancel = $pdo->prepare(
            "UPDATE orders
             SET status_pesanan = 'dibatalkan'
             WHERE id_order = ?
               AND status_pesanan = 'menunggu_pembayaran'"
        );

        $cancel->execute([$order['id_order']]);

        if ($cancel->rowCount() === 1) {
            $items = $pdo->prepare(
                'SELECT id_variant, jumlah
                 FROM order_items
                 WHERE id_order = ?'
            );

            $items->execute([$order['id_order']]);

            $restore = $pdo->prepare(
                'UPDATE produk_variants
                 SET stok = stok + ?
                 WHERE id_variant = ?'
            );

            foreach ($items->fetchAll() as $item) {
                $restore->execute([
                    $item['jumlah'],
                    $item['id_variant'],
                ]);
            }
        }

        $pdo->prepare(
            "UPDATE payments
             SET status_pembayaran = 'berhasil',
                 tanggal_pembayaran = COALESCE(tanggal_pembayaran, ?),
                 needs_manual_refund = 1,
                 midtrans_transaction_status = ?,
                 midtrans_payment_type = ?,
                 midtrans_fraud_status = ?,
                 midtrans_transaction_id = ?
             WHERE id_payment = ?"
        )->execute([
            now(),
            $transactionStatus,
            $paymentType ?: null,
            $fraudStatus ?: null,
            $transactionId ?: null,
            $payment['id_payment'],
        ]);

    /*
     * Pembayaran normal berhasil sebelum batas waktu.
     */
    } elseif (
        $orderStatus === 'menunggu_pembayaran'
        && $isCurrentAttempt
    ) {
        $pdo->prepare(
            "UPDATE payments
             SET status_pembayaran = 'berhasil',
                 tanggal_pembayaran = COALESCE(tanggal_pembayaran, ?),
                 needs_manual_refund = 0,
                 midtrans_transaction_status = ?,
                 midtrans_payment_type = ?,
                 midtrans_fraud_status = ?,
                 midtrans_transaction_id = ?
             WHERE id_payment = ?"
        )->execute([
            now(),
            $transactionStatus,
            $paymentType ?: null,
            $fraudStatus ?: null,
            $transactionId ?: null,
            $payment['id_payment'],
        ]);

        $pdo->prepare(
            "UPDATE orders
             SET status_pesanan = 'diproses'
             WHERE id_order = ?
               AND status_pesanan = 'menunggu_pembayaran'"
        )->execute([$order['id_order']]);

    /*
     * Pesanan sudah diproses secara administratif.
     */
    } elseif (
        in_array(
            $orderStatus,
            ['diproses', 'dikirim', 'selesai'],
            true
        )
        && $paymentStatus === 'pending'
    ) {
        $pdo->prepare(
            "UPDATE payments
             SET status_pembayaran = 'berhasil',
                 tanggal_pembayaran = COALESCE(tanggal_pembayaran, ?),
                 needs_manual_refund = 0,
                 midtrans_transaction_status = ?,
                 midtrans_payment_type = ?,
                 midtrans_fraud_status = ?,
                 midtrans_transaction_id = ?
             WHERE id_payment = ?"
        )->execute([
            now(),
            $transactionStatus,
            $paymentType ?: null,
            $fraudStatus ?: null,
            $transactionId ?: null,
            $payment['id_payment'],
        ]);
    }

        /*
        * PEMBAYARAN GAGAL / DIBATALKAN / EXPIRED
        */
        } elseif ($failed) {
            // Jangan biarkan notifikasi gagal yang terlambat
            // menimpa percobaan yang sudah diganti atau berhasil.
        if (!in_array(
            $attemptStatus,
            ['diganti', 'berhasil'],
            true
        )) {
            $pdo->prepare(
                "UPDATE payment_attempts
                 SET status_percobaan = 'gagal'
                 WHERE id_attempt = ?
                   AND status_percobaan = 'pending'"
            )->execute([$attempt['id_attempt']]);

            /*
             * Hanya percobaan aktif yang boleh membatalkan pesanan.
             */
            if (
                $isCurrentAttempt
                && $orderStatus === 'menunggu_pembayaran'
                && $paymentStatus === 'pending'
            ) {
                $cancel = $pdo->prepare(
                    "UPDATE orders
                     SET status_pesanan = 'dibatalkan'
                     WHERE id_order = ?
                       AND status_pesanan = 'menunggu_pembayaran'"
                );

                $cancel->execute([$order['id_order']]);

                if ($cancel->rowCount() === 1) {
                    $items = $pdo->prepare(
                        'SELECT id_variant, jumlah
                         FROM order_items
                         WHERE id_order = ?'
                    );

                    $items->execute([$order['id_order']]);

                    $restore = $pdo->prepare(
                        'UPDATE produk_variants
                         SET stok = stok + ?
                         WHERE id_variant = ?'
                    );

                    foreach ($items->fetchAll() as $item) {
                        $restore->execute([
                            $item['jumlah'],
                            $item['id_variant'],
                        ]);
                    }

                    $pdo->prepare(
                        "UPDATE payments
                         SET status_pembayaran = 'gagal'
                         WHERE id_payment = ?"
                    )->execute([$payment['id_payment']]);
                }
            }
        }
    }

    $pdo->commit();

    http_response_code(200);
    echo json_encode(['status' => 'ok']);

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[ATEA MIDTRANS NOTIFICATION] ' . $e->getMessage());

    http_response_code(500);
    echo json_encode(['status' => 'processing_error']);
}
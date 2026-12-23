<?php
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/cart.php';

$user = require_login();

expire_unpaid_orders();

$oid = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM orders WHERE id_order = ? AND id_user = ?');
$st->execute([$oid, $user['id_user']]);
$order = $st->fetch();
if (!$order) { http_response_code(404); exit('Pesanan tidak ditemukan.'); }
$pay = db()->prepare('SELECT * FROM payments WHERE id_order = ? ORDER BY id_payment DESC LIMIT 1');
$pay->execute([$oid]);
$pay = $pay->fetch();
if (!$pay) {
    http_response_code(404);
    exit('Data pembayaran tidak ditemukan.');
}
$its = db()->prepare('SELECT oi.*, p.nama_produk, v.ukuran_ml FROM order_items oi JOIN produk_variants v ON v.id_variant = oi.id_variant JOIN produk p ON p.id_produk = v.id_produk WHERE oi.id_order = ?');
$its->execute([$oid]);
$items = $its->fetchAll();
$snapToken = (string) ($pay['snap_token'] ?? '');
$paymentStatus = (string) ($pay['status_pembayaran'] ?? '');
$snapJsUrl = MIDTRANS_IS_PRODUCTION ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js';
$page = 'akun'; $title = 'Pesanan #' . $oid . ' — ATEA Parfums';
require __DIR__ . '/includes/header.php';
?>

<style>
/* ATEA - Order Payment */
.payment-panel {
    padding: 28px;
    border: 1px solid #e9e2dc;
    background: #fff;
    margin-bottom: 25px;
}

.payment-panel > p:first-child {
    background: #f8f5f1;
    padding: 15px 18px;
    margin-bottom: 20px;
    font-size: 13px;
    color: #766b63;
}

.payment-panel > p:first-child b {
    display: block;
    color: #302822;
    font-size: 15px;
    margin-top: 5px;
    overflow-wrap: anywhere;
}

.payment-panel .notice {
    padding: 16px 18px;
    background: #faf6f0;
    border-left: 3px solid #79091f;
    color: #655950;
    font-size: 13px;
    line-height: 1.7;
    margin: 18px 0;
}

.payment-panel .payment-description {
    color: #756b63;
    font-size: 14px;
    line-height: 1.8;
    margin: 20px 0;
}

.payment-panel .payment-btn {
    display: block;
    width: 100%;
    padding: 16px 20px;
    border: 1px solid #79091f;
    border-radius: 3px;
    background: #79091f;
    color: #fff;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 2px;
    text-align: center;
    cursor: pointer;
    transition: background .2s, border-color .2s;
}

.payment-panel .payment-btn:hover {
    background: #590617;
    border-color: #590617;
}

.payment-panel .payment-btn:disabled {
    opacity: .65;
    cursor: wait;
}

.payment-panel .payment-note {
    margin-top: 13px;
    color: #968b81;
    font-size: 11px;
    text-align: center;
}

@media (max-width: 600px) {
    .payment-panel {
        padding: 20px;
    }
}
</style>

<main class="page-narrow">
  <p class="eyebrow">TERIMA KASIH</p>
  <h1 class="page-h1">Pesanan <em>#<?= (int)$oid ?></em></h1>
  <div class="panel payment-panel">
    <p>Nomor referensi pembayaran: <b><?= h($pay['nomor_referensi'] ?? '-') ?></b></p>
    <?php if (
    $order['status_pesanan'] === 'menunggu_pembayaran'
    && ($pay['status_pembayaran'] ?? '') === 'pending'
): ?>
  <?php $deadline = order_payment_deadline($order['tanggal_pesanan']); ?>

  <p class="notice">
    Batas pembayaran pesanan ini adalah
    <b><?= h(date('d-m-Y H:i', strtotime($deadline))) ?> WIB</b>.
    Jika pembayaran tidak diselesaikan sampai batas waktu tersebut,
    pesanan akan dibatalkan secara otomatis.
  </p>

<?php elseif ($order['status_pesanan'] === 'dibatalkan'): ?>

  <p class="notice">
    Pesanan ini telah dibatalkan karena melewati batas waktu pembayaran.
    Silakan buat pesanan baru jika masih ingin membeli produk.
  </p>

<?php endif; ?>
    <?php if (
    $paymentStatus === 'berhasil'
    && !empty($pay['needs_manual_refund'])
): ?>
  <p class="notice">
    Pembayaran berhasil diterima, tetapi pesanan sudah dibatalkan.
    Pengembalian dana perlu diproses secara manual oleh admin.
  </p>

<?php elseif (
    $paymentStatus === 'berhasil'
    && $order['status_pesanan'] !== 'dibatalkan'
): ?>
  <p class="notice">
    Pembayaran berhasil diterima. Pesanan kamu sedang diproses.
  </p>

<?php elseif ($paymentStatus === 'pending' && $order['status_pesanan'] === 'menunggu_pembayaran'): ?>

    <?php if ($snapToken !== ''): ?>

        <p>
            Pesanan Anda belum dibayar.
            Silakan lanjutkan pembayaran untuk memproses pesanan.
        </p>

    <button type="button" id="pay-midtrans" class="payment-btn">
        BAYAR SEKARANG
    </button>

    <?php else: ?>

        <p>
            Token pembayaran belum tersedia.
            Klik tombol di bawah untuk menyiapkan pembayaran.
        </p>

        <form action="<?= url('payment/create.php') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="id_order" value="<?= (int) $order['id_order'] ?>">

            <button type="submit" class="payment-btn">
                BAYAR SEKARANG
            </button>
        </form>

    <?php endif; ?>

    <?php elseif ($paymentStatus === 'gagal' || $order['status_pesanan'] === 'dibatalkan'): ?>
      <p class="notice">Pembayaran tidak berhasil atau pesanan sudah dibatalkan. Silakan buat pesanan baru jika ingin mencoba kembali.</p>
    <?php endif; ?>
    <?php if (WHATSAPP_NUMBER && $paymentStatus !== 'pending'): ?>
      <?php $wa = 'Halo ATEA Parfums, saya ingin bertanya tentang pesanan ' . ($pay['nomor_referensi'] ?? '#' . $oid) . '.'; ?>
      <a class="solid-btn dark" target="_blank" rel="noopener" href="https://wa.me/<?= h(WHATSAPP_NUMBER) ?>?text=<?= h(rawurlencode($wa)) ?>">KONFIRMASI VIA WHATSAPP</a>
    <?php endif; ?>
  </div>
  <div class="panel">
    <h2>Detail pesanan</h2>
    <table class="tbl">
      <tr><th>Produk</th><th>Qty</th><th class="r">Harga</th><th class="r">Subtotal</th></tr>
      <?php foreach ($items as $i): ?>
        <tr><td><?= h($i['nama_produk']) ?> <?= (int)$i['ukuran_ml'] ?> ml</td><td><?= (int)$i['jumlah'] ?></td><td class="r"><?= h(rupiah($i['harga_satuan'])) ?></td><td class="r"><?= h(rupiah($i['subtotal'])) ?></td></tr>
      <?php endforeach; ?>
      <tr class="tot"><td colspan="3">Total</td><td class="r"><?= h(rupiah($order['total_harga'])) ?></td></tr>
    </table>
    <p class="muted small">Dikirim ke:<br><?= nl2br(h($order['alamat_pengiriman'])) ?></p>
  </div>
  <p><a class="outline-link" href="<?= h(url('orders.php')) ?>">LIHAT SEMUA PESANAN <span>↗</span></a></p>
</main>

<?php if (
    $snapToken !== ''
    && $paymentStatus === 'pending'
    && $order['status_pesanan'] === 'menunggu_pembayaran'
): ?>

<script
    src="<?= h($snapJsUrl) ?>"
    data-client-key="<?= h(MIDTRANS_CLIENT_KEY) ?>">
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const payButton = document.getElementById('pay-midtrans');

    if (!payButton) return;

    payButton.addEventListener('click', function () {
        if (!window.snap) {
            alert('Layanan pembayaran belum tersedia. Silakan muat ulang halaman.');
            return;
        }

        payButton.disabled = true;

        window.snap.pay(<?= json_encode($snapToken) ?>, {
            onSuccess: function () {
                window.location.reload();
            },
            onPending: function () {
                window.location.reload();
            },
            onError: function () {
                payButton.disabled = false;
                alert('Pembayaran gagal dibuka. Silakan coba kembali.');
            },
            onClose: function () {
                payButton.disabled = false;
            }
        });
    });
});
</script>

<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>

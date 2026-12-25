<?php
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/cart.php';
require_admin();

expire_unpaid_orders();

$pdo = db();

/**
 * Aturan transisi status pesanan.
 * Status yang tidak tercantum berarti status final.
 */
$statusTransitions = [
    'menunggu_pembayaran' => ['diproses', 'dibatalkan'],
    'diproses'            => ['dikirim', 'dibatalkan'],
    'dikirim'             => ['selesai'],
    'selesai'             => [],
    'dibatalkan'          => [],
];

$statuses = [
    'menunggu_pembayaran' => 'Menunggu pembayaran',
    'diproses'            => 'Diproses',
    'dikirim'             => 'Dikirim',
    'selesai'             => 'Selesai',
    'dibatalkan'          => 'Dibatalkan',
];

/**
 * Memeriksa apakah transisi status diperbolehkan.
 */
function is_valid_order_transition(
    string $current,
    string $next,
    array $transitions
): bool {
    return in_array($next, $transitions[$current] ?? [], true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();

    $oid = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';

    if ($oid <= 0) {
        flash('err', 'ID pesanan tidak valid.');
        redirect(url('admin/index.php'));
    }

    if ($act === 'status') {
        $new = $_POST['status'] ?? '';

        try {
            // Ambil status terbaru agar tidak bergantung pada data UI.
            $pdo->beginTransaction();

            $cur = $pdo->prepare(
                'SELECT status_pesanan
                 FROM orders
                 WHERE id_order = ?
                 FOR UPDATE'
            );
            $cur->execute([$oid]);
            $curStatus = $cur->fetchColumn();

            if ($curStatus === false) {
                $pdo->rollBack();
                flash('err', 'Pesanan tidak ditemukan.');
                redirect(url('admin/index.php'));
            }

            if (!isset($statuses[$new]) ||
                !is_valid_order_transition($curStatus, $new, $statusTransitions)) {
                $pdo->rollBack();
                flash('err', 'Transisi status pesanan tidak diizinkan.');
                redirect(url('admin/index.php'));
            }

            // Pembatalan wajib menggunakan cancel_order() agar stok kembali.
            if ($new === 'dibatalkan') {
                $pdo->rollBack();

                if (cancel_order($oid, null)) {
                    flash('ok', "Pesanan #$oid dibatalkan, stok dikembalikan.");
                } else {
                    flash('err', 'Pesanan tidak bisa dibatalkan. Periksa status pesanan.');
                }

                redirect(url('admin/index.php' . (!empty($_GET['s']) ? '?s=' . rawurlencode($_GET['s']) : '')));
            }

            // Status selain menunggu pembayaran hanya boleh setelah pembayaran berhasil.
            $pay = $pdo->prepare(
                "SELECT status_pembayaran
                 FROM payments
                 WHERE id_order = ?
                 ORDER BY id_payment DESC
                 LIMIT 1
                 FOR UPDATE"
            );
            $pay->execute([$oid]);
            $paymentStatus = $pay->fetchColumn();

            if ($paymentStatus !== 'berhasil') {
                $pdo->rollBack();
                flash('err', 'Status pesanan hanya bisa dilanjutkan setelah pembayaran berhasil.');
                redirect(url('admin/index.php' . (!empty($_GET['s']) ? '?s=' . rawurlencode($_GET['s']) : '')));
            }

            $update = $pdo->prepare(
                'UPDATE orders SET status_pesanan = ? WHERE id_order = ?'
            );
            $update->execute([$new, $oid]);

            $pdo->commit();
            flash('ok', "Status pesanan #$oid berhasil diubah menjadi {$statuses[$new]}.");

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('err', 'Gagal mengubah status pesanan. Silakan coba lagi.');
        }

    } elseif ($act === 'pay_ok' || $act === 'pay_fail') {
        flash('err', 'Konfirmasi pembayaran dilakukan otomatis oleh Midtrans.');

    } else {
        flash('err', 'Aksi tidak valid.');
    }

    redirect(url('admin/index.php' . (!empty($_GET['s']) ? '?s=' . rawurlencode($_GET['s']) : '')));
}

$filter = $_GET['s'] ?? '';
$where = isset($statuses[$filter]) ? 'WHERE o.status_pesanan = ?' : '';

$st = $pdo->prepare("SELECT o.*, u.nama, u.email, u.no_telepon,
        (SELECT metode_pembayaran FROM payments WHERE id_order = o.id_order ORDER BY id_payment DESC LIMIT 1) AS metode,
        (SELECT status_pembayaran FROM payments WHERE id_order = o.id_order ORDER BY id_payment DESC LIMIT 1) AS status_bayar,
        (SELECT nomor_referensi FROM payments WHERE id_order = o.id_order ORDER BY id_payment DESC LIMIT 1) AS ref,
        (SELECT midtrans_order_id FROM payments WHERE id_order = o.id_order ORDER BY id_payment DESC LIMIT 1) AS midtrans_ref,
        (SELECT needs_manual_refund FROM payments WHERE id_order = o.id_order ORDER BY id_payment DESC LIMIT 1) AS needs_manual_refund
     FROM orders o JOIN `user` u ON u.id_user = o.id_user $where ORDER BY o.id_order DESC LIMIT 100");

$st->execute($where ? [$filter] : []);
$orders = $st->fetchAll();

$itemsBy = [];

foreach ($pdo->query('SELECT oi.id_order, oi.jumlah, oi.harga_satuan, p.nama_produk, v.ukuran_ml, v.sku FROM order_items oi JOIN produk_variants v ON v.id_variant = oi.id_variant JOIN produk p ON p.id_produk = v.id_produk') as $r) {
    $itemsBy[$r['id_order']][] = $r;
}

$stat = $pdo->query("SELECT
   (SELECT COUNT(*) FROM orders) AS total_order,
   (SELECT COUNT(*) FROM orders WHERE status_pesanan = 'menunggu_pembayaran') AS menunggu,
   (SELECT COALESCE(SUM(jumlah_pembayaran), 0) FROM payments WHERE status_pembayaran = 'berhasil') AS omzet,
   (SELECT COUNT(*) FROM `user` WHERE role = 'customer') AS pelanggan")->fetch();

$title = 'Pesanan';
require __DIR__ . '/../includes/admin_header.php';
?>
<style>
#atea-orders .stat-row {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 22px;
}

#atea-orders .stat {
    background: #fff;
    border: 1px solid #eee8e2;
    border-radius: 14px;
    padding: 20px;
    box-shadow: 0 3px 14px rgba(45, 25, 30, .035);
    min-width: 0;
}

#atea-orders .stat span {
    display: block;
    color: #81776e;
    font-size: 13px;
    margin-bottom: 10px;
}

#atea-orders .stat b {
    display: block;
    color: #302822;
    font-family: Georgia, serif;
    font-size: clamp(22px, 2vw, 30px);
    overflow-wrap: anywhere;
}

@media (max-width: 991px) {
    #atea-orders .stat-row {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 575px) {
    #atea-orders .stat-row {
        gap: 10px;
    }

    #atea-orders .stat {
        padding: 15px;
    }
}
/* Filter status pesanan */
#atea-orders .filter-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 9px;
    margin-bottom: 22px;
    padding: 14px 16px;
    background: #fff;
    border: 1px solid #eee8e2;
    border-radius: 12px;
    box-shadow: 0 3px 14px rgba(45, 25, 30, .035);
}

#atea-orders .filter-row a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 8px 15px;
    border: 1px solid #e9e1db;
    border-radius: 20px;
    color: #6f6259;
    background: #fff;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    transition: all .2s ease;
}

#atea-orders .filter-row a:hover {
    color: #79091f;
    border-color: #79091f;
    background: #fcf7f8;
}

#atea-orders .filter-row a.active {
    color: #fff;
    background: #79091f;
    border-color: #79091f;
}
/* Kartu pesanan */
#atea-orders .admin-order {
    background: #fff;
    border: 1px solid #eee8e2;
    border-radius: 14px;
    padding: 20px;
    margin-bottom: 18px;
    box-shadow: 0 3px 14px rgba(45, 25, 30, .035);
}

#atea-orders .order-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 12px;
    padding-bottom: 15px;
    border-bottom: 1px solid #f0ebe6;
}

#atea-orders .order-items {
    padding: 16px 0;
}

#atea-orders .order-total {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    padding: 14px 0;
    border-top: 1px solid #f0ebe6;
    border-bottom: 1px solid #f0ebe6;
    color: #302822;
    font-weight: 700;
}

#atea-orders .order-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 16px;
}

@media (max-width: 575px) {
    #atea-orders .admin-order {
        padding: 15px;
    }

    #atea-orders .order-total {
        align-items: flex-start;
        flex-direction: column;
    }
}
/* Header informasi pesanan */
#atea-orders .order-head {
    color: #302822;
}

#atea-orders .order-head strong {
    color: #79091f;
    font-size: 15px;
    font-weight: 700;
}

#atea-orders .order-head small {
    display: block;
    margin-top: 5px;
    color: #8a8078;
    font-size: 12px;
}

#atea-orders .order-head .badge {
    padding: 7px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}
/* Detail produk dalam pesanan */
#atea-orders .order-items {
    display: flex;
    flex-direction: column;
    gap: 12px;
}

#atea-orders .order-items > div {
    padding: 10px 0;
    border-bottom: 1px solid #f3efeb;
}

#atea-orders .order-items > div:last-child {
    border-bottom: none;
}

#atea-orders .order-items strong {
    color: #302822;
    font-size: 13px;
}

#atea-orders .order-items small {
    color: #8a8078;
    font-size: 12px;
}
/* Total pembayaran pesanan */
#atea-orders .order-total {
    color: #6f6259;
    font-size: 13px;
}

#atea-orders .order-total strong,
#atea-orders .order-total b {
    color: #79091f;
    font-family: Inter, sans-serif;
    font-size: 19px;
    font-weight: 700;
}
/* Informasi pelanggan dan alamat */
#atea-orders .admin-order details {
    margin-top: 14px;
    padding: 14px 16px;
    background: #faf8f6;
    border: 1px solid #eee8e2;
    border-radius: 10px;
}

#atea-orders .admin-order details summary {
    color: #79091f;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

#atea-orders .admin-order details summary:hover {
    color: #a21b35;
}

#atea-orders .admin-order details > div {
    margin-top: 12px;
    color: #6f6259;
    font-size: 13px;
    line-height: 1.7;
}
/* Responsif halaman pesanan */
@media (max-width: 768px) {
    #atea-orders .stat-row {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    #atea-orders .filter-row {
        gap: 7px;
        padding: 12px;
    }

    #atea-orders .filter-row a {
        padding: 7px 11px;
        font-size: 11px;
    }

    #atea-orders .admin-order {
        padding: 15px;
    }

    #atea-orders .order-head {
        flex-direction: column;
        align-items: flex-start;
    }
}

@media (max-width: 400px) {
    #atea-orders .stat-row {
        grid-template-columns: 1fr;
    }
}
</style>

<div id="atea-orders">
<div class="stat-row">
  <div class="stat"><span>Total pesanan</span><b><?= (int)$stat['total_order'] ?></b></div>
  <div class="stat"><span>Menunggu pembayaran</span><b><?= (int)$stat['menunggu'] ?></b></div>
  <div class="stat"><span>Omzet (pembayaran berhasil)</span><b><?= h(rupiah($stat['omzet'])) ?></b></div>
  <div class="stat"><span>Pelanggan</span><b><?= (int)$stat['pelanggan'] ?></b></div>
</div>

<div class="filter-row">
  <a href="<?= h(url('admin/index.php')) ?>" class="<?= $filter === '' ? 'active' : '' ?>">Semua</a>
  <?php foreach ($statuses as $k => $l): ?>
    <a href="?s=<?= h($k) ?>" class="<?= $filter === $k ? 'active' : '' ?>"><?= h($l) ?></a>
  <?php endforeach; ?>
</div>

<?php if (!$orders): ?>
  <p class="muted">Belum ada pesanan.</p>
<?php endif; ?>

<?php foreach ($orders as $o): ?>
<div class="panel admin-order">
  <div class="order-head">
    <div>
      <b>#<?= (int)$o['id_order'] ?></b> · <?= h($o['nama']) ?>
      <small class="muted">(<?= h($o['email']) ?><?= $o['no_telepon'] ? ' · ' . h($o['no_telepon']) : '' ?>)</small>
      <br>
      <small class="muted"><?= h($o['tanggal_pesanan']) ?> · ref <?= h($o['ref'] ?? '-') ?><?php if (!empty($o['midtrans_ref'])): ?> · Midtrans <?= h($o['midtrans_ref']) ?><?php endif; ?></small>
    </div>
    <span class="badge badge-<?= h($o['status_pesanan']) ?>">
      <?= h($statuses[$o['status_pesanan']] ?? $o['status_pesanan']) ?>
    </span>
  </div>

  <ul class="order-items">
    <?php foreach ($itemsBy[$o['id_order']] ?? [] as $i): ?>
      <li>
        <span><?= h($i['nama_produk']) ?> <?= (int)$i['ukuran_ml'] ?> ml <small class="muted">(<?= h($i['sku']) ?>)</small> × <?= (int)$i['jumlah'] ?></span>
        <span><?= h(rupiah($i['harga_satuan'] * $i['jumlah'])) ?></span>
      </li>
    <?php endforeach; ?>
  </ul>

  <?php if (!empty($o['needs_manual_refund'])): ?><p class="notice">Pembayaran diterima setelah pesanan dibatalkan — perlu refund manual melalui dashboard Midtrans.</p><?php endif; ?>

  <p class="order-total">
    Total <b><?= h(rupiah($o['total_harga'])) ?></b> · <?= h($o['metode'] ?? '-') ?>
    · pembayaran: <b><?= h($o['status_bayar'] ?? '-') ?></b>
  </p>

  <details>
    <summary>Alamat pengiriman</summary>
    <p class="muted small"><?= nl2br(h($o['alamat_pengiriman'])) ?></p>
  </details>

  <?php
    $allowedTransitions = $statusTransitions[$o['status_pesanan']] ?? [];
  ?>

  <?php if ($allowedTransitions || ($o['status_bayar'] ?? '') === 'pending'): ?>
  <div class="order-actions">

    <?php if ($allowedTransitions): ?>
    <form method="post" class="inline-form">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int)$o['id_order'] ?>">
      <input type="hidden" name="action" value="status">

      <select name="status" required>
        <?php foreach ($allowedTransitions as $nextStatus): ?>
          <option value="<?= h($nextStatus) ?>">
            <?= h($statuses[$nextStatus]) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <button class="btn-sm" type="submit">Ubah status</button>
    </form>
    <?php endif; ?>


  </div>
  <?php endif; ?>
</div>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
<?php
require __DIR__ . '/../includes/bootstrap.php';
require_admin();
$pdo=db();
$stats=$pdo->query("SELECT
 (SELECT COUNT(*) FROM orders) total_order,
 (SELECT COUNT(*) FROM orders WHERE status_pesanan='menunggu_pembayaran') pending,
 (SELECT COUNT(*) FROM orders WHERE status_pesanan='diproses') processing,
 (SELECT COALESCE(SUM(jumlah_pembayaran),0) FROM payments WHERE status_pembayaran='berhasil') revenue,
 (SELECT COUNT(*) FROM produk WHERE status_produk='aktif') products,
 (SELECT COUNT(*) FROM `user` WHERE role='customer') customers")->fetch();
$latest=$pdo->query("SELECT o.id_order,o.tanggal_pesanan,o.total_harga,o.status_pesanan,u.nama FROM orders o JOIN `user` u ON u.id_user=o.id_user ORDER BY o.id_order DESC LIMIT 6")->fetchAll();
$lowStock=$pdo->query("SELECT p.nama_produk,v.ukuran_ml,v.stok,v.sku FROM produk_variants v JOIN produk p ON p.id_produk=v.id_produk WHERE v.status_variant='aktif' AND v.stok<=5 ORDER BY v.stok ASC LIMIT 6")->fetchAll();
$title='Dashboard';
require __DIR__ . '/../includes/admin_header.php';
?>

<style>
/* Dashboard ATEA */
#atea-dashboard {
    color: #302822;
}

#atea-dashboard .admin-stat {
    position: relative;
    min-height: 165px;
    border: 1px solid #eee8e2;
    border-radius: 14px;
    box-shadow: 0 3px 14px rgba(45, 25, 30, .035);
    overflow: hidden;
    transition: transform .2s ease, box-shadow .2s ease;
}

#atea-dashboard .admin-stat:hover {
    transform: translateY(-3px);
    box-shadow: 0 7px 20px rgba(45, 25, 30, .08);
}

#atea-dashboard .admin-stat .inner {
    padding: 23px 22px;
}

#atea-dashboard .admin-stat .inner p:first-child {
    color: #81776e;
    font-size: 13px;
    margin-bottom: 10px;
}

#atea-dashboard .admin-stat .inner h3 {
    color: #302822;
    font-family: 'Aileron', sans-serif !important;
    font-size: 34px;
    font-weight: 700;
    line-height: 1.2;
    margin: 0 0 9px;
    font-variant-numeric: tabular-nums;
}

#atea-dashboard .admin-stat .inner .revenue-value {
    font-family: 'Aileron', sans-serif !important;
    font-size: clamp(21px, 2vw, 29px);
    font-weight: 700;
    overflow-wrap: anywhere;
}
#atea-dashboard .admin-stat .inner p:last-child {
    color: #968b81;
    font-size: 12px;
    margin: 0;
}

#atea-dashboard .admin-stat .icon {
    position: absolute;
    right: 18px;
    bottom: 12px;
    color: #79091f;
    opacity: .10;
}

#atea-dashboard .admin-stat .icon i {
    font-size: 42px;
}

#atea-dashboard .admin-card {
    border: 1px solid #eee8e2;
    border-radius: 14px;
    box-shadow: 0 3px 14px rgba(45, 25, 30, .035);
    overflow: hidden;
}

#atea-dashboard .admin-card .card-header {
    min-height: 59px;
    padding: 17px 20px;
    background: #fff;
    border-bottom: 1px solid #eee8e2;
}

#atea-dashboard .admin-card .card-title {
    color: #302822;
    font-size: 15px;
    font-weight: 700;
    margin: 0;
}

#atea-dashboard .admin-card .card-body {
    padding: 20px;
}

#atea-dashboard .admin-table thead th {
    background: #f8f6f3;
    color: #81776e;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: .7px;
    text-transform: uppercase;
    padding: 14px 16px;
    white-space: nowrap;
    border-bottom: 1px solid #eee8e2;
}

#atea-dashboard .admin-table tbody td {
    padding: 15px 16px;
    font-size: 13px;
    vertical-align: middle;
    border-color: #f0ece8;
}

#atea-dashboard .admin-table tbody tr:last-child td {
    border-bottom: 0;
}

#atea-dashboard .admin-table tbody tr:hover {
    background: #fcfaf8;
}

#atea-dashboard .dashboard-summary-row {
    padding: 13px 0;
    border-bottom: 1px solid #f0ece8;
    font-size: 13px;
}

#atea-dashboard .dashboard-summary-row:last-child {
    border-bottom: 0;
}

#atea-dashboard .dashboard-summary-row strong {
    color: #302822;
    font-size: 15px;
}

#atea-dashboard .dashboard-link {
    background: #79091f;
    border-color: #79091f;
    color: #fff;
    border-radius: 7px;
    padding: 10px 14px;
}

#atea-dashboard .dashboard-link:hover {
    background: #590617;
    border-color: #590617;
}

#atea-dashboard .stock-item {
    padding: 16px 20px;
    border-color: #f0ece8;
}

#atea-dashboard .stock-item strong {
    color: #302822;
    font-size: 13px;
}

#atea-dashboard .stock-item small {
    margin-top: 5px;
    font-size: 11px;
}

#atea-dashboard .stock-badge {
    background: #fff1d8;
    color: #94621d;
    padding: 7px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

@media (max-width: 575px) {
    #atea-dashboard .admin-stat {
        min-height: 140px;
    }

    #atea-dashboard .admin-stat .inner {
        padding: 18px;
    }

    #atea-dashboard .admin-card .card-header {
        padding: 14px;
    }

    #atea-dashboard .admin-card .card-body {
        padding: 16px;
    }
}
#atea-dashboard .dashboard-orders-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

#atea-dashboard .dashboard-orders-header .btn {
    margin-left: auto;
    flex-shrink: 0;
}
</style>
<div id="atea-dashboard">

<div class="row g-3 mb-3">
 <div class="col-12 col-sm-6 col-xl-3"><div class="small-box admin-stat bg-white"><div class="inner"><p>Total Pesanan</p><h3><?= (int)$stats['total_order'] ?></h3><p>Seluruh transaksi masuk</p></div><div class="icon"><i class="bi bi-receipt"></i></div></div></div>
 <div class="col-12 col-sm-6 col-xl-3"><div class="small-box admin-stat bg-white"><div class="inner"><p>Menunggu Pembayaran</p><h3><?= (int)$stats['pending'] ?></h3><p>Perlu pemeriksaan admin</p></div><div class="icon"><i class="bi bi-hourglass-split"></i></div></div></div>
 <div class="col-12 col-sm-6 col-xl-3"><div class="small-box admin-stat bg-white"><div class="inner"><p>Omzet Terkonfirmasi</p><h3 class="revenue-value"><?= h(rupiah($stats['revenue'])) ?></h3><p>Total pembayaran berhasil</p></div><div class="icon"><i class="bi bi-wallet2"></i></div></div></div>
 <div class="col-12 col-sm-6 col-xl-3"><div class="small-box admin-stat bg-white"><div class="inner"><p>Pelanggan</p><h3><?= (int)$stats['customers'] ?></h3><p>Akun customer terdaftar</p></div><div class="icon"><i class="bi bi-people"></i></div></div></div>
</div>
<div class="row g-3">
 <div class="col-12 col-xl-8"><div class="card admin-card">
  <div class="card-header dashboard-orders-header"><h3 class="card-title">Pesanan Terbaru</h3><a class="btn btn-sm btn-outline-secondary" href="<?= h(url('admin/index.php')) ?>">Lihat semua</a></div>
  <div class="card-body p-0 table-responsive"><table class="table table-hover admin-table mb-0"><thead><tr><th>Order</th><th>Pelanggan</th><th>Tanggal</th><th>Total</th><th>Status</th></tr></thead><tbody>
  <?php if(!$latest): ?><tr><td colspan="5" class="text-center text-secondary py-4">Belum ada pesanan.</td></tr><?php endif; ?>
  <?php foreach($latest as $o): ?><tr><td><strong>#<?= (int)$o['id_order'] ?></strong></td><td><?= h($o['nama']) ?></td><td><?= h(date('d M Y',strtotime($o['tanggal_pesanan']))) ?></td><td><?= h(rupiah($o['total_harga'])) ?></td><td><span class="badge badge-<?= h($o['status_pesanan']) ?>"><?= h(str_replace('_',' ',$o['status_pesanan'])) ?></span></td></tr><?php endforeach; ?>
  </tbody></table></div>
 </div></div>
 <div class="col-12 col-xl-4">
  <div class="card admin-card"><div class="card-header"><h3 class="card-title">Ringkasan Toko</h3></div><div class="card-body">
   <div class="dashboard-summary-row d-flex justify-content-between align-items-center"><span class="text-secondary">Produk aktif</span><strong><?= (int)$stats['products'] ?></strong></div>
   <div class="dashboard-summary-row d-flex justify-content-between align-items-center"><span class="text-secondary">Pesanan diproses</span><strong><?= (int)$stats['processing'] ?></strong></div>
   <div class="dashboard-summary-row d-flex justify-content-between align-items-center"><span class="text-secondary">Pelanggan</span><strong><?= (int)$stats['customers'] ?></strong></div>
   <a href="<?= h(url('admin/products.php')) ?>" class="dashboard-link btn btn-sm w-100 mt-3">Kelola produk <i class="bi bi-arrow-right ms-1"></i></a>
  </div></div>
  <div class="card admin-card mt-3"><div class="card-header"><h3 class="card-title">Stok Menipis</h3></div><div class="card-body p-0">
   <?php if(!$lowStock): ?><p class="text-secondary text-center p-3 mb-0">Tidak ada stok yang menipis.</p><?php else: ?><ul class="list-group list-group-flush"><?php foreach($lowStock as $v): ?><li class="stock-item list-group-item d-flex justify-content-between align-items-center"><span><strong><?= h($v['nama_produk']) ?></strong><small class="d-block text-secondary"><?= (int)$v['ukuran_ml'] ?> ml · <?= h($v['sku']) ?></small></span><span class="badge text-bg-warning"><?= (int)$v['stok'] ?> tersisa</span></li><?php endforeach; ?></ul><?php endif; ?>
  </div></div>
 </div>
</div>
</div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
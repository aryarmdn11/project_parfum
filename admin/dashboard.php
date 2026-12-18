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
<div class="row g-3 mb-4">
 <div class="col-12 col-sm-6 col-xl-3"><div class="small-box admin-stat bg-white"><div class="inner"><p>Total Pesanan</p><h3><?= (int)$stats['total_order'] ?></h3><p>Seluruh transaksi masuk</p></div><div class="icon"><i class="bi bi-receipt"></i></div></div></div>
 <div class="col-12 col-sm-6 col-xl-3"><div class="small-box admin-stat bg-white"><div class="inner"><p>Menunggu Pembayaran</p><h3><?= (int)$stats['pending'] ?></h3><p>Perlu pemeriksaan admin</p></div><div class="icon"><i class="bi bi-hourglass-split"></i></div></div></div>
 <div class="col-12 col-sm-6 col-xl-3"><div class="small-box admin-stat bg-white"><div class="inner"><p>Omzet Terkonfirmasi</p><h3 class="revenue-value"><?= h(rupiah($stats['revenue'])) ?></h3><p>Total pembayaran berhasil</p></div><div class="icon"><i class="bi bi-wallet2"></i></div></div></div>
 <div class="col-12 col-sm-6 col-xl-3"><div class="small-box admin-stat bg-white"><div class="inner"><p>Pelanggan</p><h3><?= (int)$stats['customers'] ?></h3><p>Akun customer terdaftar</p></div><div class="icon"><i class="bi bi-people"></i></div></div></div>
</div>
<div class="row g-3">
 <div class="col-12 col-xl-8"><div class="card admin-card">
  <div class="card-header d-flex justify-content-between align-items-center"><h3 class="card-title">Pesanan Terbaru</h3><a class="btn btn-sm btn-outline-secondary" href="<?= h(url('admin/index.php')) ?>">Lihat semua</a></div>
  <div class="card-body p-0 table-responsive"><table class="table table-hover admin-table mb-0"><thead><tr><th>Order</th><th>Pelanggan</th><th>Tanggal</th><th>Total</th><th>Status</th></tr></thead><tbody>
  <?php if(!$latest): ?><tr><td colspan="5" class="text-center text-secondary py-4">Belum ada pesanan.</td></tr><?php endif; ?>
  <?php foreach($latest as $o): ?><tr><td><strong>#<?= (int)$o['id_order'] ?></strong></td><td><?= h($o['nama']) ?></td><td><?= h(date('d M Y',strtotime($o['tanggal_pesanan']))) ?></td><td><?= h(rupiah($o['total_harga'])) ?></td><td><span class="badge badge-<?= h($o['status_pesanan']) ?>"><?= h(str_replace('_',' ',$o['status_pesanan'])) ?></span></td></tr><?php endforeach; ?>
  </tbody></table></div>
 </div></div>
 <div class="col-12 col-xl-4">
  <div class="card admin-card"><div class="card-header"><h3 class="card-title">Ringkasan Toko</h3></div><div class="card-body">
   <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-secondary">Produk aktif</span><strong><?= (int)$stats['products'] ?></strong></div>
   <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-secondary">Pesanan diproses</span><strong><?= (int)$stats['processing'] ?></strong></div>
   <div class="d-flex justify-content-between py-2"><span class="text-secondary">Pelanggan</span><strong><?= (int)$stats['customers'] ?></strong></div>
   <a href="<?= h(url('admin/products.php')) ?>" class="btn btn-outline-secondary btn-sm w-100 mt-3">Kelola produk <i class="bi bi-arrow-right ms-1"></i></a>
  </div></div>
  <div class="card admin-card mt-3"><div class="card-header"><h3 class="card-title">Stok Menipis</h3></div><div class="card-body p-0">
   <?php if(!$lowStock): ?><p class="text-secondary text-center p-3 mb-0">Tidak ada stok yang menipis.</p><?php else: ?><ul class="list-group list-group-flush"><?php foreach($lowStock as $v): ?><li class="list-group-item d-flex justify-content-between align-items-center"><span><strong><?= h($v['nama_produk']) ?></strong><small class="d-block text-secondary"><?= (int)$v['ukuran_ml'] ?> ml · <?= h($v['sku']) ?></small></span><span class="badge text-bg-warning"><?= (int)$v['stok'] ?> tersisa</span></li><?php endforeach; ?></ul><?php endif; ?>
  </div></div>
 </div>
</div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>

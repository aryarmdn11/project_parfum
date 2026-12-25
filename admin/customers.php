<?php
require __DIR__ . '/../includes/bootstrap.php';
require_admin();
$customers=db()->query("SELECT u.id_user,u.nama,u.email,u.no_telepon,u.created_at,
 (SELECT COUNT(*) FROM orders o WHERE o.id_user=u.id_user) total_order,
 (SELECT COALESCE(SUM(o.total_harga),0) FROM orders o WHERE o.id_user=u.id_user AND o.status_pesanan<>'dibatalkan') total_belanja
 FROM `user` u WHERE u.role='customer' ORDER BY u.created_at DESC")->fetchAll();
$title='Pelanggan';
require __DIR__ . '/../includes/admin_header.php';
?>
<div id="atea-customers">
<div class="card admin-card">
<div class="card-header d-flex justify-content-between align-items-center"><h3 class="card-title">Daftar Pelanggan</h3><span class="badge text-bg-light"><?= count($customers) ?> pelanggan</span></div>
<div class="card-body p-0 table-responsive"><table class="table table-hover admin-table mb-0"><thead><tr><th>Nama</th><th>Email</th><th>Telepon</th><th>Bergabung</th><th>Pesanan</th><th>Total Belanja</th></tr></thead><tbody>
<?php if(!$customers): ?><tr><td colspan="6" class="text-center text-secondary py-4">Belum ada pelanggan.</td></tr><?php endif; ?>
<?php foreach($customers as $c): ?><tr><td><strong><?= h($c['nama']) ?></strong><small class="d-block text-secondary">ID #<?= (int)$c['id_user'] ?></small></td><td><?= h($c['email']) ?></td><td><?= h($c['no_telepon'] ?: '-') ?></td><td><?= h(date('d M Y',strtotime($c['created_at']))) ?></td><td><?= (int)$c['total_order'] ?></td><td><?= h(rupiah($c['total_belanja'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div></div>
</div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>

<?php
require __DIR__ . '/../includes/bootstrap.php';
require_admin();
$pdo = db();

function product_error_redirect(string $message): never {
    flash('err', $message);
    redirect(url('admin/products.php'));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $act = $_POST['action'] ?? '';
    try {
        if ($act === 'create_product' || $act === 'update_product') {
            $id = (int)($_POST['id_produk'] ?? 0);
            $name = trim((string)($_POST['nama_produk'] ?? ''));
            $desc = trim((string)($_POST['deskripsi'] ?? ''));
            $image = trim((string)($_POST['gambar'] ?? ''));
            $concentration = trim((string)($_POST['konsentrasi'] ?? 'Extrait de Parfum'));
            $category = (int)($_POST['id_kategori'] ?? 0);
            $status = ($_POST['status_produk'] ?? 'aktif') === 'nonaktif' ? 'nonaktif' : 'aktif';
            if (mb_strlen($name) < 2 || mb_strlen($name) > 150) product_error_redirect('Nama produk wajib 2–150 karakter.');
            if ($category < 1 || !preg_match('/^[a-zA-Z0-9 _.,:()\\/-]{0,255}$/', $image)) product_error_redirect('Kategori atau path gambar tidak valid.');
            $cat = $pdo->prepare('SELECT COUNT(*) FROM kategori WHERE id_kategori=?');
            $cat->execute([$category]);
            if (!(int)$cat->fetchColumn()) product_error_redirect('Kategori tidak ditemukan.');
            if ($act === 'create_product') {
                $brand = (int)$pdo->query('SELECT id_brand FROM brand ORDER BY id_brand LIMIT 1')->fetchColumn();
                if (!$brand) product_error_redirect('Data brand belum tersedia di database.');
                $price = (float)($_POST['harga_awal'] ?? 0);
                $stock = (int)($_POST['stok_awal'] ?? 0);
                if ($price < 0 || $price > 99999999 || $stock < 0 || $stock > 100000) product_error_redirect('Harga atau stok awal tidak valid.');
                $pdo->beginTransaction();
                $st = $pdo->prepare('INSERT INTO produk (id_brand,id_kategori,nama_produk,deskripsi,gambar,konsentrasi,status_produk) VALUES (?,?,?,?,?,?,?)');
                $st->execute([$brand,$category,$name,$desc,$image ?: null,$concentration,$status]);
                $newId = (int)$pdo->lastInsertId();
                $sku = strtoupper(preg_replace('/[^A-Z0-9]+/','',iconv('UTF-8','ASCII//TRANSLIT',$name) ?: 'ATEA'));
                $sku = 'ATEA-' . substr($sku,0,12) . '-50';
                $pdo->prepare('INSERT INTO produk_variants (id_produk,sku,ukuran_ml,harga_normal,harga,stok,status_variant) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$newId,$sku,50,$price,$price,$stock,'aktif']);
                $pdo->commit();
                flash('ok','Produk baru berhasil ditambahkan beserta varian awal 50 ml.');
            } else {
                $st=$pdo->prepare('UPDATE produk SET id_kategori=?,nama_produk=?,deskripsi=?,gambar=?,konsentrasi=?,status_produk=? WHERE id_produk=?');
                $st->execute([$category,$name,$desc,$image ?: null,$concentration,$status,$id]);
                flash('ok','Informasi produk berhasil diperbarui.');
            }
        } elseif ($act === 'create_variant') {
            $pid=(int)($_POST['id_produk']??0); $size=(int)($_POST['ukuran_ml']??0);
            $sku=strtoupper(trim((string)($_POST['sku']??'')));
            $price=(float)($_POST['harga']??-1); $normal=(float)($_POST['harga_normal']??$price); $stock=(int)($_POST['stok']??-1);
            if (!$pid || $size<1 || $size>1000 || !preg_match('/^[A-Z0-9-]{3,50}$/',$sku) || $price<0 || $normal<0 || $price>99999999 || $stock<0 || $stock>100000) product_error_redirect('Data varian tidak valid.');
            $pdo->prepare("INSERT INTO produk_variants (id_produk,sku,ukuran_ml,harga_normal,harga,stok,status_variant) VALUES (?,?,?,?,?,?,'aktif')")
                ->execute([$pid,$sku,$size,$normal,$price,$stock]);
            flash('ok','Varian berhasil ditambahkan.');
        } elseif ($act === 'update_variant') {
            $id=(int)($_POST['id_variant']??0); $price=(float)($_POST['harga']??-1); $normal=(float)($_POST['harga_normal']??$price); $stock=(int)($_POST['stok']??-1);
            $status=($_POST['status_variant']??'aktif')==='nonaktif'?'nonaktif':'aktif';
            if ($price<0 || $normal<0 || $price>99999999 || $stock<0 || $stock>100000) product_error_redirect('Harga atau stok tidak valid.');
            $pdo->prepare('UPDATE produk_variants SET harga_normal=?,harga=?,stok=?,status_variant=? WHERE id_variant=?')->execute([$normal,$price,$stock,$status,$id]);
            flash('ok','Varian berhasil diperbarui.');
        } elseif ($act === 'delete_variant') {
            $id=(int)($_POST['id_variant']??0);
            $q=$pdo->prepare('SELECT COUNT(*) FROM order_items WHERE id_variant=?'); $q->execute([$id]); $usedOrders=(int)$q->fetchColumn();
            $q=$pdo->prepare('SELECT COUNT(*) FROM cart_items WHERE id_variant=?'); $q->execute([$id]); $usedCarts=(int)$q->fetchColumn();
            if ($usedOrders || $usedCarts) {
                $pdo->prepare("UPDATE produk_variants SET status_variant='nonaktif' WHERE id_variant=?")->execute([$id]);
                flash('ok','Varian sudah dipakai transaksi/keranjang, jadi dinonaktifkan agar riwayat tetap aman.');
            } else {
                $pdo->prepare('DELETE FROM produk_variants WHERE id_variant=?')->execute([$id]);
                flash('ok','Varian berhasil dihapus.');
            }
        } elseif ($act === 'delete_product') {
            $id=(int)($_POST['id_produk']??0);
            $q=$pdo->prepare('SELECT COUNT(*) FROM order_items oi JOIN produk_variants v ON v.id_variant=oi.id_variant WHERE v.id_produk=?'); $q->execute([$id]); $usedOrders=(int)$q->fetchColumn();
            $q=$pdo->prepare('SELECT COUNT(*) FROM cart_items ci JOIN produk_variants v ON v.id_variant=ci.id_variant WHERE v.id_produk=?'); $q->execute([$id]); $usedCarts=(int)$q->fetchColumn();
            if ($usedOrders || $usedCarts) {
                $pdo->prepare("UPDATE produk SET status_produk='nonaktif' WHERE id_produk=?")->execute([$id]);
                $pdo->prepare("UPDATE produk_variants SET status_variant='nonaktif' WHERE id_produk=?")->execute([$id]);
                flash('ok','Produk sudah memiliki riwayat transaksi/keranjang, jadi diarsipkan (nonaktif), bukan dihapus permanen.');
            } else {
                $pdo->prepare('DELETE FROM produk WHERE id_produk=?')->execute([$id]);
                flash('ok','Produk berhasil dihapus.');
            }
        } else {
            product_error_redirect('Aksi tidak dikenal.');
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ((string)$e->getCode()==='23000') product_error_redirect('SKU atau ukuran varian sudah digunakan. Gunakan SKU dan ukuran yang berbeda.');
        throw $e;
    }
    redirect(url('admin/products.php'));
}

$categories=$pdo->query('SELECT id_kategori,nama_kategori FROM kategori ORDER BY nama_kategori')->fetchAll();
$prods=$pdo->query('SELECT p.*,k.nama_kategori FROM produk p JOIN kategori k ON k.id_kategori=p.id_kategori ORDER BY p.id_produk DESC')->fetchAll();
$vars=[];
foreach($pdo->query('SELECT * FROM produk_variants ORDER BY id_produk,ukuran_ml') as $v) $vars[$v['id_produk']][]=$v;
$title='Produk & Stok';
require __DIR__ . '/../includes/admin_header.php';
?>
<div id="atea-products">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
 <p class="muted mb-0">Kelola katalog parfum dan varian. Perubahan produk aktif akan tercermin di halaman toko.</p>
 <button class="btn btn-sm" style="background:#651f35;color:#fff" data-bs-toggle="collapse" data-bs-target="#formProdukBaru"><i class="bi bi-plus-lg me-1"></i> Tambah Produk</button>
</div>
<div class="collapse mb-4" id="formProdukBaru">
 <div class="card admin-card"><div class="card-header"><h3 class="card-title">Tambah Produk Baru</h3></div><div class="card-body">
 <form method="post" class="row g-3"><?= csrf_field() ?><input type="hidden" name="action" value="create_product">
 <div class="col-md-6"><label class="form-label">Nama parfum</label><input class="form-control" name="nama_produk" maxlength="150" required></div>
 <div class="col-md-6"><label class="form-label">Kategori</label><select class="form-select" name="id_kategori" required><?php foreach($categories as $c): ?><option value="<?= (int)$c['id_kategori'] ?>"><?= h($c['nama_kategori']) ?></option><?php endforeach; ?></select></div>
 <div class="col-md-6"><label class="form-label">Konsentrasi</label><input class="form-control" name="konsentrasi" value="Extrait de Parfum"></div>
 <div class="col-md-6"><label class="form-label">Path gambar (opsional)</label><input class="form-control" name="gambar" placeholder="assets/nama-bottle.svg"></div>
 <div class="col-12"><label class="form-label">Deskripsi</label><textarea class="form-control" name="deskripsi" rows="2"></textarea></div>
 <div class="col-md-3"><label class="form-label">Harga awal 50 ml (Rp)</label><input class="form-control" type="number" name="harga_awal" min="0" value="0" required></div>
 <div class="col-md-3"><label class="form-label">Stok awal</label><input class="form-control" type="number" name="stok_awal" min="0" value="0" required></div>
 <div class="col-md-3"><label class="form-label">Status</label><select class="form-select" name="status_produk"><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option></select></div>
 <div class="col-12"><button class="btn" style="background:#651f35;color:#fff">Simpan Produk</button></div>
 </form></div></div>
</div>
<?php foreach($prods as $p): ?>
<div class="card admin-card mb-3" id="p<?= (int)$p['id_produk'] ?>">
 <div class="card-header product-card-header">
    <div class="product-card-heading">
        <h3 class="card-title"><?= h($p['nama_produk']) ?></h3>
        <small class="text-secondary">
            ID #<?= (int)$p['id_produk'] ?> ·
            <?= h($p['nama_kategori']) ?> ·
            <?= h($p['konsentrasi']) ?>
        </small>
    </div>

    <span class="badge <?= $p['status_produk']==='aktif'?'text-bg-success':'text-bg-secondary' ?>">
        <?= h($p['status_produk']) ?>
    </span>
</div>
 <div class="card-body">
  <form method="post" class="row g-2 align-items-end mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="update_product"><input type="hidden" name="id_produk" value="<?= (int)$p['id_produk'] ?>">
   <div class="col-md-4"><label class="form-label small">Nama produk</label><input class="form-control form-control-sm" name="nama_produk" value="<?= h($p['nama_produk']) ?>" required></div>
   <div class="col-md-3"><label class="form-label small">Kategori</label><select class="form-select form-select-sm" name="id_kategori"><?php foreach($categories as $c): ?><option value="<?= (int)$c['id_kategori'] ?>" <?= (int)$p['id_kategori']===(int)$c['id_kategori']?'selected':'' ?>><?= h($c['nama_kategori']) ?></option><?php endforeach; ?></select></div>
   <div class="col-md-3"><label class="form-label small">Konsentrasi</label><input class="form-control form-control-sm" name="konsentrasi" value="<?= h($p['konsentrasi']) ?>"></div>
   <div class="col-md-2"><label class="form-label small">Status</label><select class="form-select form-select-sm" name="status_produk"><option value="aktif" <?= $p['status_produk']==='aktif'?'selected':'' ?>>Aktif</option><option value="nonaktif" <?= $p['status_produk']==='nonaktif'?'selected':'' ?>>Nonaktif</option></select></div>
   <div class="col-md-5"><label class="form-label small">Path gambar</label><input class="form-control form-control-sm" name="gambar" value="<?= h($p['gambar']) ?>" placeholder="assets/nama-bottle.svg"></div>
   <div class="col-md-7"><label class="form-label small">Deskripsi</label><input class="form-control form-control-sm" name="deskripsi" value="<?= h($p['deskripsi']) ?>"></div>
   <div class="col-12 product-save-row">
    <button type="submit" class="btn btn-primary">
        Simpan Perubahan
    </button>
</div>
  </form>
    <div class="table-responsive">
    <table class="table table-sm table-hover admin-table align-middle">
        <thead>
            <tr>
                <th>SKU</th>
                <th>Ukuran</th>
                <th>Harga normal</th>
                <th>Harga jual</th>
                <th>Stok</th>
                <th>Status</th>
                <th>Aksi</th>
            </tr>
        </thead>

        <tbody>
        <?php foreach($vars[$p['id_produk']]??[] as $v): ?>
            <tr>
                <td><?= h($v['sku']) ?></td>

                <td><?= (int)$v['ukuran_ml'] ?> ml</td>

                <td>
                    <input
                        form="variant-update-<?= (int)$v['id_variant'] ?>"
                        class="form-control form-control-sm"
                        style="width:110px"
                        type="number"
                        min="0"
                        name="harga_normal"
                        value="<?= (int)$v['harga_normal'] ?>"
                    >
                </td>

                <td>
                    <input
                        form="variant-update-<?= (int)$v['id_variant'] ?>"
                        class="form-control form-control-sm"
                        style="width:110px"
                        type="number"
                        min="0"
                        name="harga"
                        value="<?= (int)$v['harga'] ?>"
                    >
                </td>

                <td>
                    <input
                        form="variant-update-<?= (int)$v['id_variant'] ?>"
                        class="form-control form-control-sm"
                        style="width:75px"
                        type="number"
                        min="0"
                        name="stok"
                        value="<?= (int)$v['stok'] ?>"
                    >
                </td>

                <td>
                    <select
                        form="variant-update-<?= (int)$v['id_variant'] ?>"
                        class="form-select form-select-sm"
                        name="status_variant"
                    >
                        <option value="aktif" <?= $v['status_variant']==='aktif'?'selected':'' ?>>Aktif</option>
                        <option value="nonaktif" <?= $v['status_variant']==='nonaktif'?'selected':'' ?>>Nonaktif</option>
                    </select>
                </td>

                <td>
                    <div class="variant-actions">

                        <form
                            method="post"
                            id="variant-update-<?= (int)$v['id_variant'] ?>"
                        >
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_variant">
                            <input type="hidden" name="id_variant" value="<?= (int)$v['id_variant'] ?>">

                            <button type="submit" class="btn btn-sm">
                                Simpan
                            </button>
                        </form>

                        <form
                            method="post"
                            onsubmit="return confirm('Hapus/nonaktifkan varian ini?')"
                        >
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_variant">
                            <input type="hidden" name="id_variant" value="<?= (int)$v['id_variant'] ?>">

                            <button type="submit" class="btn btn-sm" title="Hapus varian">
                                <i class="bi bi-trash"></i>
                            </button>
                        </form>

                    </div>
                </td>
            </tr>
        <?php endforeach; ?>

        <?php if(empty($vars[$p['id_produk']])): ?>
            <tr>
                <td colspan="7" class="text-secondary">Belum ada varian.</td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
    </div>
  <div class="product-variant-form mt-3">
    <strong class="d-block mb-3">Tambah Varian</strong>

    <form method="post" class="row g-2 align-items-end">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="create_variant">
        <input type="hidden" name="id_produk" value="<?= (int)$p['id_produk'] ?>">

        <div class="col-6 col-md-2">
            <label class="form-label small">SKU</label>
            <input class="form-control form-control-sm" name="sku" placeholder="ATEA-XXX-30" required>
        </div>

        <div class="col-6 col-md-1">
            <label class="form-label small">Ukuran ml</label>
            <input class="form-control form-control-sm" type="number" min="1" name="ukuran_ml" required>
        </div>

        <div class="col-6 col-md-2">
            <label class="form-label small">Harga normal</label>
            <input class="form-control form-control-sm" type="number" min="0" name="harga_normal" value="0" required>
        </div>

        <div class="col-6 col-md-2">
            <label class="form-label small">Harga jual</label>
            <input class="form-control form-control-sm" type="number" min="0" name="harga" value="0" required>
        </div>

        <div class="col-6 col-md-1">
            <label class="form-label small">Stok</label>
            <input class="form-control form-control-sm" type="number" min="0" name="stok" value="0" required>
        </div>

        <div class="col-6 col-md-auto">
            <button type="submit" class="btn btn-sm product-add-variant-btn">
                Tambah Varian
            </button>
        </div>
    </form>
</div>
  <form method="post" class="product-delete-form" onsubmit="return confirm('Hapus produk ini? Jika sudah dipakai transaksi, produk akan diarsipkan agar riwayat pesanan aman.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_product"><input type="hidden" name="id_produk" value="<?= (int)$p['id_produk'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i> Hapus / Arsipkan</button></form>
 </div>
</div>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/admin_footer.php'; ?>
<?php
$admin = require_admin();
$cur = basename($_SERVER['SCRIPT_NAME'] ?? '');
$navItems = [
  ['dashboard.php', 'bi-speedometer2', 'Dashboard'],
  ['index.php', 'bi-receipt', 'Pesanan'],
  ['products.php', 'bi-box-seam', 'Produk & Stok'],
  ['customers.php', 'bi-people', 'Pelanggan'],
];
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title ?? 'Admin') ?> — ATEA Parfums</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Libre+Baskerville:wght@400;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/admin-lte@4.0.0/dist/css/adminlte.min.css">
<link rel="stylesheet" href="<?= h(url('admin/admin.css')) ?>">
</head>
<body class="layout-fixed sidebar-expand-lg sidebar-open bg-body-tertiary">
<div class="app-wrapper">
<nav class="app-header navbar navbar-expand bg-body">
 <div class="container-fluid">
  <ul class="navbar-nav"><li class="nav-item"><a class="nav-link" data-lte-toggle="sidebar" href="#" role="button"><i class="bi bi-list"></i></a></li><li class="nav-item d-none d-md-block"><span class="nav-link text-secondary"><?= h($title ?? 'Admin') ?></span></li></ul>
  <ul class="navbar-nav ms-auto align-items-center">
   <li class="nav-item me-3 d-none d-sm-block"><a class="nav-link" href="<?= h(url('index.php')) ?>" target="_blank"><i class="bi bi-box-arrow-up-right me-1"></i>Lihat toko</a></li>
  </ul>
 </div>
</nav>
<aside class="app-sidebar bg-dark-subtle shadow" data-bs-theme="dark">
 <div class="sidebar-brand"><a href="<?= h(url('admin/dashboard.php')) ?>" class="brand-link"><img src="<?= h(url('assets/logo_text.svg')) ?>"
     alt="ATEA Parfums"
     class="atea-sidebar-logo"></a></div>
 <div class="sidebar-wrapper">
  
  <nav class="mt-2">
<ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="menu">

    <!-- PROFIL ADMIN -->
    <li class="nav-header">PROFIL</li>

    <li class="nav-item">
        <div class="admin-profile">
            <div class="admin-avatar">
                <i class="bi bi-person-fill"></i>
            </div>

            <div class="admin-profile-info">
                <strong><?= h($admin['nama'] ?? 'Administrator') ?></strong>
                <small>
                    <i class="bi bi-shield-check me-1"></i>
                    Administrator
                </small>
            </div>
        </div>
    </li>

    <!-- MENU UTAMA -->
    <li class="nav-header menu-main-header">MENU UTAMA</li>
   <?php foreach($navItems as [$file,$icon,$label]): ?><li class="nav-item"><a href="<?= h(url('admin/'.$file)) ?>" class="nav-link <?= $cur===$file?'active':'' ?>"><i class="nav-icon bi <?= h($icon) ?>"></i><p><?= h($label) ?></p></a></li><?php endforeach; ?>
   <li class="nav-header mt-3">WEBSITE</li>

<li class="nav-item">
    <a href="<?= h(url('index.php')) ?>" target="_blank" class="nav-link">
        <i class="nav-icon bi bi-shop"></i>
        <p>Buka halaman toko</p>
    </a>
</li>

<li class="nav-item sidebar-logout">
    <form method="post" action="<?= h(url('logout.php')) ?>">
        <?= csrf_field() ?>
        <button type="submit" class="nav-link">
            <i class="nav-icon bi bi-box-arrow-right"></i>
            <p>Keluar</p>
        </button>
    </form>
</li>
  </ul></nav>
 </div>
</aside>
<main class="app-main">
 <div class="app-content-header"><div class="container-fluid"><div class="d-flex justify-content-between align-items-center flex-wrap gap-2"><div><div class="admin-eyebrow">ATEA PARFUMS / MANAGEMENT</div><h3 class="mb-0"><?= h($title ?? 'Admin') ?></h3></div><span class="admin-date"><i class="bi bi-calendar3 me-1"></i><?= h(date('d M Y')) ?></span></div></div></div>
 <div class="app-content"><div class="container-fluid">
 <?php foreach(flashes() as $f): ?><div class="alert alert-<?= $f['t']==='ok'?'success':($f['t']==='err'?'danger':'info') ?> alert-dismissible fade show" role="alert"><?= h($f['m']) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endforeach; ?>

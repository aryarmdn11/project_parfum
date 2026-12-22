
<?php
// ======================================================
// SETUP ADMIN PERTAMA - HANYA UNTUK LOCALHOST
// PENTING: HAPUS FILE setup_admin.php SETELAH DIGUNAKAN!
// ======================================================

require __DIR__ . '/includes/bootstrap.php';

// 1. Batasi akses hanya dari localhost.
$remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';

if (!in_array($remoteAddress, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit(
        '<!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>403 - Akses Ditolak</title>
            <style>
                body {
                    font-family: Arial, sans-serif;
                    background: #f5f5f4;
                    padding: 40px 20px;
                    text-align: center;
                    color: #292524;
                }
                .card {
                    max-width: 440px;
                    margin: 60px auto;
                    padding: 35px;
                    background: white;
                    border-radius: 14px;
                }
                h1 { color: #b45309; }
            </style>
        </head>
        <body>
            <div class="card">
                <h1>403 - Akses Ditolak</h1>
                <p>Setup admin hanya dapat diakses melalui localhost.</p>
            </div>
        </body>
        </html>'
    );
}

// 2. Tolak jika admin sudah ada.
$has = (int) db()
    ->query("SELECT COUNT(*) FROM `user` WHERE role = 'admin'")
    ->fetchColumn();

if ($has > 0) {
    http_response_code(403);
    exit(
        '<!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>Setup Admin Tidak Tersedia</title>
        </head>
        <body style="font-family:Arial,sans-serif;padding:40px;max-width:600px;margin:auto">
            <h1>Admin Sudah Ada</h1>
            <p>Akun administrator sudah tersedia.</p>
            <p><strong>Hapus file setup_admin.php dari folder website.</strong></p>
        </body>
        </html>'
    );
}

$errors = [];
$done = false;
$old = ['nama' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();

    $old = [
        'nama' => trim($_POST['nama'] ?? ''),
        'email' => strtolower(trim($_POST['email'] ?? ''))
    ];

    $pass = (string) ($_POST['password'] ?? '');

    if (mb_strlen($old['nama']) < 2) {
        $errors[] = 'Nama wajib diisi.';
    }

    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Email tidak valid.';
    }

    if (strlen($pass) < 8) {
        $errors[] = 'Password minimal 8 karakter.';
    }

    if (!$errors) {
        $ex = db()->prepare(
            'SELECT id_user FROM `user` WHERE email = ?'
        );

        $ex->execute([$old['email']]);

        if ($id = $ex->fetchColumn()) {
            db()->prepare(
                "UPDATE `user`
                 SET role = 'admin', password = ?
                 WHERE id_user = ?"
            )->execute([
                password_hash($pass, PASSWORD_DEFAULT),
                $id
            ]);
        } else {
            db()->prepare(
                "INSERT INTO `user`
                (nama, email, password, role, created_at)
                VALUES (?, ?, ?, 'admin', ?)"
            )->execute([
                $old['nama'],
                $old['email'],
                password_hash($pass, PASSWORD_DEFAULT),
                now()
            ]);
        }

        $done = true;
    }
}

$page = 'akun';
$title = 'Setup Admin — ATEA Parfums';

require __DIR__ . '/includes/header.php';
?>

<main class="auth-wrap">

<?php if ($done): ?>

    <div class="auth-card">
        <h1>Admin dibuat</h1>

        <p>
            Akun administrator berhasil dibuat.
        </p>

        <div class="form-error">
            <strong>PERINGATAN KEAMANAN:</strong>
            Hapus file <code>setup_admin.php</code>
            dari folder website sekarang.
        </div>

        <p>
            Setelah menghapus file tersebut,
            silakan <a href="<?= h(url('login.php?next=admin/index.php')) ?>">login</a>.
        </p>
    </div>

<?php else: ?>

    <form class="auth-card" method="post" novalidate>

        <p class="eyebrow">SETUP</p>
        <h1>Buat admin</h1>

        <div class="form-error">
            <strong>PENTING:</strong>
            Halaman ini hanya untuk membuat administrator pertama.
            Setelah selesai, file setup_admin.php wajib dihapus.
        </div>

        <?php foreach ($errors as $e): ?>
            <div class="form-error"><?= h($e) ?></div>
        <?php endforeach; ?>

        <?= csrf_field() ?>

        <label>
            Nama
            <input
                type="text"
                name="nama"
                required
                value="<?= h($old['nama']) ?>"
            >
        </label>

        <label>
            Email
            <input
                type="email"
                name="email"
                required
                value="<?= h($old['email']) ?>"
            >
        </label>

        <label>
            Password <small>(min. 8 karakter)</small>
            <input
                type="password"
                name="password"
                required
                minlength="8"
            >
        </label>

        <button class="solid-btn dark" type="submit">
            BUAT ADMIN
        </button>

    </form>

<?php endif; ?>

</main>

<?php require __DIR__ . '/includes/footer.php'; ?>
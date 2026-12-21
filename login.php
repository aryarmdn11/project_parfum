
<?php
require __DIR__ . '/includes/bootstrap.php';

$next = $_GET['next'] ?? $_POST['next'] ?? '';

function login_destination(?array $user, string $next): string {
    if (!$user) return url('index.php');

    // Admin yang masuk dari ikon akun diarahkan ke dashboard admin.
    if (($user['role'] ?? '') === 'admin') {
        if ($next !== '' && str_starts_with($next, 'admin/')) {
            return safe_next($next);
        }
        return url('admin/dashboard.php');
    }

    // Customer tidak boleh diarahkan ke halaman admin.
    if ($next !== '' && str_starts_with($next, 'admin/')) {
        return url('index.php');
    }

    return $next !== '' ? safe_next($next) : url('index.php');
}

if ($signedInUser = current_user()) {
    redirect(login_destination($signedInUser, (string)$next));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();

    $email = strtolower(trim($_POST['email'] ?? ''));
    $pass = (string)($_POST['password'] ?? '');

    $fails = $_SESSION['login_fail'] ?? [
        'n' => 0,
        't' => time()
    ];

    if (time() - $fails['t'] > 300) {
        $fails = ['n' => 0, 't' => time()];
    }

    if ($fails['n'] >= 5) {
        $error = 'Terlalu banyak percobaan. Coba lagi dalam beberapa menit.';
    } else {
        $st = db()->prepare(
            'SELECT id_user, password FROM `user` WHERE email = ?'
        );

        $st->execute([$email]);
        $row = $st->fetch();

        $hash = $row['password'] ??
            '$2y$10$usesomesillystringforsalt.invalidinvalidinvalidinvalidinv';

        if ($row && password_verify($pass, $hash)) {
            unset($_SESSION['login_fail']);

            login_user((int)$row['id_user']);

            $userQuery = db()->prepare(
                'SELECT id_user, nama, email, no_telepon, role
                 FROM `user`
                 WHERE id_user = ?'
            );

            $userQuery->execute([(int)$row['id_user']]);
            $signedInUser = $userQuery->fetch() ?: null;

            redirect(login_destination($signedInUser, (string)$next));
        }

        $fails['n']++;
        $_SESSION['login_fail'] = $fails;

        $error = 'Email atau password salah.';
    }
}

$page = 'akun';
$title = 'Login — ATEA Parfums';

require __DIR__ . '/includes/header.php';
?>

<main class="auth-wrap">
  <form class="auth-card" method="post" novalidate>

    <p class="eyebrow">WELCOME BACK</p>
    <h1>Login</h1>

    <?php if ($error): ?>
      <div class="form-error"><?= h($error) ?></div>
    <?php endif; ?>

    <?= csrf_field() ?>

    <input
      type="hidden"
      name="next"
      value="<?= h($next) ?>"
    >

    <label>
      Email
      <input
        type="email"
        name="email"
        required
        autocomplete="email"
        value="<?= h($_POST['email'] ?? '') ?>"
      >
    </label>

    
<label>
  Password
  <div class="password-wrapper">
    <input
      type="password"
      name="password"
      id="password"
      required
      autocomplete="current-password"
    >

    
<button
  type="button"
  class="toggle-password"
  id="togglePassword"
  aria-label="Tampilkan password"
  aria-pressed="false"
>
  <!-- Ikon mata dicoret -->
  <svg
    id="eyeIcon"
    xmlns="http://www.w3.org/2000/svg"
    width="19"
    height="19"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.7"
    stroke-linecap="round"
    stroke-linejoin="round"
  >
    <path d="M3 3l18 18"/>
    <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
    <path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a16.5 16.5 0 0 1-4.1 4.8"/>
    <path d="M6.6 6.6C3.7 8.5 2 12 2 12s3.6 7 10 7a10.7 10.7 0 0 0 4.2-.9"/>
  </svg>
</button>

  </div>
</label>

    <button class="solid-btn dark" type="submit">
      LOGIN
    </button>

    <p class="auth-alt">
      Belum punya akun?
      <a href="<?= h(url('register.php' . ($next ? '?next=' . rawurlencode($next) : ''))) ?>">
        Daftar
      </a>
    </p>

  </form>

</main>


<script>
(function () {
    const password = document.getElementById('password');
    const toggle = document.getElementById('togglePassword');

    if (!password || !toggle) return;

    const eyeOpen = `
        <svg xmlns="http://www.w3.org/2000/svg"
            width="19" height="19" viewBox="0 0 24 24"
            fill="none" stroke="currentColor"
            stroke-width="1.7" stroke-linecap="round"
            stroke-linejoin="round">
            <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>
            <circle cx="12" cy="12" r="3"/>
        </svg>
    `;

    const eyeClosed = `
        <svg xmlns="http://www.w3.org/2000/svg"
            width="19" height="19" viewBox="0 0 24 24"
            fill="none" stroke="currentColor"
            stroke-width="1.7" stroke-linecap="round"
            stroke-linejoin="round">
            <path d="M3 3l18 18"/>
            <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
            <path d="M9.9 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a16.5 16.5 0 0 1-4.1 4.8"/>
            <path d="M6.6 6.6C3.7 8.5 2 12 2 12s3.6 7 10 7a10.7 10.7 0 0 0 4.2-.9"/>
        </svg>
    `;

    toggle.addEventListener('click', function () {
        const tampilkan = password.type === 'password';

        password.type = tampilkan ? 'text' : 'password';

        toggle.innerHTML = tampilkan ? eyeOpen : eyeClosed;

        toggle.setAttribute(
            'aria-label',
            tampilkan ? 'Sembunyikan password' : 'Tampilkan password'
        );

        toggle.setAttribute('aria-pressed', String(tampilkan));
    });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>

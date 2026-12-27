<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/auth.php';

if (!empty($_SESSION['user'])) {
    $role = $_SESSION['user']['role'];
    header("Location: /sipklvhatzer/{$role}/dashboard.php");
    exit;
}

$loginError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($username === '' || $password === '') {
        $loginError = 'Username dan password wajib diisi.';
    } else {
        $stmt = $pdo->prepare("
            SELECT id, username, password_hash, nama_lengkap, role, nis_nip, jurusan, kelas, is_active
            FROM users
            WHERE username = :username
               OR nis_nip = :username
            LIMIT 1
        ");
        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $loginError = 'Username atau password tidak sesuai.';
        } elseif ((int) $user['is_active'] !== 1) {
            $loginError = 'Username atau password tidak sesuai.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'           => (int) $user['id'],
                'username'     => $user['username'],
                'nama_lengkap' => $user['nama_lengkap'],
                'role'         => $user['role'],
                'nis_nip'      => $user['nis_nip'],
                'jurusan'      => $user['jurusan'],
                'kelas'        => $user['kelas'],
            ];

            header("Location: /sipklvhatzer/{$user['role']}/dashboard.php");
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login — SIPKL SMKS TI PGRI 11 SERPONG</title>
  <meta name="description" content="Login portal Sistem Informasi Praktik Kerja Lapangan SMKS TI PGRI 11 Serpong.">
  <link rel="icon" href="/sipklvhatzer/assets/img/logo-pgri.png">
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/site.css?v=20261226">
</head>
<body class="login-page">
  <main class="login-shell">
    <div class="login-card" aria-labelledby="login-title">
      <div class="login-card-top">
        <a href="/sipklvhatzer/index.php" class="login-back" aria-label="Kembali ke beranda">
          <span aria-hidden="true">&larr;</span>
          <span>Beranda</span>
        </a>
        <span class="login-badge">SIPKL</span>
      </div>

      <div class="login-brand">
        <img src="/sipklvhatzer/assets/img/logo-pgri.png" alt="Logo SMKS TI PGRI 11 Serpong">
        <h1 id="login-title">SMKS TI PGRI 11 SERPONG</h1>
        <p>Sistem Informasi Praktik Kerja Lapangan</p>
      </div>

      <?php if (!empty($loginError)): ?>
        <div role="alert" class="login-alert">
          <span aria-hidden="true">!</span>
          <span><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      <?php endif; ?>

      <form id="loginForm" method="POST" action="/sipklvhatzer/login.php" class="login-form" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

        <div class="form-field">
          <label for="username">Username</label>
          <input
            id="username"
            name="username"
            type="text"
            required
            autocomplete="username"
            placeholder="Masukkan username atau NIS/NIP"
            value="<?= htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
          >
        </div>

        <div class="form-field">
          <div class="login-password-label">
            <label for="password">Password</label>
            <span id="capsWarning" class="caps-lock-status" hidden>Caps Lock aktif</span>
          </div>
          <div class="login-password-wrap">
            <input
              id="password"
              name="password"
              type="password"
              required
              autocomplete="current-password"
              placeholder="Masukkan password"
            >
            <button
              type="button"
              id="passwordToggle"
              class="login-password-toggle"
              aria-label="Tampilkan password"
              aria-pressed="false"
            >
              <svg id="eyeOpen" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M2.25 12s3.75-7.5 9.75-7.5S21.75 12 21.75 12s-3.75 7.5-9.75 7.5S2.25 12 2.25 12z"/>
                <circle cx="12" cy="12" r="3"/>
              </svg>
              <svg id="eyeClosed" viewBox="0 0 24 24" aria-hidden="true" hidden>
                <path d="M3 3l18 18M10.58 10.58A2 2 0 0014 14M9.88 5.09A10.94 10.94 0 0112 4.8c6 0 9.75 7.2 9.75 7.2a18.5 18.5 0 01-3.17 4.38M6.61 6.61A18.35 18.35 0 002.25 12s3.75 7.2 9.75 7.2a10.6 10.6 0 004.7-.1"/>
              </svg>
            </button>
          </div>
        </div>

        <p id="clientError" class="login-client-error" hidden></p>

        <button id="loginSubmit" type="submit" class="button button-primary login-submit">
          <span class="login-spinner" aria-hidden="true"></span>
          <span class="login-submit-text">Login</span>
        </button>
      </form>

      <p class="login-footer">Lupa akun atau kendala akses? Hubungi Administrator Sekolah.</p>
    </div>
  </main>

  <script>
    (() => {
      const form = document.getElementById('loginForm');
      const username = document.getElementById('username');
      const password = document.getElementById('password');
      const toggleBtn = document.getElementById('passwordToggle');
      const eyeOpen = document.getElementById('eyeOpen');
      const eyeClosed = document.getElementById('eyeClosed');
      const capsWarning = document.getElementById('capsWarning');
      const clientError = document.getElementById('clientError');
      const submitBtn = document.getElementById('loginSubmit');
      const submitText = submitBtn.querySelector('.login-submit-text');

      toggleBtn.addEventListener('click', function () {
        const isHidden = password.type === 'password';
        password.type = isHidden ? 'text' : 'password';
        toggleBtn.setAttribute('aria-pressed', String(isHidden));
        toggleBtn.setAttribute('aria-label', isHidden ? 'Sembunyikan password' : 'Tampilkan password');
        eyeOpen.hidden = isHidden;
        eyeClosed.hidden = !isHidden;
        password.focus();
      });

      const syncCapsLock = (event) => {
        if (typeof event.getModifierState === 'function') {
          capsWarning.hidden = !event.getModifierState('CapsLock');
        }
      };
      password.addEventListener('keyup', syncCapsLock);
      password.addEventListener('keydown', syncCapsLock);
      password.addEventListener('blur', () => { capsWarning.hidden = true; });

      form.addEventListener('submit', function (event) {
        const u = username.value.trim();
        const p = password.value;
        if (!u || !p) {
          event.preventDefault();
          clientError.textContent = 'Username dan password wajib diisi.';
          clientError.hidden = false;
          (!u ? username : password).focus();
          return;
        }
        clientError.hidden = true;
        submitBtn.disabled = true;
        submitBtn.classList.add('loading');
        submitText.textContent = 'Memproses...';
      });
    })();
  </script>
</body>
</html>

<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['admin']);

$hasFotoColumn = $pdo->query("SHOW COLUMNS FROM users LIKE 'foto_path'")->fetch();
if (!$hasFotoColumn) {
    $pdo->exec("ALTER TABLE users ADD COLUMN foto_path VARCHAR(255) DEFAULT NULL AFTER kelas");
}

$flash = '';
$flashError = '';
$adminId = (int) $_SESSION['user']['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $nama = trim($_POST['nama_lengkap'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $nisNip = trim($_POST['nis_nip'] ?? '') ?: null;
    $password = $_POST['password'] ?? '';
    $fotoPath = null;

    if (!empty($_FILES['foto']['name'])) {
        if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
            $flashError = 'Foto profil gagal diunggah.';
        } else {
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['foto']['tmp_name']);
            if (!isset($allowed[$mime])) {
                $flashError = 'Format foto harus JPG, PNG, atau WEBP.';
            } elseif ($_FILES['foto']['size'] > 3 * 1024 * 1024) {
                $flashError = 'Ukuran foto maksimal 3 MB.';
            } else {
                $dir = __DIR__ . '/../uploads/admin';
                if (!is_dir($dir)) mkdir($dir, 0775, true);
                $filename = 'admin_' . $adminId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
                if (move_uploaded_file($_FILES['foto']['tmp_name'], $dir . '/' . $filename)) {
                    $fotoPath = 'uploads/admin/' . $filename;
                } else {
                    $flashError = 'Foto profil gagal disimpan.';
                }
            }
        }
    }

    if ($flashError === '' && ($nama === '' || $username === '')) {
        $flashError = 'Nama lengkap dan username wajib diisi.';
    } elseif ($flashError === '') {
        try {
            if ($password !== '') {
                $stmt = $pdo->prepare("
                    UPDATE users SET nama_lengkap=:nama, username=:username, nis_nip=:nis,
                    password_hash=:password_hash
                    " . ($fotoPath ? ", foto_path=:foto" : "") . "
                    WHERE id=:id AND role='admin'
                ");
                $params = [
                    'nama' => $nama, 'username' => $username, 'nis' => $nisNip,
                    'password_hash' => password_hash($password, PASSWORD_BCRYPT), 'id' => $adminId,
                ];
                if ($fotoPath) $params['foto'] = $fotoPath;
                $stmt->execute($params);
            } else {
                $stmt = $pdo->prepare("
                    UPDATE users SET nama_lengkap=:nama, username=:username, nis_nip=:nis
                    " . ($fotoPath ? ", foto_path=:foto" : "") . "
                    WHERE id=:id AND role='admin'
                ");
                $params = ['nama' => $nama, 'username' => $username, 'nis' => $nisNip, 'id' => $adminId];
                if ($fotoPath) $params['foto'] = $fotoPath;
                $stmt->execute($params);
            }
            $_SESSION['user']['nama_lengkap'] = $nama;
            $_SESSION['user']['username'] = $username;
            $_SESSION['user']['nis_nip'] = $nisNip;
            $flash = 'Profil administrator berhasil diperbarui.';
        } catch (PDOException $e) {
            $flashError = strpos($e->getMessage(), '1062') !== false ? 'Username sudah digunakan.' : 'Gagal menyimpan profil.';
        }
    }
}

$stmt = $pdo->prepare("SELECT nama_lengkap, username, nis_nip, role, foto_path FROM users WHERE id=:id AND role='admin'");
$stmt->execute(['id' => $adminId]);
$profile = $stmt->fetch();
if (!$profile) {
    header('Location: /sipklvhatzer/logout.php');
    exit;
}
$initial = strtoupper(substr($profile['nama_lengkap'], 0, 1));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Profil Administrator — SIPKL</title>
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css">
</head>
<body>
<div class="dashboard-shell">
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>
  <main class="dashboard-main">
    <div class="dashboard-container">
      <header class="page-header">
        <button class="mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Buka menu">&#9776;</button>
        <div class="page-header-copy">
          <small>Pengaturan Akun</small>
          <h1>Profil Administrator</h1>
          <p>Kelola identitas dan kata sandi akun Admin Hubin.</p>
        </div>
      </header>

      <?php if ($flash): ?><div class="placement-card"><p><?= htmlspecialchars($flash) ?></p></div><?php endif; ?>
      <?php if ($flashError): ?><div class="placement-card" style="border-color:#fecaca;background:#fef2f2;"><p style="color:#b91c1c"><?= htmlspecialchars($flashError) ?></p></div><?php endif; ?>

      <section class="panel" style="padding:16px;">
        <form method="POST" enctype="multipart/form-data" class="profile-card">
          <aside class="profile-photo-column">
            <div class="profile-avatar" id="profileAvatar">
              <?php if (!empty($profile['foto_path'])): ?>
                <img id="profilePhoto" src="/sipklvhatzer/<?= htmlspecialchars($profile['foto_path']) ?>" alt="Foto Administrator">
              <?php else: ?>
                <span id="profileInitial"><?= htmlspecialchars($initial) ?></span>
              <?php endif; ?>
            </div>
            <div class="profile-photo-info">
              <strong><?= htmlspecialchars($profile['nama_lengkap']) ?></strong>
              <span>Administrator &bull; <?= htmlspecialchars($profile['nis_nip'] ?? 'ADM-01') ?></span>
            </div>
            <label class="profile-upload-button" for="profilePhotoInput">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h3l2-3h6l2 3h3v12H4z"/><circle cx="12" cy="13" r="3"/></svg>
              Pilih Foto
            </label>
            <input id="profilePhotoInput" class="profile-file-input" type="file" name="foto" accept="image/jpeg,image/png,image/webp" onchange="previewProfilePhoto(this)">
            <small class="profile-upload-help">JPG, PNG, atau WEBP. Maksimal 3 MB.</small>
          </aside>
          <div class="profile-form">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <label class="admin-field">Nama Lengkap<input type="text" name="nama_lengkap" value="<?= htmlspecialchars($profile['nama_lengkap']) ?>" required></label>
            <label class="admin-field">Username<input type="text" name="username" value="<?= htmlspecialchars($profile['username']) ?>" required></label>
            <label class="admin-field">NIS / NIP<input type="text" name="nis_nip" value="<?= htmlspecialchars($profile['nis_nip'] ?? 'ADM-01') ?>" readonly></label>
            <label class="admin-field">Role<input type="text" value="Administrator" readonly></label>
            <label class="admin-field" style="grid-column:1/-1">Password Baru
              <div class="password-input-wrap">
                <input id="profilePassword" type="password" name="password" minlength="8" placeholder="Kosongkan jika tidak ingin mengubah password">
                <button type="button" class="password-toggle" onclick="toggleProfilePassword()" aria-label="Tampilkan password" title="Tampilkan password">
                  <svg id="eyeIcon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                </button>
              </div>
            </label>
            <div style="grid-column:1/-1;display:flex;justify-content:flex-end">
              <button type="submit" class="admin-submit">Simpan Profil</button>
            </div>
          </div>
        </form>
      </section>
    </div>
  </main>
</div>
<script>
function previewProfilePhoto(input) {
  if (!input.files || !input.files[0]) return;
  const reader = new FileReader();
  reader.onload = function(event) {
    const avatar = document.getElementById('profileAvatar');
    avatar.innerHTML = '<img id="profilePhoto" alt="Pratinjau foto administrator">';
    document.getElementById('profilePhoto').src = event.target.result;
  };
  reader.readAsDataURL(input.files[0]);
}
function toggleProfilePassword() {
  const input = document.getElementById('profilePassword');
  const button = input.parentElement.querySelector('.password-toggle');
  const showing = input.type === 'text';
  input.type = showing ? 'password' : 'text';
  button.setAttribute('aria-label', showing ? 'Tampilkan password' : 'Sembunyikan password');
  button.setAttribute('title', showing ? 'Tampilkan password' : 'Sembunyikan password');
  button.classList.toggle('active', !showing);
}
</script>
</body>
</html>

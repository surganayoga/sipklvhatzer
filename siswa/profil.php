<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['siswa']);

$studentId = (int) $_SESSION['user']['id'];
$flash = $_SESSION['student_profile_flash'] ?? null;
unset($_SESSION['student_profile_flash']);
$message = is_array($flash) && isset($flash['message']) ? $flash['message'] : '';
$messageType = is_array($flash) && ($flash['type'] ?? '') === 'error' ? 'error' : 'success';
$error = '';

function student_profile_photo_path(?string $relativePath): ?string {
    if (!$relativePath) {
        return null;
    }
    $base = realpath(__DIR__ . '/../uploads/siswa');
    $path = realpath(__DIR__ . '/../' . ltrim($relativePath, '/\\'));
    if (!$base || !$path || strpos(strtolower($path), strtolower(rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) !== 0) {
        return null;
    }
    return $path;
}

$profileStmt = $pdo->prepare("
    SELECT nama_lengkap, username, nis_nip, jurusan, kelas, foto_path
    FROM users
    WHERE id = :id AND role = 'siswa'
");
$profileStmt->execute(['id' => $studentId]);
$profile = $profileStmt->fetch();
if (!$profile) {
    header('Location: /sipklvhatzer/logout.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $namaValue = $_POST['nama_lengkap'] ?? '';
    $usernameValue = $_POST['username'] ?? '';
    $passwordValue = $_POST['password'] ?? '';
    $nama = is_string($namaValue) ? trim($namaValue) : '';
    $username = is_string($usernameValue) ? trim($usernameValue) : '';
    $password = is_string($passwordValue) ? $passwordValue : '';
    $newPhotoPath = null;

    if ($nama === '' || $username === '') {
        $error = 'Nama lengkap dan username wajib diisi.';
    } elseif (strlen($nama) > 120 || strlen($username) > 60) {
        $error = 'Nama maksimal 120 karakter dan username maksimal 60 karakter.';
    } elseif ($password !== '' && strlen($password) < 8) {
        $error = 'Password baru minimal 8 karakter.';
    }

    $photo = $_FILES['foto'] ?? null;
    if ($error === '' && $photo && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $error = 'Foto profil gagal diunggah.';
        } elseif ((int) ($photo['size'] ?? 0) > 3 * 1024 * 1024) {
            $error = 'Ukuran foto maksimal 3 MB.';
        } else {
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($photo['tmp_name']);
            if (!isset($allowed[$mime])) {
                $error = 'Format foto harus JPG, PNG, atau WEBP.';
            } else {
                $photoDir = __DIR__ . '/../uploads/siswa';
                if (!is_dir($photoDir) && !mkdir($photoDir, 0775, true) && !is_dir($photoDir)) {
                    $error = 'Folder penyimpanan foto tidak dapat dibuat.';
                } else {
                    $filename = 'siswa_' . $studentId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
                    if (move_uploaded_file($photo['tmp_name'], $photoDir . '/' . $filename)) {
                        $newPhotoPath = 'uploads/siswa/' . $filename;
                    } else {
                        $error = 'Foto profil gagal disimpan.';
                    }
                }
            }
        }
    }

    if ($error === '') {
        $sql = "
            UPDATE users
            SET nama_lengkap = :nama, username = :username
            " . ($password !== '' ? ', password_hash = :password_hash' : '') . "
            " . ($newPhotoPath ? ', foto_path = :foto_path' : '') . "
            WHERE id = :id AND role = 'siswa'
        ";
        $params = ['nama' => $nama, 'username' => $username, 'id' => $studentId];
        if ($password !== '') {
            $params['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        if ($newPhotoPath) {
            $params['foto_path'] = $newPhotoPath;
        }

        try {
            $pdo->prepare($sql)->execute($params);
            $_SESSION['user']['nama_lengkap'] = $nama;
            $_SESSION['user']['username'] = $username;
            if ($newPhotoPath && !empty($profile['foto_path'])) {
                $oldPhoto = student_profile_photo_path($profile['foto_path']);
                if ($oldPhoto && is_file($oldPhoto)) {
                    unlink($oldPhoto);
                }
            }
            $_SESSION['student_profile_flash'] = [
                'type' => 'success',
                'message' => 'Profil siswa berhasil diperbarui.',
            ];
            header('Location: /sipklvhatzer/siswa/profil.php', true, 303);
            exit;
        } catch (PDOException $exception) {
            if ($newPhotoPath) {
                $newPhoto = __DIR__ . '/../' . $newPhotoPath;
                if (is_file($newPhoto)) {
                    unlink($newPhoto);
                }
            }
            $error = strpos($exception->getMessage(), '1062') !== false
                ? 'Username sudah digunakan.'
                : 'Gagal menyimpan profil. Silakan coba kembali.';
        }
    }
}

$profileStmt->execute(['id' => $studentId]);
$profile = $profileStmt->fetch();
$initial = strtoupper(substr($profile['nama_lengkap'], 0, 1));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Profil Siswa — SIPKL</title>
  <link rel="icon" type="image/png" href="/sipklvhatzer/assets/img/Logo-pgri.png">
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
          <h1>Profil Siswa</h1>
          <p>Perbarui identitas, foto profil, dan password akun Anda.</p>
        </div>
      </header>

      <?php if ($message !== ''): ?>
        <div class="placement-card" role="status"><p><?= htmlspecialchars($message) ?></p></div>
      <?php endif; ?>
      <?php if ($error !== ''): ?>
        <div class="placement-card" style="border-color:#fecaca;background:#fef2f2;" role="alert"><p style="color:#b91c1c"><?= htmlspecialchars($error) ?></p></div>
      <?php endif; ?>

      <section class="panel" style="padding:16px;">
        <form method="POST" enctype="multipart/form-data" class="profile-card">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
          <aside class="profile-photo-column">
            <div class="profile-avatar" id="profileAvatar">
              <?php if (!empty($profile['foto_path'])): ?>
                <img id="profilePhoto" src="/sipklvhatzer/<?= htmlspecialchars($profile['foto_path']) ?>" alt="Foto profil siswa">
              <?php else: ?>
                <span><?= htmlspecialchars($initial) ?></span>
              <?php endif; ?>
            </div>
            <div class="profile-photo-info">
              <strong><?= htmlspecialchars($profile['nama_lengkap']) ?></strong>
              <span>Siswa &bull; <?= htmlspecialchars($profile['nis_nip'] ?? '-') ?></span>
            </div>
            <label class="profile-upload-button" for="studentPhotoInput">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h3l2-3h6l2 3h3v12H4z"/><circle cx="12" cy="13" r="3"/></svg>
              Pilih Foto
            </label>
            <input id="studentPhotoInput" class="profile-file-input" type="file" name="foto" accept="image/jpeg,image/png,image/webp">
            <small class="profile-upload-help">JPG, PNG, atau WEBP. Maksimal 3 MB.</small>
          </aside>
          <div class="profile-form">
            <label class="admin-field"><span>Nama Lengkap <b class="required-mark" aria-hidden="true">*</b></span>
              <input type="text" name="nama_lengkap" value="<?= htmlspecialchars($profile['nama_lengkap']) ?>" maxlength="120" required>
            </label>
            <label class="admin-field"><span>Username <b class="required-mark" aria-hidden="true">*</b></span>
              <input type="text" name="username" value="<?= htmlspecialchars($profile['username']) ?>" maxlength="60" required>
            </label>
            <label class="admin-field">NIS<input type="text" value="<?= htmlspecialchars($profile['nis_nip'] ?? '-') ?>" readonly></label>
            <label class="admin-field">Jurusan<input type="text" value="<?= htmlspecialchars($profile['jurusan'] ?? '-') ?>" readonly></label>
            <label class="admin-field">Kelas<input type="text" value="<?= htmlspecialchars($profile['kelas'] ?? '-') ?>" readonly></label>
            <label class="admin-field">Role<input type="text" value="Siswa" readonly></label>
            <label class="admin-field" style="grid-column:1/-1">Password Baru
              <div class="password-input-wrap">
                <input id="studentProfilePassword" type="password" name="password" minlength="8" placeholder="Kosongkan jika tidak ingin mengubah password">
                <button type="button" class="password-toggle" onclick="toggleStudentPassword()" aria-label="Tampilkan password" title="Tampilkan password">
                  <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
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
document.getElementById('studentPhotoInput').addEventListener('change', function () {
  const file = this.files && this.files[0];
  if (!file) return;
  const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
  if (!allowedTypes.includes(file.type) || file.size > 3 * 1024 * 1024) {
    this.value = '';
    alert(!allowedTypes.includes(file.type)
      ? 'Format foto harus JPG, PNG, atau WEBP.'
      : 'Ukuran foto maksimal 3 MB.');
    return;
  }
  const avatar = document.getElementById('profileAvatar');
  const image = document.createElement('img');
  image.alt = 'Pratinjau foto profil siswa';
  image.src = URL.createObjectURL(file);
  avatar.replaceChildren(image);
});

function toggleStudentPassword() {
  const input = document.getElementById('studentProfilePassword');
  input.type = input.type === 'password' ? 'text' : 'password';
}
</script>
</body>
</html>

<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/csv.php';
require_role(['admin']);

if (isset($_GET['download_template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="template_import_akun_sipkl.csv"');
    echo "\xEF\xBB\xBF";
    $output = fopen('php://output', 'w');
    fputcsv($output, ['nama_lengkap', 'username', 'password', 'role', 'nis_nip', 'jurusan', 'kelas'], ';', '"', '\\');
    fputcsv($output, ['Nama Siswa Contoh', 'siswa_contoh', 'Password123', 'siswa', '24251003', 'TKJ', 'XII TKJ 1'], ';', '"', '\\');
    fputcsv($output, ['Nama Pembimbing Contoh', 'pembimbing_contoh', 'Password123', 'pembimbing', 'NIP-198203', 'TKJ', ''], ';', '"', '\\');
    fclose($output);
    exit;
}

$pdo->exec("
    CREATE TABLE IF NOT EXISTS jurusan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        kode VARCHAR(10) NOT NULL UNIQUE,
        nama VARCHAR(150) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB
");
$pdo->exec("
    INSERT IGNORE INTO jurusan (kode, nama) VALUES
    ('TP', 'Teknik Pemesinan'),
    ('TKR', 'Teknik Kendaraan Ringan'),
    ('MP', 'Manajemen Perkantoran'),
    ('TKJ', 'Teknik Komputer dan Jaringan')
");

$flash = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_user') {
        $username = trim($_POST['username'] ?? '');
        $nama = trim($_POST['nama_lengkap'] ?? '');
        $roleName = $_POST['role'] ?? '';
        $nisNip = trim($_POST['nis_nip'] ?? '') ?: null;
        $jurusan = ($_POST['jurusan'] ?? '') ?: null;
        $kelas = trim($_POST['kelas'] ?? '') ?: null;
        $password = $_POST['password'] ?? '';

        if ($roleName === 'pembimbing') {
            $kelas = null;
        }
        if ($username === '' || $nama === '' || !in_array($roleName, ['siswa', 'pembimbing'], true)) {
            $flashError = 'Nama lengkap, username, dan role wajib diisi.';
        } elseif ($password === '') {
            $flashError = 'Password akun wajib diisi.';
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO users (username, password_hash, nama_lengkap, role, nis_nip, jurusan, kelas, is_active)
                    VALUES (:username, :password_hash, :nama, :role, :nis_nip, :jurusan, :kelas, 1)
                ");
                $stmt->execute([
                    'username' => $username,
                    'password_hash' => password_hash($password, PASSWORD_BCRYPT),
                    'nama' => $nama,
                    'role' => $roleName,
                    'nis_nip' => $nisNip,
                    'jurusan' => $jurusan,
                    'kelas' => $kelas,
                ]);
                $flash = 'Akun berhasil ditambahkan.';
            } catch (PDOException $e) {
                $flashError = strpos($e->getMessage(), '1062') !== false ? 'Username sudah digunakan.' : 'Gagal menyimpan akun.';
            }
        }
    } elseif ($action === 'edit_user') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $username = trim($_POST['username'] ?? '');
        $nama = trim($_POST['nama_lengkap'] ?? '');
        $roleName = $_POST['role'] ?? '';
        $nisNip = trim($_POST['nis_nip'] ?? '') ?: null;
        $jurusan = ($_POST['jurusan'] ?? '') ?: null;
        $kelas = trim($_POST['kelas'] ?? '') ?: null;
        $newPassword = $_POST['password'] ?? '';
        if ($roleName === 'pembimbing') {
            $kelas = null;
        }
        if ($targetId > 0 && $username !== '' && $nama !== '' && in_array($roleName, ['siswa', 'pembimbing'], true)) {
            try {
                if ($newPassword !== '') {
                    $pdo->prepare("
                        UPDATE users SET username=:username, nama_lengkap=:nama, role=:role,
                        nis_nip=:nis_nip, jurusan=:jurusan, kelas=:kelas, password_hash=:password_hash
                        WHERE id=:id AND role IN ('siswa','pembimbing')
                    ")->execute([
                        'username' => $username, 'nama' => $nama, 'role' => $roleName,
                        'nis_nip' => $nisNip, 'jurusan' => $jurusan, 'kelas' => $kelas,
                        'password_hash' => password_hash($newPassword, PASSWORD_BCRYPT), 'id' => $targetId,
                    ]);
                } else {
                    $pdo->prepare("
                        UPDATE users SET username=:username, nama_lengkap=:nama, role=:role,
                        nis_nip=:nis_nip, jurusan=:jurusan, kelas=:kelas
                        WHERE id=:id AND role IN ('siswa','pembimbing')
                    ")->execute([
                        'username' => $username, 'nama' => $nama, 'role' => $roleName,
                        'nis_nip' => $nisNip, 'jurusan' => $jurusan, 'kelas' => $kelas, 'id' => $targetId,
                    ]);
                }
                $flash = 'Data akun berhasil diperbarui.';
            } catch (PDOException $e) {
                $flashError = strpos($e->getMessage(), '1062') !== false ? 'Username sudah digunakan.' : 'Gagal memperbarui akun.';
            }
        } else {
            $flashError = 'Data edit akun tidak lengkap.';
        }
    } elseif ($action === 'reset_password') {
        $targetId = (int) $_POST['user_id'];
        $tempPass = bin2hex(random_bytes(4));
        $pdo->prepare("UPDATE users SET password_hash=:hash WHERE id=:id AND role IN ('siswa','pembimbing')")
            ->execute(['hash' => password_hash($tempPass, PASSWORD_BCRYPT), 'id' => $targetId]);
        $flash = "Password berhasil direset. Password sementara: <strong>{$tempPass}</strong>";
    } elseif ($action === 'toggle_active') {
        $targetId = (int) $_POST['user_id'];
        $pdo->prepare("UPDATE users SET is_active=IF(is_active=1,0,1) WHERE id=:id AND role IN ('siswa','pembimbing')")
            ->execute(['id' => $targetId]);
        $flash = 'Status akun berhasil diperbarui.';
    } elseif ($action === 'delete_user') {
        $targetId = (int) $_POST['user_id'];
        $userStmt = $pdo->prepare("SELECT role FROM users WHERE id=:id AND role IN ('siswa','pembimbing')");
        $userStmt->execute(['id' => $targetId]);
        $targetRole = $userStmt->fetchColumn();

        if (!$targetRole) {
            $flashError = 'Akun tidak ditemukan.';
        } else {
            $referenced = false;
            if ($targetRole === 'pembimbing') {
                $penempatanStmt = $pdo->prepare("SELECT COUNT(*) FROM penempatan WHERE pembimbing_user_id=:id");
                $penempatanStmt->execute(['id' => $targetId]);
                $referenced = (int) $penempatanStmt->fetchColumn() > 0;

                if (!$referenced) {
                    $kunjunganStmt = $pdo->prepare("SELECT COUNT(*) FROM kunjungan_monitoring WHERE pembimbing_user_id=:id");
                    $kunjunganStmt->execute(['id' => $targetId]);
                    $referenced = (int) $kunjunganStmt->fetchColumn() > 0;
                }
            } else {
                $penempatanStmt = $pdo->prepare("SELECT COUNT(*) FROM penempatan WHERE siswa_user_id=:id");
                $penempatanStmt->execute(['id' => $targetId]);
                $referenced = (int) $penempatanStmt->fetchColumn() > 0;
            }

            if ($referenced) {
                $pdo->prepare("UPDATE users SET is_active=0 WHERE id=:id")
                    ->execute(['id' => $targetId]);
                $flashError = 'Akun tidak dapat dihapus karena masih digunakan pada penempatan atau data PKL. Akun otomatis dinonaktifkan.';
            } else {
                try {
                    $pdo->prepare("DELETE FROM users WHERE id=:id AND role IN ('siswa','pembimbing')")
                        ->execute(['id' => $targetId]);
                    $flash = 'Akun berhasil dihapus.';
                } catch (PDOException $e) {
                    $pdo->prepare("UPDATE users SET is_active=0 WHERE id=:id")
                        ->execute(['id' => $targetId]);
                    $flashError = 'Akun masih terkait dengan data sistem sehingga tidak dapat dihapus. Akun otomatis dinonaktifkan.';
                }
            }
        }
    } elseif ($action === 'import_csv') {
        if (!empty($_FILES['csv_file']['tmp_name']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
            $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
            rewind($handle);
            $sample = fread($handle, 4096);
            rewind($handle);
            $separator = csv_separator($sample);
            $header = csv_normalize_headers(fgetcsv($handle, 0, $separator));
            $required = ['nama_lengkap', 'username', 'password', 'role'];
            $missing = array_diff($required, $header);
            if ($missing) {
                $flashError = 'Kolom CSV wajib: nama_lengkap, username, password, role.';
            } else {
                $inserted = 0;
                $skipped = 0;
                $stmt = $pdo->prepare("
                    INSERT INTO users (username, password_hash, nama_lengkap, role, nis_nip, jurusan, kelas, is_active)
                    VALUES (:username, :hash, :nama, :role, :nis, :jurusan, :kelas, 1)
                ");
                while (($row = fgetcsv($handle, 0, $separator)) !== false) {
                    if (implode('', $row) === '') continue;
                    if (count($row) !== count($header)) {
                        $skipped++;
                        continue;
                    }
                    $data = array_combine($header, $row);
                    $roleName = strtolower(trim($data['role']));
                    $nama = trim($data['nama_lengkap']);
                    $username = trim($data['username']);
                    $password = trim($data['password']);
                    if ($nama === '' || $username === '' || $password === '' || !in_array($roleName, ['siswa', 'pembimbing'], true)) {
                        $skipped++;
                        continue;
                    }
                    try {
                        $stmt->execute([
                            'username' => $username,
                            'hash' => password_hash($password, PASSWORD_BCRYPT),
                            'nama' => $nama,
                            'role' => $roleName,
                            'nis' => trim($data['nis_nip'] ?? '') ?: null,
                            'jurusan' => trim($data['jurusan'] ?? '') ?: null,
                            'kelas' => $roleName === 'siswa' ? (trim($data['kelas'] ?? '') ?: null) : null,
                        ]);
                        $inserted++;
                    } catch (PDOException $e) {
                        $skipped++;
                    }
                }
                fclose($handle);
                $flash = "{$inserted} akun berhasil diimpor. {$skipped} akun dilewati.";
            }
        } else {
            $flashError = 'Pilih file CSV yang valid.';
        }
    }
}

$search = trim($_GET['search'] ?? '');
$roleFilter = $_GET['role'] ?? '';
$jurusanFilter = $_GET['jurusan'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$perPage = (int) ($_GET['per_page'] ?? 10);
if (!in_array($perPage, [10, 25, 50], true)) $perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = ["role IN ('siswa','pembimbing')"];
$params = [];
if ($search !== '') {
    $where[] = "(nama_lengkap LIKE :search OR username LIKE :search OR nis_nip LIKE :search)";
    $params['search'] = "%{$search}%";
}
if (in_array($roleFilter, ['siswa', 'pembimbing'], true)) {
    $where[] = "role = :role";
    $params['role'] = $roleFilter;
}
if ($jurusanFilter !== '') {
    $where[] = "jurusan = :jurusan";
    $params['jurusan'] = $jurusanFilter;
}
if ($statusFilter === 'aktif') {
    $where[] = "is_active = 1";
} elseif ($statusFilter === 'nonaktif') {
    $where[] = "is_active = 0";
}
$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE {$whereSql}");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$listStmt = $pdo->prepare("
    SELECT id, username, nama_lengkap, role, nis_nip, jurusan, kelas, is_active
    FROM users WHERE {$whereSql}
    ORDER BY role, nama_lengkap LIMIT :limit OFFSET :offset
");
foreach ($params as $key => $value) $listStmt->bindValue($key, $value);
$listStmt->bindValue('limit', $perPage, PDO::PARAM_INT);
$listStmt->bindValue('offset', $offset, PDO::PARAM_INT);
$listStmt->execute();
$users = $listStmt->fetchAll();
$jurusanList = $pdo->query("SELECT kode, nama FROM jurusan ORDER BY kode")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manajemen Akun — Admin</title>
  <link rel="icon" type="image/png" href="/sipklvhatzer/assets/img/Logo-pgri.png?v=20261227">
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css?v=20261226">
</head>
<body>
<div class="dashboard-shell">
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>
  <main class="dashboard-main">
    <div class="dashboard-container">
      <header class="page-header">
        <button class="mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Buka menu">&#9776;</button>
        <div class="page-header-copy">
          <small>Administrasi Akun</small>
          <h1>Manajemen Siswa & Pembimbing</h1>
          <p>Kelola akun pengguna satu per satu atau melalui impor CSV.</p>
        </div>
        <span class="date-chip"><?= $totalRows ?> akun</span>
      </header>

      <?php if ($flash): ?><div class="placement-card"><p><?= $flash ?></p></div><?php endif; ?>
      <?php if ($flashError): ?><div class="placement-card" style="border-color:#fecaca;background:#fef2f2;"><p style="color:#b91c1c"><?= htmlspecialchars($flashError) ?></p></div><?php endif; ?>

      <section class="panel" style="margin-bottom:14px;">
        <div class="panel-header">
          <h2>Tambah Akun Baru</h2>
          <button type="button" class="action-button" onclick="openModal('importModal')">Import CSV</button>
        </div>
        <form method="POST" class="panel-body account-create-form">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
          <input type="hidden" name="action" value="add_user">
          <div class="account-create-grid">
            <label class="admin-field"><span>Nama Lengkap <b class="required-mark" aria-hidden="true">*</b></span><input type="text" name="nama_lengkap" required></label>
            <label class="admin-field"><span>Username <b class="required-mark" aria-hidden="true">*</b></span><input type="text" name="username" required></label>
            <label class="admin-field"><span>Password <b class="required-mark" aria-hidden="true">*</b></span><input type="password" name="password" required></label>
            <label class="admin-field"><span>Role <b class="required-mark" aria-hidden="true">*</b></span>
              <select id="addRole" name="role" required><option value="siswa">Siswa</option><option value="pembimbing">Guru / Pembimbing</option></select>
            </label>
            <label class="admin-field">NIS / NIP<input type="text" name="nis_nip"></label>
            <label class="admin-field">Jurusan
              <select name="jurusan"><option value="">-</option><?php foreach ($jurusanList as $jurusanRow): ?><option value="<?= htmlspecialchars($jurusanRow['kode']) ?>"><?= htmlspecialchars($jurusanRow['kode']) ?> - <?= htmlspecialchars($jurusanRow['nama']) ?></option><?php endforeach; ?></select>
            </label>
            <label id="kelasField" class="admin-field">Kelas (khusus siswa)<input type="text" name="kelas" placeholder="Contoh: XII TKJ 1"></label>
          </div>
          <div class="account-create-actions">
            <button type="submit" class="admin-submit">Tambah Akun</button>
          </div>
        </form>
      </section>

      <section class="panel">
        <div class="panel-header"><h2>Daftar Akun</h2></div>
        <form method="GET" class="account-toolbar">
          <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari nama, username, NIS/NIP...">
          <select name="role"><option value="">Semua Role</option><option value="siswa" <?= $roleFilter === 'siswa' ? 'selected' : '' ?>>Siswa</option><option value="pembimbing" <?= $roleFilter === 'pembimbing' ? 'selected' : '' ?>>Guru / Pembimbing</option></select>
          <select name="jurusan"><option value="">Semua Jurusan</option><?php foreach ($jurusanList as $j): ?><option value="<?= htmlspecialchars($j['kode']) ?>" <?= $jurusanFilter === $j['kode'] ? 'selected' : '' ?>><?= htmlspecialchars($j['kode']) ?></option><?php endforeach; ?></select>
          <select name="status"><option value="">Semua Status</option><option value="aktif" <?= $statusFilter === 'aktif' ? 'selected' : '' ?>>Aktif</option><option value="nonaktif" <?= $statusFilter === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option></select>
          <select name="per_page"><option value="10" <?= $perPage === 10 ? 'selected' : '' ?>>10 baris</option><option value="25" <?= $perPage === 25 ? 'selected' : '' ?>>25 baris</option><option value="50" <?= $perPage === 50 ? 'selected' : '' ?>>50 baris</option></select>
          <button type="submit" class="admin-submit">Filter</button>
        </form>
        <div class="table-wrap">
          <table class="data-table">
            <thead><tr><th>Nama</th><th>Username</th><th>Password</th><th>Role</th><th>NIS / NIP</th><th>Jurusan / Kelas</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
              <?php if (!$users): ?>
                <tr><td colspan="8"><div class="empty-state">Tidak ada akun yang sesuai filter.</div></td></tr>
              <?php else: foreach ($users as $u): ?>
                <tr>
                  <td><strong><?= htmlspecialchars($u['nama_lengkap']) ?></strong></td>
                  <td><?= htmlspecialchars($u['username']) ?></td>
                  <td><span class="password-mask" title="Password disimpan terenkripsi">••••••••</span></td>
                  <td><?= $u['role'] === 'pembimbing' ? 'Guru / Pembimbing' : 'Siswa' ?></td>
                  <td><?= htmlspecialchars($u['nis_nip'] ?? '-') ?></td>
                  <td><?= htmlspecialchars($u['jurusan'] ?? '-') ?><?= $u['kelas'] ? ' / ' . htmlspecialchars($u['kelas']) : '' ?></td>
                  <td><span class="status <?= $u['is_active'] ? 'status-approved' : 'status-revision' ?>"><?= $u['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                  <td>
                    <div class="action-row">
                      <button type="button" class="action-icon edit" title="Edit data akun" aria-label="Edit data akun" onclick='openEditModal(<?= json_encode($u, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>&#9998;</button>
                      <button type="button" class="action-icon reset" title="Reset Password" aria-label="Reset Password" onclick="openConfirm('reset_password', <?= (int)$u['id'] ?>, 'Reset password akun ini? Password baru akan dibuat otomatis.')">&#8635;</button>
                      <button type="button" class="action-icon <?= $u['is_active'] ? 'danger' : 'success' ?>" title="<?= $u['is_active'] ? 'Nonaktifkan akun' : 'Aktifkan akun' ?>" aria-label="<?= $u['is_active'] ? 'Nonaktifkan akun' : 'Aktifkan akun' ?>" onclick="openConfirm('toggle_active', <?= (int)$u['id'] ?>, '<?= $u['is_active'] ? 'Nonaktifkan' : 'Aktifkan' ?> akun ini?')"><?= $u['is_active'] ? '&#8856;' : '&#10003;' ?></button>
                      <button type="button" class="action-icon danger" title="Hapus atau nonaktifkan akun" aria-label="Hapus atau nonaktifkan akun" onclick="openConfirm('delete_user', <?= (int)$u['id'] ?>, 'Hapus akun ini jika tidak digunakan pada data PKL. Jika masih digunakan, akun otomatis dinonaktifkan.')">&#128465;</button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
        <?php if ($totalPages > 1): ?>
          <div class="pagination">
            <?php for ($i=1; $i<=min($totalPages,10); $i++):
              $query = http_build_query(['search'=>$search,'role'=>$roleFilter,'jurusan'=>$jurusanFilter,'status'=>$statusFilter,'per_page'=>$perPage,'page'=>$i]);
            ?>
              <a class="<?= $i === $page ? 'active' : '' ?>" href="?<?= htmlspecialchars($query) ?>"><?= $i ?></a>
            <?php endfor; ?>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </main>
</div>

<div id="confirmModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="confirmTitle" hidden>
  <div class="modal-card">
    <h2 id="confirmTitle">Konfirmasi Aksi</h2>
    <p id="confirmMessage"></p>
    <form method="POST" id="confirmForm">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
      <input type="hidden" name="action" id="confirmAction">
      <input type="hidden" name="user_id" id="confirmUserId">
      <div class="modal-actions"><button type="button" class="action-button" onclick="closeModal('confirmModal')">Batal</button><button type="submit" class="admin-submit" id="confirmSubmit">Lanjutkan</button></div>
    </form>
  </div>
</div>

<div id="editModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="editTitle" hidden>
  <div class="modal-card modal-wide">
    <h2 id="editTitle">Edit Data Akun</h2>
    <form method="POST" class="admin-form">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
      <input type="hidden" name="action" value="edit_user">
      <input type="hidden" name="user_id" id="editId">
      <label class="admin-field"><span>Nama Lengkap <b class="required-mark" aria-hidden="true">*</b></span><input type="text" name="nama_lengkap" id="editNama" required></label>
      <label class="admin-field"><span>Username <b class="required-mark" aria-hidden="true">*</b></span><input type="text" name="username" id="editUsername" required></label>
      <label class="admin-field">NIS / NIP<input type="text" name="nis_nip" id="editNis"></label>
      <label class="admin-field"><span>Role <b class="required-mark" aria-hidden="true">*</b></span><select name="role" id="editRole"><option value="siswa">Siswa</option><option value="pembimbing">Guru / Pembimbing</option></select></label>
      <label class="admin-field">Jurusan<select name="jurusan" id="editJurusan"><option value="">-</option><?php foreach ($jurusanList as $j): ?><option value="<?= htmlspecialchars($j['kode']) ?>"><?= htmlspecialchars($j['kode']) ?></option><?php endforeach; ?></select></label>
      <label class="admin-field" id="editKelasField">Kelas<input type="text" name="kelas" id="editKelas"></label>
      <label class="admin-field" style="grid-column:1/-1">Password Baru
        <input type="password" name="password" minlength="8" placeholder="Kosongkan jika password tidak diubah">
      </label>
      <div class="modal-actions" style="grid-column:1/-1"><button type="button" class="action-button" onclick="closeModal('editModal')">Batal</button><button type="submit" class="admin-submit">Simpan Perubahan</button></div>
    </form>
  </div>
</div>

<div id="importModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="importTitle" hidden>
  <div class="modal-card import-modal-card">
    <div class="import-modal-header">
      <div>
        <h2 id="importTitle">Import Akun CSV</h2>
        <p class="import-description">Baris pertama wajib berisi header berikut:</p>
      </div>
      <button type="button" class="import-close" onclick="closeModal('importModal')" aria-label="Tutup">&times;</button>
    </div>
    <div class="import-header-badges">
      <code>nama_lengkap</code><code>username</code><code>password</code><code>role</code><code>nis_nip</code><code>jurusan</code><code>kelas</code>
    </div>
    <a class="template-link" href="?download_template=1">&#8681; Unduh Template CSV</a>
    <form id="accountImportForm" method="POST" enctype="multipart/form-data" class="import-form" onsubmit="return lockImportForm(this, event)">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
      <input type="hidden" name="action" value="import_csv">
      <label class="import-dropzone" for="accountCsvFile">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 19h16"/></svg>
        <strong>Pilih atau jatuhkan file CSV</strong>
        <span>Format .CSV (maks. 2 MB)</span>
        <input id="accountCsvFile" type="file" name="csv_file" accept=".csv,text/csv" required onchange="previewCsvFile(this,'accountCsvPreview')">
      </label>
      <div id="accountCsvMeta" class="import-file-meta" hidden>
        <div><strong id="accountCsvName"></strong><span id="accountCsvSize"></span></div>
        <button type="button" class="import-file-clear" onclick="clearCsvFile('accountCsvFile','accountCsvMeta','accountCsvPreview','accountCsvError')">Hapus</button>
      </div>
      <p id="accountCsvError" class="import-error" hidden></p>
      <div id="accountCsvPreview" class="import-preview" hidden></div>
      <div class="modal-actions"><button type="button" class="action-button import-cancel" onclick="closeModal('importModal')">Batal</button><button type="submit" class="admin-submit import-submit">Import Data</button></div>
    </form>
  </div>
</div>

<script>
function openModal(id) {
  const modal = document.getElementById(id);
  modal.hidden = false;
  modal.classList.add('open');
  document.body.style.overflow = 'hidden';
}
function closeModal(id) {
  const modal = document.getElementById(id);
  modal.classList.remove('open');
  modal.hidden = true;
  document.body.style.overflow = '';
}
function previewCsvFile(input, previewId) {
  const preview = document.getElementById(previewId);
  const modalId = previewId === 'accountCsvPreview' ? 'importModal' : previewId;
  const meta = document.getElementById(modalId === 'importModal' ? 'accountCsvMeta' : '');
  const error = document.getElementById(modalId === 'importModal' ? 'accountCsvError' : '');
  if (!input.files || !input.files[0]) { preview.hidden = true; preview.innerHTML = ''; if(meta)meta.hidden=true; if(error)error.hidden=true; return; }
  const file = input.files[0];
  if (!/\.csv$/i.test(file.name)) {
    preview.hidden = false;
    preview.innerHTML = '<div class="import-preview-error">File harus berformat CSV.</div>';
    if(meta)meta.hidden=true;
    if(error){error.textContent='File harus berformat .csv';error.hidden=false;}
    input.value = '';
    return;
  }
  if (file.size > 2 * 1024 * 1024) {
    preview.hidden = false;
    preview.innerHTML = '<div class="import-preview-error">Ukuran file maksimal 2 MB.</div>';
    if(meta)meta.hidden=true;
    if(error){error.textContent='Ukuran file maksimal 2 MB.';error.hidden=false;}
    input.value='';
    return;
  }
  if(error)error.hidden=true;
  if(meta){
    meta.hidden=false;
    document.getElementById('accountCsvName').textContent=file.name;
    document.getElementById('accountCsvSize').textContent=(file.size/1024).toFixed(1)+' KB';
  }
  const reader = new FileReader();
  reader.onload = function(event) {
    const text = event.target.result.replace(/^\uFEFF/, '');
    const firstLine = text.split(/\r?\n/)[0] || '';
    const separator = firstLine.includes(';') ? ';' : (firstLine.includes('\t') ? '\t' : ',');
    const parseRow = (line) => {
      const result = []; let value = ''; let quoted = false;
      for (let i = 0; i < line.length; i++) {
        const char = line[i];
        if (char === '"' && line[i + 1] === '"') { value += '"'; i++; }
        else if (char === '"') quoted = !quoted;
        else if (char === separator && !quoted) { result.push(value.trim()); value = ''; }
        else value += char;
      }
      result.push(value.trim());
      return result;
    };
    const lines = text.split(/\r?\n/).filter(line => line.trim());
    const headers = parseRow(lines.shift() || '');
    const rows = lines.slice(0, 5).map(parseRow);
    preview.hidden = false;
    preview.innerHTML = '<div class="import-preview-title"><strong>Preview data</strong><span>' + rows.length + ' baris ditampilkan</span></div>'
      + '<div class="import-preview-table"><table><thead><tr>' + headers.map(h => '<th>' + escapeImportHtml(h) + '</th>').join('') + '</tr></thead><tbody>'
      + rows.map(row => '<tr>' + headers.map((h, i) => '<td>' + escapeImportHtml(row[i] || '') + '</td>').join('') + '</tr>').join('')
      + '</tbody></table></div>';
  };
  reader.readAsText(file);
}
function escapeImportHtml(value) {
  const element = document.createElement('span');
  element.textContent = value;
  return element.innerHTML;
}
function clearCsvFile(inputId, metaId, previewId, errorId) {
  const input=document.getElementById(inputId),meta=document.getElementById(metaId),preview=document.getElementById(previewId),error=document.getElementById(errorId);
  input.value='';meta.hidden=true;preview.hidden=true;preview.innerHTML='';error.hidden=true;error.textContent='';
  input.dispatchEvent(new Event('change'));
}
function lockImportForm(form, event) {
  const file=form.querySelector('input[type="file"]');
  if(!file || !file.files.length){
    const error=form.querySelector('.import-error');
    if(error){error.textContent='Pilih file CSV terlebih dahulu.';error.hidden=false;}
    event.preventDefault();
    return false;
  }
  form.querySelectorAll('button').forEach(button=>button.disabled=true);
  const submit=form.querySelector('.import-submit');
  if(submit)submit.textContent='Mengimpor...';
  return true;
}
function openConfirm(action, id, message) {
  document.getElementById('confirmAction').value = action;
  document.getElementById('confirmUserId').value = id;
  document.getElementById('confirmMessage').textContent = message;
  document.getElementById('confirmSubmit').textContent = action === 'delete_user' ? 'Ya, Hapus' : 'Lanjutkan';
  openModal('confirmModal');
}
function openEditModal(user) {
  document.getElementById('editId').value = user.id;
  document.getElementById('editNama').value = user.nama_lengkap;
  document.getElementById('editUsername').value = user.username;
  document.getElementById('editNis').value = user.nis_nip || '';
  document.getElementById('editRole').value = user.role;
  document.getElementById('editJurusan').value = user.jurusan || '';
  document.getElementById('editKelas').value = user.kelas || '';
  toggleEditKelas();
  openModal('editModal');
}
function toggleEditKelas() {
  const pembimbing = document.getElementById('editRole').value === 'pembimbing';
  document.getElementById('editKelasField').style.display = pembimbing ? 'none' : 'grid';
  if (pembimbing) document.getElementById('editKelas').value = '';
}
document.getElementById('addRole').addEventListener('change', function () {
  document.getElementById('kelasField').style.display = this.value === 'pembimbing' ? 'none' : 'grid';
});
document.getElementById('editRole').addEventListener('change', toggleEditKelas);
document.querySelectorAll('.modal').forEach(modal => {
  modal.addEventListener('click', event => { if (event.target === modal) closeModal(modal.id); });
});
document.querySelectorAll('.import-dropzone').forEach(dropzone => {
  ['dragenter','dragover'].forEach(name => dropzone.addEventListener(name, event => {
    event.preventDefault(); dropzone.classList.add('dragover');
  }));
  ['dragleave','drop'].forEach(name => dropzone.addEventListener(name, event => {
    event.preventDefault(); dropzone.classList.remove('dragover');
  }));
  dropzone.addEventListener('drop', event => {
    const input = dropzone.querySelector('input[type="file"]');
    if (!event.dataTransfer.files.length) return;
    const transfer = new DataTransfer();
    transfer.items.add(event.dataTransfer.files[0]);
    input.files = transfer.files;
    input.dispatchEvent(new Event('change'));
  });
});
</script>
</body>
</html>

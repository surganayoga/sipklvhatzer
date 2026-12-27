<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['admin']);

$backupDir = __DIR__ . '/../uploads/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0775, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_backup') {
    verify_csrf();
    $tables = ['users', 'dudi', 'penempatan', 'jurnal_harian', 'kunjungan_monitoring', 'penilaian_pkl'];
    $dump = [];
    foreach ($tables as $t) {
        $dump[$t] = $pdo->query("SELECT * FROM {$t}")->fetchAll();
    }

    $filename = 'backup_sipkl_' . date('Ymd_His') . '.json';
    $fullPath = $backupDir . '/' . $filename;
    $payload = json_encode($dump, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    file_put_contents($fullPath, $payload);

    $ins = $pdo->prepare("INSERT INTO backup_logs (dibuat_oleh, nama_file, format_file, ukuran_bytes) VALUES (:uid, :fn, 'JSON', :sz)");
    $ins->execute([
        'uid' => (int) $_SESSION['user']['id'],
        'fn'  => $filename,
        'sz'  => strlen($payload),
    ]);
    $msg = "Backup berhasil dibuat: {$filename}";
    $msgType = 'success';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_backup') {
    verify_csrf();
    $backupId = (int) ($_POST['backup_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT nama_file FROM backup_logs WHERE id = :id");
    $stmt->execute(['id' => $backupId]);
    $backup = $stmt->fetch();

    if ($backup && is_string($backup['nama_file'])) {
        $filename = basename($backup['nama_file']);
        $fullPath = realpath($backupDir . '/' . $filename);
        $backupDirReal = realpath($backupDir);
        $backupDirPrefix = rtrim($backupDirReal ?: $backupDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if ($fullPath && $backupDirReal && strpos($fullPath, $backupDirPrefix) === 0) {
            @unlink($fullPath);
        }
        $pdo->prepare("DELETE FROM backup_logs WHERE id = :id")->execute(['id' => $backupId]);
        $msg = "Backup berhasil dihapus: {$filename}";
        $msgType = 'success';
    } else {
        $msg = 'Data backup tidak ditemukan.';
        $msgType = 'error';
    }
}

$logs = $pdo->query("
  SELECT b.*, u.nama_lengkap
  FROM backup_logs b
  JOIN users u ON u.id = b.dibuat_oleh
  ORDER BY b.created_at DESC
")->fetchAll();
$totalSize = (int) $pdo->query("SELECT COALESCE(SUM(ukuran_bytes), 0) FROM backup_logs")->fetchColumn();
$lastBackup = $logs[0]['created_at'] ?? null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Backup Data — Admin</title>
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css">
</head>
<body>
<div class="dashboard-shell admin-layout">
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>
  <main class="dashboard-main admin-main">
    <div class="dashboard-container admin-content">
      <header class="backup-page-header">
        <button class="mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Buka menu">&#9776;</button>
        <div class="backup-heading">
          <p>Administrasi Sistem</p>
          <h1>Backup Data SIPKL</h1>
          <span>Buat dan unduh arsip cadangan data akun, jurnal, DU/DI, serta penilaian PKL.</span>
        </div>
        <form method="POST" id="backupCreateForm" class="backup-create-form">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
          <input type="hidden" name="action" value="create_backup">
          <button type="submit" class="backup-create-button" id="backupCreateButton">
            <svg class="backup-button-icon" viewBox="0 0 24 24" aria-hidden="true"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/></svg>
            <span>Buat Backup Sekarang</span>
          </button>
        </form>
      </header>

      <?php if (!empty($msg)): ?>
        <div class="backup-alert <?= $msgType === 'error' ? 'error' : '' ?>" role="status"><?= htmlspecialchars($msg) ?></div>
      <?php endif; ?>

      <section class="backup-summary-grid" aria-label="Ringkasan backup">
        <article class="backup-summary-card">
          <div class="backup-summary-top"><span>Total Arsip</span><small>JSON</small></div>
          <strong><?= count($logs) ?></strong>
          <p>File tersimpan di server</p>
        </article>
        <article class="backup-summary-card">
          <div class="backup-summary-top"><span>Backup Terakhir</span><small class="backup-status-badge">Status</small></div>
          <strong class="backup-summary-date"><?= $lastBackup ? htmlspecialchars(date('d/m/Y H:i', strtotime($lastBackup))) : 'Belum ada arsip' ?></strong>
          <p><?= $lastBackup ? 'Sinkronisasi manual admin' : 'Belum pernah dibuat' ?></p>
        </article>
        <article class="backup-summary-card">
          <div class="backup-summary-top"><span>Format &amp; Lokasi</span><small><?= number_format($totalSize / 1024, 1) ?> KB</small></div>
          <strong class="backup-summary-format">JSON &bull; uploads/backups</strong>
          <p>Dapat diunduh langsung</p>
        </article>
      </section>

      <section class="panel backup-panel">
        <div class="panel-header backup-history-header">
          <div><h2>Riwayat Backup</h2><p class="panel-subtitle">Daftar arsip cadangan yang siap diunduh atau dihapus.</p></div>
          <span class="backup-file-count"><?= count($logs) ?> file</span>
        </div>
        <div class="table-wrap backup-table-wrap">
          <table class="data-table backup-table">
            <thead>
              <tr>
                <th>Nama File</th>
                <th>Dibuat Oleh</th>
                <th>Ukuran</th>
                <th>Waktu</th>
                <th class="backup-action-heading">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (!$logs): ?>
                <tr>
                  <td colspan="5">
                    <div class="empty-state empty-state-with-icon">
                      <span class="empty-icon"><svg viewBox="0 0 24 24"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/></svg></span>
                      <strong>Belum ada file backup</strong>
                      <p>Belum ada file <b>.json</b> tersimpan sebagai arsip SIPKL.</p>
                      <small>Klik <b>Buat Backup Sekarang</b> untuk menghasilkan arsip baru.</small>
                    </div>
                  </td>
                </tr>
              <?php else: ?>
                <?php foreach ($logs as $row): ?>
                  <tr>
                    <td><strong class="backup-filename" title="<?= htmlspecialchars($row['nama_file']) ?>"><?= htmlspecialchars($row['nama_file']) ?></strong></td>
                    <td><?= htmlspecialchars($row['nama_lengkap']) ?></td>
                    <td><?= number_format((int)$row['ukuran_bytes'] / 1024, 1) ?> KB</td>
                    <td><span class="backup-time"><?= htmlspecialchars(date('d/m/Y H:i', strtotime($row['created_at']))) ?></span></td>
                    <td>
                      <div class="backup-row-actions">
                        <a class="action-icon backup-download" title="Unduh <?= htmlspecialchars($row['nama_file']) ?>" aria-label="Unduh <?= htmlspecialchars($row['nama_file']) ?>" href="/sipklvhatzer/uploads/backups/<?= urlencode($row['nama_file']) ?>" download>
                          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5M4 19h16"/></svg>
                        </a>
                        <form method="POST" class="backup-delete-form" onsubmit="return confirm('Hapus arsip <?= htmlspecialchars(addslashes($row['nama_file'])) ?>?');">
                          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                          <input type="hidden" name="action" value="delete_backup">
                          <input type="hidden" name="backup_id" value="<?= (int)$row['id'] ?>">
                          <button type="submit" class="action-icon danger" title="Hapus backup" aria-label="Hapus <?= htmlspecialchars($row['nama_file']) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M7 7l1 13h8l1-13M10 11v5M14 11v5"/></svg></button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </section>

      <aside class="backup-security-callout" aria-label="Catatan keamanan">
        <strong>Catatan keamanan</strong>
        <p>Simpan salinan backup rutin di luar server, terutama sebelum pembaruan sistem atau pemeliharaan data.</p>
      </aside>
    </div>
  </main>
</div>
<script>
document.getElementById('backupCreateForm').addEventListener('submit', function () {
  const button = document.getElementById('backupCreateButton');
  button.disabled = true;
  button.classList.add('loading');
  button.querySelector('span').textContent = 'Sedang membuat backup...';
});
</script>
</body>
</html>
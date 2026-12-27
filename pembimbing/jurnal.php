<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['pembimbing']);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$uid = (int) $_SESSION['user']['id'];
$message = '';
$messageType = 'success';
$flash = $_SESSION['journal_validation_flash'] ?? null;
unset($_SESSION['journal_validation_flash']);
if (is_array($flash) && isset($flash['message'], $flash['type'])) {
    $message = $flash['message'];
    $messageType = $flash['type'];
}
$filterStatus = $_GET['status'] ?? '';
$search = $_GET['search'] ?? '';
if (!is_string($filterStatus) || !in_array($filterStatus, ['Menunggu','Revisi','Disetujui'], true)) $filterStatus = '';
if (!is_string($search)) $search = '';
$search = trim($search);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $journalIdValue = $_POST['journal_id'] ?? '0';
    $journalId = (int) (is_scalar($journalIdValue) ? $journalIdValue : '0');
    $status = $_POST['status_validasi'] ?? '';
    $catatan = $_POST['catatan_pembimbing'] ?? '';
    if (!is_string($status)) $status = '';
    if (!is_string($catatan)) $catatan = '';
    $catatan = trim($catatan);
    if (in_array($status, ['Disetujui', 'Revisi'], true)) {
        $pdo->beginTransaction();
        $lock = $pdo->prepare("
            SELECT j.status_validasi
            FROM jurnal_harian j
            JOIN penempatan p ON p.id = j.penempatan_id
            WHERE j.id = :id AND p.pembimbing_user_id = :uid
            FOR UPDATE
        ");
        $lock->execute(['id' => $journalId, 'uid' => $uid]);
        $currentStatus = $lock->fetchColumn();
        if (!in_array($currentStatus, ['Menunggu', 'Revisi'], true)) {
            $pdo->rollBack();
            $_SESSION['journal_validation_flash'] = [
                'type' => 'error',
                'message' => 'Jurnal tidak ditemukan atau statusnya sudah diproses.',
            ];
        } else {
            $stmt = $pdo->prepare("
                UPDATE jurnal_harian j
                JOIN penempatan p ON p.id = j.penempatan_id
                SET j.status_validasi = :status,
                    j.catatan_pembimbing = :catatan,
                    j.divalidasi_oleh = :uid,
                    j.divalidasi_at = NOW()
                WHERE j.id = :id AND p.pembimbing_user_id = :uid
                  AND j.status_validasi IN ('Menunggu', 'Revisi')
            ");
            $stmt->execute(['status' => $status, 'catatan' => $catatan, 'uid' => $uid, 'id' => $journalId]);
            $pdo->commit();
            $_SESSION['journal_validation_flash'] = [
                'type' => 'success',
                'message' => 'Status jurnal berhasil diperbarui.',
            ];
        }
    } else {
        $_SESSION['journal_validation_flash'] = [
            'type' => 'error',
            'message' => 'Pilih status validasi yang valid.',
        ];
    }
    $redirectQuery = http_build_query(array_filter([
        'status' => $filterStatus,
        'search' => $search,
    ], function ($value) { return $value !== ''; }));
    header('Location: /sipklvhatzer/pembimbing/jurnal.php' . ($redirectQuery ? '?' . $redirectQuery : ''), true, 303);
    exit;
}

$where = ["p.pembimbing_user_id = :uid"];
$params = ['uid' => $uid];
if ($filterStatus !== '') { $where[] = "j.status_validasi = :status"; $params['status'] = $filterStatus; }
if ($search !== '') { $where[] = "(u.nama_lengkap LIKE :search OR d.nama_perusahaan LIKE :search)"; $params['search'] = "%{$search}%"; }
$stmt = $pdo->prepare("
    SELECT j.*, u.nama_lengkap, d.nama_perusahaan
    FROM jurnal_harian j
    JOIN penempatan p ON p.id = j.penempatan_id
    JOIN users u ON u.id = j.siswa_user_id
    JOIN dudi d ON d.id = p.dudi_id
    WHERE " . implode(" AND ", $where) . "
    ORDER BY j.tanggal DESC, j.id DESC
");
$stmt->execute($params);
$jurnal = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Validasi Jurnal — SIPKL</title>
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css">
</head>
<body>
<div class="dashboard-shell">
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>
  <main class="dashboard-main">
    <div class="dashboard-container">
      <header class="page-header">
        <button class="mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Buka menu">&#9776;</button>
        <div class="page-header-copy"><small>Jurnal Siswa</small><h1>Validasi Jurnal Harian</h1><p>Periksa bukti, lokasi, dan uraian kegiatan siswa bimbingan.</p></div>
        <span class="date-chip"><?= date('d M Y') ?></span>
      </header>
      <?php if ($message): ?><div class="placement-card" <?= $messageType === 'error' ? 'style="border-color:#fecaca;background:#fef2f2;color:#b91c1c;"' : '' ?> role="status"><p><?= htmlspecialchars($message) ?></p></div><?php endif; ?>
      <section class="panel">
        <div class="panel-header"><h2>Daftar Jurnal</h2><span class="status status-pending"><?= count($jurnal) ?> entri</span></div>
        <div class="panel-body">
          <form method="GET" class="journal-filter-toolbar">
            <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari nama siswa atau DU/DI">
            <select name="status"><option value="">Semua Status</option><option <?= $filterStatus === 'Menunggu' ? 'selected' : '' ?>>Menunggu</option><option <?= $filterStatus === 'Revisi' ? 'selected' : '' ?>>Revisi</option><option <?= $filterStatus === 'Disetujui' ? 'selected' : '' ?>>Disetujui</option></select>
            <a class="action-button reset-filter" href="/sipklvhatzer/pembimbing/jurnal.php">Reset</a>
            <button type="submit" class="admin-submit">Filter</button>
          </form>
          <?php if (!$jurnal): ?>
            <div class="empty-state">Belum ada jurnal dari siswa bimbingan.</div>
          <?php else: ?>
            <?php foreach ($jurnal as $row): ?>
              <article class="quick-link" style="align-items:flex-start; margin-bottom:10px;">
                <span><?= htmlspecialchars(substr($row['nama_lengkap'], 0, 2)) ?></span>
                <div style="width:100%;">
                  <strong><?= htmlspecialchars($row['nama_lengkap']) ?> &middot; <?= htmlspecialchars(date('d/m/Y', strtotime($row['tanggal']))) ?></strong>
                  <small><?= htmlspecialchars($row['nama_perusahaan']) ?> &middot; <?= htmlspecialchars($row['status_hadir']) ?> &middot;
                    <span class="status <?= $row['status_validasi'] === 'Disetujui' ? 'status-approved' : ($row['status_validasi'] === 'Revisi' ? 'status-revisi' : 'status-pending') ?>"><?= htmlspecialchars($row['status_validasi']) ?></span>
                  </small>
                  <p style="margin:8px 0; font-size:12px;"><?= nl2br(htmlspecialchars($row['uraian_kegiatan'])) ?></p>
                  <?php if ($row['foto_path']): ?><a href="/sipklvhatzer/<?= htmlspecialchars($row['foto_path']) ?>" target="_blank" style="color:#1d4ed8;font-size:12px;">Lihat foto bukti</a><?php endif; ?>
                  <?php if ($row['status_validasi'] !== 'Disetujui'): ?>
                    <form method="POST" style="display:grid; grid-template-columns:minmax(120px,160px) 1fr auto; gap:8px; margin-top:10px;">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                      <input type="hidden" name="journal_id" value="<?= (int) $row['id'] ?>">
                      <select name="status_validasi" style="min-height:38px; border:1px solid #e2e8f0; border-radius:8px; padding:6px;">
                        <option value="Disetujui">Disetujui</option>
                        <option value="Revisi" <?= $row['status_validasi'] === 'Revisi' ? 'selected' : '' ?>>Revisi</option>
                      </select>
                      <input name="catatan_pembimbing" value="<?= htmlspecialchars($row['catatan_pembimbing'] ?? '') ?>" placeholder="Catatan pembimbing" style="min-height:38px; border:1px solid #e2e8f0; border-radius:8px; padding:6px 9px;">
                      <button type="submit" style="min-height:38px; border:0; border-radius:8px; padding:6px 12px; color:#fff; background:#1d4ed8; font-weight:800; cursor:pointer;">Simpan</button>
                    </form>
                  <?php elseif (!empty($row['divalidasi_at'])): ?>
                    <small class="block mt-2 text-slate-400">Disetujui <?= htmlspecialchars(date('d/m/Y H:i', strtotime($row['divalidasi_at']))) ?></small>
                  <?php endif; ?>
                </div>
              </article>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>
    </div>
  </main>
</div>
</body>
</html>

<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['siswa']);

$uid = (int) $_SESSION['user']['id'];
$stmt = $pdo->prepare("
  SELECT COUNT(*) total_jurnal,
    SUM(status_hadir = 'Hadir') hadir,
    SUM(status_validasi = 'Disetujui') disetujui,
    SUM(status_validasi = 'Revisi') revisi
  FROM jurnal_harian WHERE siswa_user_id = :uid
");
$stmt->execute(['uid' => $uid]);
$stats = $stmt->fetch();

$penStmt = $pdo->prepare("
  SELECT d.nama_perusahaan, d.alamat_perusahaan, d.bidang, p.periode, p.status
  FROM penempatan p JOIN dudi d ON d.id = p.dudi_id
  WHERE p.siswa_user_id = :uid LIMIT 1
");
$penStmt->execute(['uid' => $uid]);
$penempatan = $penStmt->fetch();

$journalStmt = $pdo->prepare("
  SELECT tanggal, status_hadir, uraian_kegiatan, status_validasi
  FROM jurnal_harian WHERE siswa_user_id = :uid
  ORDER BY tanggal DESC LIMIT 5
");
$journalStmt->execute(['uid' => $uid]);
$jurnal = $journalStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard Siswa — SIPKL</title>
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
          <small>Portal Siswa</small>
          <h1>Selamat datang, <?= htmlspecialchars($_SESSION['user']['nama_lengkap']) ?></h1>
          <p>Kelola absensi, jurnal kegiatan, dan hasil penilaian PKL.</p>
        </div>
        <span class="date-chip"><?= date('d M Y') ?></span>
      </header>

      <?php if ($penempatan): ?>
      <section class="placement-card">
        <small>Penempatan Aktif</small>
        <h2><?= htmlspecialchars($penempatan['nama_perusahaan']) ?></h2>
        <p><?= htmlspecialchars($penempatan['alamat_perusahaan']) ?> &bull; <?= htmlspecialchars($penempatan['periode']) ?></p>
      </section>
      <?php endif; ?>

      <section class="stat-grid" aria-label="Ringkasan jurnal">
        <article class="stat-card"><div class="stat-top"><p>Total Jurnal</p><span class="stat-icon">JR</span></div><strong><?= (int) $stats['total_jurnal'] ?></strong><em>Seluruh periode</em></article>
        <article class="stat-card success"><div class="stat-top"><p>Kehadiran</p><span class="stat-icon">HD</span></div><strong><?= (int) $stats['hadir'] ?></strong><em>Hari hadir</em></article>
        <article class="stat-card"><div class="stat-top"><p>Disetujui</p><span class="stat-icon">OK</span></div><strong><?= (int) $stats['disetujui'] ?></strong><em>Jurnal valid</em></article>
        <article class="stat-card warning"><div class="stat-top"><p>Perlu Revisi</p><span class="stat-icon">RV</span></div><strong><?= (int) $stats['revisi'] ?></strong><em>Segera diperbaiki</em></article>
      </section>

      <div class="content-grid">
        <section class="panel">
          <div class="panel-header"><h2>Jurnal Terbaru</h2><a href="/sipklvhatzer/siswa/jurnal.php">Buka jurnal</a></div>
          <div class="table-wrap">
            <table class="data-table">
              <thead><tr><th>Tanggal</th><th>Kegiatan</th><th>Kehadiran</th><th>Status</th></tr></thead>
              <tbody>
                <?php if (!$jurnal): ?>
                  <tr><td colspan="4"><div class="empty-state">Belum ada jurnal yang dibuat.</div></td></tr>
                <?php else: ?>
                  <?php foreach ($jurnal as $row): ?>
                    <tr>
                      <td><?= htmlspecialchars(date('d/m/Y', strtotime($row['tanggal']))) ?></td>
                      <td><?= htmlspecialchars(substr($row['uraian_kegiatan'], 0, 42)) ?><?= strlen($row['uraian_kegiatan']) > 42 ? '...' : '' ?></td>
                      <td><?= htmlspecialchars($row['status_hadir']) ?></td>
                      <td><span class="status status-<?= strtolower($row['status_validasi']) ?>"><?= htmlspecialchars($row['status_validasi']) ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              </tbody>
            </table>
          </div>
        </section>
        <aside class="panel">
          <div class="panel-header"><h2>Akses Cepat</h2></div>
          <div class="panel-body">
            <div class="quick-links">
              <a class="quick-link" href="/sipklvhatzer/siswa/jurnal.php"><span>JR</span><div><strong>Isi Jurnal</strong><small>Tambah absensi dan kegiatan</small></div></a>
              <a class="quick-link" href="/sipklvhatzer/siswa/penilaian.php"><span>NL</span><div><strong>Lihat Penilaian</strong><small>Cek hasil penilaian PKL</small></div></a>
            </div>
          </div>
        </aside>
      </div>
    </div>
  </main>
</div>
</body>
</html>

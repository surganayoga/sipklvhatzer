<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['admin']);

$stats = [
    'siswa' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'siswa' AND is_active = 1")->fetchColumn(),
    'pembimbing' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'pembimbing' AND is_active = 1")->fetchColumn(),
    'dudi' => (int) $pdo->query("SELECT COUNT(*) FROM dudi")->fetchColumn(),
    'penempatan' => (int) $pdo->query("SELECT COUNT(*) FROM penempatan WHERE status = 'Aktif'")->fetchColumn(),
];
$jurnal = $pdo->query("
    SELECT j.tanggal, j.status_hadir, j.status_validasi, u.nama_lengkap
    FROM jurnal_harian j
    JOIN users u ON u.id = j.siswa_user_id
    ORDER BY j.tanggal DESC, j.created_at DESC
    LIMIT 5
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard Admin — SIPKL VHATZER</title>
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
          <small>Dashboard Administrator</small>
          <h1>Selamat datang, <?= htmlspecialchars($_SESSION['user']['nama_lengkap']) ?></h1>
          <p>Pantau aktivitas PKL dan kelola data sekolah.</p>
        </div>
        <span class="date-chip"><?= date('d M Y') ?></span>
      </header>

      <section class="stat-grid" aria-label="Ringkasan sistem">
        <article class="stat-card accent-blue"><div class="stat-top"><p>Total Siswa</p><span class="stat-icon"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21c.7-4.2 3.1-6.5 7-6.5s6.3 2.3 7 6.5M16 5l2 2 4-4"/></svg></span></div><strong><?= $stats['siswa'] ?></strong><em>Akun aktif</em></article>
        <article class="stat-card accent-purple"><div class="stat-top"><p>Pembimbing</p><span class="stat-icon"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4.5 3.5-7 8-7s7.2 2.5 8 7"/></svg></span></div><strong><?= $stats['pembimbing'] ?></strong><em>Akun aktif</em></article>
        <article class="stat-card success accent-green"><div class="stat-top"><p>DU/DI</p><span class="stat-icon"><svg viewBox="0 0 24 24"><path d="M4 21V5h16v16M8 9h2M14 9h2M8 13h2M14 13h2M9 21v-4h6v4"/></svg></span></div><strong><?= $stats['dudi'] ?></strong><em>Mitra terdaftar</em></article>
        <article class="stat-card warning accent-yellow"><div class="stat-top"><p>Penempatan Aktif</p><span class="stat-icon"><svg viewBox="0 0 24 24"><path d="M12 3l9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 16l9 5 9-5"/></svg></span></div><strong><?= $stats['penempatan'] ?></strong><em>Periode berjalan</em></article>
      </section>

      <div class="content-grid">
        <section class="panel">
          <div class="panel-header"><h2>Jurnal Terbaru</h2><a href="/sipklvhatzer/admin/jurnal.php">Lihat semua jurnal</a></div>
          <div class="table-wrap">
            <table class="data-table">
              <thead><tr><th>Tanggal</th><th>Murid</th><th>Kehadiran</th><th>Validasi</th></tr></thead>
              <tbody>
                <?php if (!$jurnal): ?>
                  <tr><td colspan="4"><div class="empty-state empty-state-with-icon"><span class="empty-icon"><svg viewBox="0 0 24 24"><path d="M6 3h12a2 2 0 0 1 2 2v14H6a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3Z"/><path d="M6 3v16M9 8h8M9 12h8"/></svg></span><strong>Belum ada data jurnal</strong><p>Jurnal siswa akan tampil setelah absensi dibuat.</p><a href="/sipklvhatzer/admin/jurnal.php" class="empty-action">Lihat Data Jurnal</a></div></td></tr>
                <?php else: ?>
                  <?php foreach ($jurnal as $row): ?>
                    <tr>
                      <td><?= htmlspecialchars(date('d/m/Y', strtotime($row['tanggal']))) ?></td>
                      <td><strong><?= htmlspecialchars($row['nama_lengkap']) ?></strong></td>
                      <td><span class="status status-hadir"><?= htmlspecialchars($row['status_hadir']) ?></span></td>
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
              <a class="quick-link" href="/sipklvhatzer/admin/akun.php"><span><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21c.7-4.2 3.1-6.5 7-6.5s6.3 2.3 7 6.5"/></svg></span><div><strong>Manajemen Akun</strong><small>Kelola siswa dan pembimbing</small></div></a>
              <a class="quick-link" href="/sipklvhatzer/admin/master.php"><span><svg viewBox="0 0 24 24"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5"/></svg></span><div><strong>Data Master</strong><small>Jurusan, DU/DI, dan plotting</small></div></a>
              <a class="quick-link" href="/sipklvhatzer/admin/backup.php"><span><svg viewBox="0 0 24 24"><path d="M12 3v12M7 10l5 5 5-5M4 19h16"/></svg></span><div><strong>Backup Data</strong><small>Unduh dan kelola cadangan</small></div></a>
              <a class="quick-link" href="/sipklvhatzer/admin/profil.php"><span><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4.5 3.5-7 8-7s7.2 2.5 8 7"/></svg></span><div><strong>Profil Administrator</strong><small>Kelola identitas akun</small></div></a>
              <a class="quick-link" href="/sipklvhatzer/admin/jurnal.php"><span><svg viewBox="0 0 24 24"><path d="M6 3h12a2 2 0 0 1 2 2v14H6a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3Z"/></svg></span><div><strong>Data Jurnal</strong><small>Lihat seluruh jurnal siswa</small></div></a>
              <a class="quick-link" href="/sipklvhatzer/admin/monitoring.php"><span><svg viewBox="0 0 24 24"><path d="M4 21V5h16v16M8 9h2M14 9h2M8 13h2M14 13h2"/></svg></span><div><strong>Monitoring Pembimbing</strong><small>Lihat laporan kunjungan masuk</small></div></a>
            </div>
          </div>
        </aside>
      </div>
    </div>
  </main>
</div>
</body>
</html>

<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['pembimbing']);

$uid = (int) $_SESSION['user']['id'];
$statusFilter = $_GET['status'] ?? '';
$search = trim($_GET['search'] ?? '');
if (!in_array($statusFilter, ['Menunggu', 'Revisi', 'Disetujui'], true)) $statusFilter = '';

$studentsStmt = $pdo->prepare("SELECT COUNT(DISTINCT siswa_user_id) FROM penempatan WHERE pembimbing_user_id=:uid AND status='Aktif'");
$studentsStmt->execute(['uid'=>$uid]); $studentCount=(int)$studentsStmt->fetchColumn();

$waitingStmt=$pdo->prepare("SELECT COUNT(*) FROM jurnal_harian j JOIN penempatan p ON p.id=j.penempatan_id WHERE p.pembimbing_user_id=:uid AND j.status_validasi='Menunggu'");
$waitingStmt->execute(['uid'=>$uid]); $waitingCount=(int)$waitingStmt->fetchColumn();

$revisionStmt=$pdo->prepare("SELECT COUNT(*) FROM jurnal_harian j JOIN penempatan p ON p.id=j.penempatan_id WHERE p.pembimbing_user_id=:uid AND j.status_validasi='Revisi'");
$revisionStmt->execute(['uid'=>$uid]); $revisionCount=(int)$revisionStmt->fetchColumn();

$dudiStmt=$pdo->prepare("SELECT COUNT(DISTINCT p.dudi_id) FROM penempatan p WHERE p.pembimbing_user_id=:uid AND p.status='Aktif'");
$dudiStmt->execute(['uid'=>$uid]); $dudiCount=(int)$dudiStmt->fetchColumn();

$gradedStmt=$pdo->prepare("
    SELECT COUNT(DISTINCT p.siswa_user_id)
    FROM penempatan p
    JOIN penilaian_pkl n ON n.penempatan_id=p.id
    WHERE p.pembimbing_user_id=:uid AND p.status='Aktif'
");
$gradedStmt->execute(['uid'=>$uid]); $gradedCount=(int)$gradedStmt->fetchColumn();
$progress=$studentCount>0?(int)round(($gradedCount/$studentCount)*100):0;

$where=["p.pembimbing_user_id=:uid"];
$params=['uid'=>$uid];
if ($statusFilter !== '') { $where[]="j.status_validasi=:status"; $params['status']=$statusFilter; }
if ($search !== '') { $where[]="(u.nama_lengkap LIKE :search OR d.nama_perusahaan LIKE :search)"; $params['search']="%{$search}%"; }
$journalSql="
    SELECT j.id,j.tanggal,j.status_hadir,j.status_validasi,j.uraian_kegiatan,u.nama_lengkap,d.nama_perusahaan
    FROM jurnal_harian j
    JOIN penempatan p ON p.id=j.penempatan_id
    JOIN users u ON u.id=j.siswa_user_id
    JOIN dudi d ON d.id=p.dudi_id
    WHERE ".implode(" AND ",$where)."
    ORDER BY j.tanggal DESC,j.created_at DESC LIMIT 8
";
$journalStmt=$pdo->prepare($journalSql); $journalStmt->execute($params); $jurnal=$journalStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>Dashboard Pembimbing — SIPKL</title>
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css?v=20261226">
</head>
<body>
<div class="dashboard-shell">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<main class="dashboard-main"><div class="dashboard-container">
  <header class="page-header">
    <button class="mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Buka menu">&#9776;</button>
    <div class="page-header-copy"><small>Dashboard Pembimbing</small><h1>Selamat datang, <?=htmlspecialchars($_SESSION['user']['nama_lengkap'])?></h1><p>Validasi laporan siswa dan pantau perkembangan penilaian PKL.</p></div>
    <span class="date-chip"><?=date('d M Y')?></span>
  </header>

  <section class="stat-grid">
    <article class="stat-card accent-blue"><div class="stat-top"><p>Siswa Dibimbing</p><span class="stat-icon"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21c.7-4.2 3.1-6.5 7-6.5s6.3 2.3 7 6.5M16 5l2 2 4-4"/></svg></span></div><strong><?=$studentCount?></strong><em>Penempatan aktif</em></article>
    <article class="stat-card warning accent-yellow"><div class="stat-top"><p>Menunggu Validasi</p><span class="stat-icon"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span></div><strong><?=$waitingCount?></strong><em>Jurnal perlu dicek</em><span class="queue-badge"><?=$revisionCount?> jurnal revisi</span></article>
    <article class="stat-card success accent-green"><div class="stat-top"><p>DU/DI Dibimbing</p><span class="stat-icon"><svg viewBox="0 0 24 24"><path d="M4 21V5h16v16M8 9h2M14 9h2M8 13h2M14 13h2M9 21v-4h6v4"/></svg></span></div><strong><?=$dudiCount?></strong><em>Lokasi aktif</em></article>
    <article class="stat-card accent-purple"><div class="stat-top"><p>Progres Penilaian</p><span class="stat-icon"><svg viewBox="0 0 24 24"><path d="M4 3h16v18H4zM8 7h8M8 11h8M8 15h5"/></svg></span></div><strong><?=$gradedCount?>/<?=$studentCount?></strong><div class="progress-wrap"><div class="progress-track"><div class="progress-bar" style="width:<?=$progress?>%"></div></div><span class="progress-text"><?=$progress?>% siswa ternilai</span></div></article>
  </section>

  <div class="content-grid">
    <section class="panel">
      <div class="panel-header"><h2>Aktivitas Jurnal Siswa</h2><a href="/sipklvhatzer/pembimbing/jurnal.php">Lihat semua</a></div>
      <div class="panel-body" style="padding-bottom:10px">
        <form method="GET" class="journal-filter-toolbar">
          <input type="text" name="search" value="<?=htmlspecialchars($search)?>" placeholder="Cari nama siswa atau DU/DI">
          <select name="status"><option value="">Semua Status</option><option <?= $statusFilter==='Menunggu'?'selected':'' ?>>Menunggu</option><option <?= $statusFilter==='Revisi'?'selected':'' ?>>Revisi</option><option <?= $statusFilter==='Disetujui'?'selected':'' ?>>Disetujui</option></select>
          <a class="action-button reset-filter" href="/sipklvhatzer/pembimbing/dashboard.php">Reset</a>
          <button type="submit" class="admin-submit">Filter</button>
        </form>
      </div>
      <div class="table-wrap"><table class="data-table"><thead><tr><th>Tanggal</th><th>Siswa</th><th>DU/DI</th><th>Kegiatan</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
        <?php if(!$jurnal):?>
          <tr><td colspan="6"><div class="empty-state empty-state-with-icon"><span class="empty-icon"><svg viewBox="0 0 24 24"><path d="M6 3h12a2 2 0 0 1 2 2v14H6a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3Z"/><path d="M6 3v16M9 8h8M9 12h8"/></svg></span><strong>Belum ada jurnal siswa</strong><p>Belum ada penempatan aktif atau entri jurnal pada periode ini.</p><a class="empty-action" href="/sipklvhatzer/pembimbing/jurnal.php">Buka Validasi Jurnal</a></div></td></tr>
        <?php else: foreach($jurnal as $row):?>
          <tr><td><?=htmlspecialchars(date('d/m/Y',strtotime($row['tanggal'])))?></td><td><strong><?=htmlspecialchars($row['nama_lengkap'])?></strong></td><td><?=htmlspecialchars($row['nama_perusahaan'])?></td><td><?=htmlspecialchars(substr($row['uraian_kegiatan'],0,38))?><?=strlen($row['uraian_kegiatan'])>38?'...':''?></td><td><span class="status status-<?=strtolower($row['status_validasi'])?>"><?=htmlspecialchars($row['status_validasi'])?></span></td><td><div class="journal-actions"><a class="action-icon edit" title="Detail jurnal" href="/sipklvhatzer/pembimbing/jurnal.php?journal_id=<?=(int)$row['id']?>">&#128196;</a><?php if($row['status_validasi']!=='Disetujui'):?><a class="action-icon reset" title="Tinjau jurnal" href="/sipklvhatzer/pembimbing/jurnal.php?journal_id=<?=(int)$row['id']?>">&#10003;</a><?php endif;?></div></td></tr>
        <?php endforeach; endif;?>
      </tbody></table></div>
    </section>
    <aside class="panel">
      <div class="panel-header"><h2>Akses Cepat</h2></div>
      <div class="panel-body"><div class="quick-links">
        <a class="quick-link" href="/sipklvhatzer/pembimbing/jurnal.php"><span><svg viewBox="0 0 24 24"><path d="M6 3h12a2 2 0 0 1 2 2v14H6a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3Z"/><path d="M6 3v16M9 8h8M9 12h8"/></svg></span><div><strong>Validasi Jurnal</strong><small><?=$waitingCount?> menunggu validasi</small></div></a>
        <a class="quick-link" href="/sipklvhatzer/pembimbing/penilaian.php"><span><svg viewBox="0 0 24 24"><path d="M4 3h16v18H4zM8 7h8M8 11h8M8 15h5"/></svg></span><div><strong>Input Penilaian</strong><small><?=$gradedCount?>/<?=$studentCount?> siswa ternilai</small></div></a>
        <a class="quick-link" href="/sipklvhatzer/pembimbing/penilaian.php"><span><svg viewBox="0 0 24 24"><path d="M3 3h18v18H3zM7 16l3-3 3 2 4-5"/></svg></span><div><strong>Rekap Nilai</strong><small>Lihat hasil blanko siswa</small></div></a>
        <a class="quick-link" href="/sipklvhatzer/pembimbing/monitoring.php"><span><svg viewBox="0 0 24 24"><path d="M4 21V5h16v16M8 9h2M14 9h2M8 13h2M14 13h2"/></svg></span><div><strong>Monitoring DU/DI</strong><small>Catat kunjungan pembimbing</small></div></a>
      </div></div>
    </aside>
  </div>
</div></main>
</div>
</body>
</html>

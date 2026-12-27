<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['admin']);

$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';
$params = [];
$where = [];
if ($search !== '') {
    $where[] = "(u.nama_lengkap LIKE :search OR d.nama_perusahaan LIKE :search)";
    $params['search'] = "%{$search}%";
}
if (in_array($status, ['Menunggu', 'Disetujui', 'Revisi'], true)) {
    $where[] = "j.status_validasi = :status";
    $params['status'] = $status;
}
$sql = "
    SELECT j.id, j.tanggal, j.status_hadir, j.uraian_kegiatan, j.status_validasi,
           j.catatan_pembimbing, j.foto_path, u.nama_lengkap,
           d.nama_perusahaan
    FROM jurnal_harian j
    JOIN users u ON u.id = j.siswa_user_id
    JOIN penempatan p ON p.id = j.penempatan_id
    JOIN dudi d ON d.id = p.dudi_id
";
if ($where) $sql .= " WHERE " . implode(" AND ", $where);
$sql .= " ORDER BY j.tanggal DESC, j.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$journals = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Data Jurnal — Admin SIPKL</title>
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css?v=20261226">
</head>
<body>
<div class="dashboard-shell">
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>
  <main class="dashboard-main">
    <div class="dashboard-container">
      <header class="page-header">
        <button class="mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Buka menu">&#9776;</button>
        <div class="page-header-copy"><small>Operasional PKL</small><h1>Data Jurnal Siswa</h1><p>Pantau seluruh jurnal harian siswa dan hasil validasi pembimbing.</p></div>
      </header>

      <section class="panel">
        <div class="panel-header"><h2>Daftar Jurnal</h2></div>
        <form method="GET" class="account-toolbar journal-toolbar">
          <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Cari nama siswa atau DU/DI">
          <select name="status">
            <option value="">Semua Status</option>
            <?php foreach (['Menunggu','Disetujui','Revisi'] as $option): ?>
              <option <?= $status === $option ? 'selected' : '' ?>><?= $option ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="admin-submit">Filter</button>
        </form>
        <div class="table-wrap">
          <table class="data-table">
            <thead><tr><th>Tanggal</th><th>Siswa</th><th>DU/DI</th><th>Kehadiran</th><th>Kegiatan</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
              <?php if (!$journals): ?>
                <tr><td colspan="7"><div class="empty-state empty-state-with-icon"><span class="empty-icon"><svg viewBox="0 0 24 24"><path d="M6 3h12a2 2 0 0 1 2 2v14H6a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3Z"/><path d="M6 3v16M9 8h8M9 12h8"/></svg></span><strong>Belum ada data jurnal</strong><p>Jurnal siswa akan tampil setelah absensi dibuat.</p></div></td></tr>
              <?php else: foreach ($journals as $row): ?>
                <tr>
                  <td><?= htmlspecialchars(date('d/m/Y', strtotime($row['tanggal']))) ?></td>
                  <td><strong><?= htmlspecialchars($row['nama_lengkap']) ?></strong></td>
                  <td><?= htmlspecialchars($row['nama_perusahaan']) ?></td>
                  <td><?= htmlspecialchars($row['status_hadir']) ?></td>
                  <td><?= htmlspecialchars(substr($row['uraian_kegiatan'], 0, 55)) ?><?= strlen($row['uraian_kegiatan']) > 55 ? '...' : '' ?></td>
                  <td><span class="status status-<?= strtolower($row['status_validasi']) ?>"><?= htmlspecialchars($row['status_validasi']) ?></span></td>
                  <td><?php if (!empty($row['foto_path'])): ?><a class="action-icon edit" title="Lihat foto" href="/sipklvhatzer/<?= htmlspecialchars($row['foto_path']) ?>" target="_blank"><svg viewBox="0 0 24 24"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg></a><?php else: ?>-<?php endif; ?></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </main>
</div>
</body>
</html>

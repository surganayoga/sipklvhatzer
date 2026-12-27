<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['admin']);

$columns = $pdo->query("SHOW COLUMNS FROM kunjungan_monitoring")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('sent_status', $columns, true)) {
    $pdo->exec("ALTER TABLE kunjungan_monitoring ADD COLUMN sent_status ENUM('Draft','Dikirim','Diterima','Perlu Revisi') NOT NULL DEFAULT 'Draft' AFTER longitude");
}
if (!in_array('sent_at', $columns, true)) {
    $pdo->exec("ALTER TABLE kunjungan_monitoring ADD COLUMN sent_at DATETIME DEFAULT NULL AFTER sent_status");
}
if (!in_array('admin_note', $columns, true)) {
    $pdo->exec("ALTER TABLE kunjungan_monitoring ADD COLUMN admin_note TEXT DEFAULT NULL AFTER sent_at");
}
if (!in_array('admin_status_at', $columns, true)) {
    $pdo->exec("ALTER TABLE kunjungan_monitoring ADD COLUMN admin_status_at DATETIME DEFAULT NULL AFTER admin_note");
}

$flash = '';
$flashError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $status = $_POST['sent_status'] ?? '';
    $note = trim($_POST['admin_note'] ?? '');
    if ($status === 'Perlu Revisi' && $note === '') {
        $flashError = 'Alasan revisi wajib diisi.';
    } elseif (in_array($status, ['Diterima', 'Perlu Revisi'], true)) {
        $pdo->prepare("
            UPDATE kunjungan_monitoring
            SET sent_status=:status, admin_note=:note, admin_status_at=NOW()
            WHERE id=:id
        ")->execute(['status'=>$status, 'note'=>$note ?: null, 'id'=>$id]);
        $flash = 'Status laporan monitoring berhasil diperbarui.';
    } else {
        $flashError = 'Status laporan tidak valid.';
    }
}

$statusFilter = $_GET['status'] ?? '';
$search = trim($_GET['search'] ?? '');
$dudiFilter = (int) ($_GET['dudi_id'] ?? 0);
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');
$where = ["m.sent_status IN ('Dikirim','Diterima','Perlu Revisi')"];
$params = [];
if (in_array($statusFilter, ['Dikirim','Diterima','Perlu Revisi'], true)) {
    $where[] = "m.sent_status=:status";
    $params['status'] = $statusFilter;
}
if ($search !== '') {
    $where[] = "(u.nama_lengkap LIKE :search OR d.nama_perusahaan LIKE :search)";
    $params['search'] = "%{$search}%";
}
if ($dudiFilter > 0) {
    $where[] = "m.dudi_id = :dudi";
    $params['dudi'] = $dudiFilter;
}
if ($dateFrom !== '') {
    $where[] = "m.tanggal_kunjungan >= :date_from";
    $params['date_from'] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = "m.tanggal_kunjungan <= :date_to";
    $params['date_to'] = $dateTo;
}
$sql = "
    SELECT m.*, d.nama_perusahaan, u.nama_lengkap pembimbing_nama, u.nis_nip
    FROM kunjungan_monitoring m
    JOIN dudi d ON d.id=m.dudi_id
    JOIN users u ON u.id=m.pembimbing_user_id
    WHERE " . implode(" AND ", $where) . "
    ORDER BY COALESCE(m.sent_at,m.created_at) DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$reports = $stmt->fetchAll();

$sentCount = 0;
$revisionCount = 0;
foreach ($reports as $report) {
    if ($report['sent_status'] === 'Dikirim') $sentCount++;
    if ($report['sent_status'] === 'Perlu Revisi') $revisionCount++;
}
$dudiList = $pdo->query("SELECT id,nama_perusahaan FROM dudi ORDER BY nama_perusahaan")->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_monitoring_' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Tanggal','Pembimbing','NIP','DU_DI','Catatan','Latitude','Longitude','Status','Catatan_Admin'], ';', '"', '\\');
    foreach ($reports as $row) {
        fputcsv($output, [
            date('d/m/Y', strtotime($row['tanggal_kunjungan'])),
            $row['pembimbing_nama'],
            $row['nis_nip'] ?? '',
            $row['nama_perusahaan'],
            $row['catatan_monitoring'],
            $row['latitude'] ?? '',
            $row['longitude'] ?? '',
            $row['sent_status'],
            $row['admin_note'] ?? '',
        ], ';', '"', '\\');
    }
    fclose($output);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>Monitoring Pembimbing — Admin SIPKL</title>
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css?v=20261226">
</head>
<body>
<div class="dashboard-shell">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<main class="dashboard-main"><div class="dashboard-container">
  <header class="page-header">
    <button class="mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Buka menu">&#9776;</button>
    <div class="page-header-copy"><small>Operasional PKL</small><h1>Monitoring Pembimbing</h1><p>Terima dan tindak lanjuti laporan kunjungan yang dikirim pembimbing.</p></div>
  </header>

  <?php if($flash): ?><div class="placement-card"><p><?=htmlspecialchars($flash)?></p></div><?php endif; ?>
  <?php if($flashError): ?><div class="placement-card" style="border-color:#fecaca;background:#fef2f2"><p style="color:#b91c1c"><?=htmlspecialchars($flashError)?></p></div><?php endif; ?>

  <section class="panel">
    <div class="panel-header">
      <div class="report-header-title"><h2>Laporan Monitoring Masuk</h2><div class="queue-badge-row"><span class="status status-pending"><?=count($reports)?> laporan</span><span class="queue-badge"><?=$sentCount?> dikirim</span><span class="queue-badge revision"><?= $revisionCount ?> revisi</span></div></div>
      <div class="history-export"><button type="button" class="action-button" onclick="window.print()">Cetak/PDF</button><a class="action-button success" href="?<?=htmlspecialchars(http_build_query(array_filter(['search'=>$search,'status'=>$statusFilter,'dudi_id'=>$dudiFilter,'date_from'=>$dateFrom,'date_to'=>$dateTo,'export'=>'csv'])))?>">&#8681; Ekspor</a></div>
    </div>
    <form method="GET" class="monitoring-admin-filter">
      <div class="filter-row filter-row-top">
        <input type="text" name="search" value="<?=htmlspecialchars($search)?>" placeholder="Cari pembimbing atau DU/DI">
        <select name="dudi_id"><option value="">Semua DU/DI</option><?php foreach($dudiList as $d):?><option value="<?=(int)$d['id']?>" <?= $dudiFilter==(int)$d['id']?'selected':'' ?>><?=htmlspecialchars($d['nama_perusahaan'])?></option><?php endforeach;?></select>
        <select name="status"><option value="">Semua Status</option><?php foreach(['Dikirim','Diterima','Perlu Revisi'] as $option):?><option <?= $statusFilter==$option?'selected':'' ?>><?=$option?></option><?php endforeach;?></select>
      </div>
      <div class="filter-row filter-row-bottom">
        <label>Dari<input type="date" name="date_from" value="<?=htmlspecialchars($dateFrom)?>"></label>
        <label>Sampai<input type="date" name="date_to" value="<?=htmlspecialchars($dateTo)?>"></label>
        <div class="filter-actions"><a class="action-button reset-filter" href="?">Reset</a><button type="submit" class="admin-submit">Filter</button></div>
      </div>
    </form>
    <div class="table-wrap">
      <table class="data-table">
        <thead><tr><th>Tanggal</th><th>Pembimbing</th><th>DU/DI</th><th>Catatan</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody>
          <?php if(!$reports): ?>
            <tr><td colspan="6"><div class="empty-state empty-state-with-icon"><span class="empty-icon"><svg viewBox="0 0 24 24"><path d="M4 21V5h16v16M8 9h2M14 9h2M8 13h2M14 13h2"/></svg></span><strong>Belum ada laporan masuk</strong><p>Pastikan data tersedia di <a href="/sipklvhatzer/admin/jurnal.php" class="text-link">Data Jurnal</a> atau <a href="/sipklvhatzer/admin/master.php" class="text-link">Data Master</a>, lalu tunggu pembimbing menekan <b>Kirim ke Admin</b>.</p></div></td></tr>
          <?php else: foreach($reports as $row): ?>
            <tr>
              <td><?=htmlspecialchars(date('d/m/Y',strtotime($row['tanggal_kunjungan'])))?></td>
              <td><strong><?=htmlspecialchars($row['pembimbing_nama'])?></strong><br><small><?=htmlspecialchars($row['nis_nip']??'-')?></small></td>
              <td><?=htmlspecialchars($row['nama_perusahaan'])?></td>
              <td><?=nl2br(htmlspecialchars(substr($row['catatan_monitoring'],0,120)))?></td>
              <td><span class="status <?= $row['sent_status']==='Diterima'?'status-approved':($row['sent_status']==='Perlu Revisi'?'status-revision':'status-pending') ?>"><?=htmlspecialchars($row['sent_status'])?></span></td>
              <td>
                <div class="action-row">
                  <button type="button" class="action-icon edit" title="Detail laporan" onclick='openAdminMonitoringDetail(<?=json_encode($row,JSON_HEX_APOS|JSON_HEX_QUOT)?>)'>&#128196;</button>
                  <button type="button" class="action-icon success" title="Terima laporan" onclick='openAdminMonitoringReview(<?=json_encode($row,JSON_HEX_APOS|JSON_HEX_QUOT)?>,"Diterima")'>✓</button>
                  <button type="button" class="action-icon reset" title="Minta revisi" onclick='openAdminMonitoringReview(<?=json_encode($row,JSON_HEX_APOS|JSON_HEX_QUOT)?>,"Perlu Revisi")'>!</button>
                </div>
                <form method="POST" class="monitor-admin-action" style="display:none">
                  <input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>">
                  <input type="hidden" name="id" value="<?=(int)$row['id']?>">
                  <select name="sent_status" aria-label="Status laporan"><option value="Diterima" <?= $row['sent_status']==='Diterima'?'selected':'' ?>>Diterima</option><option value="Perlu Revisi" <?= $row['sent_status']==='Perlu Revisi'?'selected':'' ?>>Perlu Revisi</option></select>
                  <input type="text" name="admin_note" value="<?=htmlspecialchars($row['admin_note']??'')?>" placeholder="Catatan Admin">
                  <button type="submit" class="action-icon success" title="Simpan status">&#128190;</button>
                  <?php if($row['latitude']!==null&&$row['longitude']!==null):?><a class="action-icon edit" title="Lihat lokasi" target="_blank" href="https://maps.google.com/?q=<?=urlencode($row['latitude'].','.$row['longitude'])?>">&#128205;</a><?php endif;?>
                  <?php if($row['foto_path']):?><a class="action-icon edit" title="Lihat foto" target="_blank" href="/sipklvhatzer/<?=htmlspecialchars($row['foto_path'])?>">&#128247;</a><?php endif;?>
                </form>
              </td>
            </tr>
          <?php endforeach; endif;?>
        </tbody>
      </table>
    </div>
  </section>
</div></main></div>
<div id="adminMonitoringDetailModal" class="modal" hidden><div class="modal-card modal-wide"><h2>Detail Laporan Monitoring</h2><div id="adminMonitoringDetailContent"></div><div class="modal-actions"><button type="button" class="action-button" onclick="closeModal('adminMonitoringDetailModal')">Tutup</button></div></div></div>
<div id="adminMonitoringReviewModal" class="modal" hidden><div class="modal-card"><h2 id="reviewModalTitle">Tinjau Laporan</h2><form method="POST" id="adminReviewForm"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="id" id="reviewMonitoringId"><input type="hidden" name="sent_status" id="reviewMonitoringStatus"><label class="admin-field">Catatan Admin <span id="reviewReasonMark" class="required-mark">*</span><textarea name="admin_note" id="reviewMonitoringNote" required placeholder="Tulis alasan atau tindak lanjut..."></textarea></label><div class="modal-actions"><button type="button" class="action-button" onclick="closeModal('adminMonitoringReviewModal')">Batal</button><button type="submit" class="admin-submit" id="reviewSubmit">Simpan Status</button></div></form></div></div>
<script>
function openModal(id){const m=document.getElementById(id);m.hidden=false;m.classList.add('open');document.body.style.overflow='hidden'}
function closeModal(id){const m=document.getElementById(id);m.hidden=true;m.classList.remove('open');document.body.style.overflow=''}
function escapeAdminHtml(value){const el=document.createElement('span');el.textContent=value||'';return el.innerHTML}
function openAdminMonitoringDetail(row){
 let location=row.latitude&&row.longitude?'Lat '+escapeAdminHtml(row.latitude)+', Lng '+escapeAdminHtml(row.longitude):'-';
 let links=(row.latitude&&row.longitude?'<a class="text-link" target="_blank" href="https://maps.google.com/?q='+encodeURIComponent(row.latitude+','+row.longitude)+'">Buka Google Maps</a><br>':'')+(row.foto_path?'<a class="text-link" target="_blank" href="/sipklvhatzer/'+encodeURIComponent(row.foto_path)+'">Lihat Foto Bukti</a>':'');
 document.getElementById('adminMonitoringDetailContent').innerHTML='<div class="detail-grid"><div><strong>Tanggal</strong><p>'+escapeAdminHtml(row.tanggal_kunjungan)+'</p></div><div><strong>Pembimbing</strong><p>'+escapeAdminHtml(row.pembimbing_nama)+' ('+escapeAdminHtml(row.nis_nip||'-')+')</p></div><div><strong>DU/DI</strong><p>'+escapeAdminHtml(row.nama_perusahaan)+'</p></div><div><strong>Lokasi</strong><p>'+location+'</p></div><div style="grid-column:1/-1"><strong>Catatan Lengkap</strong><p>'+escapeAdminHtml(row.catatan_monitoring).replace(/\n/g,'<br>')+'</p></div><div style="grid-column:1/-1"><strong>Catatan Admin</strong><p>'+escapeAdminHtml(row.admin_note||'-')+'</p></div><div style="grid-column:1/-1">'+links+'</div></div>';
 openModal('adminMonitoringDetailModal');
}
function openAdminMonitoringReview(row,status){
 document.getElementById('reviewMonitoringId').value=row.id;
 document.getElementById('reviewMonitoringStatus').value=status;
 document.getElementById('reviewMonitoringNote').value=status==='Perlu Revisi'?(row.admin_note||''):'';
 document.getElementById('reviewModalTitle').textContent=status==='Diterima'?'Terima Laporan':'Minta Revisi';
 document.getElementById('reviewSubmit').textContent=status==='Diterima'?'Terima':'Simpan Revisi';
 document.getElementById('reviewReasonMark').style.display=status==='Perlu Revisi'?'inline':'none';
 document.getElementById('reviewMonitoringNote').required=status==='Perlu Revisi';
 openModal('adminMonitoringReviewModal');
}
</script>
</body>
</html>

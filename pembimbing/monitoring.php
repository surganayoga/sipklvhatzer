<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['pembimbing']);

$uid = (int) $_SESSION['user']['id'];
$flash = '';
$flashError = '';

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'add';

    if ($action === 'send_admin') {
        $id = (int) ($_POST['id'] ?? 0);
        $stmt = $pdo->prepare("
            UPDATE kunjungan_monitoring
            SET sent_status='Dikirim', sent_at=NOW(), admin_status_at=NULL, admin_note=NULL
            WHERE id=:id AND pembimbing_user_id=:uid
        ");
        $stmt->execute(['id'=>$id, 'uid'=>$uid]);
        $flash = $stmt->rowCount() > 0
            ? 'Laporan monitoring berhasil dikirim ke Admin.'
            : 'Laporan tidak ditemukan atau tidak dapat dikirim.';
    } elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM kunjungan_monitoring WHERE id=:id AND pembimbing_user_id=:uid")
            ->execute(['id'=>(int)$_POST['id'], 'uid'=>$uid]);
        $flash = 'Data kunjungan berhasil dihapus.';
    } else {
        $dudi = (int) ($_POST['dudi_id'] ?? 0);
        $tanggal = trim($_POST['tanggal_kunjungan'] ?? '');
        $catatan = trim($_POST['catatan_monitoring'] ?? '');
        $lat = ($_POST['latitude'] ?? '') !== '' ? (float)$_POST['latitude'] : null;
        $lng = ($_POST['longitude'] ?? '') !== '' ? (float)$_POST['longitude'] : null;
        $foto = null;

        if (!empty($_FILES['foto']['name'])) {
            if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
                $flashError = 'Foto bukti gagal diunggah.';
            } else {
                $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['foto']['tmp_name']);
                if (!isset($allowed[$mime])) {
                    $flashError = 'Format foto harus JPG, PNG, atau WEBP.';
                } elseif ($_FILES['foto']['size'] > 2 * 1024 * 1024) {
                    $flashError = 'Ukuran foto bukti maksimal 2 MB.';
                } else {
                    $dir = __DIR__ . '/../uploads/monitoring';
                    if (!is_dir($dir)) mkdir($dir, 0775, true);
                    $filename = 'monitoring_' . $uid . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
                    if (move_uploaded_file($_FILES['foto']['tmp_name'], $dir . '/' . $filename)) {
                        $foto = 'uploads/monitoring/' . $filename;
                    } else {
                        $flashError = 'Foto bukti gagal disimpan.';
                    }
                }
            }
        }

        $siswaIds = $_POST['siswa_ids'] ?? [];
        $studentNames = [];
        if (is_array($siswaIds) && $siswaIds) {
            $placeholders = implode(',', array_fill(0, count($siswaIds), '?'));
            $studentStmt = $pdo->prepare("SELECT nama_lengkap FROM users WHERE role='siswa' AND id IN ($placeholders)");
            $studentStmt->execute(array_map('intval', $siswaIds));
            $studentNames = $studentStmt->fetchAll(PDO::FETCH_COLUMN);
        }
        if ($studentNames) {
            $catatan = "Siswa PKL: " . implode(', ', $studentNames) . "\n" . $catatan;
        }

        if ($flashError === '' && (!$dudi || $tanggal === '' || $catatan === '')) {
            $flashError = 'DU/DI, tanggal kunjungan, dan catatan monitoring wajib diisi.';
        } elseif ($flashError === '') {
            if ($action === 'edit') {
                $existing = $pdo->prepare("SELECT foto_path FROM kunjungan_monitoring WHERE id=:id AND pembimbing_user_id=:uid");
                $existing->execute(['id'=>(int)$_POST['id'], 'uid'=>$uid]);
                $oldFoto = $existing->fetchColumn();
                if (!$foto) $foto = $oldFoto ?: null;
                $pdo->prepare("
                    UPDATE kunjungan_monitoring SET dudi_id=:dudi,tanggal_kunjungan=:tanggal,
                    catatan_monitoring=:catatan,foto_path=:foto,latitude=:lat,longitude=:lng
                    WHERE id=:id AND pembimbing_user_id=:uid
                ")->execute([
                    'dudi'=>$dudi,'tanggal'=>$tanggal,'catatan'=>$catatan,'foto'=>$foto,
                    'lat'=>$lat,'lng'=>$lng,'id'=>(int)$_POST['id'],'uid'=>$uid,
                ]);
                $flash = 'Data kunjungan berhasil diperbarui.';
            } else {
                $pdo->prepare("
                    INSERT INTO kunjungan_monitoring
                    (pembimbing_user_id,dudi_id,tanggal_kunjungan,catatan_monitoring,foto_path,latitude,longitude)
                    VALUES (:uid,:dudi,:tanggal,:catatan,:foto,:lat,:lng)
                ")->execute([
                    'uid'=>$uid,'dudi'=>$dudi,'tanggal'=>$tanggal,'catatan'=>$catatan,
                    'foto'=>$foto,'lat'=>$lat,'lng'=>$lng,
                ]);
                $flash = 'Data kunjungan monitoring berhasil disimpan.';
            }
        }
    }
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $where = ["m.pembimbing_user_id=:uid"];
    $params = ['uid'=>$uid];
    if ($_GET['dudi_id'] ?? '') { $where[]="m.dudi_id=:dudi"; $params['dudi']=(int)$_GET['dudi_id']; }
    if ($_GET['dari'] ?? '') { $where[]="m.tanggal_kunjungan>=:dari"; $params['dari']=$_GET['dari']; }
    if ($_GET['sampai'] ?? '') { $where[]="m.tanggal_kunjungan<=:sampai"; $params['sampai']=$_GET['sampai']; }
    $stmt=$pdo->prepare("SELECT m.*,d.nama_perusahaan FROM kunjungan_monitoring m JOIN dudi d ON d.id=m.dudi_id WHERE ".implode(" AND ",$where)." ORDER BY m.tanggal_kunjungan DESC");
    $stmt->execute($params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="rekap_monitoring_' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out=fopen('php://output','w');
    fputcsv($out,['Tanggal','DU/DI','Catatan','Latitude','Longitude','Status Kirim','Catatan Admin']);
    foreach($stmt->fetchAll() as $row){fputcsv($out,[date('d/m/Y',strtotime($row['tanggal_kunjungan'])),$row['nama_perusahaan'],$row['catatan_monitoring'],$row['latitude']??'', $row['longitude']??'', $row['sent_status']??'Draft',$row['admin_note']??'']);}
    fclose($out); exit;
}

$dudiStmt=$pdo->prepare("
    SELECT DISTINCT d.id,d.nama_perusahaan
    FROM penempatan p JOIN dudi d ON d.id=p.dudi_id
    WHERE p.pembimbing_user_id=:uid AND p.status='Aktif'
    ORDER BY d.nama_perusahaan
");
$dudiStmt->execute(['uid'=>$uid]); $dudiList=$dudiStmt->fetchAll();

$studentMap=[];
$studentStmt=$pdo->prepare("
    SELECT p.dudi_id,u.id,u.nama_lengkap,u.nis_nip,u.kelas
    FROM penempatan p JOIN users u ON u.id=p.siswa_user_id
    WHERE p.pembimbing_user_id=:uid AND p.status='Aktif'
    ORDER BY u.nama_lengkap
");
$studentStmt->execute(['uid'=>$uid]);
foreach($studentStmt->fetchAll() as $student){$studentMap[(int)$student['dudi_id']][]=$student;}

$dudiFilter=(int)($_GET['dudi_id']??0);
$dari=$_GET['dari']??'';$sampai=$_GET['sampai']??'';
$where=["m.pembimbing_user_id=:uid"];$params=['uid'=>$uid];
if($dudiFilter){$where[]="m.dudi_id=:dudi";$params['dudi']=$dudiFilter;}
if($dari){$where[]="m.tanggal_kunjungan>=:dari";$params['dari']=$dari;}
if($sampai){$where[]="m.tanggal_kunjungan<=:sampai";$params['sampai']=$sampai;}
$logStmt=$pdo->prepare("SELECT m.*,d.nama_perusahaan FROM kunjungan_monitoring m JOIN dudi d ON d.id=m.dudi_id WHERE ".implode(" AND ",$where)." ORDER BY m.tanggal_kunjungan DESC,m.created_at DESC");
$logStmt->execute($params);$logs=$logStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>Monitoring — SIPKL</title>
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css?v=20261226">
</head>
<body>
<div class="dashboard-shell">
<?php include __DIR__.'/../includes/sidebar.php'; ?>
<main class="dashboard-main"><div class="dashboard-container">
  <header class="page-header">
    <button class="mobile-menu" type="button" onclick="toggleSidebar()">&#9776;</button>
    <div class="page-header-copy"><small>Operasional Pembimbing</small><h1>Monitoring DU/DI</h1><p>Catat kunjungan, lokasi, foto bukti, dan siswa yang diawasi.</p></div>
    <span class="date-chip"><?=date('d M Y')?></span>
  </header>

  <?php if($flash): ?><div class="placement-card"><p><?=htmlspecialchars($flash)?></p></div><?php endif; ?>
  <?php if($flashError): ?><div class="placement-card" style="border-color:#fecaca;background:#fef2f2"><p style="color:#b91c1c"><?=htmlspecialchars($flashError)?></p></div><?php endif; ?>

  <section class="panel" style="margin-bottom:14px">
    <div class="panel-header"><h2>Tambah Kunjungan</h2></div>
    <form method="POST" enctype="multipart/form-data" class="monitoring-form">
      <input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>">
      <input type="hidden" name="action" value="add">
      <div class="monitoring-grid">
        <label class="admin-field">DU/DI <span class="required-mark">*</span>
          <select id="dudiSelect" name="dudi_id" required onchange="updateStudentList(this.value)">
            <option value="">Pilih DU/DI</option>
            <?php foreach($dudiList as $d): ?><option value="<?=(int)$d['id']?>"><?=htmlspecialchars($d['nama_perusahaan'])?></option><?php endforeach;?>
          </select>
        </label>
        <label class="admin-field">Tanggal Kunjungan <span class="required-mark">*</span><input type="date" name="tanggal_kunjungan" value="<?=date('Y-m-d')?>" required></label>
      </div>

      <div class="monitoring-content-grid">
        <label class="admin-field">Catatan Monitoring <span class="required-mark">*</span>
          <textarea name="catatan_monitoring" required placeholder="Ringkasan kunjungan dan hasil monitoring..."></textarea>
        </label>
        <div class="monitoring-side">
          <div class="student-monitor-list">
            <strong>Siswa PKL di DU/DI</strong>
            <div id="studentList" class="student-checklist"><span>Pilih DU/DI untuk menampilkan siswa.</span></div>
          </div>
        </div>
      </div>

      <div class="gps-photo-grid">
        <div class="gps-card">
          <div class="gps-card-head"><strong>Lokasi GPS</strong><span id="gpsStatus" class="gps-status">Belum diambil</span></div>
          <div id="gpsCoords" class="gps-coordinates">Koordinat belum tersedia</div>
          <div class="gps-actions">
            <button type="button" class="action-button gps-button" onclick="getMonitorLocation()">Ambil Lokasi GPS</button>
            <a id="mapPreview" class="action-button" href="#" target="_blank" style="display:none">Buka Peta</a>
          </div>
          <input type="hidden" name="latitude" id="mLat"><input type="hidden" name="longitude" id="mLng">
        </div>
        <div class="photo-upload-card">
          <strong>Foto Bukti</strong>
          <label class="photo-drop" for="monitorPhoto">
            <img id="monitorPhotoPreview" alt="Pratinjau foto bukti" style="display:none">
            <span id="monitorPhotoPlaceholder">Pilih foto JPG/PNG/WEBP<br>maks. 2 MB</span>
          </label>
          <input id="monitorPhoto" class="profile-file-input" type="file" name="foto" accept="image/jpeg,image/png,image/webp" onchange="previewMonitorPhoto(this)">
          <small id="photoStatus" class="profile-upload-help">Belum ada foto dipilih</small>
        </div>
      </div>

      <div class="monitoring-actions">
        <button type="submit" class="admin-submit">Simpan Kunjungan</button>
      </div>
    </form>
  </section>

  <section class="panel">
    <div class="panel-header"><h2>Riwayat Monitoring</h2>
      <div class="history-export"><button type="button" class="action-button" onclick="window.print()">Cetak/PDF</button><a class="action-button success" href="?<?=http_build_query(array_filter(['dudi_id'=>$dudiFilter,'dari'=>$dari,'sampai'=>$sampai,'export'=>'csv']))?>">Ekspor CSV</a></div>
    </div>
    <form method="GET" class="monitoring-filter">
      <select name="dudi_id"><option value="">Semua DU/DI</option><?php foreach($dudiList as $d):?><option value="<?=(int)$d['id']?>" <?= $dudiFilter==(int)$d['id']?'selected':'' ?>><?=htmlspecialchars($d['nama_perusahaan'])?></option><?php endforeach;?></select>
      <label>Dari<input type="date" name="dari" value="<?=htmlspecialchars($dari)?>"></label>
      <label>Sampai<input type="date" name="sampai" value="<?=htmlspecialchars($sampai)?>"></label>
      <a class="action-button reset-filter" href="?">Reset</a>
      <button type="submit" class="admin-submit">Filter</button>
    </form>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Tanggal</th><th>DU/DI</th><th>Catatan</th><th>Lokasi</th><th>Bukti</th><th>Status Kirim</th><th>Aksi</th></tr></thead><tbody>
      <?php if(!$logs): ?>
        <tr><td colspan="7"><div class="empty-state empty-state-with-icon"><span class="empty-icon"><svg viewBox="0 0 24 24"><path d="M4 21V5h16v16M8 9h2M14 9h2M8 13h2M14 13h2"/></svg></span><strong>Belum ada kunjungan</strong><p>Catat kunjungan pertama ke DU/DI. Format foto yang didukung: JPG, PNG, atau WEBP.</p></div></td></tr>
      <?php else: foreach($logs as $row): ?>
        <tr>
          <td><?=htmlspecialchars(date('d/m/Y',strtotime($row['tanggal_kunjungan'])))?></td>
          <td><strong><?=htmlspecialchars($row['nama_perusahaan'])?></strong></td>
          <td><?=nl2br(htmlspecialchars(substr($row['catatan_monitoring'],0,120)))?></td>
          <td><?php if($row['latitude']!==null&&$row['longitude']!==null):?><a class="text-link" target="_blank" href="https://maps.google.com/?q=<?=urlencode($row['latitude'].','.$row['longitude'])?>"><?=htmlspecialchars($row['latitude'])?>, <?=htmlspecialchars($row['longitude'])?></a><?php else:?>-<?php endif;?></td>
          <td><?php if($row['foto_path']):?><a class="action-icon edit" title="Lihat foto" href="/sipklvhatzer/<?=htmlspecialchars($row['foto_path'])?>" target="_blank">&#128247;</a><?php else:?>-<?php endif;?></td>
          <td><span class="status <?= $row['sent_status']==='Diterima'?'status-approved':($row['sent_status']==='Perlu Revisi'?'status-revision':'status-pending') ?>"><?=htmlspecialchars($row['sent_status']??'Draft')?></span></td>
          <td><div class="action-row"><button type="button" class="action-icon edit" title="Detail kunjungan" onclick='openMonitoringDetail(<?=json_encode($row,JSON_HEX_APOS|JSON_HEX_QUOT)?>)'>&#128196;</button><button type="button" class="action-icon reset" title="Edit kunjungan" onclick='openMonitoringEdit(<?=json_encode($row,JSON_HEX_APOS|JSON_HEX_QUOT)?>)'>&#9998;</button>
            <?php if (($row['sent_status'] ?? 'Draft') !== 'Diterima'): ?>
              <form method="POST" onsubmit="return confirm('Kirim laporan kunjungan ini ke Admin?')"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" value="send_admin"><input type="hidden" name="id" value="<?=(int)$row['id']?>"><button type="submit" class="action-icon success" title="Kirim ke Admin" aria-label="Kirim ke Admin">&#10148;</button></form>
            <?php endif; ?>
            <form method="POST" onsubmit="return confirm('Hapus kunjungan ini?')"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$row['id']?>"><button type="submit" class="action-icon danger" title="Hapus kunjungan">&#128465;</button></form></div></td>
        </tr>
      <?php endforeach; endif;?>
    </tbody></table></div>
  </section>
</div></main></div>

<div id="monitorDetailModal" class="modal" hidden><div class="modal-card modal-wide"><h2>Detail Kunjungan</h2><div id="monitorDetailContent"></div><div class="modal-actions"><button type="button" class="action-button" onclick="closeModal('monitorDetailModal')">Tutup</button></div></div></div>
<div id="monitorEditModal" class="modal" hidden><div class="modal-card modal-wide"><h2>Edit Kunjungan</h2><form method="POST" enctype="multipart/form-data" class="admin-form"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" value="edit"><input type="hidden" name="id" id="editMonitoringId"><label class="admin-field">DU/DI <span class="required-mark">*</span><select name="dudi_id" id="editMonitoringDudi" required><?php foreach($dudiList as $d):?><option value="<?=(int)$d['id']?>"><?=htmlspecialchars($d['nama_perusahaan'])?></option><?php endforeach;?></select></label><label class="admin-field">Tanggal <span class="required-mark">*</span><input type="date" name="tanggal_kunjungan" id="editMonitoringTanggal" required></label><label class="admin-field" style="grid-column:span 2">Catatan<textarea name="catatan_monitoring" id="editMonitoringCatatan" required></textarea></label><input type="hidden" name="latitude" id="editMonitoringLat"><input type="hidden" name="longitude" id="editMonitoringLng"><label class="admin-field" style="grid-column:1/-1">Ganti Foto Bukti (opsional)<input type="file" name="foto" accept="image/jpeg,image/png,image/webp"></label><div class="modal-actions" style="grid-column:1/-1"><button type="button" class="action-button" onclick="closeModal('monitorEditModal')">Batal</button><button type="submit" class="admin-submit">Simpan Perubahan</button></div></form></div></div>

<script>
const studentMap=<?=json_encode($studentMap,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE)?>;
function openModal(id){const m=document.getElementById(id);m.hidden=false;m.classList.add('open');document.body.style.overflow='hidden'}
function closeModal(id){const m=document.getElementById(id);m.hidden=true;m.classList.remove('open');document.body.style.overflow=''}
function updateStudentList(dudiId){
  const container=document.getElementById('studentList');
  const students=studentMap[dudiId]||[];
  container.innerHTML=students.length?students.map(s=>'<label class="student-check"><input type="checkbox" name="siswa_ids[]" value="'+s.id+'"><span><strong>'+escapeHtml(s.nama_lengkap)+'</strong><small>'+escapeHtml((s.nis_nip||'-')+' • '+(s.kelas||'-'))+'</small></span></label>').join(''):'<span>Belum ada siswa aktif di DU/DI ini.</span>';
}
function escapeHtml(value){const el=document.createElement('span');el.textContent=value||'';return el.innerHTML}
function getMonitorLocation(){
  const status=document.getElementById('gpsStatus'),coords=document.getElementById('gpsCoords'),button=document.querySelector('.gps-button');
  if(!navigator.geolocation){status.textContent='GPS tidak tersedia';status.className='gps-status error';coords.textContent='Browser tidak mendukung geolocation.';return}
  status.textContent='Mengambil lokasi...';status.className='gps-status loading';button.disabled=true;
  navigator.geolocation.getCurrentPosition(pos=>{
    const lat=pos.coords.latitude.toFixed(7),lng=pos.coords.longitude.toFixed(7),accuracy=Math.round(pos.coords.accuracy||0);
    document.getElementById('mLat').value=lat;document.getElementById('mLng').value=lng;
    status.textContent='Lokasi berhasil diambil';status.className='gps-status success';
    coords.innerHTML=lat+', '+lng+'<small>Akurasi ±'+accuracy+' meter</small>';
    const map=document.getElementById('mapPreview');map.href='https://maps.google.com/?q='+encodeURIComponent(lat+','+lng);map.style.display='inline-flex';
    button.disabled=false;
  },err=>{
    status.textContent=err.code===1?'Izin lokasi ditolak':'Lokasi tidak dapat diambil';
    status.className='gps-status error';coords.textContent=err.message||'Pastikan GPS aktif dan izin lokasi diberikan.';
    button.disabled=false;
  },{enableHighAccuracy:true,timeout:10000,maximumAge:30000});
}
function previewMonitorPhoto(input){
  const status=document.getElementById('photoStatus'),preview=document.getElementById('monitorPhotoPreview'),placeholder=document.getElementById('monitorPhotoPlaceholder');
  if(!input.files||!input.files[0])return;
  const file=input.files[0],allowed=['image/jpeg','image/png','image/webp'];
  if(!allowed.includes(file.type)){status.textContent='Format tidak didukung. Gunakan JPG, PNG, atau WEBP.';status.style.color='#b91c1c';input.value='';return}
  if(file.size>2*1024*1024){status.textContent='Ukuran foto melebihi 2 MB.';status.style.color='#b91c1c';input.value='';return}
  status.style.color='#64748b';status.textContent='Memproses foto...';
  const reader=new FileReader();
  reader.onload=e=>{
    const image=new Image();
    image.onload=()=>{
      const maxSize=1600,scale=Math.min(1,maxSize/Math.max(image.width,image.height));
      const canvas=document.createElement('canvas');
      canvas.width=Math.round(image.width*scale);canvas.height=Math.round(image.height*scale);
      canvas.getContext('2d').drawImage(image,0,0,canvas.width,canvas.height);
      const outputType=file.type==='image/png'?'image/jpeg':file.type;
      canvas.toBlob(blob=>{
        if(!blob){status.textContent='Foto tidak dapat diproses.';status.style.color='#b91c1c';return}
        try{
          const transfer=new DataTransfer();
          const compressed=new File([blob],file.name.replace(/\.[^.]+$/,'')+'.'+(outputType==='image/webp'?'webp':'jpg'),{type:outputType});
          transfer.items.add(compressed);input.files=transfer.files;
        }catch(e){}
        preview.src=URL.createObjectURL(blob);preview.style.display='block';placeholder.style.display='none';
        status.textContent=(compressedName(file.name)+' • '+(blob.size/1024/1024).toFixed(2)+' MB');
      },outputType,0.82);
    };
    image.src=e.target.result;
  };reader.readAsDataURL(file);
}
function compressedName(name){return name.replace(/\.[^.]+$/,'')+'_optimized.jpg'}
function openMonitoringDetail(row){document.getElementById('monitorDetailContent').innerHTML='<div class="detail-grid"><div><strong>Tanggal</strong><p>'+escapeHtml(row.tanggal_kunjungan)+'</p></div><div><strong>DU/DI</strong><p>'+escapeHtml(row.nama_perusahaan)+'</p></div><div style="grid-column:1/-1"><strong>Catatan</strong><p>'+escapeHtml(row.catatan_monitoring).replace(/\n/g,'<br>')+'</p></div><div style="grid-column:1/-1"><strong>Lokasi</strong><p>'+((row.latitude&&row.longitude)?escapeHtml(row.latitude+', '+row.longitude):'-')+'</p></div></div>';openModal('monitorDetailModal')}
function openMonitoringEdit(row){document.getElementById('editMonitoringId').value=row.id;document.getElementById('editMonitoringDudi').value=row.dudi_id;document.getElementById('editMonitoringTanggal').value=row.tanggal_kunjungan;document.getElementById('editMonitoringCatatan').value=row.catatan_monitoring;document.getElementById('editMonitoringLat').value=row.latitude||'';document.getElementById('editMonitoringLng').value=row.longitude||'';openModal('monitorEditModal')}
document.querySelectorAll('.modal').forEach(m=>m.addEventListener('click',e=>{if(e.target===m)closeModal(m.id)}));
</script>
</body>
</html>

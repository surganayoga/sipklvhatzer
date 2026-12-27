<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../includes/csv.php';
require_role(['admin']);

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

if (isset($_GET['download_template'])) {
    $type = $_GET['download_template'];
    header('Content-Type: text/csv; charset=utf-8');
    if ($type === 'plotting') {
        header('Content-Disposition: attachment; filename="template_import_plotting_pkl.csv"');
        echo "\xEF\xBB\xBF";
        $output = fopen('php://output', 'w');
        fputcsv($output, ['nis_siswa', 'nip_pembimbing', 'nama_perusahaan', 'periode', 'status'], ';', '"', '\\');
        fputcsv($output, ['24251001', 'NIP-198201', 'PT Telkom Akses Serpong', '2026/2027 - Semester 1', 'Aktif'], ';', '"', '\\');
    } else {
        header('Content-Disposition: attachment; filename="template_import_dudi.csv"');
        echo "\xEF\xBB\xBF";
        $output = fopen('php://output', 'w');
        fputcsv($output, ['nama_perusahaan', 'alamat_perusahaan', 'pembimbing_dudi', 'kontak'], ';', '"', '\\');
        fputcsv($output, ['PT Contoh Indonesia', 'Jl. Contoh No. 1, Serpong', 'Nama Pembimbing DU/DI', '081234567890'], ';', '"', '\\');
    }
    fclose($output);
    exit;
}

$tab = $_GET['tab'] ?? 'jurusan';
if (!in_array($tab, ['jurusan', 'dudi', 'plotting'], true)) $tab = 'jurusan';
$flash = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_jurusan') {
        $kode = strtoupper(trim($_POST['kode'] ?? ''));
        $nama = trim($_POST['nama'] ?? '');
        if ($kode === '' || $nama === '') {
            $flashError = 'Kode dan nama jurusan wajib diisi.';
        } else {
            try {
                $pdo->prepare("INSERT INTO jurusan (kode, nama) VALUES (:kode, :nama)")
                    ->execute(['kode' => $kode, 'nama' => $nama]);
                $flash = 'Jurusan berhasil ditambahkan.';
            } catch (PDOException $e) {
                $flashError = strpos($e->getMessage(), '1062') !== false ? 'Kode jurusan sudah digunakan.' : 'Gagal menyimpan jurusan.';
            }
        }
        $tab = 'jurusan';
    } elseif ($action === 'delete_jurusan') {
        $pdo->prepare("DELETE FROM jurusan WHERE id=:id")->execute(['id' => (int)$_POST['id']]);
        $flash = 'Jurusan berhasil dihapus.';
        $tab = 'jurusan';
    } elseif ($action === 'add_dudi') {
        $nama = trim($_POST['nama_perusahaan'] ?? '');
        $alamat = trim($_POST['alamat_perusahaan'] ?? '');
        $pembimbing = trim($_POST['pembimbing_dudi'] ?? '') ?: null;
        $kontak = trim($_POST['kontak'] ?? '') ?: null;
        if ($nama === '' || $alamat === '') {
            $flashError = 'Nama perusahaan dan alamat wajib diisi.';
        } else {
            $pdo->prepare("
                INSERT INTO dudi (nama_perusahaan, alamat_perusahaan, bidang, kontak, latitude, longitude)
                VALUES (:nama, :alamat, :pembimbing, :kontak, NULL, NULL)
            ")->execute(['nama'=>$nama,'alamat'=>$alamat,'pembimbing'=>$pembimbing,'kontak'=>$kontak]);
            $flash = 'DU/DI berhasil ditambahkan.';
        }
        $tab = 'dudi';
    } elseif ($action === 'edit_dudi') {
        $pdo->prepare("
            UPDATE dudi SET nama_perusahaan=:nama, alamat_perusahaan=:alamat,
            bidang=:pembimbing, kontak=:kontak WHERE id=:id
        ")->execute([
            'nama'=>trim($_POST['nama_perusahaan'] ?? ''),
            'alamat'=>trim($_POST['alamat_perusahaan'] ?? ''),
            'pembimbing'=>trim($_POST['pembimbing_dudi'] ?? '') ?: null,
            'kontak'=>trim($_POST['kontak'] ?? '') ?: null,
            'id'=>(int)$_POST['id'],
        ]);
        $flash = 'Data DU/DI berhasil diperbarui.';
        $tab = 'dudi';
    } elseif ($action === 'delete_dudi') {
        try {
            $pdo->prepare("DELETE FROM dudi WHERE id=:id")->execute(['id'=>(int)$_POST['id']]);
            $flash = 'DU/DI berhasil dihapus.';
        } catch (PDOException $e) {
            $flashError = 'DU/DI tidak dapat dihapus karena masih digunakan pada penempatan.';
        }
        $tab = 'dudi';
    } elseif ($action === 'import_dudi') {
        if (empty($_FILES['csv_file']['tmp_name']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            $flashError = 'Pilih file CSV DU/DI yang valid.';
        } else {
            $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
            rewind($handle);
            $sample = fread($handle, 4096);
            rewind($handle);
            $separator = csv_separator($sample);
            $header = csv_normalize_headers(fgetcsv($handle, 0, $separator));
            $required = ['nama_perusahaan','alamat_perusahaan','pembimbing_dudi','kontak'];
            if (array_diff($required, $header)) {
                $flashError = 'Header CSV wajib: nama_perusahaan, alamat_perusahaan, pembimbing_dudi, kontak.';
            } else {
                $inserted = 0;
                $skipped = 0;
                $stmt = $pdo->prepare("
                    INSERT INTO dudi (nama_perusahaan, alamat_perusahaan, bidang, kontak, latitude, longitude)
                    VALUES (:nama, :alamat, :pembimbing, :kontak, NULL, NULL)
                ");
                while (($row = fgetcsv($handle, 0, $separator)) !== false) {
                    if (implode('', $row) === '') continue;
                    if (count($row) !== count($header)) {
                        $skipped++;
                        continue;
                    }
                    $data = array_combine($header, $row);
                    $nama = trim($data['nama_perusahaan']);
                    $alamat = trim($data['alamat_perusahaan']);
                    if ($nama === '' || $alamat === '') { $skipped++; continue; }
                    try {
                        $stmt->execute([
                            'nama'=>$nama,'alamat'=>$alamat,
                            'pembimbing'=>trim($data['pembimbing_dudi']) ?: null,
                            'kontak'=>trim($data['kontak']) ?: null,
                        ]);
                        $inserted++;
                    } catch (PDOException $e) { $skipped++; }
                }
                $flash = "{$inserted} DU/DI berhasil diimpor. {$skipped} baris dilewati.";
            }
            fclose($handle);
        }
        $tab = 'dudi';
    } elseif ($action === 'add_plotting') {
        $pdo->prepare("
            INSERT INTO penempatan (siswa_user_id, pembimbing_user_id, dudi_id, periode, status)
            VALUES (:siswa,:pembimbing,:dudi,:periode,:status)
        ")->execute([
            'siswa'=>(int)$_POST['siswa_user_id'],
            'pembimbing'=>(int)$_POST['pembimbing_user_id'],
            'dudi'=>(int)$_POST['dudi_id'],
            'periode'=>trim($_POST['periode']),
            'status'=>$_POST['status'] ?? 'Aktif',
        ]);
        $flash = 'Plotting penempatan berhasil ditambahkan.';
        $tab = 'plotting';
    } elseif ($action === 'edit_plotting') {
        $pdo->prepare("
            UPDATE penempatan SET siswa_user_id=:siswa, pembimbing_user_id=:pembimbing,
            dudi_id=:dudi, periode=:periode, status=:status WHERE id=:id
        ")->execute([
            'siswa'=>(int)$_POST['siswa_user_id'],'pembimbing'=>(int)$_POST['pembimbing_user_id'],
            'dudi'=>(int)$_POST['dudi_id'],'periode'=>trim($_POST['periode']),
            'status'=>$_POST['status'],'id'=>(int)$_POST['id'],
        ]);
        $flash = 'Data plotting berhasil diperbarui.';
        $tab = 'plotting';
    } elseif ($action === 'update_plotting') {
        $pdo->prepare("UPDATE penempatan SET status=:status WHERE id=:id")
            ->execute(['status'=>$_POST['status'],'id'=>(int)$_POST['id']]);
        $flash = 'Status plotting berhasil diperbarui.';
        $tab = 'plotting';
    } elseif ($action === 'delete_plotting') {
        $pdo->prepare("DELETE FROM penempatan WHERE id=:id")->execute(['id'=>(int)$_POST['id']]);
        $flash = 'Plotting berhasil dihapus.';
        $tab = 'plotting';
    } elseif ($action === 'import_plotting') {
        if (empty($_FILES['csv_file']['tmp_name']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            $flashError = 'Pilih file CSV plotting yang valid.';
        } else {
            $handle = fopen($_FILES['csv_file']['tmp_name'], 'r');
            rewind($handle);
            $sample = fread($handle, 4096);
            rewind($handle);
            $separator = csv_separator($sample);
            $header = csv_normalize_headers(fgetcsv($handle, 0, $separator));
            $required = ['nis_siswa','nip_pembimbing','nama_perusahaan','periode','status'];
            if (array_diff($required, $header)) {
                $flashError = 'Header CSV plotting tidak sesuai template.';
            } else {
                $inserted=0; $skipped=0;
                $findSiswa=$pdo->prepare("SELECT id FROM users WHERE nis_nip=:nis AND role='siswa' LIMIT 1");
                $findPemb=$pdo->prepare("SELECT id FROM users WHERE nis_nip=:nip AND role='pembimbing' LIMIT 1");
                $findDudi=$pdo->prepare("SELECT id FROM dudi WHERE nama_perusahaan=:nama LIMIT 1");
                $stmt=$pdo->prepare("INSERT INTO penempatan (siswa_user_id,pembimbing_user_id,dudi_id,periode,status) VALUES (:siswa,:pembimbing,:dudi,:periode,:status)");
                while (($row=fgetcsv($handle, 0, $separator))!==false) {
                    if (implode('', $row)==='') continue;
                    if (count($row)!==count($header)) {$skipped++; continue;}
                    $d=array_combine($header,$row);
                    $findSiswa->execute(['nis'=>trim($d['nis_siswa'])]); $s=$findSiswa->fetchColumn();
                    $findPemb->execute(['nip'=>trim($d['nip_pembimbing'])]); $p=$findPemb->fetchColumn();
                    $findDudi->execute(['nama'=>trim($d['nama_perusahaan'])]); $di=$findDudi->fetchColumn();
                    $status=in_array(trim($d['status']),['Aktif','Pending','Selesai'],true)?trim($d['status']):'Pending';
                    if (!$s||!$p||!$di||trim($d['periode'])==='') {$skipped++; continue;}
                    $stmt->execute(['siswa'=>$s,'pembimbing'=>$p,'dudi'=>$di,'periode'=>trim($d['periode']), 'status'=>$status]);
                    $inserted++;
                }
                $flash="{$inserted} plotting berhasil diimpor. {$skipped} baris dilewati.";
            }
            fclose($handle);
        }
        $tab='plotting';
    }
}

$jurusan=$pdo->query("SELECT * FROM jurusan ORDER BY kode")->fetchAll();
$dudi=$pdo->query("SELECT * FROM dudi ORDER BY nama_perusahaan")->fetchAll();
$siswa=$pdo->query("SELECT id,nama_lengkap,nis_nip,jurusan,kelas FROM users WHERE role='siswa' AND is_active=1 ORDER BY nama_lengkap")->fetchAll();
$pembimbing=$pdo->query("SELECT id,nama_lengkap,nis_nip FROM users WHERE role='pembimbing' AND is_active=1 ORDER BY nama_lengkap")->fetchAll();
$plotting=$pdo->query("
    SELECT p.*, s.nama_lengkap siswa_nama, s.nis_nip, s.jurusan,
           g.nama_lengkap pembimbing_nama, d.nama_perusahaan
    FROM penempatan p
    JOIN users s ON s.id=p.siswa_user_id
    JOIN users g ON g.id=p.pembimbing_user_id
    JOIN dudi d ON d.id=p.dudi_id
    ORDER BY p.created_at DESC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Data Master — Admin SIPKL</title>
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css?v=20261226">
</head>
<body>
<div class="dashboard-shell">
<?php include __DIR__ . '/../includes/sidebar.php'; ?>
<main class="dashboard-main"><div class="dashboard-container">
  <header class="page-header">
    <button class="mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Buka menu">&#9776;</button>
    <div class="page-header-copy"><small>Administrasi</small><h1>Data Master & Plotting</h1><p>Kelola jurusan, DU/DI, dan penempatan siswa ke pembimbing.</p></div>
  </header>
  <nav class="admin-tools"><a class="admin-tool <?= $tab==='jurusan'?'active':'' ?>" href="?tab=jurusan">Jurusan</a><a class="admin-tool <?= $tab==='dudi'?'active':'' ?>" href="?tab=dudi">DU/DI</a><a class="admin-tool <?= $tab==='plotting'?'active':'' ?>" href="?tab=plotting">Plotting PKL</a></nav>
  <?php if($flash):?><div class="placement-card"><p><?=htmlspecialchars($flash)?></p></div><?php endif;?>
  <?php if($flashError):?><div class="placement-card" style="border-color:#fecaca;background:#fef2f2"><p style="color:#b91c1c"><?=htmlspecialchars($flashError)?></p></div><?php endif;?>

<?php if($tab==='jurusan'):?>
  <section class="panel" style="margin-bottom:14px"><div class="panel-header"><h2>Tambah Jurusan</h2></div>
    <form method="POST" class="panel-body admin-form"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" value="add_jurusan"><label class="admin-field">Kode<input name="kode" maxlength="10" required></label><label class="admin-field" style="grid-column:span 2">Nama Jurusan<input name="nama" required></label><button class="admin-submit" type="submit">Tambah Jurusan</button></form>
  </section>
  <section class="panel"><div class="panel-header"><h2>Daftar Jurusan</h2></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Kode</th><th>Nama Jurusan</th><th>Aksi</th></tr></thead><tbody><?php foreach($jurusan as $row):?><tr><td><strong><?=htmlspecialchars($row['kode'])?></strong></td><td><?=htmlspecialchars($row['nama'])?></td><td><button type="button" class="action-icon danger" title="Hapus jurusan" onclick="openMasterConfirm('delete_jurusan',<?= (int)$row['id'] ?>,'Hapus jurusan ini?')">&#128465;</button></td></tr><?php endforeach;?></tbody></table></div></section>
<?php elseif($tab==='dudi'):?>
  <section class="panel" style="margin-bottom:14px"><div class="panel-header"><h2>Tambah DU/DI atau Perusahaan</h2><button type="button" class="action-button" onclick="openModal('importDudiModal')">Import CSV</button></div>
    <form method="POST" class="panel-body admin-form"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" value="add_dudi"><label class="admin-field">Nama Perusahaan<input name="nama_perusahaan" required></label><label class="admin-field" style="grid-column:span 2">Alamat<textarea name="alamat_perusahaan" required></textarea></label><label class="admin-field">Pembimbing DU/DI<input name="pembimbing_dudi"></label><label class="admin-field">Kontak<input name="kontak"></label><button class="admin-submit" type="submit">Tambah DU/DI</button></form>
  </section>
  <section class="panel"><div class="panel-header"><h2>Daftar DU/DI</h2></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Nama Perusahaan</th><th>Alamat</th><th>Pembimbing DU/DI</th><th>Kontak</th><th>Aksi</th></tr></thead><tbody>
    <?php foreach($dudi as $row):?><tr><td><strong><?=htmlspecialchars($row['nama_perusahaan'])?></strong></td><td><?=htmlspecialchars($row['alamat_perusahaan'])?></td><td><?=htmlspecialchars($row['bidang']??'-')?></td><td><?=htmlspecialchars($row['kontak']??'-')?></td><td><div class="action-row"><button type="button" class="action-icon edit" title="Edit DU/DI" onclick='openDudiEdit(<?=json_encode($row,JSON_HEX_APOS|JSON_HEX_QUOT)?>)'>&#9998;</button><button type="button" class="action-icon danger" title="Hapus DU/DI" onclick="openMasterConfirm('delete_dudi',<?= (int)$row['id'] ?>,'Hapus DU/DI ini?')">&#128465;</button></div></td></tr><?php endforeach;?>
  </tbody></table></div></section>
<?php else:?>
  <section class="panel" style="margin-bottom:14px"><div class="panel-header"><h2>Tambah Plotting Penempatan</h2><button type="button" class="action-button" onclick="openModal('importPlottingModal')">Import CSV</button></div>
    <form method="POST" class="panel-body admin-form"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" value="add_plotting"><label class="admin-field">Siswa<select name="siswa_user_id" required><option value="">Pilih siswa</option><?php foreach($siswa as $r):?><option value="<?=(int)$r['id']?>"><?=htmlspecialchars($r['nama_lengkap'])?> — <?=htmlspecialchars(($r['nis_nip']??'-').' / '.($r['kelas']??'-'))?></option><?php endforeach;?></select></label><label class="admin-field">Guru Pembimbing<select name="pembimbing_user_id" required><option value="">Pilih pembimbing</option><?php foreach($pembimbing as $r):?><option value="<?=(int)$r['id']?>"><?=htmlspecialchars($r['nama_lengkap'])?></option><?php endforeach;?></select></label><label class="admin-field">DU/DI<select name="dudi_id" required><option value="">Pilih perusahaan</option><?php foreach($dudi as $r):?><option value="<?=(int)$r['id']?>"><?=htmlspecialchars($r['nama_perusahaan'])?></option><?php endforeach;?></select></label><label class="admin-field">Periode<input name="periode" required></label><label class="admin-field">Status<select name="status"><option>Aktif</option><option>Pending</option><option>Selesai</option></select></label><button class="admin-submit" type="submit">Tambah Plotting</button></form>
  </section>
  <section class="panel"><div class="panel-header"><h2>Daftar Plotting</h2></div><div class="table-wrap"><table class="data-table"><thead><tr><th>Siswa</th><th>Pembimbing</th><th>DU/DI</th><th>Periode</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
    <?php foreach($plotting as $row):?><tr><td><strong><?=htmlspecialchars($row['siswa_nama'])?></strong><br><small><?=htmlspecialchars(($row['nis_nip']??'-').' / '.($row['jurusan']??'-'))?></small></td><td><?=htmlspecialchars($row['pembimbing_nama'])?></td><td><?=htmlspecialchars($row['nama_perusahaan'])?></td><td><?=htmlspecialchars($row['periode'])?></td><td><form method="POST" class="status-save"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" value="update_plotting"><input type="hidden" name="id" value="<?=(int)$row['id']?>"><select name="status"><option <?= $row['status']=='Aktif'?'selected':'' ?>>Aktif</option><option <?= $row['status']=='Pending'?'selected':'' ?>>Pending</option><option <?= $row['status']=='Selesai'?'selected':'' ?>>Selesai</option></select><button type="submit" class="action-icon success" title="Simpan status" aria-label="Simpan status">&#128190;</button></form></td><td><div class="action-row"><button type="button" class="action-icon edit" title="Edit plotting" onclick='openPlottingEdit(<?=json_encode($row,JSON_HEX_APOS|JSON_HEX_QUOT)?>)'>&#9998;</button><button type="button" class="action-icon danger" title="Hapus plotting" onclick="openMasterConfirm('delete_plotting',<?=(int)$row['id']?>,'Hapus plotting ini?')">&#128465;</button></div></td></tr><?php endforeach;?>
  </tbody></table></div></section>
<?php endif;?>
</div></main></div>

<div id="masterConfirmModal" class="modal" hidden><div class="modal-card"><h2>Konfirmasi Aksi</h2><p id="masterConfirmMessage"></p><form method="POST"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" id="masterAction"><input type="hidden" name="id" id="masterId"><div class="modal-actions"><button type="button" class="action-button" onclick="closeModal('masterConfirmModal')">Batal</button><button type="submit" class="action-icon danger" title="Lanjutkan">&#128465;</button></div></form></div></div>
<div id="dudiEditModal" class="modal" hidden><div class="modal-card modal-wide"><h2>Edit DU/DI</h2><form method="POST" class="admin-form"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" value="edit_dudi"><input type="hidden" name="id" id="dudiEditId"><label class="admin-field">Nama Perusahaan<input name="nama_perusahaan" id="dudiEditNama" required></label><label class="admin-field" style="grid-column:span 2">Alamat<textarea name="alamat_perusahaan" id="dudiEditAlamat" required></textarea></label><label class="admin-field">Pembimbing DU/DI<input name="pembimbing_dudi" id="dudiEditPembimbing"></label><label class="admin-field">Kontak<input name="kontak" id="dudiEditKontak"></label><div class="modal-actions" style="grid-column:1/-1"><button type="button" class="action-button" onclick="closeModal('dudiEditModal')">Batal</button><button type="submit" class="admin-submit">Simpan</button></div></form></div></div>
<div id="plottingEditModal" class="modal" hidden><div class="modal-card modal-wide"><h2>Edit Plotting PKL</h2><form method="POST" class="admin-form"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" value="edit_plotting"><input type="hidden" name="id" id="plottingEditId"><label class="admin-field">Siswa<select name="siswa_user_id" id="plottingEditSiswa" required><?php foreach($siswa as $r):?><option value="<?=(int)$r['id']?>"><?=htmlspecialchars($r['nama_lengkap'])?></option><?php endforeach;?></select></label><label class="admin-field">Guru Pembimbing<select name="pembimbing_user_id" id="plottingEditPembimbing" required><?php foreach($pembimbing as $r):?><option value="<?=(int)$r['id']?>"><?=htmlspecialchars($r['nama_lengkap'])?></option><?php endforeach;?></select></label><label class="admin-field">DU/DI<select name="dudi_id" id="plottingEditDudi" required><?php foreach($dudi as $r):?><option value="<?=(int)$r['id']?>"><?=htmlspecialchars($r['nama_perusahaan'])?></option><?php endforeach;?></select></label><label class="admin-field">Periode<input name="periode" id="plottingEditPeriode" required></label><label class="admin-field">Status<select name="status" id="plottingEditStatus"><option>Aktif</option><option>Pending</option><option>Selesai</option></select></label><div class="modal-actions" style="grid-column:1/-1"><button type="button" class="action-button" onclick="closeModal('plottingEditModal')">Batal</button><button type="submit" class="admin-submit">Simpan</button></div></form></div></div>
<div id="importDudiModal" class="modal" hidden><div class="modal-card import-modal-card"><div class="import-modal-header"><div><h2>Import DU/DI CSV</h2><p class="import-description">Baris pertama wajib berisi header berikut:</p></div><button type="button" class="import-close" onclick="closeModal('importDudiModal')">&times;</button></div><div class="import-header-badges"><code>nama_perusahaan</code><code>alamat_perusahaan</code><code>pembimbing_dudi</code><code>kontak</code></div><a class="template-link" href="?tab=dudi&download_template=dudi">&#8681; Unduh Template</a><form method="POST" enctype="multipart/form-data" class="import-form" onsubmit="return lockImportForm(this,event)"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" value="import_dudi"><label class="import-dropzone" for="dudiCsvFile"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 19h16"/></svg><strong>Pilih atau jatuhkan file CSV</strong><span>Format .CSV (maks. 2 MB)</span><input id="dudiCsvFile" type="file" name="csv_file" accept=".csv,text/csv" required onchange="previewCsvFile(this,'dudiCsvPreview')"></label><div id="dudiCsvMeta" class="import-file-meta" hidden><div><strong id="dudiCsvName"></strong><span id="dudiCsvSize"></span></div><button type="button" class="import-file-clear" onclick="clearCsvFile('dudiCsvFile','dudiCsvMeta','dudiCsvPreview','dudiCsvError')">Hapus</button></div><p id="dudiCsvError" class="import-error" hidden></p><div id="dudiCsvPreview" class="import-preview" hidden></div><div class="modal-actions"><button type="button" class="action-button import-cancel" onclick="closeModal('importDudiModal')">Batal</button><button type="submit" class="admin-submit import-submit">Import</button></div></form></div></div>
<div id="importPlottingModal" class="modal" hidden><div class="modal-card import-modal-card"><div class="import-modal-header"><div><h2>Import Plotting CSV</h2><p class="import-description">Baris pertama wajib berisi header berikut:</p></div><button type="button" class="import-close" onclick="closeModal('importPlottingModal')">&times;</button></div><div class="import-header-badges"><code>nis_siswa</code><code>nip_pembimbing</code><code>nama_perusahaan</code><code>periode</code><code>status</code></div><a class="template-link" href="?tab=plotting&download_template=plotting">&#8681; Unduh Template</a><form method="POST" enctype="multipart/form-data" class="import-form" onsubmit="return lockImportForm(this,event)"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><input type="hidden" name="action" value="import_plotting"><label class="import-dropzone" for="plottingCsvFile"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 19h16"/></svg><strong>Pilih atau jatuhkan file CSV</strong><span>Format .CSV (maks. 2 MB)</span><input id="plottingCsvFile" type="file" name="csv_file" accept=".csv,text/csv" required onchange="previewCsvFile(this,'plottingCsvPreview')"></label><div id="plottingCsvMeta" class="import-file-meta" hidden><div><strong id="plottingCsvName"></strong><span id="plottingCsvSize"></span></div><button type="button" class="import-file-clear" onclick="clearCsvFile('plottingCsvFile','plottingCsvMeta','plottingCsvPreview','plottingCsvError')">Hapus</button></div><p id="plottingCsvError" class="import-error" hidden></p><div id="plottingCsvPreview" class="import-preview" hidden></div><div class="modal-actions"><button type="button" class="action-button import-cancel" onclick="closeModal('importPlottingModal')">Batal</button><button type="submit" class="admin-submit import-submit">Import</button></div></form></div></div>

<script>
function openModal(id){const m=document.getElementById(id);m.hidden=false;m.classList.add('open');document.body.style.overflow='hidden'}
function closeModal(id){const m=document.getElementById(id);m.hidden=true;m.classList.remove('open');document.body.style.overflow=''}
function previewCsvFile(input,previewId){
 const preview=document.getElementById(previewId);const prefix=previewId==='dudiCsvPreview'?'dudi':(previewId==='plottingCsvPreview'?'plotting':'');const meta=prefix?document.getElementById(prefix+'CsvMeta'):null;const nameEl=prefix?document.getElementById(prefix+'CsvName'):null;const sizeEl=prefix?document.getElementById(prefix+'CsvSize'):null;const error=prefix?document.getElementById(prefix+'CsvError'):null;
 if(!input.files||!input.files[0]){preview.hidden=true;preview.innerHTML='';if(meta)meta.hidden=true;if(error)error.hidden=true;return}
 const file=input.files[0];if(!/\.csv$/i.test(file.name)){preview.hidden=false;preview.innerHTML='<div class="import-preview-error">File harus berformat CSV.</div>';if(meta)meta.hidden=true;if(error){error.textContent='File harus berformat .csv';error.hidden=false}input.value='';return}
 if(file.size>2*1024*1024){preview.hidden=false;preview.innerHTML='<div class="import-preview-error">Ukuran file maksimal 2 MB.</div>';if(meta)meta.hidden=true;if(error){error.textContent='Ukuran file maksimal 2 MB.';error.hidden=false}input.value='';return}
 if(error)error.hidden=true;if(meta){meta.hidden=false;if(nameEl)nameEl.textContent=file.name;if(sizeEl)sizeEl.textContent=(file.size/1024).toFixed(1)+' KB'}
 const reader=new FileReader();reader.onload=e=>{
  const text=e.target.result.replace(/^\uFEFF/,''),first=text.split(/\r?\n/)[0]||'',sep=first.includes(';')?';':(first.includes('\t')?'\t':',');
  const parse=line=>{const r=[];let v='',q=false;for(let i=0;i<line.length;i++){const c=line[i];if(c==='\"'&&line[i+1]==='\"'){v+='\"';i++}else if(c==='\"')q=!q;else if(c===sep&&!q){r.push(v.trim());v=''}else v+=c}r.push(v.trim());return r};
  const lines=text.split(/\r?\n/).filter(l=>l.trim()),headers=parse(lines.shift()||''),rows=lines.slice(0,5).map(parse);
  preview.hidden=false;preview.innerHTML='<div class="import-preview-title"><strong>Preview data</strong><span>'+rows.length+' baris ditampilkan</span></div><div class="import-preview-table"><table><thead><tr>'+headers.map(h=>'<th>'+escapeImportHtml(h)+'</th>').join('')+'</tr></thead><tbody>'+rows.map(row=>'<tr>'+headers.map((h,i)=>'<td>'+escapeImportHtml(row[i]||'')+'</td>').join('')+'</tr>').join('')+'</tbody></table></div>';
 };reader.readAsText(file);
}
function escapeImportHtml(value){const el=document.createElement('span');el.textContent=value||'';return el.innerHTML}
function clearCsvFile(inputId,metaId,previewId,errorId){const input=document.getElementById(inputId),meta=document.getElementById(metaId),preview=document.getElementById(previewId),error=document.getElementById(errorId);input.value='';meta.hidden=true;preview.hidden=true;preview.innerHTML='';error.hidden=true;error.textContent=''}
function lockImportForm(form,event){const file=form.querySelector('input[type="file"]');if(!file||!file.files.length){const error=form.querySelector('.import-error');if(error){error.textContent='Pilih file CSV terlebih dahulu.';error.hidden=false}event.preventDefault();return false}form.querySelectorAll('button').forEach(button=>button.disabled=true);const submit=form.querySelector('.import-submit');if(submit)submit.textContent='Mengimpor...';return true}
function openMasterConfirm(action,id,message){document.getElementById('masterAction').value=action;document.getElementById('masterId').value=id;document.getElementById('masterConfirmMessage').textContent=message;openModal('masterConfirmModal')}
function openDudiEdit(row){document.getElementById('dudiEditId').value=row.id;document.getElementById('dudiEditNama').value=row.nama_perusahaan;document.getElementById('dudiEditAlamat').value=row.alamat_perusahaan;document.getElementById('dudiEditPembimbing').value=row.bidang||'';document.getElementById('dudiEditKontak').value=row.kontak||'';openModal('dudiEditModal')}
function openPlottingEdit(row){document.getElementById('plottingEditId').value=row.id;document.getElementById('plottingEditSiswa').value=row.siswa_user_id;document.getElementById('plottingEditPembimbing').value=row.pembimbing_user_id;document.getElementById('plottingEditDudi').value=row.dudi_id;document.getElementById('plottingEditPeriode').value=row.periode;document.getElementById('plottingEditStatus').value=row.status;openModal('plottingEditModal')}
document.querySelectorAll('.modal').forEach(m=>m.addEventListener('click',e=>{if(e.target===m)closeModal(m.id)}));
document.querySelectorAll('.import-dropzone').forEach(dropzone=>{
 ['dragenter','dragover'].forEach(name=>dropzone.addEventListener(name,e=>{e.preventDefault();dropzone.classList.add('dragover')}));
 ['dragleave','drop'].forEach(name=>dropzone.addEventListener(name,e=>{e.preventDefault();dropzone.classList.remove('dragover')}));
 dropzone.addEventListener('drop',e=>{
  if(!e.dataTransfer.files.length)return;
  const input=dropzone.querySelector('input[type="file"]'),transfer=new DataTransfer();
  transfer.items.add(e.dataTransfer.files[0]);input.files=transfer.files;input.dispatchEvent(new Event('change'));
 });
});
</script>
</body></html>

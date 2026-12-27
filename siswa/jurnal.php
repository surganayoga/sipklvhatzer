<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['siswa']);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$uid = (int) $_SESSION['user']['id'];
if (($_GET['status_poll'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    $statusStmt = $pdo->prepare("
        SELECT id, status_validasi, divalidasi_at
        FROM jurnal_harian
        WHERE siswa_user_id = :uid
    ");
    $statusStmt->execute(['uid' => $uid]);
    echo json_encode($statusStmt->fetchAll());
    exit;
}

$error = '';
$success = '';
$mutationCompleted = false;
$flash = $_SESSION['journal_flash'] ?? null;
unset($_SESSION['journal_flash']);
if (is_array($flash) && isset($flash['message'], $flash['type'])) {
    if ($flash['type'] === 'error') {
        $error = $flash['message'];
    } else {
        $success = $flash['message'];
    }
}
$filterMonth = $_GET['bulan'] ?? '';
$filterStatus = $_GET['status'] ?? '';
if (!is_string($filterMonth) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $filterMonth)) {
    $filterMonth = '';
}
if (!is_string($filterStatus) || !in_array($filterStatus, ['Menunggu', 'Disetujui', 'Revisi'], true)) {
    $filterStatus = '';
}

function save_jurnal_photo(?array $file, int $uid, string &$error): ?string {
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $error = ($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE
            ? 'Ukuran foto maksimal 5 MB.'
            : 'Foto gagal diunggah. Silakan coba kembali.';
        return null;
    }
    if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
        $error = 'Ukuran foto maksimal 5 MB.';
        return null;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime])) {
        $error = 'Format foto harus JPG, PNG, atau WEBP.';
        return null;
    }

    $dir = __DIR__ . '/../uploads/jurnal';
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        $error = 'Folder penyimpanan foto tidak dapat dibuat.';
        return null;
    }
    $filename = 'jurnal_' . $uid . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $filename)) {
        $error = 'Gagal menyimpan file foto.';
        return null;
    }
    return 'uploads/jurnal/' . $filename;
}

function jurnal_photo_absolute_path(?string $photoPath): ?string {
    if ($photoPath === null || $photoPath === '') {
        return null;
    }
    $base = realpath(__DIR__ . '/../uploads/jurnal');
    $path = realpath(__DIR__ . '/../' . ltrim($photoPath, '/\\'));
    if (!$base || !$path || strpos(strtolower($path), strtolower(rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) !== 0) {
        return null;
    }
    return $path;
}

function valid_journal_date(string $date): bool {
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
}

function journal_post_string(string $key, string $default = ''): string {
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? $value : '';
}

$penStmt = $pdo->prepare("
    SELECT p.id, p.periode, d.nama_perusahaan, d.alamat_perusahaan, d.latitude, d.longitude
    FROM penempatan p
    JOIN dudi d ON d.id = p.dudi_id
    WHERE p.siswa_user_id = :uid AND p.status = 'Aktif'
    LIMIT 1
");
$penStmt->execute(['uid' => $uid]);
$penempatan = $penStmt->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = journal_post_string('action', 'create_journal');
    $journalId = (int) journal_post_string('journal_id', '0');

    if ($action === 'delete_journal') {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("
            SELECT foto_path, status_validasi FROM jurnal_harian
            WHERE id = :id AND siswa_user_id = :uid FOR UPDATE
        ");
        $stmt->execute(['id' => $journalId, 'uid' => $uid]);
        $journal = $stmt->fetch();
        if (!$journal || $journal['status_validasi'] === 'Disetujui') {
            $pdo->rollBack();
            $error = 'Jurnal tidak ditemukan atau sudah disetujui sehingga tidak dapat dihapus.';
        } else {
            $pdo->prepare("DELETE FROM jurnal_harian WHERE id = :id AND siswa_user_id = :uid")
                ->execute(['id' => $journalId, 'uid' => $uid]);
            $pdo->commit();
            $mutationCompleted = true;
            $photo = jurnal_photo_absolute_path($journal['foto_path']);
            if ($photo && is_file($photo) && !unlink($photo)) {
                $error = 'Jurnal berhasil dihapus, tetapi file foto gagal dibersihkan.';
            } else {
                $success = 'Jurnal berhasil dihapus.';
            }
        }
    } elseif ($action === 'create_journal' || $action === 'edit_journal') {
        $isEdit = $action === 'edit_journal';
        $journal = null;
        if ($isEdit) {
            $stmt = $pdo->prepare("SELECT * FROM jurnal_harian WHERE id = :id AND siswa_user_id = :uid");
            $stmt->execute(['id' => $journalId, 'uid' => $uid]);
            $journal = $stmt->fetch();
            if (!$journal || $journal['status_validasi'] === 'Disetujui') {
                $error = 'Jurnal tidak ditemukan atau sudah disetujui sehingga tidak dapat diedit.';
            }
        }
        if (!$penempatan && !$isEdit) {
            $error = 'Akun Anda belum memiliki penempatan PKL aktif.';
        }

        $tanggal = journal_post_string('tanggal', date('Y-m-d'));
        $statusHadir = journal_post_string('status_hadir', 'Hadir');
        $uraian = trim(journal_post_string('uraian_kegiatan'));
        $latValue = trim(journal_post_string('latitude'));
        $lngValue = trim(journal_post_string('longitude'));
        $lat = $latValue === '' ? null : (is_numeric($latValue) ? (float) $latValue : null);
        $lng = $lngValue === '' ? null : (is_numeric($lngValue) ? (float) $lngValue : null);

        if ($error === '' && !valid_journal_date($tanggal)) {
            $error = 'Tanggal jurnal tidak valid.';
        } elseif ($error === '' && !in_array($statusHadir, ['Hadir', 'Izin', 'Sakit'], true)) {
            $error = 'Status kehadiran tidak valid.';
        } elseif ($error === '' && $uraian === '') {
            $error = 'Uraian kegiatan harian wajib diisi.';
        } elseif ($error === '' && (($latValue === '') !== ($lngValue === '') || ($lat !== null && ($lat < -90 || $lat > 90)) || ($lng !== null && ($lng < -180 || $lng > 180)))) {
            $error = 'Koordinat GPS tidak valid.';
        }

        $newPhotoPath = null;
        if ($error === '') {
            $newPhotoPath = save_jurnal_photo($_FILES['foto'] ?? null, $uid, $error);
        }
        $fotoPath = $newPhotoPath ?: ($journal['foto_path'] ?? null);

        if ($error === '') {
            try {
                if ($isEdit) {
                    $pdo->beginTransaction();
                    $lock = $pdo->prepare("SELECT status_validasi FROM jurnal_harian WHERE id = :id AND siswa_user_id = :uid FOR UPDATE");
                    $lock->execute(['id' => $journalId, 'uid' => $uid]);
                    $lockedStatus = $lock->fetchColumn();
                    if (!in_array($lockedStatus, ['Menunggu', 'Revisi'], true)) {
                        $pdo->rollBack();
                        $error = 'Jurnal sudah disetujui dan tidak dapat diedit.';
                        if ($newPhotoPath) {
                            @unlink(__DIR__ . '/../' . $newPhotoPath);
                        }
                    } else {
                        $update = $pdo->prepare("
                            UPDATE jurnal_harian
                            SET tanggal = :tgl, status_hadir = :hadir, uraian_kegiatan = :uraian,
                                foto_path = :foto, latitude = :lat, longitude = :lng,
                                status_validasi = 'Menunggu', catatan_pembimbing = NULL,
                                divalidasi_oleh = NULL, divalidasi_at = NULL
                            WHERE id = :id AND siswa_user_id = :uid
                        ");
                        $update->execute([
                            'tgl' => $tanggal, 'hadir' => $statusHadir, 'uraian' => $uraian,
                            'foto' => $fotoPath, 'lat' => $lat, 'lng' => $lng,
                            'id' => $journalId, 'uid' => $uid,
                        ]);
                        $pdo->commit();
                        $mutationCompleted = true;
                        if ($newPhotoPath && !empty($journal['foto_path'])) {
                            $oldPhoto = jurnal_photo_absolute_path($journal['foto_path']);
                            if ($oldPhoto && is_file($oldPhoto)) {
                                unlink($oldPhoto);
                            }
                        }
                        $success = 'Jurnal berhasil diperbarui dan dikirim kembali untuk validasi.';
                    }
                } else {
                    $ins = $pdo->prepare("
                        INSERT INTO jurnal_harian
                            (siswa_user_id, penempatan_id, tanggal, status_hadir, uraian_kegiatan, foto_path, latitude, longitude)
                        VALUES
                            (:uid, :pid, :tgl, :hadir, :uraian, :foto, :lat, :lng)
                    ");
                    $ins->execute([
                        'uid' => $uid, 'pid' => (int) $penempatan['id'], 'tgl' => $tanggal,
                        'hadir' => $statusHadir, 'uraian' => $uraian, 'foto' => $fotoPath,
                        'lat' => $lat, 'lng' => $lng,
                    ]);
                    $success = 'Absensi dan jurnal harian berhasil disimpan.';
                    $mutationCompleted = true;
                }
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($newPhotoPath) {
                    @unlink(__DIR__ . '/../' . $newPhotoPath);
                }
                throw $exception;
            }
        }
    } else {
        $error = 'Aksi jurnal tidak valid.';
    }
}

if ($mutationCompleted) {
    $_SESSION['journal_flash'] = [
        'type' => $error === '' ? 'success' : 'error',
        'message' => $error !== '' ? $error : $success,
    ];
    header('Location: /sipklvhatzer/siswa/jurnal.php', true, 303);
    exit;
}

$where = ['siswa_user_id = :uid'];
$params = ['uid' => $uid];
if ($filterMonth !== '') {
    $where[] = "DATE_FORMAT(tanggal, '%Y-%m') = :month";
    $params['month'] = $filterMonth;
}
if ($filterStatus !== '') {
    $where[] = 'status_validasi = :status';
    $params['status'] = $filterStatus;
}
$riwayatStmt = $pdo->prepare("
    SELECT id, tanggal, status_hadir, uraian_kegiatan, foto_path, latitude, longitude,
           status_validasi, catatan_pembimbing, created_at, divalidasi_at
    FROM jurnal_harian
    WHERE " . implode(' AND ', $where) . "
    ORDER BY tanggal DESC, id DESC
");
$riwayatStmt->execute($params);
$riwayat = $riwayatStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Absensi & Jurnal Saya — SIPKL</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css">
</head>
<body class="bg-slate-50 flex">
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>
  <main class="min-w-0 flex-1 overflow-x-hidden p-4 sm:p-6">
    <div class="mx-auto max-w-5xl space-y-5">
    <header class="flex items-start gap-3">
      <button class="mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Buka menu">&#9776;</button>
      <div>
        <p class="text-[11px] font-bold uppercase tracking-wider text-blue-700">Jurnal Harian</p>
        <h1 class="text-xl font-bold text-slate-900">Absensi & Jurnal Harian Saya</h1>
        <p class="mt-1 text-xs text-slate-500">Catat kegiatan PKL dan lampirkan bukti lokasi maupun foto.</p>
      </div>
    </header>

    <?php if ($error !== ''): ?>
      <div class="p-3 rounded-xl bg-red-50 border border-red-200 text-sm text-red-700"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php if ($success !== ''): ?>
      <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-sm text-emerald-800"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="bg-white border border-slate-200 rounded-2xl p-4 sm:p-5 space-y-4 shadow-sm" data-photo-form>
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
      <input type="hidden" name="action" value="create_journal">

      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label for="journalDate" class="block text-xs font-semibold text-slate-600 mb-1">Tanggal <span class="text-red-600">*</span></label>
          <input type="date" name="tanggal" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required
                 id="journalDate"
                 class="w-full px-3 py-2.5 rounded-xl border text-sm">
        </div>
        <div>
          <label for="journalAttendance" class="block text-xs font-semibold text-slate-600 mb-1">Status Kehadiran <span class="text-red-600">*</span></label>
          <select id="journalAttendance" name="status_hadir" required class="w-full px-3 py-2.5 rounded-xl border text-sm bg-white">
            <option value="Hadir">Hadir</option>
            <option value="Izin">Izin</option>
            <option value="Sakit">Sakit</option>
          </select>
        </div>
      </div>

      <div>
        <label for="journalDescription" class="block text-xs font-semibold text-slate-600 mb-1">Uraian Kegiatan <span class="text-red-600">*</span></label>
        <textarea id="journalDescription" name="uraian_kegiatan" rows="3" required placeholder="Tuliskan pekerjaan yang dilakukan hari ini..."
                  class="w-full px-3 py-2.5 rounded-xl border text-sm"></textarea>
      </div>

      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label for="journalPhoto" class="block text-xs font-semibold text-slate-600 mb-1">Foto Kegiatan (Kamera / Galeri)</label>
          <input id="journalPhoto" type="file" name="foto" accept="image/jpeg,image/png,image/webp" capture="environment" data-photo-input data-preview="fotoPreview" data-photo-status="photoStatus"
                 class="w-full text-xs file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-blue-50 file:text-blue-700 file:font-semibold">
          <p id="photoStatus" class="mt-2 text-[11px] text-slate-500" role="status">JPG, PNG, atau WEBP. Maksimal 5 MB.</p>
          <img id="fotoPreview" alt="Pratinjau foto kegiatan" class="hidden mt-2 w-full max-h-48 object-contain rounded-xl border border-slate-200 bg-slate-50 p-1">
        </div>
        <div class="space-y-2">
          <label class="block text-xs font-semibold text-slate-600">Koordinat GPS</label>
          <div class="grid grid-cols-2 gap-2">
            <input type="text" id="latInput" name="latitude" placeholder="Latitude" readonly class="px-3 py-2 rounded-xl border bg-slate-50 text-xs">
            <input type="text" id="lngInput" name="longitude" placeholder="Longitude" readonly class="px-3 py-2 rounded-xl border bg-slate-50 text-xs">
          </div>
          <button type="button" onclick="ambilLokasiGPS('')" class="w-full min-h-[42px] rounded-xl border border-blue-700 text-blue-700 text-xs font-semibold hover:bg-blue-50">
            Ambil Lokasi Saat Ini (GPS)
          </button>
          <p id="gpsStatus" class="text-[11px] text-slate-500" role="status" aria-live="polite"></p>
        </div>
      </div>

      <button type="submit" class="w-full sm:w-auto min-h-[44px] px-5 py-2.5 rounded-xl bg-blue-700 hover:bg-blue-800 text-white text-sm font-semibold">
        Simpan Jurnal Hari Ini
      </button>
    </form>

    <section class="space-y-3">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <h2 class="text-base font-bold text-slate-900">Riwayat Jurnal Saya</h2>
          <p class="text-xs text-slate-500"><?= count($riwayat) ?> entri ditampilkan. Entri di tanggal sama dibedakan berdasarkan waktu input.</p>
          <p id="journalSyncState" class="mt-1 text-[11px] text-slate-400" role="status" aria-live="polite">Status diperbarui otomatis.</p>
        </div>
        <form method="GET" class="grid grid-cols-2 gap-2 sm:flex">
          <label class="grid gap-1 text-[11px] font-semibold text-slate-600">
            Bulan
            <input type="month" name="bulan" value="<?= htmlspecialchars($filterMonth) ?>" class="min-h-9 rounded-lg border border-slate-200 bg-white px-2 text-xs">
          </label>
          <label class="grid gap-1 text-[11px] font-semibold text-slate-600">
            Status
            <select name="status" class="min-h-9 rounded-lg border border-slate-200 bg-white px-2 text-xs">
              <option value="">Semua status</option>
              <?php foreach (['Menunggu', 'Disetujui', 'Revisi'] as $statusOption): ?>
                <option value="<?= htmlspecialchars($statusOption) ?>" <?= $filterStatus === $statusOption ? 'selected' : '' ?>><?= htmlspecialchars($statusOption) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <button type="submit" class="self-end rounded-lg bg-blue-700 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-800">Terapkan</button>
          <?php if ($filterMonth !== '' || $filterStatus !== ''): ?>
            <a href="jurnal.php" class="self-end rounded-lg border border-slate-300 px-3 py-2 text-center text-xs font-semibold text-slate-600 hover:bg-slate-50">Reset</a>
          <?php endif; ?>
        </form>
      </div>
      <?php if (!$riwayat): ?>
        <div class="rounded-2xl border border-slate-200 bg-white p-8 text-center text-sm text-slate-500">
          Tidak ada jurnal yang cocok dengan filter ini.
        </div>
      <?php endif; ?>
      <?php foreach ($riwayat as $r): ?>
        <?php
          $statusClasses = $r['status_validasi'] === 'Disetujui'
              ? 'bg-emerald-100 text-emerald-800'
              : ($r['status_validasi'] === 'Revisi' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700');
        ?>
        <article class="bg-white border border-slate-200 rounded-2xl p-4 space-y-3">
          <div class="flex items-center justify-between gap-2 text-xs">
            <div>
              <span class="font-bold text-slate-800"><?= htmlspecialchars($r['tanggal']) ?> • <?= htmlspecialchars($r['status_hadir']) ?></span>
              <span class="ml-1 text-slate-400">Input <?= htmlspecialchars(date('H:i', strtotime($r['created_at']))) ?></span>
            </div>
            <span id="journalStatus<?= (int)$r['id'] ?>" class="px-2.5 py-0.5 rounded-full font-semibold <?= $statusClasses ?>"><?= htmlspecialchars($r['status_validasi']) ?></span>
          </div>
          <p id="journalStatusTime<?= (int)$r['id'] ?>" class="text-[11px] text-slate-400" <?= empty($r['divalidasi_at']) ? 'hidden' : '' ?>><?php if (!empty($r['divalidasi_at'])): ?>Status diperbarui <?= htmlspecialchars(date('d/m/Y H:i', strtotime($r['divalidasi_at']))) ?><?php endif; ?></p>
          <p class="text-sm text-slate-700"><?= nl2br(htmlspecialchars($r['uraian_kegiatan'])) ?></p>
          <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
            <?php if ($r['foto_path']): ?>
              <a href="/sipklvhatzer/<?= htmlspecialchars($r['foto_path']) ?>" target="_blank" class="text-blue-700 underline">Lihat Foto</a>
            <?php endif; ?>
            <?php if ($r['latitude'] !== null && $r['longitude'] !== null): ?>
              <a href="https://maps.google.com/?q=<?= urlencode($r['latitude'] . ',' . $r['longitude']) ?>" target="_blank" class="text-blue-700 underline">
                GPS: <?= htmlspecialchars($r['latitude']) ?>, <?= htmlspecialchars($r['longitude']) ?>
              </a>
            <?php endif; ?>
          </div>
          <?php if (!empty($r['catatan_pembimbing'])): ?>
            <p class="text-xs bg-amber-50 border border-amber-200 text-amber-900 rounded-lg p-2">
              Catatan Pembimbing: <?= htmlspecialchars($r['catatan_pembimbing']) ?>
            </p>
          <?php endif; ?>
          <?php if ($r['status_validasi'] !== 'Disetujui'): ?>
            <div id="journalActions<?= (int)$r['id'] ?>" class="flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3">
              <details>
                <summary class="cursor-pointer rounded-lg border border-blue-200 bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700">Edit jurnal</summary>
                <form method="POST" enctype="multipart/form-data" class="mt-3 grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3" data-photo-form>
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                  <input type="hidden" name="action" value="edit_journal">
                  <input type="hidden" name="journal_id" value="<?= (int)$r['id'] ?>">
                  <div class="grid gap-3 sm:grid-cols-2">
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">Tanggal <span class="text-red-600">*</span>
                      <input type="date" name="tanggal" value="<?= htmlspecialchars($r['tanggal']) ?>" required class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">Status Kehadiran <span class="text-red-600">*</span>
                      <select name="status_hadir" required class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                        <?php foreach (['Hadir', 'Izin', 'Sakit'] as $attendanceOption): ?>
                          <option value="<?= $attendanceOption ?>" <?= $r['status_hadir'] === $attendanceOption ? 'selected' : '' ?>><?= $attendanceOption ?></option>
                        <?php endforeach; ?>
                      </select>
                    </label>
                  </div>
                  <label class="grid gap-1 text-xs font-semibold text-slate-600">Uraian Kegiatan <span class="text-red-600">*</span>
                    <textarea name="uraian_kegiatan" rows="3" required class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm"><?= htmlspecialchars($r['uraian_kegiatan']) ?></textarea>
                  </label>
                  <div class="grid gap-2 sm:grid-cols-2">
                    <div>
                      <label class="grid gap-1 text-xs font-semibold text-slate-600">Ganti Foto (opsional)
                        <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" data-photo-input data-preview="editPreview<?= (int)$r['id'] ?>" data-photo-status="editPhotoStatus<?= (int)$r['id'] ?>" class="mt-1 w-full text-xs">
                      </label>
                      <p id="editPhotoStatus<?= (int)$r['id'] ?>" class="mt-1 text-[11px] text-slate-500" role="status">JPG, PNG, atau WEBP. Maksimal 5 MB.</p>
                      <img id="editPreview<?= (int)$r['id'] ?>" alt="Pratinjau foto pengganti" class="hidden mt-2 max-h-36 rounded-lg border border-slate-200 bg-white p-1">
                    </div>
                    <div class="space-y-2">
                      <label class="block text-xs font-semibold text-slate-600">Koordinat GPS (opsional)</label>
                      <div class="grid grid-cols-2 gap-2">
                        <input type="text" name="latitude" value="<?= htmlspecialchars((string)($r['latitude'] ?? '')) ?>" placeholder="Latitude" readonly class="min-w-0 rounded-lg border border-slate-200 bg-white px-2 py-2 text-xs">
                        <input type="text" name="longitude" value="<?= htmlspecialchars((string)($r['longitude'] ?? '')) ?>" placeholder="Longitude" readonly class="min-w-0 rounded-lg border border-slate-200 bg-white px-2 py-2 text-xs">
                      </div>
                      <button type="button" onclick="ambilLokasiGPS('<?= (int)$r['id'] ?>')" class="w-full rounded-lg border border-blue-200 bg-white px-3 py-2 text-xs font-semibold text-blue-700">Ambil GPS baru</button>
                      <p id="editGpsStatus<?= (int)$r['id'] ?>" class="text-[11px] text-slate-500" role="status" aria-live="polite"></p>
                    </div>
                  </div>
                  <button type="submit" class="justify-self-start rounded-lg bg-blue-700 px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800">Simpan &amp; kirim ulang</button>
                </form>
              </details>
              <form method="POST" onsubmit="return confirm('Hapus jurnal ini? Tindakan ini tidak dapat dibatalkan.');">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="action" value="delete_journal">
                <input type="hidden" name="journal_id" value="<?= (int)$r['id'] ?>">
                <button type="submit" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-100">Hapus</button>
              </form>
            </div>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </section>
    </div>
  </main>

  <script>
    document.querySelectorAll('[data-photo-input]').forEach(input => {
      input.addEventListener('change', () => {
        const file = input.files && input.files[0];
        const img = document.getElementById(input.dataset.preview);
        const status = document.getElementById(input.dataset.photoStatus);
        if (!file) {
          img.classList.add('hidden');
          img.removeAttribute('src');
          status.textContent = 'JPG, PNG, atau WEBP. Maksimal 5 MB.';
          status.className = 'mt-2 text-[11px] text-slate-500';
          return;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
          input.value = '';
          status.textContent = 'Format foto harus JPG, PNG, atau WEBP.';
          status.className = 'mt-2 text-[11px] text-red-600';
          img.classList.add('hidden');
          return;
        }
        if (file.size > 5 * 1024 * 1024) {
          input.value = '';
          status.textContent = 'Ukuran foto maksimal 5 MB.';
          status.className = 'mt-2 text-[11px] text-red-600';
          img.classList.add('hidden');
          return;
        }
        status.textContent = `${file.name} • ${(file.size / 1024 / 1024).toFixed(2)} MB`;
        status.className = 'mt-2 text-[11px] text-emerald-700';
        img.src = URL.createObjectURL(file);
        img.classList.remove('hidden');
      });
    });

    function gpsStatusElement(id) {
      return id ? document.getElementById(`editGpsStatus${id}`) : document.getElementById('gpsStatus');
    }

    function ambilLokasiGPS(id) {
      const form = id ? document.querySelector(`input[name="journal_id"][value="${id}"]`).closest('form') : document.querySelector('form[data-photo-form]');
      const status = gpsStatusElement(id);
      const latEl = form.querySelector('[name="latitude"]') || document.getElementById('latInput');
      const lngEl = form.querySelector('[name="longitude"]') || document.getElementById('lngInput');
      const showError = message => {
        status.textContent = message;
        status.className = 'text-[11px] text-red-600';
      };
      if (!navigator.geolocation) {
        showError('Browser ini tidak mendukung layanan lokasi.');
        return;
      }
      status.textContent = 'Meminta lokasi GPS...';
      status.className = 'text-[11px] text-blue-700';
      navigator.geolocation.getCurrentPosition(
        position => {
          latEl.value = position.coords.latitude.toFixed(7);
          lngEl.value = position.coords.longitude.toFixed(7);
          status.textContent = `Lokasi didapat • akurasi ±${Math.round(position.coords.accuracy)} m`;
          status.className = 'text-[11px] text-emerald-700';
        },
        error => {
          const messages = {
            1: 'Izin lokasi ditolak. Izinkan akses lokasi di pengaturan browser.',
            2: 'Lokasi tidak tersedia. Periksa GPS atau koneksi perangkat.',
            3: 'Permintaan lokasi melewati batas waktu. Silakan coba lagi.'
          };
          showError(messages[error.code] || 'Lokasi gagal diperoleh.');
        },
        { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 }
      );
    }

    async function refreshJournalStatuses() {
      const state = document.getElementById('journalSyncState');
      try {
        const response = await fetch('/sipklvhatzer/siswa/jurnal.php?status_poll=1', {
          cache: 'no-store',
          credentials: 'same-origin',
          headers: { Accept: 'application/json' }
        });
        if (!response.ok) throw new Error('Status request failed.');
        const records = await response.json();
        records.forEach(record => {
          const badge = document.getElementById(`journalStatus${record.id}`);
          if (!badge) return;
          badge.textContent = record.status_validasi;
          badge.className = 'px-2.5 py-0.5 rounded-full font-semibold ' +
            (record.status_validasi === 'Disetujui'
              ? 'bg-emerald-100 text-emerald-800'
              : (record.status_validasi === 'Revisi' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700'));
          const updatedAt = document.getElementById(`journalStatusTime${record.id}`);
          if (updatedAt && record.divalidasi_at) {
            updatedAt.textContent = `Status diperbarui ${new Date(record.divalidasi_at.replace(' ', 'T')).toLocaleString('id-ID')}`;
            updatedAt.hidden = false;
          }
          if (record.status_validasi === 'Disetujui') {
            const actions = document.getElementById(`journalActions${record.id}`);
            if (actions) actions.classList.add('hidden');
          }
        });
        state.textContent = 'Status diperbarui otomatis.';
        state.className = 'mt-1 text-[11px] text-slate-400';
      } catch (error) {
        state.textContent = 'Status belum dapat diperbarui otomatis. Periksa koneksi atau muat ulang halaman.';
        state.className = 'mt-1 text-[11px] text-amber-700';
      }
    }

    refreshJournalStatuses();
    window.setInterval(refreshJournalStatuses, 10000);
  </script>
</body>
</html>
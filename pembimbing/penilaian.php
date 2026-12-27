<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['pembimbing']);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$uid = (int) $_SESSION['user']['id'];
$message = '';
$messageType = 'success';
$flash = $_SESSION['assessment_flash'] ?? null;
unset($_SESSION['assessment_flash']);
if (is_array($flash) && isset($flash['message'])) {
    $message = $flash['message'];
    $messageType = ($flash['type'] ?? '') === 'error' ? 'error' : 'success';
}
$evaluatorName = $_SESSION['user']['nama_lengkap'];
$selectedStudentId = isset($_GET['siswa']) && is_scalar($_GET['siswa']) ? (int) $_GET['siswa'] : 0;
$submittedStudentId = 0;
$submittedScores = [];
$scoreFields = [
    'n1' => ['Mutu hasil kerja', 'n1_mutu_kerja'],
    'n2' => ['Absensi / kerajinan', 'n2_absensi_rajin'],
    'n3a' => ['Penguasaan pekerjaan', 'n3_penguasaan_kerja'],
    'n3b' => ['Daya tangkap', 'n3_daya_tangkap'],
    'n4a' => ['Inisiatif', 'n4_inisiatif'],
    'n4b' => ['Tanggung jawab', 'n4_tanggung_jawab'],
    'n4c' => ['Kerja sama', 'n4_kerjasama'],
    'n5' => ['Laporan sidang', 'n5_laporan_sidang'],
];

$studentsStmt = $pdo->prepare("
    SELECT p.id penempatan_id, p.periode, u.id siswa_id, u.nama_lengkap, u.nis_nip, u.kelas,
           d.nama_perusahaan, n.id nilai_id, n.n1_mutu_kerja, n.n2_absensi_rajin,
           n.n3_penguasaan_kerja, n.n3_daya_tangkap, n.n4_inisiatif, n.n4_tanggung_jawab,
           n.n4_kerjasama, n.n5_laporan_sidang, n.kkm, n.updated_at,
           evaluator.nama_lengkap AS penilai_terakhir
    FROM penempatan p
    JOIN users u ON u.id = p.siswa_user_id
    JOIN dudi d ON d.id = p.dudi_id
    LEFT JOIN penilaian_pkl n ON n.penempatan_id = p.id
    LEFT JOIN users evaluator ON evaluator.id = n.updated_by
    WHERE p.pembimbing_user_id = :uid
    ORDER BY u.nama_lengkap
");
$studentsStmt->execute(['uid' => $uid]);
$students = $studentsStmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $studentIdValue = $_POST['siswa_id'] ?? '0';
    $placementIdValue = $_POST['penempatan_id'] ?? '0';
    $studentId = (int) (is_scalar($studentIdValue) ? $studentIdValue : '0');
    $penempatanId = (int) (is_scalar($placementIdValue) ? $placementIdValue : '0');
    $submittedStudentId = $studentId;
    $selectedStudentId = $studentId;
    $values = [];
    $scoreError = '';
    foreach ($scoreFields as $postName => [$label, $column]) {
        $rawValue = $_POST[$postName] ?? '';
        $rawValue = is_string($rawValue) ? trim($rawValue) : '';
        $submittedScores[$postName] = $rawValue;
        if ($rawValue === '') {
            $scoreError = 'Lengkapi nilai untuk semua komponen sebelum menyimpan.';
            continue;
        }
        if (!preg_match('/^\d+$/', $rawValue) || (int) $rawValue < 0 || (int) $rawValue > 100) {
            $scoreError = 'Nilai "' . $label . '" harus berupa bilangan bulat 0 sampai 100.';
            continue;
        }
        $values[$column] = (int) $rawValue;
    }

    $owned = $pdo->prepare("
        SELECT p.id FROM penempatan p
        WHERE p.id = :pid AND p.siswa_user_id = :sid AND p.pembimbing_user_id = :uid
    ");
    $owned->execute(['pid' => $penempatanId, 'sid' => $studentId, 'uid' => $uid]);
    if (!$owned->fetchColumn()) {
        $message = 'Siswa atau penempatan tidak ditemukan dalam daftar bimbingan Anda.';
        $messageType = 'error';
    } elseif ($scoreError !== '') {
        $message = $scoreError;
        $messageType = 'error';
    } else {
        $sql = "
            INSERT INTO penilaian_pkl
                (siswa_user_id, penempatan_id, n1_mutu_kerja, n2_absensi_rajin,
                 n3_penguasaan_kerja, n3_daya_tangkap, n4_inisiatif,
                 n4_tanggung_jawab, n4_kerjasama, n5_laporan_sidang, updated_by)
            VALUES
                (:sid, :pid, :n1, :n2, :n3a, :n3b, :n4a, :n4b, :n4c, :n5, :uid)
            ON DUPLICATE KEY UPDATE
                penempatan_id = VALUES(penempatan_id),
                n1_mutu_kerja = VALUES(n1_mutu_kerja),
                n2_absensi_rajin = VALUES(n2_absensi_rajin),
                n3_penguasaan_kerja = VALUES(n3_penguasaan_kerja),
                n3_daya_tangkap = VALUES(n3_daya_tangkap),
                n4_inisiatif = VALUES(n4_inisiatif),
                n4_tanggung_jawab = VALUES(n4_tanggung_jawab),
                n4_kerjasama = VALUES(n4_kerjasama),
                n5_laporan_sidang = VALUES(n5_laporan_sidang),
                updated_by = VALUES(updated_by)
        ";
        $save = $pdo->prepare($sql);
        $save->execute([
            'sid' => $studentId, 'pid' => $penempatanId, 'n1' => $values['n1_mutu_kerja'],
            'n2' => $values['n2_absensi_rajin'], 'n3a' => $values['n3_penguasaan_kerja'],
            'n3b' => $values['n3_daya_tangkap'], 'n4a' => $values['n4_inisiatif'],
            'n4b' => $values['n4_tanggung_jawab'], 'n4c' => $values['n4_kerjasama'],
            'n5' => $values['n5_laporan_sidang'], 'uid' => $uid,
        ]);
        $_SESSION['assessment_flash'] = [
            'type' => 'success',
            'message' => 'Penilaian berhasil disimpan.',
        ];
        header('Location: /sipklvhatzer/pembimbing/penilaian.php?siswa=' . $studentId, true, 303);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Penilaian PKL — SIPKL</title>
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css">
</head>
<body>
<div class="dashboard-shell">
  <?php include __DIR__ . '/../includes/sidebar.php'; ?>
  <main class="dashboard-main">
    <div class="dashboard-container">
      <header class="page-header">
        <button class="mobile-menu" type="button" onclick="toggleSidebar()" aria-label="Buka menu">&#9776;</button>
        <div class="page-header-copy"><small>Penilaian PKL</small><h1>Blanko Penilaian Siswa</h1><p>Nilai skala 0–100, bilangan bulat. Delapan komponen berbobot sama (masing-masing 12,5%); nilai akhir adalah rata-rata.</p></div>
        <span class="date-chip"><?= date('d M Y') ?></span>
      </header>
      <?php if ($message): ?>
        <div class="assessment-flash <?= $messageType === 'error' ? 'is-error' : 'is-success' ?>" role="<?= $messageType === 'error' ? 'alert' : 'status' ?>">
          <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>
      <?php endif; ?>

      <?php if (!$students): ?>
        <section class="panel"><div class="empty-state">Belum ada siswa dalam daftar bimbingan Anda.</div></section>
      <?php else: ?>
        <section class="assessment-toolbar">
          <label for="studentSwitcher">Pilih siswa untuk berpindah cepat</label>
          <select id="studentSwitcher">
            <option value="">Pilih siswa...</option>
            <?php foreach ($students as $student): ?>
              <option value="<?= (int) $student['siswa_id'] ?>" <?= $selectedStudentId === (int) $student['siswa_id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($student['nama_lengkap'] . ' — ' . ($student['nis_nip'] ?? '-'), ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="assessment-shortcuts">
            <a href="/sipklvhatzer/pembimbing/jurnal.php">Validasi Jurnal</a>
            <a href="/sipklvhatzer/pembimbing/monitoring.php">Monitoring</a>
          </div>
        </section>

        <?php foreach ($students as $student): ?>
          <?php
            $saved = $student['nilai_id'] !== null;
            $kkm = (float) ($student['kkm'] ?? 75);
            $storedValues = [];
            foreach ($scoreFields as $postName => [$label, $column]) {
                $storedValues[$postName] = $saved ? (int) $student[$column] : null;
            }
            $totalScore = $saved ? array_sum($storedValues) : null;
            $averageScore = $saved ? $totalScore / count($scoreFields) : null;
            $selectedForForm = $submittedStudentId === (int) $student['siswa_id'];
          ?>
          <section class="panel assessment-student" id="student-<?= (int) $student['siswa_id'] ?>" data-student-id="<?= (int) $student['siswa_id'] ?>" style="margin-bottom:14px;">
            <div class="panel-header">
              <div>
                <h2><?= htmlspecialchars($student['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></h2>
                <small class="assessment-student-meta"><?= htmlspecialchars($student['nis_nip'] ?? '-', ENT_QUOTES, 'UTF-8') ?> &middot; <?= htmlspecialchars($student['kelas'] ?? '-', ENT_QUOTES, 'UTF-8') ?></small>
              </div>
              <span class="assessment-save-status <?= $saved ? 'is-saved' : 'is-draft' ?>"><?= $saved ? 'Tersimpan' : 'Draft' ?></span>
            </div>
            <div class="assessment-context">
              <span><strong>DU/DI:</strong> <?= htmlspecialchars($student['nama_perusahaan'], ENT_QUOTES, 'UTF-8') ?></span>
              <span><strong>Periode PKL:</strong> <?= htmlspecialchars($student['periode'] ?? '-', ENT_QUOTES, 'UTF-8') ?></span>
              <span><strong>Penilai aktif:</strong> <?= htmlspecialchars($evaluatorName, ENT_QUOTES, 'UTF-8') ?></span>
              <?php if ($saved): ?>
                <span><strong>Terakhir disimpan:</strong> <?= htmlspecialchars($student['updated_at'] ?? '-', ENT_QUOTES, 'UTF-8') ?><?= !empty($student['penilai_terakhir']) ? ' oleh ' . htmlspecialchars($student['penilai_terakhir'], ENT_QUOTES, 'UTF-8') : '' ?></span>
              <?php else: ?>
                <span>Nilai belum pernah disimpan.</span>
              <?php endif; ?>
            </div>
            <form method="POST" class="panel-body assessment-form" id="assessment-form-<?= (int) $student['siswa_id'] ?>" data-score-form data-kkm="<?= htmlspecialchars((string) $kkm, ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
              <input type="hidden" name="siswa_id" value="<?= (int) $student['siswa_id'] ?>">
              <input type="hidden" name="penempatan_id" value="<?= (int) $student['penempatan_id'] ?>">
              <div class="assessment-score-grid">
                <?php foreach ($scoreFields as $postName => [$label, $column]): ?>
                  <?php
                    $value = $selectedForForm
                        ? ($submittedScores[$postName] ?? '')
                        : ($saved ? $storedValues[$postName] : '');
                  ?>
                  <label class="assessment-score-field">
                    <?= htmlspecialchars($label) ?>
                    <input type="number" name="<?= htmlspecialchars($postName) ?>" min="0" max="100" step="1" required placeholder="0–100" value="<?= htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') ?>" data-score-input>
                  </label>
                <?php endforeach; ?>
              </div>
              <div class="assessment-preview" aria-live="polite">
                <div><span>Total skor</span><strong data-preview-total><?= $saved ? (int) $totalScore . ' / 800' : '— / 800' ?></strong></div>
                <div><span>Rata-rata</span><strong data-preview-average><?= $saved ? number_format($averageScore, 2) . ' / 100' : '— / 100' ?></strong></div>
                <div><span>Nilai akhir</span><strong data-preview-final><?= $saved ? number_format($averageScore, 2) . ' (bobot sama)' : '—' ?></strong></div>
                <div><span>Predikat / status</span><strong data-preview-result><?= $saved ? huruf_nilai($averageScore) . ' · ' . ($averageScore >= $kkm ? 'LULUS' : 'TIDAK LULUS') : '—' ?></strong></div>
              </div>
              <p class="assessment-zero-warning" data-zero-warning hidden>Setidaknya ada nilai 0. Pastikan nilai tersebut memang disengaja.</p>
              <div class="assessment-actions">
                <button type="submit" class="assessment-save-button">Simpan Penilaian</button>
                <button type="reset" class="assessment-reset-button">Reset perubahan</button>
              </div>
            </form>
          </section>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </main>
</div>
<script>
  (function () {
    const switcher = document.getElementById('studentSwitcher');
    if (switcher) {
      switcher.addEventListener('change', function () {
        if (!this.value) return;
        const target = document.getElementById('student-' + this.value);
        if (target) {
          history.replaceState(null, '', '?siswa=' + encodeURIComponent(this.value));
          target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      });
    }

    document.querySelectorAll('[data-score-form]').forEach(function (form) {
      const inputs = Array.from(form.querySelectorAll('[data-score-input]'));
      const total = form.querySelector('[data-preview-total]');
      const average = form.querySelector('[data-preview-average]');
      const finalScore = form.querySelector('[data-preview-final]');
      const result = form.querySelector('[data-preview-result]');
      const zeroWarning = form.querySelector('[data-zero-warning]');
      const submit = form.querySelector('button[type="submit"]');
      const kkm = Number(form.dataset.kkm || 75);

      function updatePreview() {
        const values = inputs.map(function (input) {
          return input.value.trim() === '' ? null : Number(input.value);
        });
        const complete = values.every(function (value) {
          return value !== null && Number.isInteger(value) && value >= 0 && value <= 100;
        });
        if (!complete) {
          total.textContent = '— / 800';
          average.textContent = '— / 100';
          finalScore.textContent = '—';
          result.textContent = 'Lengkapi semua nilai';
          zeroWarning.hidden = true;
          return;
        }
        const sum = values.reduce(function (current, value) { return current + value; }, 0);
        const mean = sum / values.length;
        const letter = mean >= 85 ? 'A' : (mean >= 75 ? 'B' : (mean >= 65 ? 'C' : (mean >= 55 ? 'D' : 'E')));
        total.textContent = sum + ' / 800';
        average.textContent = mean.toFixed(2) + ' / 100';
        finalScore.textContent = mean.toFixed(2) + ' (bobot sama)';
        result.textContent = letter + ' · ' + (mean >= kkm ? 'LULUS' : 'TIDAK LULUS');
        zeroWarning.hidden = !values.some(function (value) { return value === 0; });
      }

      inputs.forEach(function (input) { input.addEventListener('input', updatePreview); });
      form.addEventListener('reset', function () { window.setTimeout(updatePreview, 0); });
      form.addEventListener('submit', function (event) {
        if (inputs.some(function (input) { return Number(input.value) === 0; }) &&
            !window.confirm('Ada komponen bernilai 0. Pastikan nilai 0 memang benar sebelum menyimpan.')) {
          event.preventDefault();
          return;
        }
        submit.disabled = true;
        submit.textContent = 'Menyimpan...';
      });
      updatePreview();
    });

    const selected = document.getElementById('student-' + <?= (int) $selectedStudentId ?>);
    if (selected) window.setTimeout(function () { selected.scrollIntoView({ block: 'start' }); }, 100);
  })();
</script>
</body>
</html>

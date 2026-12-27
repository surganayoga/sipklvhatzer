<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['siswa']);

$uid = (int) $_SESSION['user']['id'];

$stmt = $pdo->prepare("
  SELECT
    u.nama_lengkap,
    u.nis_nip,
    u.jurusan,
    u.kelas,
    d.nama_perusahaan,
    d.alamat_perusahaan,
    p.periode,
    n.n1_mutu_kerja,
    n.n2_absensi_rajin,
    n.n3_penguasaan_kerja,
    n.n3_daya_tangkap,
    n.n4_inisiatif,
    n.n4_tanggung_jawab,
    n.n4_kerjasama,
    n.n5_laporan_sidang,
    n.kkm,
    n.updated_at
  FROM penempatan p
  JOIN users u ON u.id = p.siswa_user_id
  JOIN dudi d ON d.id = p.dudi_id
  LEFT JOIN penilaian_pkl n ON n.penempatan_id = p.id AND n.siswa_user_id = p.siswa_user_id
  WHERE p.siswa_user_id = :uid
  LIMIT 1
");
$stmt->execute(['uid' => $uid]);
$data = $stmt->fetch();

$nilai = null;
$total = 0;
$rata = 0.0;
$kkm = 75.0;
$hasil = 'BELUM DINILAI';

if ($data) {
    $kkm = (float) ($data['kkm'] ?? 75.0);
    $komponen = [
        'n1_mutu_kerja'      => (int) ($data['n1_mutu_kerja'] ?? 0),
        'n2_absensi_rajin'   => (int) ($data['n2_absensi_rajin'] ?? 0),
        'n3_penguasaan_kerja'=> (int) ($data['n3_penguasaan_kerja'] ?? 0),
        'n3_daya_tangkap'    => (int) ($data['n3_daya_tangkap'] ?? 0),
        'n4_inisiatif'       => (int) ($data['n4_inisiatif'] ?? 0),
        'n4_tanggung_jawab'  => (int) ($data['n4_tanggung_jawab'] ?? 0),
        'n4_kerjasama'       => (int) ($data['n4_kerjasama'] ?? 0),
        'n5_laporan_sidang'  => (int) ($data['n5_laporan_sidang'] ?? 0),
    ];
    $total = array_sum($komponen);
    $rata = $total / 8;
    $hasAnyScore = $data['updated_at'] !== null;
    $hasil = !$hasAnyScore ? 'BELUM DINILAI' : ($rata >= $kkm ? 'LULUS' : 'TIDAK LULUS');
    $nilai = $komponen;
}

$ringkasanTeks = $data
    ? sprintf(
        "Blanko PKL - %s (%s) | %s | Total: %d/800 | Rata-rata: %.2f (%s) | Hasil: %s",
        $data['nama_lengkap'],
        $data['kelas'] ?? '-',
        $data['nama_perusahaan'],
        $total,
        $rata,
        huruf_nilai($rata),
        $hasil
    )
    : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Penilaian PKL Saya — SIPKL</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css">
  <style>
    @media print {
      .no-print { display: none !important; }
      body { background: #fff !important; }
      .print-sheet { box-shadow: none !important; border: none !important; padding: 0 !important; }
    }
  </style>
</head>
<body class="bg-slate-50 flex">
  <div class="no-print">
    <?php include __DIR__ . '/../includes/sidebar.php'; ?>
  </div>

  <main class="flex-1 p-4 sm:p-6 space-y-4">
    <div class="no-print sticky top-0 z-20 bg-white/95 backdrop-blur border rounded-xl p-3 flex flex-wrap items-center justify-between gap-2">
      <div>
        <h1 class="text-base sm:text-lg font-bold text-slate-900">Blanko Penilaian PKL Saya</h1>
        <p class="text-xs text-slate-500">Hanya menampilkan rekap nilai milik akun yang sedang login</p>
      </div>
      <div class="flex items-center gap-2">
        <button type="button" onclick="salinRingkasan()" class="min-h-[40px] px-3 py-2 rounded-lg border text-xs sm:text-sm font-medium hover:bg-slate-50">
          Salin Ringkasan
        </button>
        <button type="button" onclick="bagikanNilai()" class="min-h-[40px] px-3 py-2 rounded-lg border text-xs sm:text-sm font-medium hover:bg-slate-50">
          Bagikan
        </button>
        <button type="button" onclick="window.print()" class="min-h-[40px] px-3.5 py-2 rounded-lg bg-blue-700 text-white text-xs sm:text-sm font-semibold hover:bg-blue-800">
          Cetak / PDF
        </button>
      </div>
    </div>

    <?php if (!$data): ?>
      <div class="bg-white border rounded-xl p-6 text-sm text-slate-600">
        Data penempatan PKL untuk akun ini belum tersedia. Silakan hubungi Admin Hubin.
      </div>
    <?php else: ?>
      <section class="print-sheet bg-white border rounded-2xl p-4 sm:p-6 shadow-sm space-y-5">
        <div class="flex items-center gap-4 border-b pb-4">
          <img src="/sipklvhatzer/assets/img/logo-pgri.png" alt="Logo SMKS TI PGRI 11 Serpong" class="w-14 h-14 object-contain shrink-0">
          <div class="flex-1">
            <h2 class="text-base sm:text-lg font-extrabold text-slate-900">SMKS TI PGRI 11 SERPONG</h2>
            <p class="text-xs text-slate-600">Lembar Penilaian Praktik Kerja Lapangan (PKL)</p>
          </div>
          <span class="px-3 py-1 rounded-full text-xs font-bold <?= $hasil === 'LULUS' ? 'bg-emerald-100 text-emerald-800' : ($hasil === 'TIDAK LULUS' ? 'bg-red-100 text-red-800' : 'bg-slate-100 text-slate-700') ?>">
            <?= htmlspecialchars($hasil) ?>
          </span>
        </div>

        <div class="grid sm:grid-cols-2 gap-3 text-xs sm:text-sm bg-slate-50 p-4 rounded-xl border">
          <div><span class="text-slate-500">Nama Siswa:</span> <strong><?= htmlspecialchars($data['nama_lengkap']) ?></strong></div>
          <div><span class="text-slate-500">NIS / Kelas:</span> <strong><?= htmlspecialchars(($data['nis_nip'] ?? '-') . ' / ' . ($data['kelas'] ?? '-') . ' (' . ($data['jurusan'] ?? '-') . ')') ?></strong></div>
          <div><span class="text-slate-500">DU/DI:</span> <strong><?= htmlspecialchars($data['nama_perusahaan']) ?></strong></div>
          <div><span class="text-slate-500">Periode:</span> <strong><?= htmlspecialchars($data['periode']) ?></strong></div>
          <div class="sm:col-span-2"><span class="text-slate-500">Alamat DU/DI:</span> <?= htmlspecialchars($data['alamat_perusahaan']) ?></div>
        </div>

        <div class="overflow-x-auto border rounded-xl">
          <table class="w-full text-xs sm:text-sm border-collapse">
            <thead class="bg-slate-100 text-slate-800">
              <tr>
                <th class="p-2.5 border text-center w-12">No</th>
                <th class="p-2.5 border text-left">Aspek Penilaian</th>
                <th class="p-2.5 border text-center w-24">Angka</th>
                <th class="p-2.5 border text-center w-24">Huruf</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $rows = [
                  ['1', 'Prestasi Kerja Lapangan', null, null],
                  ['', 'Mutu Hasil Kerja', $nilai['n1_mutu_kerja'], huruf_nilai($nilai['n1_mutu_kerja'])],
                  ['2', 'Kedisiplinan', null, null],
                  ['', 'Absensi / Kerajinan', $nilai['n2_absensi_rajin'], huruf_nilai($nilai['n2_absensi_rajin'])],
                  ['3', 'Skill', null, null],
                  ['', 'Penguasaan Pekerjaan', $nilai['n3_penguasaan_kerja'], huruf_nilai($nilai['n3_penguasaan_kerja'])],
                  ['', 'Daya Tangkap Terhadap Cara Baru', $nilai['n3_daya_tangkap'], huruf_nilai($nilai['n3_daya_tangkap'])],
                  ['4', 'Kepribadian', null, null],
                  ['', 'Inisiatif Kerja', $nilai['n4_inisiatif'], huruf_nilai($nilai['n4_inisiatif'])],
                  ['', 'Kesadaran dan Tanggung Jawab', $nilai['n4_tanggung_jawab'], huruf_nilai($nilai['n4_tanggung_jawab'])],
                  ['', 'Kerjasama', $nilai['n4_kerjasama'], huruf_nilai($nilai['n4_kerjasama'])],
                  ['5', 'Sidang', null, null],
                  ['', 'Laporan Hasil Pelaksanaan Kegiatan Praktik Kerja Lapangan', $nilai['n5_laporan_sidang'], huruf_nilai($nilai['n5_laporan_sidang'])],
              ];
              foreach ($rows as [$no, $label, $angka, $huruf]):
                  $isGroup = $angka === null;
              ?>
                <tr class="<?= $isGroup ? 'bg-slate-50 font-semibold' : '' ?>">
                  <td class="p-2.5 border text-center"><?= htmlspecialchars($no) ?></td>
                  <td class="p-2.5 border <?= $isGroup ? '' : 'pl-6' ?>"><?= htmlspecialchars($label) ?></td>
                  <td class="p-2.5 border text-center"><?= $isGroup ? '-' : (int) $angka ?></td>
                  <td class="p-2.5 border text-center"><?= $isGroup ? '-' : htmlspecialchars($huruf) ?></td>
                </tr>
              <?php endforeach; ?>
              <tr class="bg-blue-50/70 font-semibold">
                <td class="p-2.5 border" colspan="2">Total Nilai (8 Komponen)</td>
                <td class="p-2.5 border text-center"><?= (int) $total ?></td>
                <td class="p-2.5 border text-center">-</td>
              </tr>
              <tr class="bg-blue-50/70 font-semibold">
                <td class="p-2.5 border" colspan="2">Nilai Rata-rata (KKM <?= number_format($kkm, 0) ?>)</td>
                <td class="p-2.5 border text-center"><?= number_format($rata, 2) ?></td>
                <td class="p-2.5 border text-center"><?= htmlspecialchars(huruf_nilai($rata)) ?></td>
              </tr>
              <tr class="font-bold">
                <td class="p-2.5 border" colspan="2">Hasil</td>
                <td class="p-2.5 border text-center" colspan="2"><?= htmlspecialchars($hasil) ?></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    <?php endif; ?>
  </main>

  <script>
    const ringkasan = <?= json_encode($ringkasanTeks, JSON_UNESCAPED_UNICODE) ?>;
    async function salinRingkasan() {
      if (!ringkasan) return;
      try {
        await navigator.clipboard.writeText(ringkasan);
        alert('Ringkasan nilai berhasil disalin.');
      } catch {
        prompt('Salin ringkasan berikut:', ringkasan);
      }
    }
    async function bagikanNilai() {
      if (!ringkasan) return;
      if (navigator.share) {
        await navigator.share({ title: 'Blanko PKL', text: ringkasan });
      } else {
        salinRingkasan();
      }
    }
  </script>
</body>
</html>
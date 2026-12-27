<?php
session_start();
$dashboardUrl = 'login.php';
if (!empty($_SESSION['user'])) {
    $role = $_SESSION['user']['role'];
    $dashboardUrl = "{$role}/dashboard.php";
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>SIPKL — SMKS TI PGRI 11 SERPONG</title>
  <meta name="description" content="Sistem Informasi Praktik Kerja Lapangan SMKS TI PGRI 11 Serpong untuk siswa, pembimbing, dan Hubin.">
  <meta name="theme-color" content="#1d4ed8">
  <meta property="og:title" content="SIPKL — SMKS TI PGRI 11 SERPONG">
  <meta property="og:description" content="Monitoring, jurnal, absensi, kunjungan DU/DI, dan penilaian PKL terintegrasi.">
  <meta property="og:type" content="website">
  <link rel="icon" href="assets/img/logo-pgri.png">
  <link rel="stylesheet" href="assets/css/site.css?v=20261227b">
</head>
<body>
  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="index.php" aria-label="Beranda SIPKL">
        <img src="assets/img/logo-pgri.png" alt="Logo SMKS TI PGRI 11 Serpong">
        <div class="brand-copy">
          <span>Sistem Informasi PKL</span>
          <strong>SMKS TI PGRI 11 SERPONG</strong>
        </div>
      </a>
      <nav class="header-actions" aria-label="Navigasi utama">
        <a class="nav-link" href="#alur">Alur PKL</a>
        <a class="nav-link" href="#jurusan">Jurusan</a>
        <!--<a class="button button-primary button-small" href="<?= htmlspecialchars($dashboardUrl) ?>">-->
        <!--<?= !empty($_SESSION['user']) ? 'Buka Dashboard' : 'Masuk' ?>-->
        </a>
      </nav>
    </div>
  </header>

  <main>
    <section class="hero">
      <div class="container hero-grid">
        <div class="hero-copy">
          <!-- <span class="eyebrow">TP • TKR • MP • TKJ</span> -->
          <h1>Monitoring &amp; Penilaian PKL <span>Terintegrasi</span></h1>
          <p class="hero-text">
            Satu portal untuk murid, pembimbing, dan Humas/Hubin dalam mengelola absensi, jurnal, kunjungan DU/DI, serta penilaian akhir PKL.
          </p>
          <div class="button-row">
            <a href="login.php" class="button button-primary">Masuk ke Portal PKL</a>
            <a href="#alur" class="button button-secondary">Lihat Alur PKL</a>
          </div>
          <p class="role-copy">Akses khusus untuk Murid, Pembimbing, dan Humas/Hubin.</p>
        </div>

        <div class="hero-panel">
          <div class="panel-shape panel-shape-one"></div>
          <div class="panel-shape panel-shape-two"></div>
          <div class="school-mark">
            <img src="assets/img/logo-pgri.png" alt="Logo Yayasan Pembina Lembaga Pendidikan PGRI">
          </div>
          <p class="panel-kicker">Portal Informasi PKL</p>
          <h2>SMKS TI PGRI 11 SERPONG</h2>
          <p>SMK PUSAT KEUNGGULAN | TERAKREDITASI "A"<br>NPSN: 20603289</p>
          <div class="panel-status">
            <span class="status-dot"></span>
            Sistem siap digunakan &bull; Tahun Ajaran <?= date('Y') ?>/<?= date('Y') + 1 ?>
          </div>
          <ul class="panel-features" aria-label="Fitur unggulan">
            <li><svg class="feature-icon" viewBox="0 0 16 16" aria-hidden="true"><path d="M8 14s4-4.16 4-8A4 4 0 1 0 4 6c0 3.84 4 8 4 8Z"/><circle cx="8" cy="6" r="1.5"/></svg>Jurnal GPS</li>
            <li><svg class="feature-icon" viewBox="0 0 16 16" aria-hidden="true"><path d="m3 8 3 3 7-7"/><circle cx="8" cy="8" r="6.25"/></svg>Validasi Pembimbing</li>
            <li><svg class="feature-icon" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 1.5h6l2 2v11H4z"/><path d="M10 1.5v3h3M6 8h4M6 10.5h4"/></svg>Cetak Nilai</li>
          </ul>
        </div>
      </div>
    </section>

    <section class="section" id="jurusan">
      <div class="container">
        <div class="section-heading">
          <div>
            <span class="section-label">Program Keahlian</span>
            <h2>Kompetensi Keahlian</h2>
          </div>
          <p>Dukung pembelajaran praktik murid dari pencatatan hingga penilaian akhir.</p>
        </div>
        <div class="major-grid">
          <article class="major-card major-tp">
            <div class="major-logo-frame"><img class="major-logo" src="assets/img/TP.png" alt="Logo Teknik Pemesinan"></div>
            <div><h3>Teknik Pemesinan</h3><p>Manufaktur dan mesin industri</p></div>
          </article>
          <article class="major-card major-tkr">
            <div class="major-logo-frame"><img class="major-logo" src="assets/img/TKR.png" alt="Logo Teknik Kendaraan Ringan"></div>
            <div><h3>Teknik Kendaraan Ringan</h3><p>Pemeliharaan kendaraan otomotif</p></div>
          </article>
          <article class="major-card major-mp">
            <div class="major-logo-frame"><img class="major-logo" src="assets/img/MP.png" alt="Logo Manajemen Perkantoran"></div>
            <div><h3>Manajemen Perkantoran</h3><p>Administrasi dan Layanan Bisnis</p></div>
          </article>
          <article class="major-card major-tkj">
            <div class="major-logo-frame"><img class="major-logo" src="assets/img/TKJ.png" alt="Logo Teknik Komputer dan Jaringan"></div>
            <div><h3>Teknik Komputer &amp; Jaringan</h3><p>Jaringan dan teknologi informasi</p></div>
          </article>
        </div>
      </div>
    </section>

    <section class="section section-tinted" id="alur">
      <div class="container">
        <div class="section-heading">
          <div>
            <span class="section-label">Alur Pelaksanaan</span>
            <h2>Empat tahap PKL terintegrasi</h2>
          </div>
        </div>
        <ol class="process-grid">
          <li>
            <span class="process-number">1</span>
            <h3>Plotting</h3>
            <p>Hubin menetapkan DU/DI, pembimbing, serta penempatan murid.</p>
          </li>
          <li>
            <span class="process-number">2</span>
            <h3>Jurnal &amp; GPS</h3>
            <p>Murid mengunggah kegiatan, foto bukti, dan koordinat lokasi.</p>
          </li>
          <li>
            <span class="process-number">3</span>
            <h3>Validasi</h3>
            <p>Pembimbing memeriksa jurnal dan kunjungan ke DU/DI.</p>
          </li>
          <li>
            <span class="process-number">4</span>
            <h3>Nilai Akhir</h3>
            <p>Blanko penilaian otomatis dan siap dicetak ke PDF.</p>
          </li>
        </ol>
      </div>
    </section>
  </main>

  <footer class="site-footer">
    <div class="container footer-grid">
      <div class="footer-brand">
        <img src="assets/img/logo-pgri.png" alt="" aria-hidden="true">
        <div>
          <strong>SMKS TI PGRI 11 SERPONG</strong>
          <span>Sistem Informasi Praktik Kerja Lapangan</span>
        </div>
      </div>
      <p>Jl. Pahlawan Seribu No.60 RT.010/004<br>Kel. Cilenggang Kec. Serpong Pos.15310<br>Kota Tangerang Selatan<br> Email: smktipgri11serpong@gmail.com</p>
      <p class="footer-service"><strong>Info Layanan</strong><br>Senin–Jumat, 07.30–15.00 WIB<br>Hubungi Humas/Hubin</p>
      <div class="footer-links">
        <a href="#jurusan">Kompetensi Keahlian</a>
        <a href="#alur">Alur PKL</a>
        <!--<a href="login.php">Portal Login</a>-->
      </div>
    </div>
    <div class="container footer-bottom">
      <span>&copy; <?= date('Y') ?> SMKS TI PGRI 11 SERPONG</span>
    </div>
  </footer>
</body>
</html>
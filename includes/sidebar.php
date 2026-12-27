<?php
$role = $_SESSION['user']['role'];
$base = '/sipklvhatzer/' . $role;
$current = basename($_SERVER['PHP_SELF']);

function sidebar_icon(string $name): string {
  $icons = [
    'dashboard' => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>',
    'account' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="4"/><path d="M2 21c.7-4.2 3.1-6.5 7-6.5S15.3 16.8 16 21M16 5l2 2 4-4"/></svg>',
    'master' => '<svg viewBox="0 0 24 24" aria-hidden="true"><ellipse cx="12" cy="5" rx="8" ry="3"/><path d="M4 5v6c0 1.7 3.6 3 8 3s8-1.3 8-3V5M4 11v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/></svg>',
    'journal' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12a2 2 0 0 1 2 2v14H6a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3Z"/><path d="M6 3v16M9 8h8M9 12h8M9 16h5"/></svg>',
    'assessment' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 3h16v18H4zM8 7h8M8 11h8M8 15h5"/></svg>',
    'backup' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12M7 10l5 5 5-5"/><path d="M4 19h16"/></svg>',
    'profile' => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4.5 3.5-7 8-7s7.2 2.5 8 7"/></svg>',
    'home' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11l9-8 9 8M5 10v10h14V10M9 20v-6h6v6"/></svg>',
    'logout' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h5M14 8l4 4-4 4M8 12h10"/></svg>',
  ];
  return $icons[$name] ?? $icons['dashboard'];
}
?>
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <img src="/sipklvhatzer/assets/img/logo-pgri.png" alt="Logo Sekolah">
    <div>
      <strong>SIPKL</strong>
      <span>Panel Sekolah</span>
    </div>
  </div>

  <div class="sidebar-user">
    <strong><?= htmlspecialchars($_SESSION['user']['nama_lengkap']) ?></strong>
    <span class="sidebar-role-badge"><?= htmlspecialchars($role === 'admin' ? 'Admin' : ucfirst($role)) ?></span>
  </div>

  <nav class="sidebar-nav" aria-label="Navigasi <?= htmlspecialchars($role) ?>">
    <p class="sidebar-group">Menu Utama</p>
    <a class="sidebar-link <?= $current === 'dashboard.php' ? 'active' : '' ?>" href="<?= $base ?>/dashboard.php">
      <span class="sidebar-icon"><?= sidebar_icon('dashboard') ?></span> Dashboard
    </a>

    <?php if ($role === 'admin'): ?>
      <p class="sidebar-group">Administrasi</p>
      <a class="sidebar-link <?= $current === 'akun.php' ? 'active' : '' ?>" href="/sipklvhatzer/admin/akun.php">
        <span class="sidebar-icon"><?= sidebar_icon('account') ?></span> Manajemen Akun
      </a>
      <a class="sidebar-link <?= $current === 'master.php' ? 'active' : '' ?>" href="/sipklvhatzer/admin/master.php">
        <span class="sidebar-icon"><?= sidebar_icon('master') ?></span> Data Master
      </a>
      <p class="sidebar-group">Operasional PKL</p>
      <a class="sidebar-link <?= $current === 'jurnal.php' ? 'active' : '' ?>" href="/sipklvhatzer/admin/jurnal.php">
        <span class="sidebar-icon"><?= sidebar_icon('journal') ?></span> Data Jurnal
      </a>
      <a class="sidebar-link <?= $current === 'monitoring.php' ? 'active' : '' ?>" href="/sipklvhatzer/admin/monitoring.php">
        <span class="sidebar-icon"><?= sidebar_icon('master') ?></span> Monitoring Pembimbing
      </a>
      <a class="sidebar-link <?= $current === 'backup.php' ? 'active' : '' ?>" href="/sipklvhatzer/admin/backup.php">
        <span class="sidebar-icon"><?= sidebar_icon('backup') ?></span> Backup Data
      </a>
      <a class="sidebar-link <?= $current === 'profil.php' ? 'active' : '' ?>" href="/sipklvhatzer/admin/profil.php">
        <span class="sidebar-icon"><?= sidebar_icon('profile') ?></span> Profil Administrator
      </a>
    <?php elseif ($role === 'pembimbing'): ?>
      <p class="sidebar-group">Operasional PKL</p>
      <a class="sidebar-link <?= $current === 'jurnal.php' ? 'active' : '' ?>" href="<?= $base ?>/jurnal.php">
        <span class="sidebar-icon"><?= sidebar_icon('journal') ?></span> Validasi Jurnal
      </a>
      <a class="sidebar-link <?= $current === 'penilaian.php' ? 'active' : '' ?>" href="<?= $base ?>/penilaian.php">
        <span class="sidebar-icon"><?= sidebar_icon('assessment') ?></span> Penilaian PKL
      </a>
      <a class="sidebar-link <?= $current === 'monitoring.php' ? 'active' : '' ?>" href="<?= $base ?>/monitoring.php">
        <span class="sidebar-icon"><?= sidebar_icon('master') ?></span> Monitoring
      </a>
      <a class="sidebar-link <?= $current === 'profil.php' ? 'active' : '' ?>" href="<?= $base ?>/profil.php">
        <span class="sidebar-icon"><?= sidebar_icon('profile') ?></span> Profil
      </a>
    <?php else: ?>
      <a class="sidebar-link <?= $current === 'jurnal.php' ? 'active' : '' ?>" href="<?= $base ?>/jurnal.php">
        <span class="sidebar-icon"><?= sidebar_icon('journal') ?></span> Absensi & Jurnal
      </a>
      <a class="sidebar-link <?= $current === 'penilaian.php' ? 'active' : '' ?>" href="<?= $base ?>/penilaian.php">
        <span class="sidebar-icon"><?= sidebar_icon('assessment') ?></span> Penilaian PKL
      </a>
      <a class="sidebar-link <?= $current === 'profil.php' ? 'active' : '' ?>" href="<?= $base ?>/profil.php">
        <span class="sidebar-icon"><?= sidebar_icon('profile') ?></span> Profil Saya
      </a>
    <?php endif; ?>
  </nav>

  <div class="sidebar-footer">
    <a class="sidebar-link" href="/sipklvhatzer/index.php">
      <span class="sidebar-icon"><?= sidebar_icon('home') ?></span> Beranda
    </a>
    <a class="sidebar-link logout-link" href="/sipklvhatzer/logout.php">
      <span class="sidebar-icon"><?= sidebar_icon('logout') ?></span> Keluar
    </a>
  </div>
</aside>
<script>
function toggleSidebar() {
  document.getElementById('sidebar').classList.toggle('open');
}
</script>
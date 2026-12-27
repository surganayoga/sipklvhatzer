<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_role(['pembimbing']);

$uid=(int)$_SESSION['user']['id'];
$pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS foto_path VARCHAR(255) DEFAULT NULL");
$flash='';
$flashError='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  $nama=trim($_POST['nama_lengkap']??'');
  $username=trim($_POST['username']??'');
  $password=$_POST['password']??'';
  $fotoPath=null;
  if(!empty($_FILES['foto']['name'])){
    $allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES['foto']['tmp_name']);
    if(!isset($allowed[$mime])||$_FILES['foto']['size']>3*1024*1024){$flashError='Foto harus JPG/PNG/WEBP maksimal 3 MB.';}
    else{
      $dir=__DIR__.'/../uploads/pembimbing'; if(!is_dir($dir))mkdir($dir,0775,true);
      $filename='pembimbing_'.$uid.'_'.date('Ymd_His').'_'.$allowed[$mime];
      if(move_uploaded_file($_FILES['foto']['tmp_name'],$dir.'/'.$filename))$fotoPath='uploads/pembimbing/'.$filename;else$flashError='Foto gagal disimpan.';
    }
  }
  if($flashError===''){
    try{
      $sql="UPDATE users SET nama_lengkap=:nama, username=:username".($password!==''?", password_hash=:password_hash":"").($fotoPath?", foto_path=:foto":"")." WHERE id=:id AND role='pembimbing'";
      $params=['nama'=>$nama,'username'=>$username,'id'=>$uid];if($password!=='')$params['password_hash']=password_hash($password,PASSWORD_BCRYPT);if($fotoPath)$params['foto']=$fotoPath;
      $pdo->prepare($sql)->execute($params);
      $_SESSION['user']['nama_lengkap']=$nama;$_SESSION['user']['username']=$username;$flash='Profil pembimbing berhasil diperbarui.';
    }catch(PDOException $e){$flashError=strpos($e->getMessage(),'1062')!==false?'Username sudah digunakan.':'Gagal menyimpan profil.';}
  }
}
$stmt=$pdo->prepare("SELECT nama_lengkap,username,nis_nip,jurusan,foto_path FROM users WHERE id=:id");
$stmt->execute(['id'=>$uid]);$profile=$stmt->fetch();
$initial=strtoupper(substr($profile['nama_lengkap'],0,1));
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>Profil Pembimbing — SIPKL</title><link rel="stylesheet" href="/sipklvhatzer/assets/css/dashboard.css?v=20261226"></head>
<body><div class="dashboard-shell"><?php include __DIR__.'/../includes/sidebar.php';?><main class="dashboard-main"><div class="dashboard-container">
<header class="page-header"><button class="mobile-menu" type="button" onclick="toggleSidebar()">&#9776;</button><div class="page-header-copy"><small>Pengaturan Akun</small><h1>Profil Pembimbing</h1><p>Kelola identitas dan foto akun pembimbing.</p></div></header>
<?php if($flash):?><div class="placement-card"><p><?=htmlspecialchars($flash)?></p></div><?php endif;if($flashError):?><div class="placement-card" style="border-color:#fecaca;background:#fef2f2"><p style="color:#b91c1c"><?=htmlspecialchars($flashError)?></p></div><?php endif;?>
<section class="panel" style="padding:16px"><form method="POST" enctype="multipart/form-data" class="profile-card"><aside class="profile-photo-column"><div class="profile-avatar" id="profileAvatar"><?php if(!empty($profile['foto_path'])):?><img id="profilePhoto" src="/sipklvhatzer/<?=htmlspecialchars($profile['foto_path'])?>" alt="Foto pembimbing"><?php else:?><span><?=htmlspecialchars($initial)?></span><?php endif;?></div><div class="profile-photo-info"><strong><?=htmlspecialchars($profile['nama_lengkap'])?></strong><span>Pembimbing &bull; <?=htmlspecialchars($profile['nis_nip']??'-')?></span></div><label class="profile-upload-button" for="pFoto"><svg viewBox="0 0 24 24"><path d="M4 7h3l2-3h6l2 3h3v12H4z"/><circle cx="12" cy="13" r="3"/></svg>Pilih Foto</label><input id="pFoto" class="profile-file-input" type="file" name="foto" accept="image/jpeg,image/png,image/webp" onchange="previewProfile(this)"><small class="profile-upload-help">JPG, PNG, atau WEBP. Maksimal 3 MB.</small></aside>
<div class="profile-form"><input type="hidden" name="csrf_token" value="<?=htmlspecialchars(csrf_token())?>"><label class="admin-field">Nama Lengkap<input name="nama_lengkap" value="<?=htmlspecialchars($profile['nama_lengkap'])?>" required></label><label class="admin-field">Username<input name="username" value="<?=htmlspecialchars($profile['username'])?>" required></label><label class="admin-field">NIS / NIP<input value="<?=htmlspecialchars($profile['nis_nip']??'-')?>" readonly></label><label class="admin-field">Role<input value="Pembimbing" readonly></label><label class="admin-field" style="grid-column:1/-1">Password Baru<div class="password-input-wrap"><input id="profilePassword" type="password" name="password" minlength="8" placeholder="Kosongkan jika tidak ingin mengubah"><button type="button" class="password-toggle" onclick="togglePassword()">&#128065;</button></div></label><div style="grid-column:1/-1;display:flex;justify-content:flex-end"><button type="submit" class="admin-submit">Simpan Profil</button></div></div></form></section>
</div></main></div>
<script>function previewProfile(i){if(i.files&&i.files[0]){const r=new FileReader;r.onload=e=>{document.getElementById('profileAvatar').innerHTML='<img alt=\"Preview\" src=\"'+e.target.result+'\">'};r.readAsDataURL(i.files[0])}}function togglePassword(){const i=document.getElementById('profilePassword');i.type=i.type==='password'?'text':'password'}</script></body></html>

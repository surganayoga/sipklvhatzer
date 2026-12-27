CREATE DATABASE IF NOT EXISTS sipkl_pgri11_serpong
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE sipkl_pgri11_serpong;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nama_lengkap VARCHAR(120) NOT NULL,
  role ENUM('admin','pembimbing','siswa') NOT NULL,
  nis_nip VARCHAR(40) DEFAULT NULL,
  jurusan ENUM('TP','TKR','MP','TKJ') DEFAULT NULL,
  kelas VARCHAR(30) DEFAULT NULL,
  foto_path VARCHAR(255) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE jurusan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(10) NOT NULL UNIQUE,
  nama VARCHAR(150) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE dudi (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama_perusahaan VARCHAR(150) NOT NULL,
  alamat_perusahaan TEXT NOT NULL,
  bidang VARCHAR(100) DEFAULT NULL,
  kontak VARCHAR(60) DEFAULT NULL,
  latitude DECIMAL(10,7) DEFAULT NULL,
  longitude DECIMAL(10,7) DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE penempatan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  siswa_user_id INT NOT NULL,
  pembimbing_user_id INT NOT NULL,
  dudi_id INT NOT NULL,
  periode VARCHAR(50) NOT NULL,
  status ENUM('Aktif','Selesai','Pending') NOT NULL DEFAULT 'Aktif',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_pen_siswa FOREIGN KEY (siswa_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_pen_pemb FOREIGN KEY (pembimbing_user_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_pen_dudi FOREIGN KEY (dudi_id) REFERENCES dudi(id) ON DELETE RESTRICT
);

CREATE TABLE jurnal_harian (
  id INT AUTO_INCREMENT PRIMARY KEY,
  siswa_user_id INT NOT NULL,
  penempatan_id INT NOT NULL,
  tanggal DATE NOT NULL,
  status_hadir ENUM('Hadir','Izin','Sakit') NOT NULL DEFAULT 'Hadir',
  uraian_kegiatan TEXT NOT NULL,
  foto_path VARCHAR(255) DEFAULT NULL,
  latitude DECIMAL(10,7) DEFAULT NULL,
  longitude DECIMAL(10,7) DEFAULT NULL,
  status_validasi ENUM('Menunggu','Disetujui','Revisi') NOT NULL DEFAULT 'Menunggu',
  catatan_pembimbing TEXT DEFAULT NULL,
  divalidasi_oleh INT DEFAULT NULL,
  divalidasi_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_jur_siswa FOREIGN KEY (siswa_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_jur_pen FOREIGN KEY (penempatan_id) REFERENCES penempatan(id) ON DELETE CASCADE
);

CREATE TABLE kunjungan_monitoring (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pembimbing_user_id INT NOT NULL,
  dudi_id INT NOT NULL,
  tanggal_kunjungan DATE NOT NULL,
  catatan_monitoring TEXT NOT NULL,
  foto_path VARCHAR(255) DEFAULT NULL,
  latitude DECIMAL(10,7) DEFAULT NULL,
  longitude DECIMAL(10,7) DEFAULT NULL,
  sent_status ENUM('Draft','Dikirim','Diterima','Perlu Revisi') NOT NULL DEFAULT 'Draft',
  sent_at DATETIME DEFAULT NULL,
  admin_note TEXT DEFAULT NULL,
  admin_status_at DATETIME DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mon_pemb FOREIGN KEY (pembimbing_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_mon_dudi FOREIGN KEY (dudi_id) REFERENCES dudi(id) ON DELETE CASCADE
);

CREATE TABLE penilaian_pkl (
  id INT AUTO_INCREMENT PRIMARY KEY,
  siswa_user_id INT NOT NULL UNIQUE,
  penempatan_id INT NOT NULL,
  n1_mutu_kerja TINYINT UNSIGNED NOT NULL DEFAULT 0,
  n2_absensi_rajin TINYINT UNSIGNED NOT NULL DEFAULT 0,
  n3_penguasaan_kerja TINYINT UNSIGNED NOT NULL DEFAULT 0,
  n3_daya_tangkap TINYINT UNSIGNED NOT NULL DEFAULT 0,
  n4_inisiatif TINYINT UNSIGNED NOT NULL DEFAULT 0,
  n4_tanggung_jawab TINYINT UNSIGNED NOT NULL DEFAULT 0,
  n4_kerjasama TINYINT UNSIGNED NOT NULL DEFAULT 0,
  n5_laporan_sidang TINYINT UNSIGNED NOT NULL DEFAULT 0,
  kkm DECIMAL(5,2) NOT NULL DEFAULT 75.00,
  updated_by INT DEFAULT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_nil_siswa FOREIGN KEY (siswa_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_nil_pen FOREIGN KEY (penempatan_id) REFERENCES penempatan(id) ON DELETE CASCADE
);

CREATE TABLE backup_logs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  dibuat_oleh INT NOT NULL,
  nama_file VARCHAR(255) NOT NULL,
  format_file ENUM('SQL','JSON') NOT NULL DEFAULT 'SQL',
  ukuran_bytes BIGINT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_bkp_user FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE CASCADE
);

-- Password awal untuk semua akun seed: PklSerpong2026!
INSERT INTO users (username, password_hash, nama_lengkap, role, nis_nip, jurusan, kelas) VALUES
('admin_hubin', '$2y$10$vnl3v01RYPJUoS9CRs/SpOhgmL9DBJnGliwUjbr7WaU0D0kJyCExS', 'Koordinator Hubin Serpong', 'admin', 'ADM-01', NULL, NULL),
('pemb_ahmad', '$2y$10$vnl3v01RYPJUoS9CRs/SpOhgmL9DBJnGliwUjbr7WaU0D0kJyCExS', 'Drs. Ahmad Fauzi', 'pembimbing', 'NIP-198201', 'TKJ', NULL),
('siswa_budi', '$2y$10$vnl3v01RYPJUoS9CRs/SpOhgmL9DBJnGliwUjbr7WaU0D0kJyCExS', 'Budi Santoso', 'siswa', '24251001', 'TKJ', 'XII TKJ 1'),
('siswa_siti', '$2y$10$vnl3v01RYPJUoS9CRs/SpOhgmL9DBJnGliwUjbr7WaU0D0kJyCExS', 'Siti Rahmawati', 'siswa', '24251002', 'MP', 'XII MP 1');

INSERT INTO jurusan (kode, nama) VALUES
('TP', 'Teknik Pemesinan'),
('TKR', 'Teknik Kendaraan Ringan'),
('MP', 'Manajemen Perkantoran'),
('TKJ', 'Teknik Komputer dan Jaringan');

INSERT INTO dudi (nama_perusahaan, alamat_perusahaan, bidang, latitude, longitude) VALUES
('PT Telkom Akses Serpong', 'Jl. Pahlawan Seribu No. 12, BSD, Tangerang Selatan', 'Jaringan & Telekomunikasi', -6.3021000, 106.6522000),
('CV Karya Mandiri Sentosa', 'Jl. Raya Serpong KM 7, Tangerang Selatan', 'Administrasi & Perkantoran', -6.2615000, 106.6641000);

INSERT INTO penempatan (siswa_user_id, pembimbing_user_id, dudi_id, periode, status) VALUES
(3, 2, 1, '2026/2027 - Semester 1', 'Aktif'),
(4, 2, 2, '2026/2027 - Semester 1', 'Aktif');
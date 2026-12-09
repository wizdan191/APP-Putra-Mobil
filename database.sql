-- Database: db_putra_mobil
CREATE DATABASE IF NOT EXISTS db_putra_mobil;
USE db_putra_mobil;

DROP TABLE IF EXISTS ulasan;
DROP TABLE IF EXISTS pembayaran;
DROP TABLE IF EXISTS pemakaian_sparepart;
DROP TABLE IF EXISTS servis;
DROP TABLE IF EXISTS booking;
DROP TABLE IF EXISTS layanan;
DROP TABLE IF EXISTS sparepart;
DROP TABLE IF EXISTS kendaraan;
DROP TABLE IF EXISTS pelanggan;
DROP TABLE IF EXISTS mekanik;
DROP TABLE IF EXISTS users;

CREATE TABLE users (
    id_user INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('pelanggan', 'admin', 'mekanik', 'pemilik') NOT NULL,
    status TINYINT DEFAULT 1,
    failed_attempts INT DEFAULT 0,
    locked_until DATETIME NULL,
    security_pin VARCHAR(255) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE pelanggan (
    id_pelanggan INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT,
    nama_pelanggan VARCHAR(100) NOT NULL,
    no_hp VARCHAR(20) NOT NULL,
    email VARCHAR(100),
    alamat TEXT,
    FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE CASCADE
);

CREATE TABLE kendaraan (
    id_kendaraan INT AUTO_INCREMENT PRIMARY KEY,
    id_pelanggan INT NOT NULL,
    no_polisi VARCHAR(15) UNIQUE NOT NULL,
    merk VARCHAR(50) NOT NULL,
    model VARCHAR(50) NOT NULL,
    tahun YEAR NOT NULL,
    FOREIGN KEY (id_pelanggan) REFERENCES pelanggan(id_pelanggan) ON DELETE CASCADE
);

CREATE TABLE sparepart (
    id_sparepart INT AUTO_INCREMENT PRIMARY KEY,
    kode_sparepart VARCHAR(30) UNIQUE NOT NULL,
    nama_sparepart VARCHAR(100) NOT NULL,
    satuan VARCHAR(20) NOT NULL,
    stok INT NOT NULL DEFAULT 0,
    stok_minimum INT NOT NULL DEFAULT 5,
    harga_beli DECIMAL(12,2) NOT NULL,
    harga_jual DECIMAL(12,2) NOT NULL
);

CREATE TABLE layanan (
    id_layanan INT AUTO_INCREMENT PRIMARY KEY,
    nama_layanan VARCHAR(100) NOT NULL,
    deskripsi TEXT,
    tarif_estimasi DECIMAL(12,2) NOT NULL,
    durasi_estimasi INT NOT NULL COMMENT 'dalam menit',
    status TINYINT DEFAULT 1
);

CREATE TABLE mekanik (
    id_mekanik INT AUTO_INCREMENT PRIMARY KEY,
    id_user INT NOT NULL,
    nama_mekanik VARCHAR(100) NOT NULL,
    no_hp VARCHAR(20),
    status ENUM('Aktif', 'Nonaktif') DEFAULT 'Aktif',
    FOREIGN KEY (id_user) REFERENCES users(id_user) ON DELETE CASCADE
);

CREATE TABLE booking (
    id_booking INT AUTO_INCREMENT PRIMARY KEY,
    kode_booking VARCHAR(30) UNIQUE NOT NULL,
    id_pelanggan INT NOT NULL,
    id_kendaraan INT NOT NULL,
    tanggal_booking DATE NOT NULL,
    slot_waktu TIME NOT NULL,
    keluhan TEXT NOT NULL,
    status_booking ENUM('Menunggu Konfirmasi', 'Dikonfirmasi', 'Kendaraan Diterima', 'Pemeriksaan', 'Proses Pengerjaan', 'Menunggu Sparepart', 'Selesai', 'Dibatalkan') DEFAULT 'Menunggu Konfirmasi',
    catatan_admin TEXT,
    FOREIGN KEY (id_pelanggan) REFERENCES pelanggan(id_pelanggan) ON DELETE CASCADE,
    FOREIGN KEY (id_kendaraan) REFERENCES kendaraan(id_kendaraan) ON DELETE CASCADE
);

CREATE TABLE servis (
    id_servis INT AUTO_INCREMENT PRIMARY KEY,
    id_booking INT UNIQUE,
    id_mekanik INT,
    tanggal_masuk DATETIME DEFAULT CURRENT_TIMESTAMP,
    tanggal_selesai DATETIME,
    hasil_pemeriksaan TEXT,
    tindakan TEXT,
    status_servis ENUM('Pemeriksaan', 'Proses Pengerjaan', 'Menunggu Sparepart', 'Selesai') DEFAULT 'Pemeriksaan',
    total_biaya DECIMAL(12,2) DEFAULT 0,
    FOREIGN KEY (id_booking) REFERENCES booking(id_booking) ON DELETE CASCADE,
    FOREIGN KEY (id_mekanik) REFERENCES mekanik(id_mekanik) ON DELETE SET NULL
);

CREATE TABLE pemakaian_sparepart (
    id_pemakaian INT AUTO_INCREMENT PRIMARY KEY,
    id_servis INT NOT NULL,
    id_sparepart INT NOT NULL,
    jumlah INT NOT NULL,
    harga_satuan DECIMAL(12,2) NOT NULL,
    subtotal DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (id_servis) REFERENCES servis(id_servis) ON DELETE CASCADE,
    FOREIGN KEY (id_sparepart) REFERENCES sparepart(id_sparepart) ON DELETE CASCADE
);

CREATE TABLE pembayaran (
    id_pembayaran INT AUTO_INCREMENT PRIMARY KEY,
    id_servis INT UNIQUE NOT NULL,
    tanggal_bayar DATETIME DEFAULT CURRENT_TIMESTAMP,
    metode VARCHAR(30) DEFAULT 'Tunai',
    jumlah_bayar DECIMAL(12,2) NOT NULL,
    status_bayar ENUM('Belum Lunas', 'Lunas') DEFAULT 'Lunas',
    FOREIGN KEY (id_servis) REFERENCES servis(id_servis) ON DELETE CASCADE
);

CREATE TABLE ulasan (
    id_ulasan INT AUTO_INCREMENT PRIMARY KEY,
    id_booking INT UNIQUE NOT NULL,
    id_pelanggan INT NOT NULL,
    rating TINYINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    komentar TEXT NOT NULL,
    tanggapan_pemilik TEXT NULL,
    tanggal_ulasan DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_booking) REFERENCES booking(id_booking) ON DELETE CASCADE,
    FOREIGN KEY (id_pelanggan) REFERENCES pelanggan(id_pelanggan) ON DELETE CASCADE
);

INSERT INTO users (username, password, role, status, failed_attempts, locked_until, security_pin) VALUES 
('admin', MD5('admin123'), 'admin', 1, 0, NULL, NULL),
('budi_mekanik', MD5('mekanik123'), 'mekanik', 1, 0, NULL, NULL),
('wijdan', MD5('wijdan123'), 'pelanggan', 1, 0, NULL, NULL),
('pemilik', MD5('pemilik123'), 'pemilik', 1, 0, NULL, MD5('123456'));

INSERT INTO pelanggan (id_user, nama_pelanggan, no_hp, email, alamat) VALUES 
(3, 'Wijdan Fatkharudin Bahri', '081234567890', 'wijdan@mail.com', 'Kebon Jeruk, Jakarta Barat');

INSERT INTO kendaraan (id_pelanggan, no_polisi, merk, model, tahun) VALUES 
(1, 'B 1234 WJB', 'Toyota', 'Avanza', 2022),
(1, 'B 5678 XYZ', 'Honda', 'Civic Turbo', 2023);

INSERT INTO mekanik (id_user, nama_mekanik, no_hp, status) VALUES 
(2, 'Budi Santoso', '081987654321', 'Aktif');

INSERT INTO layanan (nama_layanan, deskripsi, tarif_estimasi, durasi_estimasi) VALUES 
('Tune Up Mesin', 'Pembersihan karburator/injector, cek busi, filter udara, dan setelan mesin.', 250000.00, 60),
('Ganti Oli & Filter', 'Penggantian oli mesin berkala dan filter oli baru.', 150000.00, 30),
('Servis Rem & Kaki-kaki', 'Pengecekan dan pembersihan kampas rem serta suspensi kendaraan.', 200000.00, 45),
('General Checkup 50 Poin', 'Pemeriksaan menyeluruh sistem kelistrikan, mesin, dan AC.', 300000.00, 90);

INSERT INTO sparepart (kode_sparepart, nama_sparepart, satuan, stok, stok_minimum, harga_beli, harga_jual) VALUES
-- Jenis Oli Mesin & Transmisi Resmi (API / JASO / SNI Terdaftar)
('OLI-001', 'Toyota Motor Oil (TMO) Synthetic 0W-20 API SN 4L', 'Galon', 30, 6, 385000.00, 465000.00),
('OLI-002', 'Toyota Motor Oil (TMO) Synthetic 5W-30 API SN 4L', 'Galon', 35, 6, 360000.00, 435000.00),
('OLI-003', 'Toyota Motor Oil (TMO) 10W-40 API SN 4L', 'Galon', 28, 5, 315000.00, 380000.00),
('OLI-004', 'Honda E-Pro Gold 0W-20 API SN Synthetic 4L', 'Galon', 22, 5, 410000.00, 495000.00),
('OLI-005', 'Honda Blue Oil 5W-30 API SN 4L', 'Galon', 20, 4, 345000.00, 415000.00),
('OLI-006', 'Shell Helix HX7 5W-40 Synthetic 4L', 'Galon', 24, 5, 330000.00, 395000.00),
('OLI-007', 'Shell Helix HX6 10W-40 API SN Plus 4L', 'Galon', 26, 5, 265000.00, 325000.00),
('OLI-008', 'Pertamina Fastron Gold 0W-20 API SN/CF 4L', 'Galon', 25, 5, 355000.00, 425000.00),
('OLI-009', 'Pertamina Fastron Techno 10W-40 API SN 4L', 'Galon', 32, 6, 250000.00, 305000.00),
('OLI-010', 'Pertamina Mesran Super 20W-50 API SG 4L', 'Galon', 20, 4, 155000.00, 195000.00),
('OLI-011', 'Motul H-Tech 100 Plus 5W-30 API SN 4L', 'Galon', 15, 3, 460000.00, 550000.00),
('OLI-012', 'Castrol Magnatec Professional 5W-30 4L', 'Galon', 18, 4, 375000.00, 450000.00),
('OLI-013', 'Oli Gardan / Gear Oil SAE 90 API GL-5 1L', 'Botol', 40, 8, 55000.00, 75000.00),
('OLI-014', 'Oli Transmisi Matik ATF DEXRON III / CVT 1L', 'Botol', 30, 6, 85000.00, 115000.00),

-- Sparepart Resmi Terdaftar (Filter, Rem, Pengapian, Kaki-Kaki & Kelistrikan)
('SP-001', 'Filter Oli Original Toyota 90915-YZZD2 (Avanza/Xenia/Rush)', 'Pcs', 25, 5, 32000.00, 45000.00),
('SP-002', 'Filter Oli Original Honda 15400-RTA-003 (Jazz/Civic/HR-V)', 'Pcs', 20, 4, 42000.00, 58000.00),
('SP-003', 'Filter Udara Mesin (Air Filter) OEM Avanza/Veloz', 'Pcs', 18, 4, 65000.00, 90000.00),
('SP-004', 'Filter Kabin / AC (Cabin Air Filter) Karbon Aktif', 'Pcs', 22, 4, 55000.00, 80000.00),
('SP-005', 'Kampas Rem Depan (Brake Pad Front) Set OEM', 'Set', 14, 3, 210000.00, 285000.00),
('SP-006', 'Kampas Rem Belakang / Brake Shoe Set OEM', 'Set', 12, 3, 185000.00, 250000.00),
('SP-007', 'Busi Iridium IX NGK / Denso Original (1 Pc)', 'Pcs', 36, 8, 78000.00, 105000.00),
('SP-008', 'Busi Standar Nickel Original (1 Pc)', 'Pcs', 40, 8, 28000.00, 42000.00),
('SP-009', 'Aki Mobil Maintenance Free (MF) NS60 / 46B24L 12V 45Ah', 'Unit', 10, 2, 720000.00, 860000.00),
('SP-010', 'Wiper Blade Depan Set (Karet Frameless 22" + 16")', 'Set', 24, 5, 65000.00, 95000.00),
('SP-011', 'V-Belt / Fan Belt Alternator & AC OEM', 'Pcs', 16, 3, 95000.00, 135000.00),
('SP-012', 'Minyak Rem (Brake Fluid) DOT 3 / DOT 4 500ml', 'Botol', 25, 5, 35000.00, 52000.00),
('SP-013', 'Air Radiator Coolant Long Life Pre-Mixed 4L', 'Galon', 20, 4, 110000.00, 145000.00),
('SP-014', 'Link Stabilizer & Shock Absorber Depan Set', 'Set', 8, 2, 480000.00, 620000.00);

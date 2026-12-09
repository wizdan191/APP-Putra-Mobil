<?php
session_start();
include 'koneksi.php';

$error = '';
$success = '';

date_default_timezone_set('Asia/Jakarta');

function verifyUserPassword($inputPassword, $storedHash) {
    if (password_verify($inputPassword, $storedHash)) {
        return true;
    }
    return md5($inputPassword) === $storedHash;
}

// Handle Login dengan Proteksi Salah 3x = Jeda 15 Menit
if (isset($_POST['login'])) {
    $username = mysqli_real_escape_string($conn, trim($_POST['username']));
    $raw_password = $_POST['password'];
    $now = time();

    if (isset($_SESSION['login_locked_until']) && $now < $_SESSION['login_locked_until']) {
        $sisa_detik = $_SESSION['login_locked_until'] - $now;
        $menit = ceil($sisa_detik / 60);
        $error = "Terlalu banyak percobaan login gagal (3x)! Silakan tunggu <strong>{$menit} menit</strong> sebelum mencoba kembali.";
    } else {
        if (isset($_SESSION['login_locked_until']) && $now >= $_SESSION['login_locked_until']) {
            unset($_SESSION['login_locked_until']);
            $_SESSION['session_failed_attempts'] = 0;
        }

        $q = mysqli_query($conn, "SELECT * FROM users WHERE username='$username'");
        if (mysqli_num_rows($q) == 1) {
            $u = mysqli_fetch_assoc($q);

            if ($u['status'] == 0) {
                $error = "Akun Anda dinonaktifkan. Silakan hubungi Pemilik bengkel.";
            } elseif (!empty($u['locked_until']) && strtotime($u['locked_until']) > $now) {
                $sisa_detik = strtotime($u['locked_until']) - $now;
                $menit = ceil($sisa_detik / 60);
                $error = "Akun <strong>{$username}</strong> terkunci sementara karena salah password 3x. Silakan tunggu <strong>{$menit} menit</strong> lagi.";
            } else {
                if (!empty($u['locked_until']) && strtotime($u['locked_until']) <= $now) {
                    mysqli_query($conn, "UPDATE users SET failed_attempts=0, locked_until=NULL WHERE id_user=" . $u['id_user']);
                    $u['failed_attempts'] = 0;
                }

                if (verifyUserPassword($raw_password, $u['password'])) {
                    mysqli_query($conn, "UPDATE users SET failed_attempts=0, locked_until=NULL WHERE id_user=" . $u['id_user']);
                    unset($_SESSION['login_locked_until'], $_SESSION['session_failed_attempts']);
                    session_regenerate_id(true);

                    $_SESSION['id_user'] = $u['id_user'];
                    $_SESSION['username'] = $u['username'];
                    $_SESSION['role'] = $u['role'];
                    $_SESSION['last_activity'] = $now;

                    if ($u['role'] == 'pelanggan') {
                        $qp = mysqli_query($conn, "SELECT * FROM pelanggan WHERE id_user=" . $u['id_user']);
                        if (mysqli_num_rows($qp) > 0) {
                            $pel = mysqli_fetch_assoc($qp);
                            $_SESSION['id_pelanggan'] = $pel['id_pelanggan'];
                            $_SESSION['nama'] = $pel['nama_pelanggan'];
                        }
                    } elseif ($u['role'] == 'mekanik') {
                        $qm = mysqli_query($conn, "SELECT * FROM mekanik WHERE id_user=" . $u['id_user']);
                        if (mysqli_num_rows($qm) > 0) {
                            $mek = mysqli_fetch_assoc($qm);
                            $_SESSION['id_mekanik'] = $mek['id_mekanik'];
                            $_SESSION['nama'] = $mek['nama_mekanik'];
                        }
                    } else {
                        $_SESSION['nama'] = ucfirst($u['role']) . ' CV Putra Mobil';
                    }
                    header("Location: index.php");
                    exit();
                } else {
                    $attempts = (int)$u['failed_attempts'] + 1;
                    if ($attempts >= 3) {
                        $lock_time = date('Y-m-d H:i:s', $now + (15 * 60));
                        mysqli_query($conn, "UPDATE users SET failed_attempts=$attempts, locked_until='$lock_time' WHERE id_user=" . $u['id_user']);
                        $error = "Password salah 3 kali! Akun <strong>{$username}</strong> dikunci selama <strong>15 menit</strong> (hingga pukul " . date('H:i', strtotime($lock_time)) . " WIB).";
                    } else {
                        $sisa_coba = 3 - $attempts;
                        mysqli_query($conn, "UPDATE users SET failed_attempts=$attempts WHERE id_user=" . $u['id_user']);
                        $error = "Password salah! Sisa kesempatan mencoba: <strong>{$sisa_coba} kali</strong> sebelum jeda 15 menit.";
                    }
                }
            }
        } else {
            $sess_att = ($_SESSION['session_failed_attempts'] ?? 0) + 1;
            $_SESSION['session_failed_attempts'] = $sess_att;
            if ($sess_att >= 3) {
                $_SESSION['login_locked_until'] = $now + (15 * 60);
                $error = "Username atau password salah 3 kali! Akses login ditangguhkan selama <strong>15 menit</strong>.";
            } else {
                $sisa_coba = 3 - $sess_att;
                $error = "Username tidak ditemukan! Sisa kesempatan mencoba: <strong>{$sisa_coba} kali</strong> sebelum jeda 15 menit.";
            }
        }
    }
}

// Handle Register Pelanggan Baru
if (isset($_POST['register'])) {
    $username = mysqli_real_escape_string($conn, $_POST['username']);
    $password = md5($_POST['password']);
    $nama = mysqli_real_escape_string($conn, $_POST['nama_pelanggan']);
    $no_hp = mysqli_real_escape_string($conn, $_POST['no_hp']);
    $email = mysqli_real_escape_string($conn, $_POST['email']);
    $alamat = mysqli_real_escape_string($conn, $_POST['alamat']);

    $cek = mysqli_query($conn, "SELECT * FROM users WHERE username='$username'");
    if (mysqli_num_rows($cek) > 0) {
        $error = "Username sudah digunakan, silakan pilih yang lain.";
    } else {
        mysqli_query($conn, "INSERT INTO users (username, password, role) VALUES ('$username', '$password', 'pelanggan')");
        $new_user_id = mysqli_insert_id($conn);
        mysqli_query($conn, "INSERT INTO pelanggan (id_user, nama_pelanggan, no_hp, email, alamat) VALUES ('$new_user_id', '$nama', '$no_hp', '$email', '$alamat')");
        $success = "Registrasi berhasil! Silakan login menggunakan akun Anda.";
    }
}

// Handle Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: index.php");
    exit();
}

$role = $_SESSION['role'] ?? 'tamu';
$page = $_GET['page'] ?? 'dashboard';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Informasi CV Putra Mobil - Skripsi Berbasis Web (RAD)</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-slate-50 font-sans text-slate-800">

    <!-- Header / Navbar -->
    <header class="bg-blue-900 text-white shadow-md sticky top-0 z-50">
        <div class="container mx-auto px-4 py-3 flex justify-between items-center">
            <div class="flex items-center space-x-3">
                <div class="bg-yellow-400 text-blue-900 font-bold p-2 rounded-lg shadow">
                    <i class="fa-solid fa-car-burst text-lg"></i>
                </div>
                <div>
                    <h1 class="text-lg font-bold tracking-wide">CV PUTRA MOBIL</h1>
                    <p class="text-xs text-blue-200">Sistem Booking & Monitoring Perawatan Mobil (RAD)</p>
                </div>
            </div>

            <div class="flex items-center space-x-4 text-sm">
                <?php if ($role == 'tamu'): ?>
                    <a href="index.php?page=login" class="bg-yellow-400 text-blue-900 font-semibold px-4 py-2 rounded-lg hover:bg-yellow-300 transition shadow"><i class="fa-solid fa-right-to-bracket"></i> Login</a>
                    <a href="index.php?page=register" class="bg-blue-700 text-white font-semibold px-4 py-2 rounded-lg hover:bg-blue-600 transition shadow"><i class="fa-solid fa-user-plus"></i> Registrasi Pelanggan</a>
                <?php else: ?>
                    <div class="flex items-center space-x-2 bg-blue-800 px-3 py-1.5 rounded-lg border border-blue-700">
                        <i class="fa-solid fa-circle-user text-yellow-400 text-base"></i>
                        <span><strong><?= $_SESSION['nama'] ?? ucfirst($role); ?></strong> <span class="text-xs bg-blue-700 px-2 py-0.5 rounded text-yellow-300 font-mono"><?= strtoupper($role); ?></span></span>
                    </div>
                    <a href="index.php?logout=true" class="bg-red-600 hover:bg-red-500 text-white px-3 py-1.5 rounded-lg transition text-xs font-semibold"><i class="fa-solid fa-power-off"></i> Keluar</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Main Container -->
    <main class="container mx-auto px-4 py-6">

        <?php if ($error): ?>
            <div class="bg-red-100 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded shadow" role="alert">
                <p><?= $error; ?></p>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="bg-emerald-100 border-l-4 border-emerald-500 text-emerald-700 p-4 mb-6 rounded shadow" role="alert">
                <p><?= $success; ?></p>
            </div>
        <?php endif; ?>

        <!-- ==================== HALAMAN TAMU / LANDING ==================== -->
        <?php if ($role == 'tamu'): ?>
            <?php if ($page == 'login'): ?>
                <div class="max-w-md mx-auto bg-white rounded-xl shadow-md border border-slate-200 p-8 my-8">
                    <div class="text-center mb-6">
                        <div class="bg-blue-100 text-blue-900 w-12 h-12 rounded-full flex items-center justify-center mx-auto mb-3 text-xl"><i class="fa-solid fa-lock"></i></div>
                        <h2 class="text-2xl font-bold text-blue-900">Login Sistem</h2>
                        <p class="text-xs text-slate-500 mt-1">Masuk untuk mengakses layanan CV Putra Mobil</p>
                    </div>
                    <form method="POST" action="">
                        <div class="mb-4">
                            <label class="block text-sm font-semibold mb-1">Username</label>
                            <input type="text" name="username" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50 focus:bg-white" required placeholder="Masukkan username...">
                        </div>
                        <div class="mb-6">
                            <label class="block text-sm font-semibold mb-1">Password</label>
                            <input type="password" name="password" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50 focus:bg-white" required placeholder="Masukkan password...">
                        </div>
                        <button type="submit" name="login" class="w-full bg-blue-600 text-white font-semibold py-2.5 rounded-lg hover:bg-blue-700 transition shadow">Masuk Sistem</button>
                    </form>
                    <div class="mt-6 text-center text-xs text-slate-500 border-t pt-4">
                        Belum punya akun? <a href="index.php?page=register" class="text-blue-600 font-semibold hover:underline">Registrasi Pelanggan Baru</a>
                    </div>
                    <div class="mt-4 bg-slate-50 p-3 rounded text-xs text-slate-600">
                        <strong>Demo Akun Cepat:</strong><br>
                        - Admin: <code>admin</code> / <code>admin123</code><br>
                        - Mekanik: <code>budi_mekanik</code> / <code>mekanik123</code><br>
                        - Pelanggan: <code>wijdan</code> / <code>wijdan123</code><br>
                        - Pemilik: <code>pemilik</code> / <code>pemilik123</code>
                    </div>
                </div>

            <?php elseif ($page == 'register'): ?>
                <div class="max-w-lg mx-auto bg-white rounded-xl shadow-md border border-slate-200 p-8 my-8">
                    <div class="text-center mb-6">
                        <div class="bg-emerald-100 text-emerald-900 w-12 h-12 rounded-full flex items-center justify-center mx-auto mb-3 text-xl"><i class="fa-solid fa-user-plus"></i></div>
                        <h2 class="text-2xl font-bold text-blue-900">Registrasi Pelanggan Baru</h2>
                        <p class="text-xs text-slate-500 mt-1">Daftar untuk melakukan booking service dan monitoring kendaraan</p>
                    </div>
                    <form method="POST" action="">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                            <div>
                                <label class="block text-sm font-semibold mb-1">Username</label>
                                <input type="text" name="username" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="Buat username">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold mb-1">Password</label>
                                <input type="password" name="password" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="Buat password">
                            </div>
                        </div>
                        <div class="mb-4">
                            <label class="block text-sm font-semibold mb-1">Nama Lengkap</label>
                            <input type="text" name="nama_pelanggan" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="Nama lengkap sesuai identitas">
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                            <div>
                                <label class="block text-sm font-semibold mb-1">No. Handphone / WhatsApp</label>
                                <input type="text" name="no_hp" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="08xxxxxxxxxx">
                            </div>
                            <div>
                                <label class="block text-sm font-semibold mb-1">Email</label>
                                <input type="email" name="email" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" placeholder="email@domain.com">
                            </div>
                        </div>
                        <div class="mb-6">
                            <label class="block text-sm font-semibold mb-1">Alamat Lengkap</label>
                            <textarea name="alamat" rows="2" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" placeholder="Alamat tempat tinggal..."></textarea>
                        </div>
                        <button type="submit" name="register" class="w-full bg-emerald-600 text-white font-semibold py-2.5 rounded-lg hover:bg-emerald-700 transition shadow">Daftar Sekarang</button>
                    </form>
                    <div class="mt-6 text-center text-xs text-slate-500 border-t pt-4">
                        Sudah punya akun? <a href="index.php?page=login" class="text-blue-600 font-semibold hover:underline">Login di sini</a>
                    </div>
                </div>

            <?php else: ?>
                <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-8 text-center max-w-4xl mx-auto my-8">
                    <span class="bg-blue-100 text-blue-800 text-xs font-bold px-3 py-1 rounded-full uppercase tracking-wider">Skripsi Teknik Informatika / Sistem Informasi</span>
                    <h2 class="text-3xl font-bold text-blue-900 mt-4 mb-3">Sistem Informasi Booking Service & Monitoring Perawatan Mobil</h2>
                    <p class="text-lg font-semibold text-slate-700 mb-2">CV PUTRA MOBIL</p>
                    <p class="text-slate-600 mb-8 max-w-2xl mx-auto text-sm leading-relaxed">
                        Aplikasi berbasis web terintegrasi untuk reservasi jadwal servis, manajemen kendaraan, pemantauan progress pekerjaan mekanik, FULL CRUD data stok sparepart oleh admin, CRUD akun mekanik, serta riwayat nota struk servis lengkap.
                    </p>
                    <div class="flex justify-center gap-4">
                        <a href="index.php?page=login" class="bg-blue-600 text-white px-6 py-3 rounded-xl font-semibold hover:bg-blue-700 transition shadow flex items-center space-x-2"><i class="fa-solid fa-right-to-bracket"></i> <span>Login ke Sistem</span></a>
                        <a href="index.php?page=register" class="bg-emerald-600 text-white px-6 py-3 rounded-xl font-semibold hover:bg-emerald-700 transition shadow flex items-center space-x-2"><i class="fa-solid fa-user-plus"></i> <span>Registrasi Pelanggan</span></a>
                    </div>
                </div>
            <?php endif; ?>

        <!-- ==================== DASHBOARD PELANGGAN ==================== -->
        <?php elseif ($role == 'pelanggan'): ?>
            <?php 
            $subpage = $_GET['sub'] ?? 'dashboard';
            $id_pelanggan = $_SESSION['id_pelanggan'];

            if (isset($_POST['tambah_kendaraan'])) {
                $no_polisi = mysqli_real_escape_string($conn, $_POST['no_polisi']);
                $merk = mysqli_real_escape_string($conn, $_POST['merk']);
                $model = mysqli_real_escape_string($conn, $_POST['model']);
                $tahun = $_POST['tahun'];
                mysqli_query($conn, "INSERT INTO kendaraan (id_pelanggan, no_polisi, merk, model, tahun) VALUES ('$id_pelanggan', '$no_polisi', '$merk', '$model', '$tahun')");
                $success = "Kendaraan berhasil ditambahkan!";
            }

            if (isset($_POST['submit_booking'])) {
                $id_kendaraan = $_POST['id_kendaraan'];
                $tanggal = $_POST['tanggal_booking'];
                $slot = $_POST['slot_waktu'];
                $keluhan = mysqli_real_escape_string($conn, $_POST['keluhan']);
                $kode_booking = 'BKG-' . date('Ymd') . '-' . rand(100, 999);

                mysqli_query($conn, "INSERT INTO booking (kode_booking, id_pelanggan, id_kendaraan, tanggal_booking, slot_waktu, keluhan, status_booking) 
                                     VALUES ('$kode_booking', '$id_pelanggan', '$id_kendaraan', '$tanggal', '$slot', '$keluhan', 'Menunggu Konfirmasi')");
                $success = "Booking servis berhasil diajukan dengan Kode: <strong>$kode_booking</strong>!";
            }

            // Handle Pembatalan Jadwal Booking (Aturan Minimal 2 Hari Sebelum Jadwal / H-2)
            if (isset($_POST['cancel_booking'])) {
                $id_booking_cancel = (int) $_POST['id_booking'];
                $cek_booking = mysqli_query($conn, "SELECT * FROM booking WHERE id_booking=$id_booking_cancel AND id_pelanggan=$id_pelanggan");
                
                if ($row_b = mysqli_fetch_assoc($cek_booking)) {
                    $tgl_sekarang = new DateTime(date('Y-m-d'));
                    $tgl_jadwal   = new DateTime($row_b['tanggal_booking']);
                    $selisih_hari = (int) $tgl_sekarang->diff($tgl_jadwal)->format('%r%a');

                    if (!in_array($row_b['status_booking'], ['Menunggu Konfirmasi', 'Dikonfirmasi'])) {
                        $error = "Jadwal tidak dapat dibatalkan karena status saat ini sudah <strong>{$row_b['status_booking']}</strong>.";
                    } elseif ($selisih_hari < 2) {
                        $error = "Pembatalan gagal! Pembatalan jadwal servis hanya dapat dilakukan maksimal <strong>2 hari (H-2) sebelum tanggal booking</strong>.";
                    } else {
                        mysqli_query($conn, "UPDATE booking SET status_booking='Dibatalkan' WHERE id_booking=$id_booking_cancel AND id_pelanggan=$id_pelanggan");
                        $success = "Jadwal booking <strong>{$row_b['kode_booking']}</strong> berhasil dibatalkan.";
                    }
                } else {
                    $error = "Data booking tidak ditemukan.";
                }
            }
            // Handler Simpan Rating & Kritik/Saran Pelanggan
            if (isset($_POST['kirim_ulasan'])) {
                $id_b_ulasan = (int) $_POST['id_booking'];
                $rating      = max(1, min(5, (int) $_POST['rating']));
                $komentar    = mysqli_real_escape_string($conn, trim($_POST['komentar']));

                $cek_b = mysqli_query($conn, "SELECT * FROM booking WHERE id_booking=$id_b_ulasan AND id_pelanggan=$id_pelanggan AND status_booking='Selesai'");
                if (mysqli_num_rows($cek_b) > 0) {
                    $cek_u = mysqli_query($conn, "SELECT id_ulasan FROM ulasan WHERE id_booking=$id_b_ulasan");
                    if (mysqli_num_rows($cek_u) > 0) {
                        mysqli_query($conn, "UPDATE ulasan SET rating=$rating, komentar='$komentar', tanggal_ulasan=NOW() WHERE id_booking=$id_b_ulasan");
                        $success = "Rating dan kritik/saran Anda berhasil diperbarui!";
                    } else {
                        mysqli_query($conn, "INSERT INTO ulasan (id_booking, id_pelanggan, rating, komentar) VALUES ($id_b_ulasan, $id_pelanggan, $rating, '$komentar')");
                        $success = "Terima kasih! Rating bintang {$rating} dan komentar Anda telah terkirim.";
                    }
                } else {
                    $error = "Ulasan hanya dapat diberikan pada servis yang sudah selesai.";
                }
            }
            ?>

<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 mb-6 flex flex-wrap gap-3 items-center justify-between">
                <div class="flex items-center space-x-2">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Menu Pelanggan:</span>
                    <a href="index.php?sub=dashboard" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $subpage=='dashboard'?'bg-blue-600 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-gauge"></i> Beranda & Booking</a>
                    <a href="index.php?sub=kendaraan" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $subpage=='kendaraan'?'bg-blue-600 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-car"></i> Kendaraan Saya</a>
                    <a href="index.php?sub=riwayat" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $subpage=='riwayat'?'bg-blue-600 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-clock-rotate-left"></i> Riwayat & Nota Struk</a>
                </div>
                <div class="text-xs text-slate-500">
                    Pelanggan: <strong class="text-blue-900"><?= $_SESSION['nama']; ?></strong>
                </div>
            </div>

            <?php if ($subpage == 'dashboard'): ?>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 lg:col-span-1">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-calendar-plus text-blue-600"></i> Buat Booking Servis Baru</h3>
                        <form method="POST" action="">
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Pilih Kendaraan</label>
                                <select name="id_kendaraan" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>
                                    <?php 
                                    $k_query = mysqli_query($conn, "SELECT * FROM kendaraan WHERE id_pelanggan=$id_pelanggan");
                                    if (mysqli_num_rows($k_query) > 0) {
                                        while($k = mysqli_fetch_assoc($k_query)):
                                    ?>
                                        <option value="<?= $k['id_kendaraan']; ?>"><?= $k['no_polisi'] . ' - ' . $k['merk'] . ' ' . $k['model'] . ' (' . $k['tahun'] . ')'; ?></option>
                                    <?php 
                                        endwhile;
                                    } else {
                                        echo '<option value="">-- Belum ada kendaraan, daftarkan dulu --</option>';
                                    }
                                    ?>
                                </select>
                                <div class="mt-1 text-right">
                                    <a href="index.php?sub=kendaraan" class="text-xs text-blue-600 hover:underline"><i class="fa-solid fa-plus"></i> Tambah kendaraan baru</a>
                                </div>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Pilih Layanan Utama</label>
                                <select name="id_layanan" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>
                                    <?php 
                                    $l_query = mysqli_query($conn, "SELECT * FROM layanan WHERE status=1");
                                    while($l = mysqli_fetch_assoc($l_query)):
                                    ?>
                                        <option value="<?= $l['id_layanan']; ?>"><?= $l['nama_layanan'] . ' (Est. Rp ' . number_format($l['tarif_estimasi'], 0, ',', '.') . ')'; ?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Tanggal Kedatangan</label>
                                <input type="date" name="tanggal_booking" value="<?= date('Y-m-d'); ?>" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Slot Waktu Jam</label>
                                <select name="slot_waktu" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>
                                    <option value="09:00:00">09:00 WIB (Pagi)</option>
                                    <option value="11:00:00">11:00 WIB (Menjelang Siang)</option>
                                    <option value="13:30:00">13:30 WIB (Siang)</option>
                                    <option value="15:30:00">15:30 WIB (Sore)</option>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Keluhan / Catatan Awal</label>
                                <textarea name="keluhan" rows="3" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>Servis berkala dan pengecekan mesin secara menyeluruh.</textarea>
                            </div>
                            <button type="submit" name="submit_booking" class="w-full bg-blue-600 text-white font-semibold py-2.5 rounded-lg hover:bg-blue-700 transition shadow">Kirim Booking Servis</button>
                        </form>
                    </div>

                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 lg:col-span-2">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-clipboard-list text-blue-600"></i> Status Booking Aktif & Monitoring Servis</h3>
                        <p class="text-xs text-slate-500 mb-3"><i class="fa-solid fa-circle-info text-blue-600"></i> Ketentuan: Pembatalan jadwal servis hanya dapat dilakukan maksimal <strong>2 hari (H-2)</strong> sebelum tanggal kedatangan.</p>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm text-slate-600">
                                <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                    <tr>
                                        <th class="p-3">Kode / Mobil</th>
                                        <th class="p-3">Jadwal</th>
                                        <th class="p-3">Keluhan</th>
                                        <th class="p-3">Status Saat Ini</th>
                                        <th class="p-3 text-center">Menu Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    <?php 
                                    $my_book = mysqli_query($conn, "SELECT b.*, k.no_polisi, k.merk, k.model FROM booking b JOIN kendaraan k ON b.id_kendaraan=k.id_kendaraan WHERE b.id_pelanggan=$id_pelanggan ORDER BY b.id_booking DESC");
                                    if(mysqli_num_rows($my_book) > 0):
                                        while($mb = mysqli_fetch_assoc($my_book)):
                                            $badge = 'bg-amber-100 text-amber-800';
                                            if($mb['status_booking'] == 'Dikonfirmasi') $badge = 'bg-blue-100 text-blue-800';
                                            elseif($mb['status_booking'] == 'Proses Pengerjaan') $badge = 'bg-indigo-100 text-indigo-800';
                                            elseif($mb['status_booking'] == 'Selesai') $badge = 'bg-emerald-100 text-emerald-800';
                                            elseif($mb['status_booking'] == 'Dibatalkan') $badge = 'bg-red-100 text-red-800';

                                            // Hitung selisih hari untuk aturan H-2
                                            $today_dt = new DateTime(date('Y-m-d'));
                                            $book_dt  = new DateTime($mb['tanggal_booking']);
                                            $diff_days = (int) $today_dt->diff($book_dt)->format('%r%a');
                                            $bisa_cancel = in_array($mb['status_booking'], ['Menunggu Konfirmasi', 'Dikonfirmasi']) && ($diff_days >= 2);
                                    ?>
                                    <tr>
                                        <td class="p-3 font-medium text-slate-900">
                                            <?= $mb['kode_booking']; ?><br>
                                            <span class="text-xs text-slate-500"><?= $mb['no_polisi'] . ' (' . $mb['merk'] . ' ' . $mb['model'] . ')'; ?></span>
                                        </td>
                                        <td class="p-3">
                                            <?= date('d/m/Y', strtotime($mb['tanggal_booking'])); ?><br>
                                            <span class="text-xs text-slate-500"><?= date('H:i', strtotime($mb['slot_waktu'])); ?> WIB</span>
                                        </td>
                                        <td class="p-3 italic"><?= $mb['keluhan']; ?></td>
                                        <td class="p-3">
                                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold <?= $badge; ?>">
                                                <?= $mb['status_booking']; ?>
                                            </span>
                                        </td>
                                        <td class="p-3 text-center">
                                            <?php if ($bisa_cancel): ?>
                                                <button type="button" 
                                                    onclick="bukaModalCancel('<?= $mb['id_booking']; ?>', '<?= $mb['kode_booking']; ?>', '<?= date('d/m/Y', strtotime($mb['tanggal_booking'])); ?>')" 
                                                    class="bg-red-600 hover:bg-red-700 text-white text-xs font-semibold px-3 py-1.5 rounded-lg transition shadow-sm">
                                                    <i class="fa-solid fa-xmark"></i> Cancel
                                                </button>
                                            <?php elseif ($mb['status_booking'] == 'Dibatalkan'): ?>
                                                <span class="text-xs text-red-500 font-medium">Sudah Dibatalkan</span>
                                            <?php elseif (in_array($mb['status_booking'], ['Menunggu Konfirmasi', 'Dikonfirmasi']) && $diff_days < 2): ?>
                                                <button type="button" disabled title="Batas pembatalan maksimal H-2 sebelum jadwal" 
                                                    class="bg-slate-200 text-slate-400 text-xs font-semibold px-3 py-1.5 rounded-lg cursor-not-allowed">
                                                    <i class="fa-solid fa-lock"></i> Lewat H-2
                                                </button>
                                            <?php else: ?>
                                                <span class="text-xs text-slate-400">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php 
                                        endwhile;
                                    else:
                                    ?>
                                    <tr>
                                        <td colspan="5" class="p-4 text-center text-slate-400">Belum ada booking service.</td>
                                    </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Modal Notifikasi Konfirmasi Pembatalan Jadwal -->
                <div id="modalCancelBooking" class="fixed inset-0 bg-slate-900/60 hidden items-center justify-center z-50 p-4">
                    <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6 border border-slate-200">
                        <div class="flex items-center justify-center w-12 h-12 rounded-full bg-red-100 text-red-600 mx-auto mb-4">
                            <i class="fa-solid fa-triangle-exclamation text-xl"></i>
                        </div>
                        <h3 class="text-lg font-bold text-center text-slate-900 mb-2">Konfirmasi Pembatalan</h3>
                        <p class="text-sm text-center text-slate-600 mb-1">
                            Apakah Anda yakin ingin membatalkan jadwal servis?
                        </p>
                        <p class="text-xs text-center text-slate-500 mb-6">
                            Kode Booking: <strong id="cancelKodeText" class="text-blue-900"></strong> | Jadwal: <strong id="cancelTanggalText"></strong>
                        </p>
                        
                        <form method="POST" action="" class="flex gap-3">
                            <input type="hidden" name="id_booking" id="cancelIdBooking">
                            <button type="button" onclick="tutupModalCancel()" class="flex-1 bg-slate-200 hover:bg-slate-300 text-slate-800 font-semibold py-2.5 rounded-lg text-sm transition">
                                Tidak
                            </button>
                            <button type="submit" name="cancel_booking" class="flex-1 bg-red-600 hover:bg-red-700 text-white font-semibold py-2.5 rounded-lg text-sm transition shadow">
                                Iya
                            </button>
                        </form>
                    </div>
                </div>

                <script>
                    function bukaModalCancel(idBooking, kodeBooking, tanggalBooking) {
                        document.getElementById('cancelIdBooking').value = idBooking;
                        document.getElementById('cancelKodeText').innerText = kodeBooking;
                        document.getElementById('cancelTanggalText').innerText = tanggalBooking;
                        const modal = document.getElementById('modalCancelBooking');
                        modal.classList.remove('hidden');
                        modal.classList.add('flex');
                    }

                    function tutupModalCancel() {
                        const modal = document.getElementById('modalCancelBooking');
                        modal.classList.add('hidden');
                        modal.classList.remove('flex');
                    }
                </script>

            <?php elseif ($subpage == 'kendaraan'): ?>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-car text-blue-600"></i> Tambah Kendaraan Baru</h3>
                        <form method="POST" action="">
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Nomor Polisi (Plat Nomor)</label>
                                <input type="text" name="no_polisi" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="Contoh: B 1234 ABC">
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Merek Mobil</label>
                                <input type="text" name="merk" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="Contoh: Toyota">
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Model / Tipe</label>
                                <input type="text" name="model" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="Contoh: Avanza">
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Tahun Kendaraan</label>
                                <input type="number" name="tahun" value="2022" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>
                            </div>
                            <button type="submit" name="tambah_kendaraan" class="w-full bg-blue-600 text-white font-semibold py-2.5 rounded-lg hover:bg-blue-700 transition shadow">Simpan Kendaraan</button>
                        </form>
                    </div>

                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 lg:col-span-2">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-car-side text-blue-600"></i> Daftar Kendaraan Terdaftar</h3>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <?php 
                            $kend_q = mysqli_query($conn, "SELECT * FROM kendaraan WHERE id_pelanggan=$id_pelanggan");
                            while($kd = mysqli_fetch_assoc($kend_q)):
                            ?>
                            <div class="bg-slate-50 border border-slate-200 p-4 rounded-xl">
                                <div class="flex justify-between items-start mb-2">
                                    <span class="bg-blue-100 text-blue-800 font-bold px-2.5 py-1 rounded text-xs"><?= $kd['no_polisi']; ?></span>
                                    <span class="text-xs text-slate-500 font-semibold">Tahun <?= $kd['tahun']; ?></span>
                                </div>
                                <h4 class="text-base font-bold text-slate-900"><?= $kd['merk'] . ' ' . $kd['model']; ?></h4>
                            </div>
                            <?php endwhile; ?>
                        </div>
                    </div>
                </div>

            <?php elseif ($subpage == 'riwayat'): ?>
                <?php if (isset($_GET['nota'])): 
                    $id_servis_nota = intval($_GET['nota']);
                    $nota_q = mysqli_query($conn, "SELECT s.*, b.kode_booking, b.tanggal_booking, k.no_polisi, k.merk, k.model, p.nama_pelanggan, p.no_hp, p.alamat, m.nama_mekanik FROM servis s JOIN booking b ON s.id_booking=b.id_booking JOIN kendaraan k ON b.id_kendaraan=k.id_kendaraan JOIN pelanggan p ON b.id_pelanggan=p.id_pelanggan LEFT JOIN mekanik m ON s.id_mekanik=m.id_mekanik WHERE s.id_servis=$id_servis_nota AND p.id_pelanggan=$id_pelanggan");
                    if (mysqli_num_rows($nota_q) == 1):
                        $n = mysqli_fetch_assoc($nota_q);
                ?>
                    <div class="bg-white rounded-xl shadow-md border border-slate-300 p-8 max-w-2xl mx-auto my-4 print:shadow-none">
                        <div class="flex justify-between items-start border-b pb-4 mb-4">
                            <div>
                                <h2 class="text-xl font-bold text-blue-900">CV PUTRA MOBIL</h2>
                                <p class="text-xs text-slate-500">Bengkel Perawatan & Perbaikan Kendaraan Bermotor</p>
                                <p class="text-xs text-slate-500">Tangerang Selatan | Telp: 081234567890</p>
                            </div>
                            <div class="text-right">
                                <span class="bg-blue-100 text-blue-900 px-3 py-1 rounded font-bold text-xs uppercase">Nota Struk Servis</span>
                                <p class="text-xs font-mono mt-1">Ref: <?= $n['kode_booking']; ?></p>
                                <p class="text-xs text-slate-500"><?= date('d/m/Y H:i', strtotime($n['tanggal_masuk'])); ?></p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-4 text-xs mb-6 bg-slate-50 p-4 rounded-lg border">
                            <div>
                                <p class="text-slate-500">Nama Pelanggan:</p>
                                <p class="font-bold text-slate-900"><?= $n['nama_pelanggan']; ?></p>
                                <p class="text-slate-500 mt-2">No. Telepon:</p>
                                <p class="font-bold text-slate-900"><?= $n['no_hp']; ?></p>
                            </div>
                            <div>
                                <p class="text-slate-500">Kendaraan (Plat Nomor):</p>
                                <p class="font-bold text-slate-900"><?= $n['merk'] . ' ' . $n['model'] . ' (' . $n['no_polisi'] . ')'; ?></p>
                                <p class="text-slate-500 mt-2">Mekanik Bertugas:</p>
                                <p class="font-bold text-slate-900"><?= $n['nama_mekanik'] ?? 'Tim Mekanik Putra Mobil'; ?></p>
                            </div>
                        </div>

                        <div class="mb-6 text-xs space-y-2">
                            <p><strong class="text-slate-700">Hasil Pemeriksaan / Diagnosa:</strong><br><span class="text-slate-900 italic bg-amber-50 p-2 block rounded border border-amber-200"><?= $n['hasil_pemeriksaan'] ?? '-'; ?></span></p>
                            <p><strong class="text-slate-700">Tindakan Perbaikan:</strong><br><span class="text-slate-900 bg-slate-50 p-2 block rounded border"><?= $n['tindakan'] ?? '-'; ?></span></p>
                        </div>

                        <h4 class="font-bold text-sm text-blue-900 mb-2 border-b pb-1"><i class="fa-solid fa-gears"></i> Detail Sparepart / Part yang Diganti</h4>
                        <table class="w-full text-left text-xs mb-6">
                            <thead class="bg-slate-100 text-slate-700 uppercase">
                                <tr>
                                    <th class="p-2">Nama Part / Sparepart</th>
                                    <th class="p-2 text-center">Jumlah</th>
                                    <th class="p-2 text-right">Harga Satuan</th>
                                    <th class="p-2 text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <?php 
                                $part_item = mysqli_query($conn, "SELECT ps.*, sp.nama_sparepart, sp.satuan FROM pemakaian_sparepart ps JOIN sparepart sp ON ps.id_sparepart=sp.id_sparepart WHERE ps.id_servis=" . $n['id_servis']);
                                $grand_total_part = 0;
                                if(mysqli_num_rows($part_item) > 0):
                                    while($pi = mysqli_fetch_assoc($part_item)):
                                        $grand_total_part += $pi['subtotal'];
                                ?>
                                <tr>
                                    <td class="p-2 font-medium"><?= $pi['nama_sparepart']; ?></td>
                                    <td class="p-2 text-center"><?= $pi['jumlah'] . ' ' . $pi['satuan']; ?></td>
                                    <td class="p-2 text-right">Rp <?= number_format($pi['harga_satuan'], 0, ',', '.'); ?></td>
                                    <td class="p-2 text-right font-bold">Rp <?= number_format($pi['subtotal'], 0, ',', '.'); ?></td>
                                </tr>
                                <?php 
                                    endwhile;
                                else:
                                ?>
                                <tr>
                                    <td colspan="4" class="p-3 text-center text-slate-400 italic">Tidak ada penggantian sparepart.</td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>

                        <div class="flex justify-between items-center border-t pt-4 mb-8">
                            <div class="text-xs text-slate-500">Status Servis: <strong class="text-emerald-700"><?= $n['status_servis']; ?></strong></div>
                            <div class="text-right">
                                <p class="text-xs text-slate-500">Total Biaya (Part + Jasa):</p>
                                <p class="text-xl font-bold text-blue-900">Rp <?= number_format($grand_total_part + 250000, 0, ',', '.'); ?></p>
                            </div>
                        </div>

                        <div class="flex justify-between items-center">
                            <a href="index.php?sub=riwayat" class="bg-slate-200 text-slate-700 px-4 py-2 rounded-lg text-xs font-semibold hover:bg-slate-300 transition"><i class="fa-solid fa-arrow-left"></i> Kembali</a>
                            <button onclick="window.print()" class="bg-blue-600 text-white px-5 py-2 rounded-lg text-xs font-semibold hover:bg-blue-700 transition shadow"><i class="fa-solid fa-print"></i> Cetak Struk</button>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="bg-white p-6 rounded-xl shadow text-center">Nota tidak ditemukan.</div>
                <?php endif; else: ?>
                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-clock-rotate-left text-blue-600"></i> Riwayat Perawatan Kendaraan & Nota Struk</h3>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm text-slate-600">
                                <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                    <tr>
                                        <th class="p-3">Kode Booking</th>
                                        <th class="p-3">Kendaraan</th>
                                        <th class="p-3">Tanggal Servis</th>
                                        <th class="p-3">Keluhan</th>
                                        <th class="p-3">Status</th>
                                        <th class="p-3 text-center">Nota / Struk</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    <?php 
                                    $riw = mysqli_query($conn, "SELECT b.*, k.no_polisi, k.merk, k.model, s.id_servis, u.rating, u.komentar, u.tanggapan_pemilik FROM booking b JOIN kendaraan k ON b.id_kendaraan=k.id_kendaraan LEFT JOIN servis s ON b.id_booking=s.id_booking LEFT JOIN ulasan u ON b.id_booking=u.id_booking WHERE b.id_pelanggan=$id_pelanggan ORDER BY b.id_booking DESC");
                                    while($rw = mysqli_fetch_assoc($riw)):
                                    ?>
                                    <tr>
                                        <td class="p-3 font-bold text-blue-900"><?= $rw['kode_booking']; ?></td>
                                        <td class="p-3"><?= $rw['no_polisi'] . '<br><span class="text-xs text-slate-500">' . $rw['merk'] . ' ' . $rw['model'] . '</span>'; ?></td>
                                        <td class="p-3"><?= date('d/m/Y', strtotime($rw['tanggal_booking'])); ?></td>
                                        <td class="p-3 italic"><?= $rw['keluhan']; ?></td>
                                        <td class="p-3"><span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800"><?= $rw['status_booking']; ?></span></td>
                                        <td class="p-3 text-center space-y-1">
                                            <?php if($rw['id_servis']): ?>
                                                <a href="index.php?sub=riwayat&nota=<?= $rw['id_servis']; ?>" class="bg-blue-600 text-white px-3 py-1.5 rounded-lg text-xs font-semibold hover:bg-blue-700 shadow inline-flex items-center space-x-1"><i class="fa-solid fa-receipt"></i> <span>Lihat Nota</span></a>
                                            <?php else: ?>
                                                <span class="text-xs text-slate-400 italic block">Servis belum dimulai</span>
                                            <?php endif; ?>

                                            <?php if($rw['status_booking'] == 'Selesai'): ?>
                                                <div class="pt-1">
                                                    <?php if(!empty($rw['rating'])): ?>
                                                        <div class="text-amber-500 text-xs font-bold">
                                                            <?= str_repeat('★', $rw['rating']) . str_repeat('☆', 5 - $rw['rating']); ?> (<?= $rw['rating']; ?>/5)
                                                        </div>
                                                        <p class="text-[11px] text-slate-600 italic">"<?= htmlspecialchars($rw['komentar']); ?>"</p>
                                                        <?php if(!empty($rw['tanggapan_pemilik'])): ?>
                                                            <p class="text-[10px] text-blue-700 bg-blue-50 px-2 py-0.5 rounded mt-1">Respon Pemilik: <?= htmlspecialchars($rw['tanggapan_pemilik']); ?></p>
                                                        <?php endif; ?>
                                                    <?php endif; ?>
                                                    <button type="button" onclick="bukaModalUlasan('<?= $rw['id_booking']; ?>', '<?= $rw['kode_booking']; ?>', '<?= $rw['rating'] ?? 5; ?>', '<?= htmlspecialchars($rw['komentar'] ?? '', ENT_QUOTES); ?>')" class="mt-1 bg-amber-500 hover:bg-amber-600 text-white px-2.5 py-1 rounded text-xs font-semibold">
                                                        <i class="fa-solid fa-star"></i> <?= !empty($rw['rating']) ? 'Edit Rating' : 'Beri Rating & Saran'; ?>
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            
                <div id="modalUlasanPelanggan" class="fixed inset-0 bg-slate-900/60 hidden items-center justify-center z-50 p-4">
                    <div class="bg-white rounded-2xl shadow-xl max-w-md w-full p-6 border border-slate-200">
                        <h3 class="text-lg font-bold text-blue-900 mb-1"><i class="fa-solid fa-star text-amber-500"></i> Rating & Kritik / Saran</h3>
                        <p class="text-xs text-slate-500 mb-4">Kode Booking: <strong id="ulasanKodeBooking"></strong></p>
                        <form method="POST" action="">
                            <input type="hidden" name="id_booking" id="ulasanIdBooking">
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Pilih Rating Bintang (1 - 5)</label>
                                <select name="rating" id="ulasanRating" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-amber-50 font-bold text-amber-700" required>
                                    <option value="5">★★★★★ (5 - Sangat Puas)</option>
                                    <option value="4">★★★★☆ (4 - Puas)</option>
                                    <option value="3">★★★☆☆ (3 - Cukup)</option>
                                    <option value="2">★★☆☆☆ (2 - Kurang Puas)</option>
                                    <option value="1">★☆☆☆☆ (1 - Tidak Puas)</option>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Komentar Kritik atau Saran</label>
                                <textarea name="komentar" id="ulasanKomentar" rows="3" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="Tuliskan pengalaman, kritik, atau saran Anda..."></textarea>
                            </div>
                            <div class="flex gap-2">
                                <button type="button" onclick="document.getElementById('modalUlasanPelanggan').classList.add('hidden'); document.getElementById('modalUlasanPelanggan').classList.remove('flex');" class="flex-1 bg-slate-200 text-slate-800 py-2 rounded-lg text-sm font-semibold">Batal</button>
                                <button type="submit" name="kirim_ulasan" class="flex-1 bg-blue-600 text-white py-2 rounded-lg text-sm font-semibold hover:bg-blue-700">Kirim Ulasan</button>
                            </div>
                        </form>
                    </div>
                </div>
                <script>
                function bukaModalUlasan(idBooking, kodeBooking, rating, komentar) {
                    document.getElementById('ulasanIdBooking').value = idBooking;
                    document.getElementById('ulasanKodeBooking').innerText = kodeBooking;
                    document.getElementById('ulasanRating').value = rating;
                    document.getElementById('ulasanKomentar').value = komentar;
                    const m = document.getElementById('modalUlasanPelanggan');
                    m.classList.remove('hidden');
                    m.classList.add('flex');
                }
                </script>

            <?php endif; ?>

        <!-- ==================== DASHBOARD ADMIN / BENGKEL ==================== -->
        <?php elseif ($role == 'admin'): ?>
            <?php 
            $subpage = $_GET['sub'] ?? 'dashboard';

            // CRUD Mekanik
            if (isset($_POST['tambah_mekanik'])) {
                $username = mysqli_real_escape_string($conn, $_POST['username']);
                $password = md5($_POST['password']);
                $nama = mysqli_real_escape_string($conn, $_POST['nama_mekanik']);
                $no_hp = mysqli_real_escape_string($conn, $_POST['no_hp']);

                $cek_u = mysqli_query($conn, "SELECT * FROM users WHERE username='$username'");
                if (mysqli_num_rows($cek_u) > 0) {
                    $error = "Username mekanik sudah digunakan!";
                } else {
                    mysqli_query($conn, "INSERT INTO users (username, password, role) VALUES ('$username', '$password', 'mekanik')");
                    $new_u = mysqli_insert_id($conn);
                    mysqli_query($conn, "INSERT INTO mekanik (id_user, nama_mekanik, no_hp, status) VALUES ('$new_u', '$nama', '$no_hp', 'Aktif')");
                    $success = "Akun mekanik baru berhasil ditambahkan!";
                }
            }

            if (isset($_POST['edit_mekanik'])) {
                $id_mekanik = intval($_POST['id_mekanik']);
                $id_user = intval($_POST['id_user']);
                $nama = mysqli_real_escape_string($conn, $_POST['nama_mekanik']);
                $no_hp = mysqli_real_escape_string($conn, $_POST['no_hp']);
                $status = $_POST['status'];
                $username = mysqli_real_escape_string($conn, $_POST['username']);

                mysqli_query($conn, "UPDATE mekanik SET nama_mekanik='$nama', no_hp='$no_hp', status='$status' WHERE id_mekanik=$id_mekanik");
                mysqli_query($conn, "UPDATE users SET username='$username' WHERE id_user=$id_user");
                if (!empty($_POST['password'])) {
                    $pass = md5($_POST['password']);
                    mysqli_query($conn, "UPDATE users SET password='$pass' WHERE id_user=$id_user");
                }
                $success = "Data mekanik berhasil diperbarui!";
            }

            if (isset($_GET['hapus_mekanik'])) {
                $id_mek = intval($_GET['hapus_mekanik']);
                $m_data = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id_user FROM mekanik WHERE id_mekanik=$id_mek"));
                if ($m_data) {
                    $id_usr = $m_data['id_user'];
                    mysqli_query($conn, "DELETE FROM users WHERE id_user=$id_usr");
                    $success = "Akun mekanik berhasil dihapus.";
                }
            }

            // ==================== FULL CRUD STOK SPAREPART OLEH ADMIN ====================
            // Create Sparepart
            if (isset($_POST['tambah_sparepart'])) {
                $kode = mysqli_real_escape_string($conn, $_POST['kode_sparepart']);
                $nama = mysqli_real_escape_string($conn, $_POST['nama_sparepart']);
                $satuan = mysqli_real_escape_string($conn, $_POST['satuan']);
                $stok = intval($_POST['stok']);
                $stok_min = intval($_POST['stok_minimum']);
                $h_beli = floatval($_POST['harga_beli']);
                $h_jual = floatval($_POST['harga_jual']);

                mysqli_query($conn, "INSERT INTO sparepart (kode_sparepart, nama_sparepart, satuan, stok, stok_minimum, harga_beli, harga_jual) VALUES ('$kode', '$nama', '$satuan', '$stok', '$stok_min', '$h_beli', '$h_jual')");
                $success = "Data sparepart baru berhasil ditambahkan!";
            }

            // Update Sparepart
            if (isset($_POST['edit_sparepart'])) {
                $id_sp = intval($_POST['id_sparepart']);
                $kode = mysqli_real_escape_string($conn, $_POST['kode_sparepart']);
                $nama = mysqli_real_escape_string($conn, $_POST['nama_sparepart']);
                $satuan = mysqli_real_escape_string($conn, $_POST['satuan']);
                $stok = intval($_POST['stok']);
                $stok_min = intval($_POST['stok_minimum']);
                $h_beli = floatval($_POST['harga_beli']);
                $h_jual = floatval($_POST['harga_jual']);

                mysqli_query($conn, "UPDATE sparepart SET kode_sparepart='$kode', nama_sparepart='$nama', satuan='$satuan', stok=$stok, stok_minimum=$stok_min, harga_beli=$h_beli, harga_jual=$h_jual WHERE id_sparepart=$id_sp");
                $success = "Data sparepart berhasil diperbarui!";
            }

            // Delete Sparepart
            if (isset($_GET['hapus_sparepart'])) {
                $id_sp = intval($_GET['hapus_sparepart']);
                mysqli_query($conn, "DELETE FROM sparepart WHERE id_sparepart=$id_sp");
                $success = "Data sparepart berhasil dihapus dari inventori.";
            }
            // ==================== END CRUD STOK SPAREPART ====================

            if (isset($_POST['tambah_part_servis'])) {
                $id_servis = $_POST['id_servis'];
                $id_sparepart = $_POST['id_sparepart'];
                $jumlah = intval($_POST['jumlah']);

                $sp_q = mysqli_query($conn, "SELECT * FROM sparepart WHERE id_sparepart=$id_sparepart");
                $sp_data = mysqli_fetch_assoc($sp_q);
                
                if ($sp_data['stok'] >= $jumlah) {
                    $harga_satuan = $sp_data['harga_jual'];
                    $subtotal = $harga_satuan * $jumlah;

                    mysqli_query($conn, "INSERT INTO pemakaian_sparepart (id_servis, id_sparepart, jumlah, harga_satuan, subtotal) VALUES ($id_servis, $id_sparepart, $jumlah, $harga_satuan, $subtotal)");
                    mysqli_query($conn, "UPDATE sparepart SET stok = stok - $jumlah WHERE id_sparepart=$id_sparepart");
                    $success = "Sparepart berhasil ditambahkan ke servis dan stok dikurangi!";
                } else {
                    $error = "Stok sparepart tidak mencukupi!";
                }
            }

            if (isset($_GET['hapus_part'])) {
                $id_pemakaian = intval($_GET['hapus_part']);
                $p_data = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM pemakaian_sparepart WHERE id_pemakaian=$id_pemakaian"));
                if ($p_data) {
                    mysqli_query($conn, "UPDATE sparepart SET stok = stok + " . $p_data['jumlah'] . " WHERE id_sparepart=" . $p_data['id_sparepart']);
                    mysqli_query($conn, "DELETE FROM pemakaian_sparepart WHERE id_pemakaian=$id_pemakaian");
                    $success = "Penggantian part dibatalkan dan stok dikembalikan.";
                }
            }

            if (isset($_POST['update_status_booking'])) {
                $id_b = $_POST['id_booking'];
                $new_st = $_POST['status_booking'];
                mysqli_query($conn, "UPDATE booking SET status_booking='$new_st' WHERE id_booking='$id_b'");
                
                if ($new_st == 'Kendaraan Diterima' || $new_st == 'Proses Pengerjaan') {
                    $cek_s = mysqli_query($conn, "SELECT * FROM servis WHERE id_booking=$id_b");
                    if (mysqli_num_rows($cek_s) == 0) {
                        mysqli_query($conn, "INSERT INTO servis (id_booking, status_servis) VALUES ($id_b, 'Pemeriksaan')");
                    }
                }
                $success = "Status booking berhasil diperbarui!";
            }
            ?>

            <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 mb-6 flex flex-wrap gap-3 items-center justify-between">
                <div class="flex items-center space-x-2">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Panel Admin:</span>
                    <a href="index.php?sub=dashboard" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $subpage=='dashboard'?'bg-blue-600 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-calendar-check"></i> Kelola Booking & Part</a>
                    <a href="index.php?sub=mekanik" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $subpage=='mekanik'?'bg-blue-600 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-wrench"></i> CRUD Akun Mekanik</a>
                    <a href="index.php?sub=sparepart" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $subpage=='sparepart'?'bg-blue-600 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-boxes-stacked"></i> CRUD Stok Sparepart</a>
                    <a href="index.php?sub=laporan" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $subpage=='laporan'?'bg-blue-600 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-file-invoice-dollar"></i> Laporan Servis</a>
                    <a href="index.php?sub=ulasan" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $subpage=='ulasan'?'bg-blue-600 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-comments"></i> Kritik & Saran</a>
                </div>
                <div class="text-xs text-slate-500 font-semibold">Administrator CV Putra Mobil</div>
            </div>

            <?php if ($subpage == 'dashboard'): ?>
                <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 mb-8">
                    <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-calendar-days text-blue-600"></i> Verifikasi Booking & Input Sparepart Diganti</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                <tr>
                                    <th class="p-3">Kode & Pelanggan</th>
                                    <th class="p-3">Kendaraan</th>
                                    <th class="p-3">Keluhan</th>
                                    <th class="p-3">Status</th>
                                    <th class="p-3">Kelola Part / Sparepart Diganti</th>
                                    <th class="p-3">Aksi Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                <?php 
                                $all_b = mysqli_query($conn, "SELECT b.*, p.nama_pelanggan, p.no_hp, k.no_polisi, k.merk, k.model, s.id_servis FROM booking b JOIN pelanggan p ON b.id_pelanggan=p.id_pelanggan JOIN kendaraan k ON b.id_kendaraan=k.id_kendaraan LEFT JOIN servis s ON b.id_booking=s.id_booking ORDER BY b.id_booking DESC");
                                while($row = mysqli_fetch_assoc($all_b)):
                                ?>
                                <tr>
                                    <td class="p-3 font-medium text-slate-900">
                                        <?= $row['kode_booking']; ?><br>
                                        <span class="text-xs text-blue-600"><?= $row['nama_pelanggan']; ?></span>
                                    </td>
                                    <td class="p-3"><?= $row['no_polisi'] . '<br><span class="text-xs text-slate-500">' . $row['merk'] . ' ' . $row['model'] . '</span>'; ?></td>
                                    <td class="p-3 italic"><?= $row['keluhan']; ?></td>
                                    <td class="p-3"><span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-800"><?= $row['status_booking']; ?></span></td>
                                    <td class="p-3">
                                        <?php if($row['id_servis']): ?>
                                            <div class="space-y-1 mb-2">
                                                <?php 
                                                $p_list = mysqli_query($conn, "SELECT ps.*, sp.nama_sparepart FROM pemakaian_sparepart ps JOIN sparepart sp ON ps.id_sparepart=sp.id_sparepart WHERE ps.id_servis=" . $row['id_servis']);
                                                while($pl = mysqli_fetch_assoc($p_list)):
                                                ?>
                                                <div class="bg-blue-50 text-blue-900 text-xs px-2 py-1 rounded flex justify-between items-center border border-blue-100">
                                                    <span><?= $pl['nama_sparepart'] . ' (<strong>' . $pl['jumlah'] . '</strong>)'; ?></span>
                                                    <a href="index.php?sub=dashboard&hapus_part=<?= $pl['id_pemakaian']; ?>" class="text-red-600 hover:text-red-800 ml-2" title="Hapus part"><i class="fa-solid fa-xmark"></i></a>
                                                </div>
                                                <?php endwhile; ?>
                                            </div>

                                            <form method="POST" class="flex gap-1 items-center">
                                                <input type="hidden" name="id_servis" value="<?= $row['id_servis']; ?>">
                                                <select name="id_sparepart" class="border rounded p-1 text-xs bg-white" required>
                                                    <option value="">-- Pilih Part --</option>
                                                    <?php 
                                                    $sp_opt = mysqli_query($conn, "SELECT * FROM sparepart WHERE stok > 0");
                                                    while($spo = mysqli_fetch_assoc($sp_opt)):
                                                    ?>
                                                        <option value="<?= $spo['id_sparepart']; ?>"><?= $spo['nama_sparepart'] . ' (Stok: ' . $spo['stok'] . ')'; ?></option>
                                                    <?php endwhile; ?>
                                                </select>
                                                <input type="number" name="jumlah" value="1" min="1" class="border rounded p-1 text-xs w-12 text-center" required>
                                                <button type="submit" name="tambah_part_servis" class="bg-emerald-600 text-white px-2 py-1 rounded text-xs hover:bg-emerald-700" title="Tambah Part"><i class="fa-solid fa-plus"></i></button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-xs text-slate-400 italic">Ubah status ke "Kendaraan Diterima" dulu</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-3">
                                        <form method="POST" class="flex items-center space-x-1">
                                            <input type="hidden" name="id_booking" value="<?= $row['id_booking']; ?>">
                                            <select name="status_booking" class="border border-slate-300 rounded p-1 text-xs bg-slate-50">
                                                <option value="Menunggu Konfirmasi" <?= $row['status_booking']=='Menunggu Konfirmasi'?'selected':''; ?>>Menunggu Konfirmasi</option>
                                                <option value="Dikonfirmasi" <?= $row['status_booking']=='Dikonfirmasi'?'selected':''; ?>>Dikonfirmasi</option>
                                                <option value="Kendaraan Diterima" <?= $row['status_booking']=='Kendaraan Diterima'?'selected':''; ?>>Kendaraan Diterima</option>
                                                <option value="Pemeriksaan" <?= $row['status_booking']=='Pemeriksaan'?'selected':''; ?>>Pemeriksaan</option>
                                                <option value="Proses Pengerjaan" <?= $row['status_booking']=='Proses Pengerjaan'?'selected':''; ?>>Proses Pengerjaan</option>
                                                <option value="Menunggu Sparepart" <?= $row['status_booking']=='Menunggu Sparepart'?'selected':''; ?>>Menunggu Sparepart</option>
                                                <option value="Selesai" <?= $row['status_booking']=='Selesai'?'selected':''; ?>>Selesai</option>
                                            </select>
                                            <button type="submit" name="update_status_booking" class="bg-blue-600 text-white px-2 py-1 rounded text-xs hover:bg-blue-700">OK</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <?php elseif ($subpage == 'mekanik'): ?>
                <?php 
                $edit_data = null;
                if (isset($_GET['edit'])) {
                    $id_e = intval($_GET['edit']);
                    $edit_q = mysqli_query($conn, "SELECT m.*, u.username, u.id_user FROM mekanik m JOIN users u ON m.id_user=u.id_user WHERE m.id_mekanik=$id_e");
                    if (mysqli_num_rows($edit_q) == 1) {
                        $edit_data = mysqli_fetch_assoc($edit_q);
                    }
                }
                ?>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b">
                            <i class="fa-solid fa-<?= $edit_data ? 'pen-to-square' : 'user-plus'; ?> text-blue-600"></i> 
                            <?= $edit_data ? 'Edit Akun Mekanik' : 'Tambah Akun Mekanik'; ?>
                        </h3>
                        <form method="POST" action="">
                            <?php if ($edit_data): ?>
                                <input type="hidden" name="id_mekanik" value="<?= $edit_data['id_mekanik']; ?>">
                                <input type="hidden" name="id_user" value="<?= $edit_data['id_user']; ?>">
                            <?php endif; ?>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Username Login</label>
                                <input type="text" name="username" value="<?= $edit_data['username'] ?? ''; ?>" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="username_mekanik">
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Password <?= $edit_data ? '(Kosongkan jika tidak diubah)' : ''; ?></label>
                                <input type="password" name="password" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" <?= $edit_data ? '' : 'required'; ?> placeholder="password">
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Nama Lengkap Mekanik</label>
                                <input type="text" name="nama_mekanik" value="<?= $edit_data['nama_mekanik'] ?? ''; ?>" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="Nama mekanik">
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">No. Handphone</label>
                                <input type="text" name="no_hp" value="<?= $edit_data['no_hp'] ?? ''; ?>" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="08xxxxxxxxxx">
                            </div>
                            <?php if ($edit_data): ?>
                                <div class="mb-4">
                                    <label class="block text-sm font-semibold mb-1">Status Keaktifan</label>
                                    <select name="status" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>
                                        <option value="Aktif" <?= $edit_data['status']=='Aktif'?'selected':''; ?>>Aktif</option>
                                        <option value="Nonaktif" <?= $edit_data['status']=='Nonaktif'?'selected':''; ?>>Nonaktif</option>
                                    </select>
                                </div>
                                <div class="flex gap-2">
                                    <button type="submit" name="edit_mekanik" class="flex-1 bg-blue-600 text-white font-semibold py-2.5 rounded-lg hover:bg-blue-700 transition shadow">Update Mekanik</button>
                                    <a href="index.php?sub=mekanik" class="bg-slate-300 text-slate-700 font-semibold py-2.5 px-4 rounded-lg hover:bg-slate-400 transition text-center">Batal</a>
                                </div>
                            <?php else: ?>
                                <button type="submit" name="tambah_mekanik" class="w-full bg-blue-600 text-white font-semibold py-2.5 rounded-lg hover:bg-blue-700 transition shadow">Simpan Mekanik Baru</button>
                            <?php endif; ?>
                        </form>
                    </div>

                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 lg:col-span-2">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-users text-blue-600"></i> Daftar Akun Mekanik (CRUD by Admin)</h3>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm text-slate-600">
                                <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                    <tr>
                                        <th class="p-3">Nama & Username</th>
                                        <th class="p-3">No. HP</th>
                                        <th class="p-3">Status</th>
                                        <th class="p-3 text-center">Aksi CRUD</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    <?php 
                                    $mek = mysqli_query($conn, "SELECT m.*, u.username FROM mekanik m JOIN users u ON m.id_user=u.id_user");
                                    while($m = mysqli_fetch_assoc($mek)):
                                    ?>
                                    <tr>
                                        <td class="p-3 font-bold text-slate-900">
                                            <?= $m['nama_mekanik']; ?><br>
                                            <span class="text-xs font-normal text-blue-600">Username: @<?= $m['username']; ?></span>
                                        </td>
                                        <td class="p-3"><?= $m['no_hp']; ?></td>
                                        <td class="p-3"><span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-800"><?= $m['status']; ?></span></td>
                                        <td class="p-3 text-center space-x-1">
                                            <a href="index.php?sub=mekanik&edit=<?= $m['id_mekanik']; ?>" class="bg-amber-500 text-white px-2.5 py-1 rounded text-xs hover:bg-amber-600 font-semibold" title="Edit"><i class="fa-solid fa-pen-to-square"></i> Edit</a>
                                            <a href="index.php?sub=mekanik&hapus_mekanik=<?= $m['id_mekanik']; ?>" onclick="return confirm('Yakin ingin menghapus akun mekanik ini?')" class="bg-red-600 text-white px-2.5 py-1 rounded text-xs hover:bg-red-700 font-semibold" title="Hapus"><i class="fa-solid fa-trash"></i> Hapus</a>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <?php elseif ($subpage == 'sparepart'): ?>
                <!-- FULL CRUD STOK SPAREPART OLEH ADMIN -->
                <?php 
                $edit_sp_data = null;
                if (isset($_GET['edit_sp'])) {
                    $id_es = intval($_GET['edit_sp']);
                    $es_q = mysqli_query($conn, "SELECT * FROM sparepart WHERE id_sparepart=$id_es");
                    if (mysqli_num_rows($es_q) == 1) {
                        $edit_sp_data = mysqli_fetch_assoc($es_q);
                    }
                }
                ?>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b">
                            <i class="fa-solid fa-<?= $edit_sp_data ? 'pen-to-square' : 'circle-plus'; ?> text-blue-600"></i> 
                            <?= $edit_sp_data ? 'Edit Data Sparepart' : 'Tambah Sparepart Baru'; ?>
                        </h3>
                        <form method="POST" action="">
                            <?php if ($edit_sp_data): ?>
                                <input type="hidden" name="id_sparepart" value="<?= $edit_sp_data['id_sparepart']; ?>">
                            <?php endif; ?>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Kode Sparepart</label>
                                <input type="text" name="kode_sparepart" value="<?= $edit_sp_data['kode_sparepart'] ?? ''; ?>" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="SP-00X">
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Nama Sparepart</label>
                                <input type="text" name="nama_sparepart" value="<?= $edit_sp_data['nama_sparepart'] ?? ''; ?>" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="Nama barang">
                            </div>
                            <div class="grid grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label class="block text-sm font-semibold mb-1">Satuan</label>
                                    <input type="text" name="satuan" value="<?= $edit_sp_data['satuan'] ?? 'Pcs'; ?>" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold mb-1">Stok</label>
                                    <input type="number" name="stok" value="<?= $edit_sp_data['stok'] ?? 10; ?>" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-4 mb-4">
                                <div>
                                    <label class="block text-sm font-semibold mb-1">Stok Min</label>
                                    <input type="number" name="stok_minimum" value="<?= $edit_sp_data['stok_minimum'] ?? 3; ?>" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>
                                </div>
                                <div>
                                    <label class="block text-sm font-semibold mb-1">Harga Beli (Rp)</label>
                                    <input type="number" name="harga_beli" value="<?= $edit_sp_data['harga_beli'] ?? 50000; ?>" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>
                                </div>
                            </div>
                            <div class="mb-4">
                                <label class="block text-sm font-semibold mb-1">Harga Jual (Rp)</label>
                                <input type="number" name="harga_jual" value="<?= $edit_sp_data['harga_jual'] ?? 75000; ?>" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required>
                            </div>
                            <?php if ($edit_sp_data): ?>
                                <div class="flex gap-2">
                                    <button type="submit" name="edit_sparepart" class="flex-1 bg-blue-600 text-white font-semibold py-2.5 rounded-lg hover:bg-blue-700 transition shadow">Update Sparepart</button>
                                    <a href="index.php?sub=sparepart" class="bg-slate-300 text-slate-700 font-semibold py-2.5 px-4 rounded-lg hover:bg-slate-400 transition text-center">Batal</a>
                                </div>
                            <?php else: ?>
                                <button type="submit" name="tambah_sparepart" class="w-full bg-blue-600 text-white font-semibold py-2.5 rounded-lg hover:bg-blue-700 transition shadow">Simpan Sparepart Baru</button>
                            <?php endif; ?>
                        </form>
                    </div>

                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 lg:col-span-2">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-boxes-stacked text-blue-600"></i> CRUD Data Stok Sparepart Inventori</h3>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm text-slate-600">
                                <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                    <tr>
                                        <th class="p-3">Kode & Nama</th>
                                        <th class="p-3">Stok</th>
                                        <th class="p-3">Harga Jual</th>
                                        <th class="p-3 text-center">Aksi CRUD</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    <?php 
                                    $sp = mysqli_query($conn, "SELECT * FROM sparepart");
                                    while($s = mysqli_fetch_assoc($sp)):
                                        $low = $s['stok'] <= $s['stok_minimum'];
                                    ?>
                                    <tr>
                                        <td class="p-3 font-semibold text-slate-900">
                                            <span class="font-mono text-xs bg-slate-100 px-1.5 py-0.5 rounded"><?= $s['kode_sparepart']; ?></span><br>
                                            <?= $s['nama_sparepart']; ?>
                                        </td>
                                        <td class="p-3 font-bold <?= $low?'text-red-600':'text-slate-800'; ?>">
                                            <?= $s['stok'] . ' ' . $s['satuan']; ?>
                                            <?php if($low): ?><br><span class="text-[10px] bg-red-100 text-red-700 px-1 rounded">Restock!</span><?php endif; ?>
                                        </td>
                                        <td class="p-3">Rp <?= number_format($s['harga_jual'], 0, ',', '.'); ?></td>
                                        <td class="p-3 text-center space-x-1">
                                            <a href="index.php?sub=sparepart&edit_sp=<?= $s['id_sparepart']; ?>" class="bg-amber-500 text-white px-2.5 py-1 rounded text-xs hover:bg-amber-600 font-semibold" title="Edit"><i class="fa-solid fa-pen-to-square"></i> Edit</a>
                                            <a href="index.php?sub=sparepart&hapus_sparepart=<?= $s['id_sparepart']; ?>" onclick="return confirm('Yakin ingin menghapus sparepart ini dari inventori?')" class="bg-red-600 text-white px-2.5 py-1 rounded text-xs hover:bg-red-700 font-semibold" title="Hapus"><i class="fa-solid fa-trash"></i> Hapus</a>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <?php elseif ($subpage == 'laporan'): ?>
                <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                    <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-file-lines text-blue-600"></i> Laporan Rekapitulasi Servis Kendaraan</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                <tr>
                                    <th class="p-3">Kode Booking</th>
                                    <th class="p-3">Pelanggan</th>
                                    <th class="p-3">Kendaraan</th>
                                    <th class="p-3">Tanggal Servis</th>
                                    <th class="p-3">Status Akhir</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                <?php 
                                $lap = mysqli_query($conn, "SELECT b.*, p.nama_pelanggan, k.no_polisi, k.merk, k.model FROM booking b JOIN pelanggan p ON b.id_pelanggan=p.id_pelanggan JOIN kendaraan k ON b.id_kendaraan=k.id_kendaraan ORDER BY b.id_booking DESC");
                                while($lp = mysqli_fetch_assoc($lap)):
                                ?>
                                <tr>
                                    <td class="p-3 font-bold text-blue-900"><?= $lp['kode_booking']; ?></td>
                                    <td class="p-3"><?= $lp['nama_pelanggan']; ?></td>
                                    <td class="p-3"><?= $lp['no_polisi'] . ' (' . $lp['merk'] . ' ' . $lp['model'] . ')'; ?></td>
                                    <td class="p-3"><?= date('d/m/Y', strtotime($lp['tanggal_booking'])); ?></td>
                                    <td class="p-3"><span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800"><?= $lp['status_booking']; ?></span></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            
            <?php elseif ($subpage == 'ulasan'): ?>
                <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                    <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-star text-amber-500"></i> Daftar Rating & Kritik / Saran Pelanggan</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                <tr>
                                    <th class="p-3">Tanggal & Kode</th>
                                    <th class="p-3">Pelanggan</th>
                                    <th class="p-3">Rating</th>
                                    <th class="p-3">Komentar Kritik / Saran</th>
                                    <th class="p-3">Tanggapan Pemilik</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                <?php 
                                $ul_adm = mysqli_query($conn, "SELECT u.*, p.nama_pelanggan, b.kode_booking FROM ulasan u JOIN pelanggan p ON u.id_pelanggan=p.id_pelanggan JOIN booking b ON u.id_booking=b.id_booking ORDER BY u.id_ulasan DESC");
                                if(mysqli_num_rows($ul_adm) > 0):
                                    while($ua = mysqli_fetch_assoc($ul_adm)):
                                ?>
                                <tr>
                                    <td class="p-3"><?= date('d/m/Y H:i', strtotime($ua['tanggal_ulasan'])); ?><br><span class="text-xs font-bold text-blue-900"><?= $ua['kode_booking']; ?></span></td>
                                    <td class="p-3 font-semibold"><?= htmlspecialchars($ua['nama_pelanggan']); ?></td>
                                    <td class="p-3 text-amber-500 font-bold"><?= str_repeat('★', $ua['rating']) . str_repeat('☆', 5 - $ua['rating']); ?> (<?= $ua['rating']; ?>/5)</td>
                                    <td class="p-3 italic">"<?= htmlspecialchars($ua['komentar']); ?>"</td>
                                    <td class="p-3 text-xs text-blue-800"><?= !empty($ua['tanggapan_pemilik']) ? htmlspecialchars($ua['tanggapan_pemilik']) : '<span class="text-slate-400">Belum ada tanggapan</span>'; ?></td>
                                </tr>
                                <?php endwhile; else: ?>
                                <tr><td colspan="5" class="p-4 text-center text-slate-400">Belum ada ulasan dari pelanggan.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

        <!-- ==================== DASHBOARD MEKANIK ==================== -->
        <?php elseif ($role == 'mekanik'): ?>
            <?php 
            $subpage_mek = $_GET['sub_mek'] ?? 'tugas';

            if (isset($_POST['update_mekanik_servis'])) {
                $id_b = $_POST['id_booking'];
                $hasil = mysqli_real_escape_string($conn, $_POST['hasil_pemeriksaan']);
                $tindakan = mysqli_real_escape_string($conn, $_POST['tindakan']);
                $status_servis = $_POST['status_servis'];

                mysqli_query($conn, "UPDATE booking SET status_booking='$status_servis' WHERE id_booking='$id_b'");
                
                $cek_s = mysqli_query($conn, "SELECT * FROM servis WHERE id_booking=$id_b");
                if (mysqli_num_rows($cek_s) > 0) {
                    mysqli_query($conn, "UPDATE servis SET hasil_pemeriksaan='$hasil', tindakan='$tindakan', status_servis='$status_servis' WHERE id_booking=$id_b");
                } else {
                    mysqli_query($conn, "INSERT INTO servis (id_booking, hasil_pemeriksaan, tindakan, status_servis) VALUES ($id_b, '$hasil', '$tindakan', '$status_servis')");
                }
                $success = "Progres servis berhasil diperbarui!";
            }

            if (isset($_POST['mekanik_tambah_part'])) {
                $id_servis = $_POST['id_servis'];
                $id_sparepart = $_POST['id_sparepart'];
                $jumlah = intval($_POST['jumlah']);

                $sp_q = mysqli_query($conn, "SELECT * FROM sparepart WHERE id_sparepart=$id_sparepart");
                $sp_data = mysqli_fetch_assoc($sp_q);
                
                if ($sp_data['stok'] >= $jumlah) {
                    $harga_satuan = $sp_data['harga_jual'];
                    $subtotal = $harga_satuan * $jumlah;

                    mysqli_query($conn, "INSERT INTO pemakaian_sparepart (id_servis, id_sparepart, jumlah, harga_satuan, subtotal) VALUES ($id_servis, $id_sparepart, $jumlah, $harga_satuan, $subtotal)");
                    mysqli_query($conn, "UPDATE sparepart SET stok = stok - $jumlah WHERE id_sparepart=$id_sparepart");
                    $success = "Sparepart berhasil ditambahkan ke servis kendaraan!";
                } else {
                    $error = "Stok sparepart di gudang tidak mencukupi!";
                }
            }

            if (isset($_GET['mekanik_hapus_part'])) {
                $id_pemakaian = intval($_GET['mekanik_hapus_part']);
                $p_data = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM pemakaian_sparepart WHERE id_pemakaian=$id_pemakaian"));
                if ($p_data) {
                    mysqli_query($conn, "UPDATE sparepart SET stok = stok + " . $p_data['jumlah'] . " WHERE id_sparepart=" . $p_data['id_sparepart']);
                    mysqli_query($conn, "DELETE FROM pemakaian_sparepart WHERE id_pemakaian=$id_pemakaian");
                    $success = "Penggantian sparepart dibatalkan.";
                }
            }
            ?>

            <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 mb-6 flex flex-wrap gap-3 items-center justify-between">
                <div class="flex items-center space-x-2">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Panel Mekanik:</span>
                    <a href="index.php?sub_mek=tugas" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $subpage_mek=='tugas'?'bg-emerald-600 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-wrench"></i> Tugas Servis & Input Part</a>
                    <a href="index.php?sub_mek=stok" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $subpage_mek=='stok'?'bg-emerald-600 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-boxes-stacked"></i> Lihat Stok Gudang</a>
                </div>
                <div class="text-xs text-slate-500">Mekanik: <strong class="text-blue-900"><?= $_SESSION['nama']; ?></strong></div>
            </div>

            <?php if ($subpage_mek == 'tugas'): ?>
                <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                    <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-clipboard-check text-blue-600"></i> Daftar Kendaraan, Diagnosa, & Input Sparepart Diganti</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                <tr>
                                    <th class="p-3">Kode & Pelanggan</th>
                                    <th class="p-3">Kendaraan</th>
                                    <th class="p-3">Keluhan</th>
                                    <th class="p-3">Input Sparepart / Part Diganti</th>
                                    <th class="p-3">Diagnosa & Status Servis</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                <?php 
                                $mek_q = mysqli_query($conn, "SELECT b.*, p.nama_pelanggan, k.no_polisi, k.merk, k.model, s.id_servis FROM booking b JOIN pelanggan p ON b.id_pelanggan=p.id_pelanggan JOIN kendaraan k ON b.id_kendaraan=k.id_kendaraan LEFT JOIN servis s ON b.id_booking=s.id_booking WHERE b.status_booking IN ('Kendaraan Diterima', 'Pemeriksaan', 'Proses Pengerjaan', 'Menunggu Sparepart') ORDER BY b.id_booking DESC");
                                if (mysqli_num_rows($mek_q) > 0) {
                                    while($mq = mysqli_fetch_assoc($mek_q)):
                                        $s_q = mysqli_query($conn, "SELECT * FROM servis WHERE id_booking=" . $mq['id_booking']);
                                        $sv = mysqli_fetch_assoc($s_q);
                                ?>
                                <tr>
                                    <td class="p-3 font-medium text-slate-900">
                                        <?= $mq['kode_booking']; ?><br>
                                        <span class="text-xs text-blue-600"><?= $mq['nama_pelanggan']; ?></span>
                                    </td>
                                    <td class="p-3"><?= $mq['no_polisi'] . '<br><span class="text-xs text-slate-500">' . $mq['merk'] . ' ' . $mq['model'] . '</span>'; ?></td>
                                    <td class="p-3 italic"><?= $mq['keluhan']; ?></td>
                                    <td class="p-3">
                                        <?php if($sv && $sv['id_servis']): ?>
                                            <div class="space-y-1 mb-2">
                                                <?php 
                                                $p_list = mysqli_query($conn, "SELECT ps.*, sp.nama_sparepart FROM pemakaian_sparepart ps JOIN sparepart sp ON ps.id_sparepart=sp.id_sparepart WHERE ps.id_servis=" . $sv['id_servis']);
                                                while($pl = mysqli_fetch_assoc($p_list)):
                                                ?>
                                                <div class="bg-emerald-50 text-emerald-900 text-xs px-2 py-1 rounded flex justify-between items-center border border-emerald-100">
                                                    <span><?= $pl['nama_sparepart'] . ' (<strong>' . $pl['jumlah'] . '</strong>)'; ?></span>
                                                    <a href="index.php?sub_mek=tugas&mekanik_hapus_part=<?= $pl['id_pemakaian']; ?>" class="text-red-600 hover:text-red-800 ml-2" title="Hapus part"><i class="fa-solid fa-xmark"></i></a>
                                                </div>
                                                <?php endwhile; ?>
                                            </div>

                                            <form method="POST" class="flex gap-1 items-center">
                                                <input type="hidden" name="id_servis" value="<?= $sv['id_servis']; ?>">
                                                <select name="id_sparepart" class="border rounded p-1 text-xs bg-white" required>
                                                    <option value="">-- Pilih Part --</option>
                                                    <?php 
                                                    $sp_opt = mysqli_query($conn, "SELECT * FROM sparepart WHERE stok > 0");
                                                    while($spo = mysqli_fetch_assoc($sp_opt)):
                                                    ?>
                                                        <option value="<?= $spo['id_sparepart']; ?>"><?= $spo['nama_sparepart'] . ' (Stok: ' . $spo['stok'] . ')'; ?></option>
                                                    <?php endwhile; ?>
                                                </select>
                                                <input type="number" name="jumlah" value="1" min="1" class="border rounded p-1 text-xs w-12 text-center" required>
                                                <button type="submit" name="mekanik_tambah_part" class="bg-emerald-600 text-white px-2 py-1 rounded text-xs hover:bg-emerald-700" title="Tambah Part"><i class="fa-solid fa-plus"></i></button>
                                            </form>
                                        <?php else: ?>
                                            <span class="text-xs text-slate-400 italic">Menunggu admin menerima kendaraan</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="p-3">
                                        <form method="POST" class="space-y-2 bg-slate-50 p-3 rounded-lg border border-slate-200">
                                            <input type="hidden" name="id_booking" value="<?= $mq['id_booking']; ?>">
                                            <div>
                                                <label class="block text-xs font-semibold mb-1">Hasil Diagnosa / Pemeriksaan:</label>
                                                <input type="text" name="hasil_pemeriksaan" value="<?= $sv['hasil_pemeriksaan'] ?? ''; ?>" class="w-full border border-slate-300 rounded p-1.5 text-xs bg-white" placeholder="Diagnosa...">
                                            </div>
                                            <div>
                                                <label class="block text-xs font-semibold mb-1">Tindakan Perbaikan:</label>
                                                <input type="text" name="tindakan" value="<?= $sv['tindakan'] ?? ''; ?>" class="w-full border border-slate-300 rounded p-1.5 text-xs bg-white" placeholder="Tindakan...">
                                            </div>
                                            <div class="flex items-center space-x-2">
                                                <select name="status_servis" class="border border-slate-300 rounded p-1.5 text-xs bg-white flex-1" required>
                                                    <option value="Pemeriksaan" <?= $mq['status_booking']=='Pemeriksaan'?'selected':''; ?>>Pemeriksaan</option>
                                                    <option value="Proses Pengerjaan" <?= $mq['status_booking']=='Proses Pengerjaan'?'selected':''; ?>>Proses Pengerjaan</option>
                                                    <option value="Menunggu Sparepart" <?= $mq['status_booking']=='Menunggu Sparepart'?'selected':''; ?>>Menunggu Sparepart</option>
                                                    <option value="Selesai" <?= $mq['status_booking']=='Selesai'?'selected':''; ?>>Selesai</option>
                                                </select>
                                                <button type="submit" name="update_mekanik_servis" class="bg-blue-600 text-white px-3 py-1.5 rounded text-xs hover:bg-blue-700 font-semibold">Simpan</button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                                <?php 
                                    endwhile;
                                } else {
                                    echo '<tr><td colspan="5" class="p-4 text-center text-slate-400">Tidak ada kendaraan dalam antrean pengerjaan.</td></tr>';
                                }
                                ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <?php elseif ($subpage_mek == 'stok'): ?>
                <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                    <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-boxes-stacked text-blue-600"></i> Informasi Stok Gudang Sparepart (Akses Mekanik)</h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                <tr>
                                    <th class="p-3">Kode Part</th>
                                    <th class="p-3">Nama Sparepart</th>
                                    <th class="p-3">Satuan</th>
                                    <th class="p-3">Stok Tersedia</th>
                                    <th class="p-3">Status Stok</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                <?php 
                                $stok_q = mysqli_query($conn, "SELECT * FROM sparepart");
                                while($st = mysqli_fetch_assoc($stok_q)):
                                    $low = $st['stok'] <= $st['stok_minimum'];
                                ?>
                                <tr>
                                    <td class="p-3 font-mono font-bold"><?= $st['kode_sparepart']; ?></td>
                                    <td class="p-3 font-semibold text-slate-900"><?= $st['nama_sparepart']; ?></td>
                                    <td class="p-3"><?= $st['satuan']; ?></td>
                                    <td class="p-3 font-bold <?= $low?'text-red-600':'text-slate-800'; ?>"><?= $st['stok']; ?></td>
                                    <td class="p-3">
                                        <?php if($low): ?>
                                            <span class="px-2 py-0.5 bg-red-100 text-red-700 rounded text-xs font-bold animate-pulse">Stok Menipis / Restock!</span>
                                        <?php else: ?>
                                            <span class="px-2 py-0.5 bg-emerald-100 text-emerald-700 rounded text-xs font-semibold">Tersedia (Aman)</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

        <!-- ==================== DASHBOARD PEMILIK (HAK AKSES PENUH) ==================== -->
        <?php elseif ($role == 'pemilik'): ?>
            <?php
            $sub_own = $_GET['sub_own'] ?? 'laporan';
            $periode = $_GET['periode'] ?? 'bulanan';
            $tgl_filter = $_GET['tgl'] ?? date('Y-m-d');
            $bln_filter = $_GET['bln'] ?? date('Y-m');
            $thn_filter = $_GET['thn'] ?? date('Y');

            $id_pemilik_login = (int) $_SESSION['id_user'];
            $data_pemilik = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id_user=$id_pemilik_login"));

            function cekPinPemilik($pinInput, $storedPin) {
                if (empty($storedPin)) return true;
                return password_verify($pinInput, $storedPin) || md5($pinInput) === $storedPin;
            }

            // 1. CRUD SEMUA AKUN (ADMIN, MEKANIK, PELANGGAN) OLEH PEMILIK
            if (isset($_POST['own_tambah_akun'])) {
                $role_baru = $_POST['role_baru'];
                $username  = mysqli_real_escape_string($conn, trim($_POST['username']));
                $password  = password_hash($_POST['password'], PASSWORD_BCRYPT);
                $nama      = mysqli_real_escape_string($conn, trim($_POST['nama_lengkap']));
                $no_hp     = mysqli_real_escape_string($conn, trim($_POST['no_hp']));
                $email     = mysqli_real_escape_string($conn, trim($_POST['email'] ?? ''));
                $alamat    = mysqli_real_escape_string($conn, trim($_POST['alamat'] ?? ''));

                $cek_u = mysqli_query($conn, "SELECT id_user FROM users WHERE username='$username'");
                if (mysqli_num_rows($cek_u) > 0) {
                    $error = "Username <strong>$username</strong> sudah digunakan!";
                } else {
                    mysqli_query($conn, "INSERT INTO users (username, password, role, status) VALUES ('$username', '$password', '$role_baru', 1)");
                    $new_uid = mysqli_insert_id($conn);
                    if ($role_baru == 'mekanik') {
                        mysqli_query($conn, "INSERT INTO mekanik (id_user, nama_mekanik, no_hp, status) VALUES ($new_uid, '$nama', '$no_hp', 'Aktif')");
                    } elseif ($role_baru == 'pelanggan') {
                        mysqli_query($conn, "INSERT INTO pelanggan (id_user, nama_pelanggan, no_hp, email, alamat) VALUES ($new_uid, '$nama', '$no_hp', '$email', '$alamat')");
                    }
                    $success = "Akun <strong>" . strtoupper($role_baru) . "</strong> ($username) berhasil dibuat oleh Pemilik!";
                }
            }

            if (isset($_POST['own_edit_akun'])) {
                $uid_edit  = (int) $_POST['id_user'];
                $role_edit = $_POST['role_akun'];
                $username  = mysqli_real_escape_string($conn, trim($_POST['username']));
                $status_u  = (int) $_POST['status_akun'];
                $nama      = mysqli_real_escape_string($conn, trim($_POST['nama_lengkap']));
                $no_hp     = mysqli_real_escape_string($conn, trim($_POST['no_hp']));
                $email     = mysqli_real_escape_string($conn, trim($_POST['email'] ?? ''));
                $alamat    = mysqli_real_escape_string($conn, trim($_POST['alamat'] ?? ''));

                mysqli_query($conn, "UPDATE users SET username='$username', status=$status_u, failed_attempts=0, locked_until=NULL WHERE id_user=$uid_edit");
                if (!empty($_POST['password'])) {
                    $pass_hash = password_hash($_POST['password'], PASSWORD_BCRYPT);
                    mysqli_query($conn, "UPDATE users SET password='$pass_hash' WHERE id_user=$uid_edit");
                }
                if ($role_edit == 'mekanik') {
                    $st_mek = $status_u == 1 ? 'Aktif' : 'Nonaktif';
                    mysqli_query($conn, "UPDATE mekanik SET nama_mekanik='$nama', no_hp='$no_hp', status='$st_mek' WHERE id_user=$uid_edit");
                } elseif ($role_edit == 'pelanggan') {
                    mysqli_query($conn, "UPDATE pelanggan SET nama_pelanggan='$nama', no_hp='$no_hp', email='$email', alamat='$alamat' WHERE id_user=$uid_edit");
                }
                $success = "Data akun <strong>$username</strong> berhasil diperbarui!";
            }

            if (isset($_POST['own_hapus_akun'])) {
                $uid_del = (int) $_POST['id_user_hapus'];
                $pin_konf = $_POST['pin_keamanan'] ?? '';
                if (!cekPinPemilik($pin_konf, $data_pemilik['security_pin'])) {
                    $error = "PIN Keamanan Pemilik salah! Penghapusan akun dibatalkan.";
                } elseif ($uid_del == $id_pemilik_login) {
                    $error = "Anda tidak dapat menghapus akun Pemilik yang sedang digunakan!";
                } else {
                    mysqli_query($conn, "DELETE FROM users WHERE id_user=$uid_del");
                    $success = "Akun pengguna berhasil dihapus secara permanen.";
                }
            }

            // 2. CRUD ULASAN / KRITIK & SARAN OLEH PEMILIK
            if (isset($_POST['own_tambah_ulasan'])) {
                $id_b_u   = (int) $_POST['id_booking'];
                $rating_u = max(1, min(5, (int) $_POST['rating']));
                $kom_u    = mysqli_real_escape_string($conn, trim($_POST['komentar']));
                $tang_u   = mysqli_real_escape_string($conn, trim($_POST['tanggapan_pemilik']));

                $bk_info = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id_pelanggan FROM booking WHERE id_booking=$id_b_u"));
                if ($bk_info) {
                    $id_p_u = $bk_info['id_pelanggan'];
                    mysqli_query($conn, "INSERT INTO ulasan (id_booking, id_pelanggan, rating, komentar, tanggapan_pemilik) VALUES ($id_b_u, $id_p_u, $rating_u, '$kom_u', '$tang_u')");
                    $success = "Data ulasan & kritik/saran berhasil ditambahkan!";
                }
            }

            if (isset($_POST['own_edit_ulasan'])) {
                $id_ul    = (int) $_POST['id_ulasan'];
                $rating_u = max(1, min(5, (int) $_POST['rating']));
                $kom_u    = mysqli_real_escape_string($conn, trim($_POST['komentar']));
                $tang_u   = mysqli_real_escape_string($conn, trim($_POST['tanggapan_pemilik']));

                mysqli_query($conn, "UPDATE ulasan SET rating=$rating_u, komentar='$kom_u', tanggapan_pemilik='$tang_u' WHERE id_ulasan=$id_ul");
                $success = "Ulasan & tanggapan pemilik berhasil diperbarui!";
            }

            if (isset($_GET['own_hapus_ulasan'])) {
                $id_ul_del = (int) $_GET['own_hapus_ulasan'];
                mysqli_query($conn, "DELETE FROM ulasan WHERE id_ulasan=$id_ul_del");
                $success = "Data ulasan berhasil dihapus.";
            }

            // 3. PENGAMANAN AKUN PEMILIK
            if (isset($_POST['own_update_keamanan'])) {
                $pass_lama = $_POST['password_lama'];
                $pass_baru = $_POST['password_baru'];
                $pin_baru  = trim($_POST['pin_baru']);

                if (!verifyUserPassword($pass_lama, $data_pemilik['password'])) {
                    $error = "Password lama Pemilik tidak sesuai!";
                } else {
                    if (!empty($pass_baru)) {
                        if (strlen($pass_baru) < 8) {
                            $error = "Password baru minimal 8 karakter untuk keamanan ekstra!";
                        } else {
                            $hash_baru = password_hash($pass_baru, PASSWORD_BCRYPT);
                            mysqli_query($conn, "UPDATE users SET password='$hash_baru' WHERE id_user=$id_pemilik_login");
                            $success = "Password Pemilik berhasil diperbarui dengan enkripsi Bcrypt!";
                        }
                    }
                    if (!empty($pin_baru) && empty($error)) {
                        $pin_hash = password_hash($pin_baru, PASSWORD_BCRYPT);
                        mysqli_query($conn, "UPDATE users SET security_pin='$pin_hash' WHERE id_user=$id_pemilik_login");
                        $success .= " PIN Keamanan Pemilik berhasil diperbarui!";
                    }
                }
            }
            ?>

            <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

            <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-4 mb-6 flex flex-wrap gap-2 items-center justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-bold text-slate-400 uppercase tracking-wider mr-1">Panel Pemilik:</span>
                    <a href="index.php?sub_own=laporan" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $sub_own=='laporan'?'bg-blue-900 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-chart-line"></i> Laporan & Grafik (H/B/T)</a>
                    <a href="index.php?sub_own=akun" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $sub_own=='akun'?'bg-blue-900 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-users-gear"></i> Kelola Semua Akun</a>
                    <a href="index.php?sub_own=ulasan" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $sub_own=='ulasan'?'bg-blue-900 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-star"></i> CRUD Kritik & Saran</a>
                    <a href="index.php?sub_own=keamanan" class="px-4 py-2 rounded-lg text-sm font-semibold <?= $sub_own=='keamanan'?'bg-red-700 text-white':'bg-slate-100 text-slate-700 hover:bg-slate-200'; ?>"><i class="fa-solid fa-shield-halved"></i> Keamanan Akun Utama</a>
                </div>
                <div class="text-xs bg-amber-100 text-amber-900 px-3 py-1 rounded-full font-bold">
                    <i class="fa-solid fa-crown"></i> Hak Akses Penuh (Owner)
                </div>
            </div>

            <?php if ($sub_own == 'laporan'): ?>
                <?php
                $where_clause = "";
                $label_periode = "";
                if ($periode == 'harian') {
                    $tgl_esc = mysqli_real_escape_string($conn, $tgl_filter);
                    $where_clause = "WHERE DATE(b.tanggal_booking) = '$tgl_esc'";
                    $label_periode = "Harian (" . date('d/m/Y', strtotime($tgl_filter)) . ")";
                } elseif ($periode == 'bulanan') {
                    $bln_esc = mysqli_real_escape_string($conn, $bln_filter);
                    $where_clause = "WHERE DATE_FORMAT(b.tanggal_booking, '%Y-%m') = '$bln_esc'";
                    $label_periode = "Bulanan (" . date('F Y', strtotime($bln_filter . '-01')) . ")";
                } else {
                    $thn_esc = mysqli_real_escape_string($conn, $thn_filter);
                    $where_clause = "WHERE YEAR(b.tanggal_booking) = '$thn_esc'";
                    $label_periode = "Tahunan (Tahun $thn_filter)";
                }

                $q_laporan = mysqli_query($conn, "
                    SELECT b.*, p.nama_pelanggan, p.no_hp, k.no_polisi, k.merk, k.model, s.id_servis,
                           COALESCE((SELECT SUM(subtotal) FROM pemakaian_sparepart WHERE id_servis = s.id_servis), 0) AS biaya_part
                    FROM booking b
                    JOIN pelanggan p ON b.id_pelanggan = p.id_pelanggan
                    JOIN kendaraan k ON b.id_kendaraan = k.id_kendaraan
                    LEFT JOIN servis s ON b.id_booking = s.id_booking
                    $where_clause
                    ORDER BY b.tanggal_booking DESC, b.id_booking DESC
                ");

                $rows_laporan = [];
                $total_pendapatan = 0;
                $total_selesai = 0;
                $pelanggan_unik = [];

                while ($r = mysqli_fetch_assoc($q_laporan)) {
                    $jasa = ($r['status_booking'] == 'Selesai') ? 250000 : 0;
                    $pendapatan_item = ($r['status_booking'] == 'Selesai') ? ($r['biaya_part'] + $jasa) : 0;
                    $r['total_transaksi'] = $pendapatan_item;
                    $total_pendapatan += $pendapatan_item;
                    if ($r['status_booking'] == 'Selesai') $total_selesai++;
                    $pelanggan_unik[$r['id_pelanggan']] = true;
                    $rows_laporan[] = $r;
                }

                $chart_labels = [];
                $chart_pelanggan = [];
                $chart_keuangan = [];

                if ($periode == 'harian') {
                    for ($i = 6; $i >= 0; $i--) {
                        $d = date('Y-m-d', strtotime("$tgl_filter -$i days"));
                        $chart_labels[] = date('d/m', strtotime($d));
                        $cnt_p = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(DISTINCT id_pelanggan) as c FROM booking WHERE tanggal_booking='$d'"))['c'];
                        $sum_k = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(250000 + COALESCE((SELECT SUM(subtotal) FROM pemakaian_sparepart ps JOIN servis s ON ps.id_servis=s.id_servis WHERE s.id_booking=b.id_booking),0)),0) as tot FROM booking b WHERE b.tanggal_booking='$d' AND b.status_booking='Selesai'"))['tot'];
                        $chart_pelanggan[] = (int)$cnt_p;
                        $chart_keuangan[]  = (float)$sum_k;
                    }
                } elseif ($periode == 'bulanan') {
                    $tahun_chart = substr($bln_filter, 0, 4);
                    $nama_bulan = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
                    for ($m = 1; $m <= 12; $m++) {
                        $ym = $tahun_chart . '-' . str_pad($m, 2, '0', STR_PAD_LEFT);
                        $chart_labels[] = $nama_bulan[$m-1];
                        $cnt_p = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(DISTINCT id_pelanggan) as c FROM booking WHERE DATE_FORMAT(tanggal_booking, '%Y-%m')='$ym'"))['c'];
                        $sum_k = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(250000 + COALESCE((SELECT SUM(subtotal) FROM pemakaian_sparepart ps JOIN servis s ON ps.id_servis=s.id_servis WHERE s.id_booking=b.id_booking),0)),0) as tot FROM booking b WHERE DATE_FORMAT(b.tanggal_booking, '%Y-%m')='$ym' AND b.status_booking='Selesai'"))['tot'];
                        $chart_pelanggan[] = (int)$cnt_p;
                        $chart_keuangan[]  = (float)$sum_k;
                    }
                } else {
                    for ($y = (int)$thn_filter - 4; $y <= (int)$thn_filter; $y++) {
                        $chart_labels[] = (string)$y;
                        $cnt_p = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(DISTINCT id_pelanggan) as c FROM booking WHERE YEAR(tanggal_booking)=$y"))['c'];
                        $sum_k = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COALESCE(SUM(250000 + COALESCE((SELECT SUM(subtotal) FROM pemakaian_sparepart ps JOIN servis s ON ps.id_servis=s.id_servis WHERE s.id_booking=b.id_booking),0)),0) as tot FROM booking b WHERE YEAR(b.tanggal_booking)=$y AND b.status_booking='Selesai'"))['tot'];
                        $chart_pelanggan[] = (int)$cnt_p;
                        $chart_keuangan[]  = (float)$sum_k;
                    }
                }
                ?>

                <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-5 mb-6 flex flex-wrap items-end justify-between gap-4">
                    <form method="GET" action="" class="flex flex-wrap items-end gap-3">
                        <input type="hidden" name="sub_own" value="laporan">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Jenis Periode Laporan</label>
                            <select name="periode" onchange="this.form.submit()" class="border border-slate-300 rounded-lg p-2 text-sm bg-slate-50 font-semibold">
                                <option value="harian" <?= $periode=='harian'?'selected':''; ?>>Laporan Harian</option>
                                <option value="bulanan" <?= $periode=='bulanan'?'selected':''; ?>>Laporan Bulanan</option>
                                <option value="tahunan" <?= $periode=='tahunan'?'selected':''; ?>>Laporan Tahunan</option>
                            </select>
                        </div>

                        <?php if ($periode == 'harian'): ?>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Pilih Tanggal</label>
                                <input type="date" name="tgl" value="<?= $tgl_filter; ?>" class="border border-slate-300 rounded-lg p-2 text-sm bg-slate-50">
                            </div>
                        <?php elseif ($periode == 'bulanan'): ?>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Pilih Bulan</label>
                                <input type="month" name="bln" value="<?= $bln_filter; ?>" class="border border-slate-300 rounded-lg p-2 text-sm bg-slate-50">
                            </div>
                        <?php else: ?>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Pilih Tahun</label>
                                <input type="number" name="thn" value="<?= $thn_filter; ?>" min="2020" max="2035" class="border border-slate-300 rounded-lg p-2 text-sm bg-slate-50 w-28">
                            </div>
                        <?php endif; ?>

                        <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-semibold px-4 py-2 rounded-lg text-sm"><i class="fa-solid fa-filter"></i> Tampilkan</button>
                    </form>

                    <button onclick="window.print()" class="bg-emerald-600 hover:bg-emerald-700 text-white font-semibold px-4 py-2 rounded-lg text-sm shadow"><i class="fa-solid fa-print"></i> Cetak Laporan</button>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
                    <div class="bg-white p-5 rounded-xl shadow-sm border border-slate-200">
                        <p class="text-xs text-slate-500 uppercase font-bold">Total Pendapatan (<?= $label_periode; ?>)</p>
                        <h3 class="text-xl font-bold text-emerald-700 mt-1">Rp <?= number_format($total_pendapatan, 0, ',', '.'); ?></h3>
                    </div>
                    <div class="bg-white p-5 rounded-xl shadow-sm border border-slate-200">
                        <p class="text-xs text-slate-500 uppercase font-bold">Pelanggan Berkunjung</p>
                        <h3 class="text-xl font-bold text-blue-900 mt-1"><?= count($pelanggan_unik); ?> Pelanggan</h3>
                    </div>
                    <div class="bg-white p-5 rounded-xl shadow-sm border border-slate-200">
                        <p class="text-xs text-slate-500 uppercase font-bold">Servis Selesai</p>
                        <h3 class="text-xl font-bold text-indigo-700 mt-1"><?= $total_selesai; ?> Transaksi</h3>
                    </div>
                    <div class="bg-white p-5 rounded-xl shadow-sm border border-slate-200">
                        <p class="text-xs text-slate-500 uppercase font-bold">Total Seluruh Pelanggan</p>
                        <h3 class="text-xl font-bold text-purple-700 mt-1"><?= mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM pelanggan"))['c']; ?> Terdaftar</h3>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                    <div class="bg-white p-6 rounded-xl shadow-sm border border-slate-200">
                        <h4 class="font-bold text-blue-900 text-sm mb-3"><i class="fa-solid fa-users text-blue-600"></i> Grafik Pertumbuhan Pelanggan (<?= ucfirst($periode); ?>)</h4>
                        <canvas id="chartPelanggan" height="140"></canvas>
                    </div>
                    <div class="bg-white p-6 rounded-xl shadow-sm border border-slate-200">
                        <h4 class="font-bold text-emerald-900 text-sm mb-3"><i class="fa-solid fa-sack-dollar text-emerald-600"></i> Grafik Pendapatan Keuangan Bengkel (<?= ucfirst($periode); ?>)</h4>
                        <canvas id="chartKeuangan" height="140"></canvas>
                    </div>
                </div>

                <script>
                    new Chart(document.getElementById('chartPelanggan'), {
                        type: 'bar',
                        data: {
                            labels: <?= json_encode($chart_labels); ?>,
                            datasets: [{
                                label: 'Jumlah Pelanggan Servis',
                                data: <?= json_encode($chart_pelanggan); ?>,
                                backgroundColor: 'rgba(30, 58, 138, 0.8)',
                                borderRadius: 6
                            }]
                        },
                        options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
                    });

                    new Chart(document.getElementById('chartKeuangan'), {
                        type: 'line',
                        data: {
                            labels: <?= json_encode($chart_labels); ?>,
                            datasets: [{
                                label: 'Pendapatan (Rp)',
                                data: <?= json_encode($chart_keuangan); ?>,
                                borderColor: 'rgba(5, 150, 105, 1)',
                                backgroundColor: 'rgba(5, 150, 105, 0.15)',
                                fill: true,
                                tension: 0.3
                            }]
                        },
                        options: { responsive: true, scales: { y: { beginAtZero: true } } }
                    });
                </script>

                <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                    <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-file-invoice-dollar text-blue-600"></i> Rincian Laporan Keuangan & Data Pelanggan — <?= $label_periode; ?></h3>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                <tr>
                                    <th class="p-3">Tanggal & Kode</th>
                                    <th class="p-3">Data Pelanggan</th>
                                    <th class="p-3">Kendaraan</th>
                                    <th class="p-3">Status</th>
                                    <th class="p-3 text-right">Biaya Part</th>
                                    <th class="p-3 text-right">Total Pendapatan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-200">
                                <?php if(count($rows_laporan) > 0): foreach($rows_laporan as $rl): ?>
                                <tr>
                                    <td class="p-3"><?= date('d/m/Y', strtotime($rl['tanggal_booking'])); ?><br><span class="font-bold text-blue-900 text-xs"><?= $rl['kode_booking']; ?></span></td>
                                    <td class="p-3 font-semibold"><?= htmlspecialchars($rl['nama_pelanggan']); ?><br><span class="text-xs font-normal text-slate-500"><?= htmlspecialchars($rl['no_hp']); ?></span></td>
                                    <td class="p-3"><?= $rl['no_polisi'] . ' (' . $rl['merk'] . ' ' . $rl['model'] . ')'; ?></td>
                                    <td class="p-3"><span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-800"><?= $rl['status_booking']; ?></span></td>
                                    <td class="p-3 text-right">Rp <?= number_format($rl['biaya_part'], 0, ',', '.'); ?></td>
                                    <td class="p-3 text-right font-bold text-emerald-700">Rp <?= number_format($rl['total_transaksi'], 0, ',', '.'); ?></td>
                                </tr>
                                <?php endforeach; else: ?>
                                <tr><td colspan="6" class="p-4 text-center text-slate-400">Tidak ada transaksi pada periode ini.</td></tr>
                                <?php endif; ?>
                            </tbody>
                            <tfoot class="bg-slate-100 font-bold text-slate-900">
                                <tr>
                                    <td colspan="5" class="p-3 text-right">TOTAL PENDAPATAN BERSIH (<?= strtoupper($label_periode); ?>):</td>
                                    <td class="p-3 text-right text-emerald-800">Rp <?= number_format($total_pendapatan, 0, ',', '.'); ?></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

            <?php elseif ($sub_own == 'akun'): ?>
                <?php
                $edit_u = null;
                if (isset($_GET['edit_uid'])) {
                    $eu_id = (int) $_GET['edit_uid'];
                    $eu_q = mysqli_query($conn, "
                        SELECT u.*, 
                               COALESCE(m.nama_mekanik, p.nama_pelanggan, CONCAT('Admin ', u.username)) AS nama_tampil,
                               COALESCE(m.no_hp, p.no_hp, '-') AS hp_tampil,
                               p.email, p.alamat
                        FROM users u
                        LEFT JOIN mekanik m ON u.id_user = m.id_user
                        LEFT JOIN pelanggan p ON u.id_user = p.id_user
                        WHERE u.id_user = $eu_id AND u.role != 'pemilik'
                    ");
                    if (mysqli_num_rows($eu_q) == 1) $edit_u = mysqli_fetch_assoc($eu_q);
                }
                ?>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b">
                            <i class="fa-solid fa-user-shield text-blue-600"></i> <?= $edit_u ? 'Edit Akun Pengguna' : 'Buat Akun Baru (Admin/Mekanik/Pelanggan)'; ?>
                        </h3>
                        <form method="POST" action="">
                            <?php if ($edit_u): ?>
                                <input type="hidden" name="id_user" value="<?= $edit_u['id_user']; ?>">
                                <input type="hidden" name="role_akun" value="<?= $edit_u['role']; ?>">
                                <div class="mb-3">
                                    <label class="block text-xs font-bold mb-1">Role / Hak Akses</label>
                                    <input type="text" value="<?= strtoupper($edit_u['role']); ?>" class="w-full border rounded-lg p-2 text-sm bg-slate-200 font-bold" disabled>
                                </div>
                            <?php else: ?>
                                <div class="mb-3">
                                    <label class="block text-xs font-bold mb-1">Pilih Role Akun</label>
                                    <select name="role_baru" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-slate-50 font-semibold" required>
                                        <option value="admin">Admin Bengkel</option>
                                        <option value="mekanik">Mekanik</option>
                                        <option value="pelanggan">Pelanggan</option>
                                    </select>
                                </div>
                            <?php endif; ?>

                            <div class="mb-3">
                                <label class="block text-xs font-bold mb-1">Username Login</label>
                                <input type="text" name="username" value="<?= $edit_u['username'] ?? ''; ?>" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-slate-50" required>
                            </div>
                            <div class="mb-3">
                                <label class="block text-xs font-bold mb-1">Password <?= $edit_u ? '(Kosongkan jika tetap)' : ''; ?></label>
                                <input type="password" name="password" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-slate-50" <?= $edit_u ? '' : 'required'; ?>>
                            </div>
                            <div class="mb-3">
                                <label class="block text-xs font-bold mb-1">Nama Lengkap</label>
                                <input type="text" name="nama_lengkap" value="<?= $edit_u['nama_tampil'] ?? ''; ?>" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-slate-50" required>
                            </div>
                            <div class="mb-3">
                                <label class="block text-xs font-bold mb-1">No. HP</label>
                                <input type="text" name="no_hp" value="<?= $edit_u['hp_tampil'] ?? ''; ?>" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-slate-50">
                            </div>
                            <div class="mb-3">
                                <label class="block text-xs font-bold mb-1">Email (Khusus Pelanggan)</label>
                                <input type="email" name="email" value="<?= $edit_u['email'] ?? ''; ?>" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-slate-50">
                            </div>
                            <div class="mb-3">
                                <label class="block text-xs font-bold mb-1">Alamat (Khusus Pelanggan)</label>
                                <input type="text" name="alamat" value="<?= $edit_u['alamat'] ?? ''; ?>" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-slate-50">
                            </div>

                            <?php if ($edit_u): ?>
                                <div class="mb-4">
                                    <label class="block text-xs font-bold mb-1">Status Akun</label>
                                    <select name="status_akun" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-slate-50">
                                        <option value="1" <?= $edit_u['status']==1?'selected':''; ?>>Aktif (Bisa Login)</option>
                                        <option value="0" <?= $edit_u['status']==0?'selected':''; ?>>Nonaktif / Diblokir</option>
                                    </select>
                                </div>
                                <div class="flex gap-2">
                                    <button type="submit" name="own_edit_akun" class="flex-1 bg-blue-600 text-white py-2 rounded-lg text-sm font-semibold hover:bg-blue-700">Update Akun</button>
                                    <a href="index.php?sub_own=akun" class="bg-slate-300 text-slate-800 py-2 px-3 rounded-lg text-sm font-semibold">Batal</a>
                                </div>
                            <?php else: ?>
                                <button type="submit" name="own_tambah_akun" class="w-full bg-blue-900 text-white py-2.5 rounded-lg text-sm font-semibold hover:bg-blue-800">Simpan Akun Baru</button>
                            <?php endif; ?>
                        </form>
                    </div>

                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 lg:col-span-2">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-users text-blue-600"></i> Keseluruhan Akun Sistem (Admin, Mekanik, Pelanggan)</h3>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm text-slate-600">
                                <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                    <tr>
                                        <th class="p-3">Role</th>
                                        <th class="p-3">Nama & Username</th>
                                        <th class="p-3">Kontak</th>
                                        <th class="p-3">Status & Kunci</th>
                                        <th class="p-3 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    <?php
                                    $all_users = mysqli_query($conn, "
                                        SELECT u.*, 
                                               COALESCE(m.nama_mekanik, p.nama_pelanggan, 'Administrator Bengkel') AS nama_lengkap,
                                               COALESCE(m.no_hp, p.no_hp, '-') AS no_hp
                                        FROM users u
                                        LEFT JOIN mekanik m ON u.id_user = m.id_user
                                        LEFT JOIN pelanggan p ON u.id_user = p.id_user
                                        WHERE u.role != 'pemilik'
                                        ORDER BY FIELD(u.role, 'admin', 'mekanik', 'pelanggan'), u.id_user DESC
                                    ");
                                    while ($au = mysqli_fetch_assoc($all_users)):
                                        $r_badge = $au['role']=='admin' ? 'bg-purple-100 text-purple-800' : ($au['role']=='mekanik' ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800');
                                        $is_locked = !empty($au['locked_until']) && strtotime($au['locked_until']) > time();
                                    ?>
                                    <tr>
                                        <td class="p-3"><span class="px-2 py-0.5 rounded text-xs font-bold uppercase <?= $r_badge; ?>"><?= $au['role']; ?></span></td>
                                        <td class="p-3 font-bold text-slate-900"><?= htmlspecialchars($au['nama_lengkap']); ?><br><span class="text-xs font-normal text-slate-500">@<?= htmlspecialchars($au['username']); ?></span></td>
                                        <td class="p-3 text-xs"><?= htmlspecialchars($au['no_hp']); ?></td>
                                        <td class="p-3 text-xs">
                                            <?= $au['status']==1 ? '<span class="text-emerald-700 font-bold">Aktif</span>' : '<span class="text-red-600 font-bold">Nonaktif</span>'; ?>
                                            <?php if($is_locked): ?><br><span class="bg-red-100 text-red-700 px-1.5 py-0.5 rounded text-[10px]">Terkunci 15m</span><?php endif; ?>
                                        </td>
                                        <td class="p-3 text-center space-x-1">
                                            <a href="index.php?sub_own=akun&edit_uid=<?= $au['id_user']; ?>" class="bg-amber-500 text-white px-2 py-1 rounded text-xs font-semibold hover:bg-amber-600"><i class="fa-solid fa-pen"></i> Edit</a>
                                            <button type="button" onclick="bukaHapusAkun('<?= $au['id_user']; ?>', '<?= htmlspecialchars($au['username'], ENT_QUOTES); ?>')" class="bg-red-600 text-white px-2 py-1 rounded text-xs font-semibold hover:bg-red-700"><i class="fa-solid fa-trash"></i> Hapus</button>
                                        </td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div id="modalHapusAkunOwner" class="fixed inset-0 bg-slate-900/60 hidden items-center justify-center z-50 p-4">
                    <div class="bg-white rounded-2xl shadow-xl max-w-sm w-full p-6 border border-slate-200">
                        <h3 class="text-lg font-bold text-red-700 mb-2"><i class="fa-solid fa-shield-halved"></i> Verifikasi Keamanan Pemilik</h3>
                        <p class="text-xs text-slate-600 mb-4">Masukkan <strong>PIN Keamanan Pemilik</strong> untuk menghapus akun <strong id="hapusUsernameLabel"></strong> secara permanen (PIN default: <code>123456</code>):</p>
                        <form method="POST" action="">
                            <input type="hidden" name="id_user_hapus" id="hapusUserIdInput">
                            <input type="password" name="pin_keamanan" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm mb-4 text-center tracking-widest font-bold" placeholder="••••••" required>
                            <div class="flex gap-2">
                                <button type="button" onclick="document.getElementById('modalHapusAkunOwner').classList.add('hidden'); document.getElementById('modalHapusAkunOwner').classList.remove('flex');" class="flex-1 bg-slate-200 py-2 rounded-lg text-sm font-semibold">Batal</button>
                                <button type="submit" name="own_hapus_akun" class="flex-1 bg-red-600 text-white py-2 rounded-lg text-sm font-semibold hover:bg-red-700">Hapus Permanen</button>
                            </div>
                        </form>
                    </div>
                </div>
                <script>
                function bukaHapusAkun(uid, uname) {
                    document.getElementById('hapusUserIdInput').value = uid;
                    document.getElementById('hapusUsernameLabel').innerText = '@' + uname;
                    const m = document.getElementById('modalHapusAkunOwner');
                    m.classList.remove('hidden');
                    m.classList.add('flex');
                }
                </script>

            <?php elseif ($sub_own == 'ulasan'): ?>
                <?php
                $edit_ul = null;
                if (isset($_GET['edit_ulasan'])) {
                    $id_eu = (int) $_GET['edit_ulasan'];
                    $eu_q = mysqli_query($conn, "SELECT * FROM ulasan WHERE id_ulasan=$id_eu");
                    if (mysqli_num_rows($eu_q) == 1) $edit_ul = mysqli_fetch_assoc($eu_q);
                }
                ?>
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b">
                            <i class="fa-solid fa-star text-amber-500"></i> <?= $edit_ul ? 'Edit & Tanggapi Ulasan' : 'Tambah Data Ulasan Manual'; ?>
                        </h3>
                        <form method="POST" action="">
                            <?php if ($edit_ul): ?>
                                <input type="hidden" name="id_ulasan" value="<?= $edit_ul['id_ulasan']; ?>">
                            <?php else: ?>
                                <div class="mb-3">
                                    <label class="block text-xs font-bold mb-1">Pilih Booking Selesai</label>
                                    <select name="id_booking" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-slate-50" required>
                                        <?php
                                        $bk_sel = mysqli_query($conn, "SELECT b.id_booking, b.kode_booking, p.nama_pelanggan FROM booking b JOIN pelanggan p ON b.id_pelanggan=p.id_pelanggan WHERE b.status_booking='Selesai' AND b.id_booking NOT IN (SELECT id_booking FROM ulasan)");
                                        while ($bs = mysqli_fetch_assoc($bk_sel)):
                                        ?>
                                            <option value="<?= $bs['id_booking']; ?>"><?= $bs['kode_booking'] . ' - ' . $bs['nama_pelanggan']; ?></option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                            <?php endif; ?>

                            <div class="mb-3">
                                <label class="block text-xs font-bold mb-1">Rating Bintang (1 - 5)</label>
                                <select name="rating" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-amber-50 font-bold text-amber-700" required>
                                    <?php for($st=5; $st>=1; $st--): ?>
                                        <option value="<?= $st; ?>" <?= ($edit_ul['rating'] ?? 5)==$st ? 'selected' : ''; ?>><?= str_repeat('★', $st); ?> (<?= $st; ?> Bintang)</option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="block text-xs font-bold mb-1">Komentar Kritik / Saran Pelanggan</label>
                                <textarea name="komentar" rows="3" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-slate-50" required><?= $edit_ul['komentar'] ?? ''; ?></textarea>
                            </div>
                            <div class="mb-4">
                                <label class="block text-xs font-bold mb-1">Tanggapan Resmi Pemilik</label>
                                <textarea name="tanggapan_pemilik" rows="2" class="w-full border border-slate-300 rounded-lg p-2 text-sm bg-blue-50" placeholder="Tulis balasan pemilik..."><?= $edit_ul['tanggapan_pemilik'] ?? ''; ?></textarea>
                            </div>

                            <?php if ($edit_ul): ?>
                                <div class="flex gap-2">
                                    <button type="submit" name="own_edit_ulasan" class="flex-1 bg-blue-600 text-white py-2 rounded-lg text-sm font-semibold">Update Ulasan</button>
                                    <a href="index.php?sub_own=ulasan" class="bg-slate-300 text-slate-800 py-2 px-3 rounded-lg text-sm font-semibold">Batal</a>
                                </div>
                            <?php else: ?>
                                <button type="submit" name="own_tambah_ulasan" class="w-full bg-blue-900 text-white py-2.5 rounded-lg text-sm font-semibold">Simpan Ulasan</button>
                            <?php endif; ?>
                        </form>
                    </div>

                    <div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6 lg:col-span-2">
                        <h3 class="text-lg font-bold text-blue-900 mb-4 pb-2 border-b"><i class="fa-solid fa-comments text-blue-600"></i> Kelola Semua Rating & Kritik/Saran (CRUD Pemilik)</h3>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm text-slate-600">
                                <thead class="bg-slate-100 text-slate-700 uppercase text-xs">
                                    <tr>
                                        <th class="p-3">Pelanggan & Kode</th>
                                        <th class="p-3">Rating</th>
                                        <th class="p-3">Kritik / Saran & Tanggapan</th>
                                        <th class="p-3 text-center">Aksi CRUD</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    <?php
                                    $ul_own = mysqli_query($conn, "SELECT u.*, p.nama_pelanggan, b.kode_booking FROM ulasan u JOIN pelanggan p ON u.id_pelanggan=p.id_pelanggan JOIN booking b ON u.id_booking=b.id_booking ORDER BY u.id_ulasan DESC");
                                    if(mysqli_num_rows($ul_own) > 0):
                                        while($uo = mysqli_fetch_assoc($ul_own)):
                                    ?>
                                    <tr>
                                        <td class="p-3 font-bold"><?= htmlspecialchars($uo['nama_pelanggan']); ?><br><span class="text-xs font-normal text-blue-800"><?= $uo['kode_booking']; ?></span></td>
                                        <td class="p-3 text-amber-500 font-bold"><?= str_repeat('★', $uo['rating']); ?> (<?= $uo['rating']; ?>/5)</td>
                                        <td class="p-3">
                                            <p class="italic text-slate-800">"<?= htmlspecialchars($uo['komentar']); ?>"</p>
                                            <?php if(!empty($uo['tanggapan_pemilik'])): ?>
                                                <p class="text-xs text-blue-700 bg-blue-50 p-1.5 rounded mt-1"><strong>Respon Pemilik:</strong> <?= htmlspecialchars($uo['tanggapan_pemilik']); ?></p>
                                            <?php endif; ?>
                                        </td>
                                        <td class="p-3 text-center space-x-1">
                                            <a href="index.php?sub_own=ulasan&edit_ulasan=<?= $uo['id_ulasan']; ?>" class="bg-amber-500 text-white px-2 py-1 rounded text-xs font-semibold"><i class="fa-solid fa-pen"></i> Edit</a>
                                            <a href="index.php?sub_own=ulasan&own_hapus_ulasan=<?= $uo['id_ulasan']; ?>" onclick="return confirm('Hapus ulasan ini?')" class="bg-red-600 text-white px-2 py-1 rounded text-xs font-semibold"><i class="fa-solid fa-trash"></i> Hapus</a>
                                        </td>
                                    </tr>
                                    <?php endwhile; else: ?>
                                    <tr><td colspan="4" class="p-4 text-center text-slate-400">Belum ada data ulasan.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <?php elseif ($sub_own == 'keamanan'): ?>
                <div class="max-w-xl mx-auto bg-white rounded-xl shadow-sm border border-slate-200 p-6">
                    <h3 class="text-lg font-bold text-red-800 mb-2 pb-2 border-b"><i class="fa-solid fa-shield-halved"></i> Pengamanan Akun Utama Pemilik</h3>
                    <p class="text-xs text-slate-600 mb-4">Gunakan password kuat (minimal 8 karakter, dienkripsi dengan <strong>Bcrypt</strong>) dan atur <strong>PIN Keamanan 6-Digit</strong> untuk otorisasi penghapusan akun.</p>
                    <form method="POST" action="">
                        <div class="mb-4">
                            <label class="block text-sm font-semibold mb-1">Password Pemilik Saat Ini (Wajib)</label>
                            <input type="password" name="password_lama" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" required placeholder="Masukkan password saat ini">
                        </div>
                        <div class="mb-4">
                            <label class="block text-sm font-semibold mb-1">Password Baru (Minimal 8 Karakter, Opsional)</label>
                            <input type="password" name="password_baru" minlength="8" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" placeholder="Kosongkan jika tidak ingin mengubah password">
                        </div>
                        <div class="mb-6">
                            <label class="block text-sm font-semibold mb-1">PIN Keamanan Baru (6 Digit Angka, Opsional)</label>
                            <input type="password" name="pin_baru" maxlength="6" pattern="[0-9]{6}" class="w-full border border-slate-300 rounded-lg p-2.5 text-sm bg-slate-50" placeholder="Contoh: 654321">
                        </div>
                        <button type="submit" name="own_update_keamanan" class="w-full bg-red-700 hover:bg-red-800 text-white font-semibold py-2.5 rounded-lg transition shadow">Simpan Pengaturan Keamanan</button>
                    </form>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        </main>

    <footer class="bg-slate-900 text-slate-400 py-6 mt-12 text-center text-xs">
        <p>&copy; 2026 Skripsi Sistem Informasi - Wijdan Fatkharudin Bahri (NIM: 231011402282). Universitas Pamulang.</p>
        <p class="mt-1">Sistem Informasi Booking Service Terintegrasi Monitoring Perawatan Mobil CV Putra Mobil Berbasis Web (Metode RAD).</p>
    </footer>

</body>
</html>

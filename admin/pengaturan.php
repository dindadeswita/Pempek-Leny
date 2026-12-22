
<?php
session_start();
require_once "../config/database.php";
require_once "../config/toko.php";

/* =====================================================
   1. KONEKSI DAN LOGIN
===================================================== */

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Koneksi database tidak ditemukan. Periksa config/database.php.");
}

mysqli_set_charset($conn, "utf8mb4");

/* =====================================================
   2. MEMBUAT TABEL PENGATURAN JIKA BELUM ADA
===================================================== */

$sqlTabel = "CREATE TABLE IF NOT EXISTS pengaturan_aplikasi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nama_usaha VARCHAR(150) NOT NULL DEFAULT 'Pempek Leny',
    alamat_usaha TEXT NULL,
    nomor_whatsapp VARCHAR(30) NULL,
    email_usaha VARCHAR(100) NULL,
    logo VARCHAR(255) NULL,
    jam_buka TIME NULL,
    jam_tutup TIME NULL,
    notifikasi_pesanan TINYINT(1) NOT NULL DEFAULT 1,
    notifikasi_stok TINYINT(1) NOT NULL DEFAULT 1,
    tema ENUM('terang','gelap') NOT NULL DEFAULT 'terang',
    format_tanggal VARCHAR(30) NOT NULL DEFAULT 'd-m-Y',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
)";

if (!mysqli_query($conn, $sqlTabel)) {
    die("Gagal menyiapkan tabel pengaturan: " . mysqli_error($conn));
}

/* Tambahkan status_akun jika belum tersedia */
$cekKolom = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE 'status_akun'");

if ($cekKolom && mysqli_num_rows($cekKolom) === 0) {
    mysqli_query(
        $conn,
        "ALTER TABLE users ADD COLUMN status_akun
        ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif'"
    );
}

siapkan_tabel_toko($conn);

/* =====================================================
   3. DATA PENGGUNA YANG LOGIN
===================================================== */

$idLogin = (int) $_SESSION['user_id'];

$stmtLogin = mysqli_prepare(
    $conn,
    "SELECT id, nama, username, email, password, foto, role
     FROM users WHERE id = ? LIMIT 1"
);

mysqli_stmt_bind_param($stmtLogin, "i", $idLogin);
mysqli_stmt_execute($stmtLogin);
$hasilLogin = mysqli_stmt_get_result($stmtLogin);
$admin = mysqli_fetch_assoc($hasilLogin);

if (!$admin) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

if ($admin['role'] !== 'admin') {
    http_response_code(403);
    exit("Akses ditolak. Halaman ini hanya dapat diakses oleh admin.");
}

$nama = $admin['nama'] ?? 'Admin';

/* =====================================================
   4. FUNGSI BANTU
===================================================== */

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rupiahTidakDipakai()
{
    return '';
}

function pindahBagian($bagian)
{
    header("Location: pengaturan.php?bagian=" . urlencode($bagian) . "&tersimpan=1");
    exit;
}

function uploadGambar($field, $folder, $namaLama = '')
{
    if (
        !isset($_FILES[$field]) ||
        $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return $namaLama;
    }

    if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Gagal mengunggah gambar.");
    }

    if ($_FILES[$field]['size'] > 2 * 1024 * 1024) {
        throw new Exception("Ukuran gambar maksimal 2 MB.");
    }

    $info = getimagesize($_FILES[$field]['tmp_name']);

    if ($info === false) {
        throw new Exception("File yang diunggah bukan gambar yang valid.");
    }

    $mime = $info['mime'];

    $ekstensiValid = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    if (!isset($ekstensiValid[$mime])) {
        throw new Exception("Format gambar harus JPG, PNG, atau WEBP.");
    }

    $direktori = __DIR__ . "/../assets/uploads/pengaturan/";

    if (!is_dir($direktori)) {
        if (!mkdir($direktori, 0755, true) && !is_dir($direktori)) {
            throw new Exception("Folder upload tidak dapat dibuat.");
        }
    }

    $namaFile = $folder . "_" . bin2hex(random_bytes(8))
        . "." . $ekstensiValid[$mime];

    $tujuan = $direktori . $namaFile;

    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $tujuan)) {
        throw new Exception("Gambar gagal disimpan.");
    }

    return "assets/uploads/pengaturan/" . $namaFile;
}

function hapusGambarLama($path)
{
    if (!$path) {
        return;
    }

    $path = str_replace("\\", "/", $path);

    if (strpos($path, "assets/uploads/pengaturan/") !== 0) {
        return;
    }

    $file = __DIR__ . "/../" . $path;

    if (is_file($file)) {
        unlink($file);
    }
}

/* =====================================================
   5. DATA PENGATURAN USAHA
===================================================== */

$cekPengaturan = mysqli_query(
    $conn,
    "SELECT * FROM pengaturan_aplikasi ORDER BY id ASC LIMIT 1"
);

if ($cekPengaturan && mysqli_num_rows($cekPengaturan) > 0) {
    $usaha = mysqli_fetch_assoc($cekPengaturan);
} else {
    mysqli_query(
        $conn,
        "INSERT INTO pengaturan_aplikasi
        (nama_usaha) VALUES ('Pempek Leny')"
    );

    $idPengaturan = mysqli_insert_id($conn);

    $stmtUsaha = mysqli_prepare(
        $conn,
        "SELECT * FROM pengaturan_aplikasi WHERE id = ?"
    );

    mysqli_stmt_bind_param($stmtUsaha, "i", $idPengaturan);
    mysqli_stmt_execute($stmtUsaha);
    $usaha = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtUsaha));
}

$idUsaha = (int) $usaha['id'];

/* =====================================================
   6. PESAN NOTIFIKASI
===================================================== */

$pesanSukses = '';
$pesanError = '';

if (isset($_GET['tersimpan']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $pesanSukses = 'Perubahan berhasil disimpan.';
}

/* =====================================================
   7. PROSES FORM
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    try {

        /* ---------------------------------------------
           PROFIL ADMIN
        --------------------------------------------- */

        if ($aksi === 'simpan_profil') {
            $namaBaru = trim($_POST['nama'] ?? '');
            $usernameBaru = trim($_POST['username'] ?? '');
            $emailBaru = trim($_POST['email'] ?? '');

            if ($namaBaru === '' || $usernameBaru === '' || $emailBaru === '') {
                throw new Exception("Nama, username, dan email wajib diisi.");
            }

            if (!filter_var($emailBaru, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Format email tidak valid.");
            }

            $stmtCek = mysqli_prepare(
                $conn,
                "SELECT id FROM users
                 WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1"
            );

            mysqli_stmt_bind_param(
                $stmtCek,
                "ssi",
                $usernameBaru,
                $emailBaru,
                $idLogin
            );

            mysqli_stmt_execute($stmtCek);

            if (mysqli_num_rows(mysqli_stmt_get_result($stmtCek)) > 0) {
                throw new Exception("Username atau email sudah digunakan.");
            }

            $fotoLama = $admin['foto'] ?? '';
            $fotoBaru = uploadGambar('foto', 'profil', $fotoLama);

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE users
                 SET nama = ?, username = ?, email = ?, foto = ?
                 WHERE id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "ssssi",
                $namaBaru,
                $usernameBaru,
                $emailBaru,
                $fotoBaru,
                $idLogin
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Profil gagal diperbarui.");
            }

            if ($fotoLama && $fotoBaru !== $fotoLama) {
                hapusGambarLama($fotoLama);
            }

            $_SESSION['nama'] = $namaBaru;
            $nama = $namaBaru;

            pindahBagian('profil');
        }

        /* ---------------------------------------------
           KEAMANAN AKUN
        --------------------------------------------- */

        elseif ($aksi === 'ganti_password') {
            $passwordLama = $_POST['password_lama'] ?? '';
            $passwordBaru = $_POST['password_baru'] ?? '';
            $konfirmasi = $_POST['konfirmasi_password'] ?? '';

            if (
                $passwordLama === '' ||
                $passwordBaru === '' ||
                $konfirmasi === ''
            ) {
                throw new Exception("Semua kolom password wajib diisi.");
            }

            if (!password_verify($passwordLama, $admin['password'])) {
                throw new Exception("Password lama tidak sesuai.");
            }

            if (strlen($passwordBaru) < 8) {
                throw new Exception("Password baru minimal 8 karakter.");
            }

            if ($passwordBaru !== $konfirmasi) {
                throw new Exception("Konfirmasi password tidak cocok.");
            }

            $hashPassword = password_hash($passwordBaru, PASSWORD_DEFAULT);

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE users SET password = ? WHERE id = ?"
            );

            mysqli_stmt_bind_param($stmt, "si", $hashPassword, $idLogin);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Password gagal diperbarui.");
            }

            pindahBagian('keamanan');
        }

        /* ---------------------------------------------
           INFORMASI USAHA
        --------------------------------------------- */

        elseif ($aksi === 'simpan_usaha') {
            $namaUsaha = trim($_POST['nama_usaha'] ?? '');
            $alamat = trim($_POST['alamat_usaha'] ?? '');
            $whatsapp = trim($_POST['nomor_whatsapp'] ?? '');
            $emailUsaha = trim($_POST['email_usaha'] ?? '');
            $jamBuka = $_POST['jam_buka'] ?? '';
            $jamTutup = $_POST['jam_tutup'] ?? '';

            if ($namaUsaha === '') {
                throw new Exception("Nama toko wajib diisi.");
            }

            if ($emailUsaha !== '' &&
                !filter_var($emailUsaha, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Format email usaha tidak valid.");
            }

            $tentang = trim($_POST['tentang_kami'] ?? '');
            $catatan = trim($_POST['catatan_operasional'] ?? '');
            $linkMaps = trim($_POST['link_maps'] ?? '');
            $hariBuka = implode(',', array_intersect(HARI_TOKO, (array) ($_POST['hari_buka'] ?? [])));

            if (mb_strlen($tentang) > 2000 || mb_strlen($catatan) > 255 || mb_strlen($linkMaps) > 500) {
                throw new Exception("Teks terlalu panjang.");
            }

            if ($linkMaps !== '' &&
                (!filter_var($linkMaps, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $linkMaps))) {
                throw new Exception("Link Google Maps harus diawali http:// atau https://.");
            }

            $logoLama = $usaha['logo'] ?? '';
            $logoBaru = uploadGambar('logo', 'logo', $logoLama);

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE pengaturan_aplikasi SET
                    nama_usaha = ?,
                    alamat_usaha = ?,
                    nomor_whatsapp = ?,
                    email_usaha = ?,
                    jam_buka = NULLIF(?, ''),
                    jam_tutup = NULLIF(?, ''),
                    logo = ?,
                    tentang_kami = ?,
                    hari_buka = ?,
                    catatan_operasional = ?,
                    link_maps = ?
                 WHERE id = ?"
            );

            if (!$stmt) {
                throw new Exception("Gagal menyimpan: " . mysqli_error($conn));
            }

            mysqli_stmt_bind_param(
                $stmt,
                "sssssssssssi",
                $namaUsaha,
                $alamat,
                $whatsapp,
                $emailUsaha,
                $jamBuka,
                $jamTutup,
                $logoBaru,
                $tentang,
                $hariBuka,
                $catatan,
                $linkMaps,
                $idUsaha
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Informasi usaha gagal disimpan.");
            }

            if ($logoLama && $logoBaru !== $logoLama) {
                hapusGambarLama($logoLama);
            }

            pindahBagian('usaha');
        }

        /* ---------------------------------------------
           NOTIFIKASI
        --------------------------------------------- */

        elseif ($aksi === 'simpan_notifikasi') {
            $notifPesanan = isset($_POST['notifikasi_pesanan']) ? 1 : 0;
            $notifStok = isset($_POST['notifikasi_stok']) ? 1 : 0;

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE pengaturan_aplikasi
                 SET notifikasi_pesanan = ?, notifikasi_stok = ?
                 WHERE id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "iii",
                $notifPesanan,
                $notifStok,
                $idUsaha
            );

            mysqli_stmt_execute($stmt);

            pindahBagian('notifikasi');
        }

        /* ---------------------------------------------
           TAMPILAN
        --------------------------------------------- */

        elseif ($aksi === 'simpan_tampilan') {
            $tema = $_POST['tema'] ?? 'terang';
            $formatTanggal = $_POST['format_tanggal'] ?? 'd-m-Y';

            if (!in_array($tema, ['terang', 'gelap'], true)) {
                throw new Exception("Pilihan tema tidak valid.");
            }

            if (!in_array(
                $formatTanggal,
                ['d-m-Y', 'Y-m-d', 'd/m/Y'],
                true
            )) {
                throw new Exception("Format tanggal tidak valid.");
            }

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE pengaturan_aplikasi
                 SET tema = ?, format_tanggal = ?
                 WHERE id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "ssi",
                $tema,
                $formatTanggal,
                $idUsaha
            );

            mysqli_stmt_execute($stmt);

            pindahBagian('tampilan');
        }

        /* ---------------------------------------------
           TAMBAH PENGGUNA ADMIN / KASIR
        --------------------------------------------- */

        elseif ($aksi === 'tambah_pengguna') {
            $namaPengguna = trim($_POST['nama_pengguna'] ?? '');
            $usernamePengguna = trim($_POST['username_pengguna'] ?? '');
            $emailPengguna = trim($_POST['email_pengguna'] ?? '');
            $passwordPengguna = $_POST['password_pengguna'] ?? '';
            $rolePengguna = $_POST['role_pengguna'] ?? 'kasir';

            if (
                $namaPengguna === '' ||
                $usernamePengguna === '' ||
                $emailPengguna === '' ||
                $passwordPengguna === ''
            ) {
                throw new Exception("Semua data pengguna wajib diisi.");
            }

            if (!filter_var($emailPengguna, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Format email pengguna tidak valid.");
            }

            if (!in_array($rolePengguna, ['admin', 'kasir'], true)) {
                throw new Exception("Hak akses tidak valid.");
            }

            if (strlen($passwordPengguna) < 8) {
                throw new Exception("Password minimal 8 karakter.");
            }

            $stmtCek = mysqli_prepare(
                $conn,
                "SELECT id FROM users
                 WHERE username = ? OR email = ? LIMIT 1"
            );

            mysqli_stmt_bind_param(
                $stmtCek,
                "ss",
                $usernamePengguna,
                $emailPengguna
            );

            mysqli_stmt_execute($stmtCek);

            if (mysqli_num_rows(mysqli_stmt_get_result($stmtCek)) > 0) {
                throw new Exception("Username atau email sudah terdaftar.");
            }

            $hash = password_hash($passwordPengguna, PASSWORD_DEFAULT);

            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO users
                 (nama, username, email, password, role, status_akun)
                 VALUES (?, ?, ?, ?, ?, 'aktif')"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "sssss",
                $namaPengguna,
                $usernamePengguna,
                $emailPengguna,
                $hash,
                $rolePengguna
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Pengguna gagal ditambahkan.");
            }

            pindahBagian('pengguna');
        }

        /* ---------------------------------------------
           EDIT PENGGUNA
        --------------------------------------------- */

        elseif ($aksi === 'edit_pengguna') {
            $idTarget = (int) ($_POST['id_pengguna'] ?? 0);
            $namaPengguna = trim($_POST['nama_pengguna'] ?? '');
            $usernamePengguna = trim($_POST['username_pengguna'] ?? '');
            $emailPengguna = trim($_POST['email_pengguna'] ?? '');
            $rolePengguna = $_POST['role_pengguna'] ?? 'kasir';
            $statusPengguna = $_POST['status_akun'] ?? 'aktif';

            if ($idTarget <= 0 || $namaPengguna === '' ||
                $usernamePengguna === '' || $emailPengguna === '') {
                throw new Exception("Data pengguna belum lengkap.");
            }

            if (!filter_var($emailPengguna, FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Format email tidak valid.");
            }

            if (!in_array($rolePengguna, ['admin', 'kasir'], true) ||
                !in_array($statusPengguna, ['aktif', 'nonaktif'], true)) {
                throw new Exception("Role atau status akun tidak valid.");
            }

            if ($idTarget === $idLogin && $statusPengguna !== 'aktif') {
                throw new Exception("Akun yang sedang digunakan tidak dapat dinonaktifkan.");
            }

            $stmtCek = mysqli_prepare(
                $conn,
                "SELECT id FROM users
                 WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1"
            );

            mysqli_stmt_bind_param(
                $stmtCek,
                "ssi",
                $usernamePengguna,
                $emailPengguna,
                $idTarget
            );

            mysqli_stmt_execute($stmtCek);

            if (mysqli_num_rows(mysqli_stmt_get_result($stmtCek)) > 0) {
                throw new Exception("Username atau email sudah digunakan.");
            }

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE users
                 SET nama = ?, username = ?, email = ?,
                     role = ?, status_akun = ?
                 WHERE id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "sssssi",
                $namaPengguna,
                $usernamePengguna,
                $emailPengguna,
                $rolePengguna,
                $statusPengguna,
                $idTarget
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Data pengguna gagal diperbarui.");
            }

            pindahBagian('pengguna');
        }

        /* ---------------------------------------------
           HAPUS PENGGUNA
        --------------------------------------------- */

        elseif ($aksi === 'hapus_pengguna') {
            $idTarget = (int) ($_POST['id_pengguna'] ?? 0);

            if ($idTarget <= 0 || $idTarget === $idLogin) {
                throw new Exception("Akun sendiri tidak dapat dihapus.");
            }

            $stmtCek = mysqli_prepare(
                $conn,
                "SELECT id, role FROM users WHERE id = ? LIMIT 1"
            );

            mysqli_stmt_bind_param($stmtCek, "i", $idTarget);
            mysqli_stmt_execute($stmtCek);

            $target = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCek));

            if (!$target) {
                throw new Exception("Pengguna tidak ditemukan.");
            }

            if ($target['role'] === 'admin') {
                $hitungAdmin = mysqli_query(
                    $conn,
                    "SELECT COUNT(*) AS jumlah FROM users
                     WHERE role = 'admin' AND status_akun = 'aktif'"
                );

                $jumlahAdmin = (int) mysqli_fetch_assoc($hitungAdmin)['jumlah'];

                $cekTargetAktif = mysqli_prepare(
                    $conn,
                    "SELECT status_akun FROM users WHERE id = ?"
                );

                mysqli_stmt_bind_param($cekTargetAktif, "i", $idTarget);
                mysqli_stmt_execute($cekTargetAktif);

                $dataTarget = mysqli_fetch_assoc(
                    mysqli_stmt_get_result($cekTargetAktif)
                );

                if (
                    $dataTarget['status_akun'] === 'aktif' &&
                    $jumlahAdmin <= 1
                ) {
                    throw new Exception("Admin aktif terakhir tidak dapat dihapus.");
                }
            }

            $stmt = mysqli_prepare(
                $conn,
                "DELETE FROM users WHERE id = ?"
            );

            mysqli_stmt_bind_param($stmt, "i", $idTarget);

            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception(
                    "Pengguna gagal dihapus. Periksa apakah akun memiliki data transaksi terkait."
                );
            }

            pindahBagian('pengguna');
        }

        /* ---------------------------------------------
           MODERASI ULASAN PELANGGAN
        --------------------------------------------- */

        elseif ($aksi === 'ubah_status_ulasan' || $aksi === 'hapus_ulasan') {
            if (!token_sah()) {
                throw new Exception("Sesi formulir sudah berakhir. Silakan ulangi.");
            }

            $idUlasan = (int) ($_POST['id_ulasan'] ?? 0);

            if ($aksi === 'hapus_ulasan') {
                $stmt = mysqli_prepare($conn, "DELETE FROM ulasan WHERE id = ?");
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    "UPDATE ulasan SET
                        status = IF(status = 'tampil', 'disembunyikan', 'tampil'),
                        updated_at = updated_at
                     WHERE id = ?"
                );
            }

            mysqli_stmt_bind_param($stmt, "i", $idUlasan);
            mysqli_stmt_execute($stmt);

            pindahBagian('ulasan');
        }

        else {
            throw new Exception("Permintaan tidak dikenali.");
        }

    } catch (Throwable $ex) {
        $pesanError = $ex->getMessage();
    }
}

/* =====================================================
   8. AMBIL ULANG DATA TERBARU
===================================================== */

$stmtLogin = mysqli_prepare(
    $conn,
    "SELECT id, nama, username, email, password, foto, role
     FROM users WHERE id = ? LIMIT 1"
);

mysqli_stmt_bind_param($stmtLogin, "i", $idLogin);
mysqli_stmt_execute($stmtLogin);
$admin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtLogin));

$nama = $admin['nama'] ?? 'Admin';

$hasilUsaha = mysqli_query(
    $conn,
    "SELECT * FROM pengaturan_aplikasi WHERE id = $idUsaha LIMIT 1"
);

$usaha = mysqli_fetch_assoc($hasilUsaha);

$bagian = $_GET['bagian'] ?? 'profil';

$daftarBagian = [
    'profil', 'keamanan', 'usaha',
    'notifikasi', 'tampilan', 'pengguna', 'ulasan'
];

if (!in_array($bagian, $daftarBagian, true)) {
    $bagian = 'profil';
}

$judulBagian = [
    'profil' => 'Profil Admin',
    'keamanan' => 'Keamanan Akun',
    'usaha' => 'Informasi Usaha',
    'notifikasi' => 'Notifikasi',
    'tampilan' => 'Tampilan',
    'pengguna' => 'Pengguna dan Hak Akses',
    'ulasan' => 'Ulasan Pelanggan'
];

$fotoAdmin = $admin['foto'] ?? '';
$fotoAdminUrl = $fotoAdmin !== '' ? '../' . $fotoAdmin : '';

$logoUsaha = $usaha['logo'] ?? '';
$logoUsahaUrl = $logoUsaha !== '' ? '../' . $logoUsaha : '';

$temaGelap = ($usaha['tema'] ?? 'terang') === 'gelap';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan - Pempek Leny</title>

    <link href="https://fonts.googleapis.com/css2?family=Lobster&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: <?= $temaGelap ? '#25211e' : '#f7f3ef'; ?>;
            color: <?= $temaGelap ? '#f5eee8' : '#34251d'; ?>;
            font-size: 13px;
        }

        /* SIDEBAR - DISESUAIKAN DENGAN DASHBOARD */

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 240px;
            height: 100vh;
            background: #6f3003;
            color: white;
            padding: 25px 17px;
            overflow-y: auto;
            z-index: 100;
        }

        .logo {
            text-align: center;
            margin-bottom: 35px;
        }

        .logo h1 {
            font-family: 'Lobster', cursive;
            font-size: 32px;
            font-weight: 400;
            color: white;
        }

        .logo p {
            font-size: 9px;
            letter-spacing: 1px;
            opacity: .7;
        }

        .menu-title {
            font-size: 9px;
            text-transform: uppercase;
            opacity: .55;
            margin: 20px 12px 8px;
        }

        .menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            color: white;
            text-decoration: none;
            padding: 11px 13px;
            border-radius: 8px;
            font-size: 12px;
            margin-bottom: 4px;
        }

        .menu a:hover,
        .menu a.active {
            background: rgba(255,255,255,.15);
        }

        .icon {
            width: 20px;
            text-align: center;
            flex-shrink: 0;
        }

        .logout {
            position: absolute;
            bottom: 22px;
            left: 17px;
            right: 17px;
        }

        .logout a {
            display: block;
            text-align: center;
            border: 1px solid rgba(255,255,255,.3);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            padding: 10px;
            font-size: 11px;
        }

        /* MAIN */

        .main {
            margin-left: 240px;
            padding: 30px;
            min-height: 100vh;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 25px;
        }

        .topbar h2 {
            font-size: 24px;
            font-weight: 700;
        }

        .topbar p {
            color: #a18c7e;
            font-size: 11px;
            margin-top: 4px;
        }

        .profile {
            background: white;
            color: #542b12;
            padding: 8px 14px;
            border-radius: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 3px 15px rgba(0,0,0,.05);
            flex-shrink: 0;
        }

        .avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: #8B3E05;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            overflow: hidden;
        }

        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .profile span {
            font-size: 11px;
            font-weight: 600;
        }

        /* NOTIFIKASI PESAN */

        .alert {
            padding: 13px 16px;
            border-radius: 9px;
            margin-bottom: 18px;
            font-size: 12px;
        }

        .alert-success {
            background: #e6f5e8;
            color: #216c35;
            border: 1px solid #c8e9ce;
        }

        .alert-error {
            background: #fde8e6;
            color: #a32e25;
            border: 1px solid #f4c7c2;
        }

        /* LAYOUT PENGATURAN */

        .settings-layout {
            display: grid;
            grid-template-columns: 235px minmax(0, 1fr);
            gap: 20px;
            align-items: start;
        }

        .settings-menu,
        .settings-content {
            background: <?= $temaGelap ? '#332d28' : '#fff'; ?>;
            border-radius: 13px;
            padding: 20px;
            box-shadow: 0 4px 18px rgba(0,0,0,.04);
            min-width: 0;
        }

        .settings-menu h3 {
            color: <?= $temaGelap ? '#f4d4b8' : '#542b12'; ?>;
            font-size: 14px;
            margin-bottom: 15px;
        }

        .settings-link {
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 12px;
            margin-bottom: 5px;
            color: <?= $temaGelap ? '#eee1d7' : '#68564b'; ?>;
            text-decoration: none;
            border-radius: 8px;
            font-size: 11px;
            transition: .2s;
        }

        .settings-link:hover,
        .settings-link.active {
            background: #f5e7db;
            color: #7a3200;
        }

        .settings-link .setting-icon {
            width: 20px;
            text-align: center;
            font-size: 15px;
        }

        .settings-content h3 {
            color: <?= $temaGelap ? '#f4d4b8' : '#542b12'; ?>;
            font-size: 17px;
            margin-bottom: 6px;
        }

        .description {
            color: #a18c7e;
            font-size: 11px;
            margin-bottom: 22px;
            line-height: 1.7;
        }

        .section-divider {
            border: 0;
            border-top: 1px solid <?= $temaGelap ? '#51453c' : '#eee8e3'; ?>;
            margin: 20px 0;
        }

        /* FORM */

        .form-group {
            margin-bottom: 17px;
        }

        .form-group label {
            display: block;
            margin-bottom: 7px;
            font-size: 11px;
            font-weight: 600;
            color: <?= $temaGelap ? '#eee1d7' : '#5c4030'; ?>;
        }

        .form-control {
            display: block;
            width: 100%;
            padding: 11px 12px;
            border: 1px solid <?= $temaGelap ? '#655449' : '#e5d9cf'; ?>;
            border-radius: 8px;
            outline: none;
            background: <?= $temaGelap ? '#29231f' : '#fff'; ?>;
            color: <?= $temaGelap ? '#fff' : '#34251d'; ?>;
            font-family: inherit;
            font-size: 12px;
        }

        .form-control:focus {
            border-color: #8B3E05;
            box-shadow: 0 0 0 3px rgba(139,62,5,.08);
        }

        textarea.form-control {
            min-height: 90px;
            resize: vertical;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0 16px;
        }

        .help-text {
            display: block;
            color: #a18c7e;
            font-size: 10px;
            margin-top: 6px;
            line-height: 1.6;
        }

        .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 22px;
        }

        .btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 7px;
            border: none;
            border-radius: 8px;
            padding: 11px 17px;
            font-family: inherit;
            font-size: 11px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-primary {
            background: #8B3E05;
            color: white;
        }

        .btn-primary:hover {
            background: #6f3003;
        }

        .btn-secondary {
            background: #f2ebe5;
            color: #75401f;
        }

        .btn-danger {
            background: #fde8e6;
            color: #a32e25;
        }

        /* FOTO DAN LOGO */

        .image-preview {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            background: #f5e7db;
            border: 1px dashed #d8bda6;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            margin-bottom: 12px;
            color: #8B3E05;
            font-size: 12px;
        }

        .image-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .logo-preview {
            border-radius: 12px;
            width: 140px;
            height: 100px;
        }

        /* SWITCH */

        .switch-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            padding: 16px 0;
            border-bottom: 1px solid <?= $temaGelap ? '#51453c' : '#eee8e3'; ?>;
        }

        .switch-row:last-of-type {
            border-bottom: none;
        }

        .switch-title {
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 4px;
        }

        .switch-desc {
            color: #a18c7e;
            font-size: 10px;
            line-height: 1.6;
        }

        .switch {
            position: relative;
            display: inline-block;
            width: 42px;
            height: 23px;
            flex-shrink: 0;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            inset: 0;
            cursor: pointer;
            background: #ccc;
            border-radius: 30px;
            transition: .2s;
        }

        .slider:before {
            content: "";
            position: absolute;
            width: 17px;
            height: 17px;
            left: 3px;
            top: 3px;
            background: white;
            border-radius: 50%;
            transition: .2s;
        }

        .switch input:checked + .slider {
            background: #8B3E05;
        }

        .switch input:checked + .slider:before {
            transform: translateX(19px);
        }

        /* PENGGUNA */

        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        .user-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 610px;
        }

        .user-table th,
        .user-table td {
            padding: 12px 10px;
            border-bottom: 1px solid <?= $temaGelap ? '#51453c' : '#eee8e3'; ?>;
            text-align: left;
            font-size: 10px;
            vertical-align: middle;
        }

        .user-table th {
            background: <?= $temaGelap ? '#29231f' : '#faf6f2'; ?>;
            color: <?= $temaGelap ? '#f4d4b8' : '#75401f'; ?>;
        }

        .user-table td {
            color: <?= $temaGelap ? '#eee1d7' : '#5c4030'; ?>;
        }

        .status {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 9px;
            font-weight: 600;
        }

        .status-aktif {
            background: #e5f6e9;
            color: #26723a;
        }

        .status-nonaktif {
            background: #fde8e6;
            color: #a32e25;
        }

        .role-badge {
            background: #f5e7db;
            color: #75401f;
            border-radius: 20px;
            padding: 5px 9px;
            font-size: 9px;
        }

        .user-actions {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .btn-small {
            padding: 7px 9px;
            font-size: 9px;
        }

        .add-user-box {
            background: <?= $temaGelap ? '#29231f' : '#faf6f2'; ?>;
            padding: 17px;
            border-radius: 10px;
            margin-top: 25px;
        }

        .add-user-box h4 {
            color: <?= $temaGelap ? '#f4d4b8' : '#542b12'; ?>;
            margin-bottom: 15px;
            font-size: 13px;
        }

        .password-wrapper {
            position: relative;
        }

        .password-wrapper input {
            padding-right: 65px;
        }

        .show-password {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #8B3E05;
            cursor: pointer;
            font-family: inherit;
            font-size: 10px;
        }

        .empty-state {
            padding: 25px;
            text-align: center;
            color: #a18c7e;
            font-size: 11px;
        }

        @media(max-width: 1100px) {
            .settings-layout {
                grid-template-columns: 200px minmax(0, 1fr);
            }

            .main {
                padding: 24px;
            }
        }

        @media(max-width: 850px) {
            .sidebar {
                width: 200px;
                padding: 22px 13px;
            }

            .main {
                margin-left: 200px;
                padding: 20px;
            }

            .settings-layout {
                grid-template-columns: 1fr;
            }

            .settings-menu {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 5px;
            }

            .settings-menu h3 {
                grid-column: 1 / -1;
            }

            .settings-link {
                margin: 0;
            }
        }

        @media(max-width: 600px) {
            .sidebar {
                width: 70px;
                padding: 20px 8px;
            }

            .logo h1 {
                font-size: 17px;
                overflow-wrap: anywhere;
            }

            .logo p,
            .menu-title,
            .menu a:not(.active),
            .menu a.active {
                font-size: 0;
            }

            .menu a {
                justify-content: center;
                padding: 13px 5px;
            }

            .menu .icon {
                font-size: 16px;
            }

            .logout {
                left: 8px;
                right: 8px;
            }

            .logout a {
                font-size: 0;
            }

            .logout a:after {
                content: "↪";
                font-size: 16px;
            }

            .main {
                margin-left: 70px;
                padding: 15px;
            }

            .topbar {
                align-items: flex-start;
            }

            .topbar h2 {
                font-size: 20px;
            }

            .profile {
                padding: 5px;
            }

            .profile span {
                display: none;
            }

            .form-grid {
                grid-template-columns: 1fr;
            }

            .settings-content,
            .settings-menu {
                padding: 15px;
            }

            .settings-menu {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<!-- =================================================
     SIDEBAR
================================================== -->

<aside class="sidebar">
    <div class="logo">
        <h1>Pempek Leny</h1>
        <p>ADMINISTRATOR</p>
    </div>

    <div class="menu-title">Menu Utama</div>

    <nav class="menu">
        <a href="dashboard.php">
            <span class="icon">⌂</span>
            Dashboard
        </a>

        <a href="produk/index.php">
            <span class="icon">▣</span>
            Menu &amp; Produk
        </a>

        <a href="pesanan.php">
            <span class="icon">🛒</span>
            Pesanan
        </a>

        <a href="kasir.php">
            <span class="icon">▤</span>
            Kasir / POS
        </a>

        <a href="promo.php">
            <span class="icon">🏷</span>
            Promo
        </a>

        <a href="inventory.php">
            <span class="icon">📦</span>
            Inventory
        </a>
    </nav>

    <div class="menu-title">Keuangan &amp; Laporan</div>

    <nav class="menu">
        <a href="keuangan.php">
            <span class="icon">Rp</span>
            Keuangan
        </a>

        <a href="laporan.php">
            <span class="icon">▥</span>
            Laporan
        </a>
    </nav>

    <div class="menu-title">Sistem</div>

    <nav class="menu">
        <a href="pengaturan.php" class="active">
            <span class="icon">⚙</span>
            Pengaturan
        </a>
    </nav>

    <div class="logout">
        <a href="../auth/logout.php">↪ Logout</a>
    </div>
</aside>

<!-- =================================================
     MAIN
================================================== -->

<main class="main">

    <div class="topbar">
        <div>
            <h2>Pengaturan</h2>
            <p>Kelola akun, informasi usaha, dan preferensi sistem Pempek Leny.</p>
        </div>

        <div class="profile">
            <div class="avatar">
                <?php if ($fotoAdminUrl !== ''): ?>
                    <img src="<?= e($fotoAdminUrl); ?>" alt="Foto admin">
                <?php else: ?>
                    <?= e(strtoupper(substr($nama, 0, 1))); ?>
                <?php endif; ?>
            </div>
            <span><?= e($nama); ?></span>
        </div>
    </div>

    <?php if ($pesanSukses !== ''): ?>
        <div class="alert alert-success">
            <?= e($pesanSukses); ?>
        </div>
    <?php endif; ?>

    <?php if ($pesanError !== ''): ?>
        <div class="alert alert-error">
            <?= e($pesanError); ?>
        </div>
    <?php endif; ?>

    <div class="settings-layout">

        <!-- MENU PENGATURAN -->

        <aside class="settings-menu">
            <h3>Pengaturan Sistem</h3>

            <a class="settings-link <?= $bagian === 'profil' ? 'active' : ''; ?>"
               href="pengaturan.php?bagian=profil">
                <span class="setting-icon">👤</span>
                Profil Admin
            </a>

            <a class="settings-link <?= $bagian === 'keamanan' ? 'active' : ''; ?>"
               href="pengaturan.php?bagian=keamanan">
                <span class="setting-icon">🔒</span>
                Keamanan Akun
            </a>

            <a class="settings-link <?= $bagian === 'usaha' ? 'active' : ''; ?>"
               href="pengaturan.php?bagian=usaha">
                <span class="setting-icon">🏪</span>
                Informasi Usaha
            </a>

            <a class="settings-link <?= $bagian === 'notifikasi' ? 'active' : ''; ?>"
               href="pengaturan.php?bagian=notifikasi">
                <span class="setting-icon">🔔</span>
                Notifikasi
            </a>

            <a class="settings-link <?= $bagian === 'tampilan' ? 'active' : ''; ?>"
               href="pengaturan.php?bagian=tampilan">
                <span class="setting-icon">🎨</span>
                Tampilan
            </a>

            <a class="settings-link <?= $bagian === 'pengguna' ? 'active' : ''; ?>"
               href="pengaturan.php?bagian=pengguna">
                <span class="setting-icon">👥</span>
                Pengguna dan Hak Akses
            </a>

            <a class="settings-link <?= $bagian === 'ulasan' ? 'active' : ''; ?>"
               href="pengaturan.php?bagian=ulasan">
                <span class="setting-icon">⭐</span>
                Ulasan Pelanggan
            </a>
        </aside>

        <!-- KONTEN PENGATURAN -->

        <section class="settings-content">

            <h3><?= e($judulBagian[$bagian]); ?></h3>

            <?php if ($bagian === 'profil'): ?>

                <p class="description">
                    Kelola identitas akun admin yang digunakan untuk masuk ke website Pempek Leny.
                </p>

                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="aksi" value="simpan_profil">

                    <div class="form-group">
                        <label>Foto Profil</label>

                        <div class="image-preview">
                            <?php if ($fotoAdminUrl !== ''): ?>
                                <img id="previewFoto"
                                     src="<?= e($fotoAdminUrl); ?>"
                                     alt="Foto profil">
                            <?php else: ?>
                                <img id="previewFoto"
                                     src=""
                                     alt="Pratinjau foto"
                                     style="display:none;">
                                <span id="placeholderFoto">
                                    <?= e(strtoupper(substr($nama, 0, 1))); ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <input class="form-control"
                               type="file"
                               name="foto"
                               accept="image/jpeg,image/png,image/webp"
                               onchange="previewGambar(this, 'previewFoto', 'placeholderFoto')">

                        <small class="help-text">
                            Format JPG, PNG, atau WEBP. Maksimal 2 MB.
                        </small>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Nama Admin</label>
                            <input class="form-control"
                                   type="text"
                                   name="nama"
                                   value="<?= e($admin['nama']); ?>"
                                   maxlength="100"
                                   required>
                        </div>

                        <div class="form-group">
                            <label>Username</label>
                            <input class="form-control"
                                   type="text"
                                   name="username"
                                   value="<?= e($admin['username']); ?>"
                                   maxlength="50"
                                   required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Email</label>
                        <input class="form-control"
                               type="email"
                               name="email"
                               value="<?= e($admin['email']); ?>"
                               maxlength="100"
                               required>
                    </div>

                    <div class="form-group">
                        <label>Hak Akses</label>
                        <input class="form-control"
                               type="text"
                               value="<?= e(ucfirst($admin['role'])); ?>"
                               readonly>
                        <small class="help-text">
                            Hak akses akun utama tidak diubah melalui formulir profil.
                        </small>
                    </div>

                    <div class="form-actions">
                        <button type="reset" class="btn btn-secondary">
                            Reset
                        </button>
                        <button type="submit" class="btn btn-primary">
                            Simpan Profil
                        </button>
                    </div>
                </form>

            <?php elseif ($bagian === 'keamanan'): ?>

                <p class="description">
                    Ganti password secara berkala untuk menjaga keamanan akun admin.
                </p>

                <form method="POST">
                    <input type="hidden" name="aksi" value="ganti_password">

                    <div class="form-group">
                        <label>Password Lama</label>
                        <div class="password-wrapper">
                            <input class="form-control password-field"
                                   type="password"
                                   name="password_lama"
                                   required>
                            <button type="button"
                                    class="show-password"
                                    onclick="togglePassword(this)">Lihat</button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Password Baru</label>
                        <div class="password-wrapper">
                            <input class="form-control password-field"
                                   type="password"
                                   name="password_baru"
                                   minlength="8"
                                   required>
                            <button type="button"
                                    class="show-password"
                                    onclick="togglePassword(this)">Lihat</button>
                        </div>
                        <small class="help-text">
                            Gunakan minimal 8 karakter dan hindari password yang mudah ditebak.
                        </small>
                    </div>

                    <div class="form-group">
                        <label>Konfirmasi Password Baru</label>
                        <div class="password-wrapper">
                            <input class="form-control password-field"
                                   type="password"
                                   name="konfirmasi_password"
                                   minlength="8"
                                   required>
                            <button type="button"
                                    class="show-password"
                                    onclick="togglePassword(this)">Lihat</button>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="reset" class="btn btn-secondary">
                            Reset
                        </button>
                        <button type="submit" class="btn btn-primary">
                            Perbarui Password
                        </button>
                    </div>
                </form>

            <?php elseif ($bagian === 'usaha'): ?>

                <p class="description">
                    Atur identitas dan informasi operasional usaha yang tampil di halaman depan website.
                    <a href="../index.php?preview=1" target="_blank">Lihat halaman depan</a>
                </p>

                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="aksi" value="simpan_usaha">

                    <div class="form-group">
                        <label>Logo Usaha</label>

                        <div class="image-preview logo-preview">
                            <?php if ($logoUsahaUrl !== ''): ?>
                                <img id="previewLogo"
                                     src="<?= e($logoUsahaUrl); ?>"
                                     alt="Logo Pempek Leny">
                            <?php else: ?>
                                <img id="previewLogo"
                                     src=""
                                     alt="Pratinjau logo"
                                     style="display:none;">
                                <span id="placeholderLogo">Logo toko</span>
                            <?php endif; ?>
                        </div>

                        <input class="form-control"
                               type="file"
                               name="logo"
                               accept="image/jpeg,image/png,image/webp"
                               onchange="previewGambar(this, 'previewLogo', 'placeholderLogo')">

                        <small class="help-text">
                            Logo dapat digunakan sebagai identitas toko. Maksimal 2 MB.
                        </small>
                    </div>

                    <div class="form-group">
                        <label>Nama Toko</label>
                        <input class="form-control"
                               type="text"
                               name="nama_usaha"
                               value="<?= e($usaha['nama_usaha']); ?>"
                               maxlength="150"
                               required>
                    </div>

                    <div class="form-group">
                        <label>Alamat Usaha</label>
                        <textarea class="form-control"
                                  name="alamat_usaha"
                                  placeholder="Masukkan alamat lengkap usaha"><?= e($usaha['alamat_usaha'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Nomor WhatsApp</label>
                            <input class="form-control"
                                   type="tel"
                                   name="nomor_whatsapp"
                                   value="<?= e($usaha['nomor_whatsapp'] ?? ''); ?>"
                                   maxlength="30"
                                   placeholder="Contoh: 08xxxxxxxxxx">
                        </div>

                        <div class="form-group">
                            <label>Email Usaha</label>
                            <input class="form-control"
                                   type="email"
                                   name="email_usaha"
                                   value="<?= e($usaha['email_usaha'] ?? ''); ?>"
                                   maxlength="100">
                        </div>

                        <div class="form-group">
                            <label>Jam Buka</label>
                            <input class="form-control"
                                   type="time"
                                   name="jam_buka"
                                   value="<?= e(substr($usaha['jam_buka'] ?? '', 0, 5)); ?>">
                        </div>

                        <div class="form-group">
                            <label>Jam Tutup</label>
                            <input class="form-control"
                                   type="time"
                                   name="jam_tutup"
                                   value="<?= e(substr($usaha['jam_tutup'] ?? '', 0, 5)); ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Hari Buka</label>
                        <div style="display:flex;flex-wrap:wrap;gap:8px 18px">
                            <?php $hariTerpilih = daftar_hari_buka($usaha['hari_buka'] ?? ''); ?>
                            <?php foreach (HARI_TOKO as $hari): ?>
                                <label style="display:inline-flex;align-items:center;gap:6px;font-weight:400;margin:0">
                                    <input type="checkbox" name="hari_buka[]" value="<?= $hari ?>"
                                           <?= in_array($hari, $hariTerpilih, true) ? 'checked' : ''; ?>>
                                    <?= $hari ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <small class="help-text">
                            Hari yang tidak dicentang tampil sebagai "Libur". Jam dihitung dalam WIB.
                        </small>
                    </div>

                    <div class="form-group">
                        <label>Catatan Operasional</label>
                        <input class="form-control" type="text" name="catatan_operasional" maxlength="255"
                               value="<?= e($usaha['catatan_operasional'] ?? ''); ?>"
                               placeholder="Contoh: Tutup pada hari raya">
                    </div>

                    <div class="form-group">
                        <label>Tentang Kami</label>
                        <textarea class="form-control" name="tentang_kami" rows="6" maxlength="2000"
                                  placeholder="Ceritakan sejarah dan keunggulan toko"><?= e($usaha['tentang_kami'] ?? ''); ?></textarea>
                    </div>

                    <div class="form-group">
                        <label>Link Google Maps</label>
                        <input class="form-control" type="url" name="link_maps" maxlength="500"
                               value="<?= e($usaha['link_maps'] ?? ''); ?>"
                               placeholder="https://maps.app.goo.gl/...">
                    </div>

                    <div class="form-actions">
                        <button type="reset" class="btn btn-secondary">
                            Reset
                        </button>
                        <button type="submit" class="btn btn-primary">
                            Simpan Informasi Usaha
                        </button>
                    </div>
                </form>

            <?php elseif ($bagian === 'ulasan'): ?>

                <p class="description">
                    Ulasan berstatus Tampil muncul di halaman depan. Sembunyikan ulasan yang tidak pantas.
                </p>

                <?php
                $daftarUlasan = mysqli_query(
                    $conn,
                    "SELECT u.*, p.nama FROM ulasan u
                     LEFT JOIN users p ON p.id = u.user_id
                     ORDER BY u.updated_at DESC, u.id DESC"
                );
                ?>

                <?php if (mysqli_num_rows($daftarUlasan) === 0): ?>
                    <div class="empty-state">Belum ada ulasan dari pelanggan.</div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="user-table">
                            <thead>
                                <tr><th>Pelanggan</th><th>Rating</th><th>Ulasan</th><th>Status</th><th>Aksi</th></tr>
                            </thead>
                            <tbody>
                            <?php while ($u = mysqli_fetch_assoc($daftarUlasan)): $tampil = $u['status'] === 'tampil'; ?>
                                <tr>
                                    <td><?= e($u['nama'] ?? 'Akun dihapus'); ?></td>
                                    <td style="white-space:nowrap"><?= (int) $u['rating']; ?> / 5</td>
                                    <td style="max-width:320px;overflow-wrap:anywhere"><?= nl2br(e($u['komentar'])); ?></td>
                                    <td><span class="status <?= $tampil ? 'status-aktif' : 'status-nonaktif'; ?>"><?= $tampil ? 'Tampil' : 'Disembunyikan'; ?></span></td>
                                    <td>
                                        <div class="user-actions">
                                            <form method="POST">
                                                <input type="hidden" name="aksi" value="ubah_status_ulasan">
                                                <input type="hidden" name="token" value="<?= e(token_form()); ?>">
                                                <input type="hidden" name="id_ulasan" value="<?= (int) $u['id']; ?>">
                                                <button class="btn btn-secondary btn-small"><?= $tampil ? 'Sembunyikan' : 'Tampilkan'; ?></button>
                                            </form>
                                            <form method="POST" onsubmit="return confirm('Hapus ulasan ini secara permanen?')">
                                                <input type="hidden" name="aksi" value="hapus_ulasan">
                                                <input type="hidden" name="token" value="<?= e(token_form()); ?>">
                                                <input type="hidden" name="id_ulasan" value="<?= (int) $u['id']; ?>">
                                                <button class="btn btn-danger btn-small">Hapus</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

            <?php elseif ($bagian === 'notifikasi'): ?>

                <p class="description">
                    Tentukan notifikasi yang ingin diaktifkan untuk membantu pemantauan aktivitas usaha.
                </p>

                <form method="POST">
                    <input type="hidden" name="aksi" value="simpan_notifikasi">

                    <div class="switch-row">
                        <div>
                            <div class="switch-title">Pesanan Baru</div>
                            <div class="switch-desc">
                                Preferensi pemberitahuan ketika pesanan baru masuk ke sistem.
                            </div>
                        </div>

                        <label class="switch">
                            <input type="checkbox"
                                   name="notifikasi_pesanan"
                                   value="1"
                                   <?= (int) $usaha['notifikasi_pesanan'] === 1 ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <div class="switch-row">
                        <div>
                            <div class="switch-title">Peringatan Stok Menipis</div>
                            <div class="switch-desc">
                                Preferensi pemberitahuan ketika stok bahan atau produk mencapai batas minimum.
                            </div>
                        </div>

                        <label class="switch">
                            <input type="checkbox"
                                   name="notifikasi_stok"
                                   value="1"
                                   <?= (int) $usaha['notifikasi_stok'] === 1 ? 'checked' : ''; ?>>
                            <span class="slider"></span>
                        </label>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            Simpan Preferensi
                        </button>
                    </div>

                    <hr class="section-divider">

                    <small class="help-text">
                        Catatan: pilihan ini menyimpan preferensi notifikasi ke database.
                        Agar muncul sebagai notifikasi otomatis, proses pesanan dan inventory
                        perlu dihubungkan dengan pengaturan ini. Notifikasi WhatsApp juga
                        memerlukan integrasi layanan pengiriman pesan.
                    </small>
                </form>

            <?php elseif ($bagian === 'tampilan'): ?>

                <p class="description">
                    Sesuaikan tema dan format tanggal yang digunakan dalam sistem.
                </p>

                <form method="POST">
                    <input type="hidden" name="aksi" value="simpan_tampilan">

                    <div class="form-group">
                        <label>Tema Website Admin</label>
                        <select class="form-control" name="tema" id="pilihanTema">
                            <option value="terang"
                                <?= $usaha['tema'] === 'terang' ? 'selected' : ''; ?>>
                                Terang
                            </option>
                            <option value="gelap"
                                <?= $usaha['tema'] === 'gelap' ? 'selected' : ''; ?>>
                                Gelap
                            </option>
                        </select>
                        <small class="help-text">
                            Tema pada halaman ini akan mengikuti pilihan setelah disimpan.
                        </small>
                    </div>

                    <div class="form-group">
                        <label>Format Tanggal</label>
                        <select class="form-control" name="format_tanggal">
                            <option value="d-m-Y"
                                <?= $usaha['format_tanggal'] === 'd-m-Y' ? 'selected' : ''; ?>>
                                12-10-2026
                            </option>
                            <option value="d/m/Y"
                                <?= $usaha['format_tanggal'] === 'd/m/Y' ? 'selected' : ''; ?>>
                                12/10/2026
                            </option>
                            <option value="Y-m-d"
                                <?= $usaha['format_tanggal'] === 'Y-m-d' ? 'selected' : ''; ?>>
                                2026-10-12
                            </option>
                        </select>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            Simpan Tampilan
                        </button>
                    </div>
                </form>

            <?php elseif ($bagian === 'pengguna'): ?>

                <p class="description">
                    Kelola akun admin dan kasir. Gunakan hak akses sesuai tanggung jawab masing-masing.
                </p>

                <?php
                $daftarPengguna = mysqli_query(
                    $conn,
                    "SELECT id, nama, username, email, role, status_akun
                     FROM users
                     WHERE role IN ('admin', 'kasir')
                     ORDER BY id DESC"
                );
                ?>

                <div class="table-wrap">
                    <table class="user-table">
                        <thead>
                            <tr>
                                <th>Nama</th>
                                <th>Username</th>
                                <th>Hak Akses</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if ($daftarPengguna && mysqli_num_rows($daftarPengguna) > 0): ?>
                            <?php while ($pengguna = mysqli_fetch_assoc($daftarPengguna)): ?>
                                <tr>
                                    <td>
                                        <strong><?= e($pengguna['nama']); ?></strong><br>
                                        <?= e($pengguna['email']); ?>
                                    </td>
                                    <td><?= e($pengguna['username']); ?></td>
                                    <td>
                                        <span class="role-badge">
                                            <?= e(ucfirst($pengguna['role'])); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="status status-<?= e($pengguna['status_akun']); ?>">
                                            <?= e(ucfirst($pengguna['status_akun'])); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="user-actions">
                                            <button type="button"
                                                    class="btn btn-secondary btn-small"
                                                    onclick='isiFormEdit(<?= json_encode([
                                                        "id" => (int) $pengguna["id"],
                                                        "nama" => $pengguna["nama"],
                                                        "username" => $pengguna["username"],
                                                        "email" => $pengguna["email"],
                                                        "role" => $pengguna["role"],
                                                        "status" => $pengguna["status_akun"]
                                                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>)'>
                                                Edit
                                            </button>

                                            <?php if ((int) $pengguna['id'] !== $idLogin): ?>
                                                <form method="POST"
                                                      onsubmit="return confirm('Yakin ingin menghapus akun ini?');">
                                                    <input type="hidden" name="aksi" value="hapus_pengguna">
                                                    <input type="hidden" name="id_pengguna"
                                                           value="<?= (int) $pengguna['id']; ?>">
                                                    <button type="submit" class="btn btn-danger btn-small">
                                                        Hapus
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="empty-state">
                                    Belum ada akun admin atau kasir.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="add-user-box" id="formPengguna">
                    <h4 id="judulFormPengguna">Tambah Pengguna Baru</h4>

                    <form method="POST" id="formAkun">
                        <input type="hidden" name="aksi" value="tambah_pengguna" id="aksiPengguna">
                        <input type="hidden" name="id_pengguna" id="idPengguna">

                        <div class="form-grid">
                            <div class="form-group">
                                <label>Nama Lengkap</label>
                                <input class="form-control"
                                       type="text"
                                       name="nama_pengguna"
                                       id="namaPengguna"
                                       maxlength="100"
                                       required>
                            </div>

                            <div class="form-group">
                                <label>Username</label>
                                <input class="form-control"
                                       type="text"
                                       name="username_pengguna"
                                       id="usernamePengguna"
                                       maxlength="50"
                                       required>
                            </div>

                            <div class="form-group">
                                <label>Email</label>
                                <input class="form-control"
                                       type="email"
                                       name="email_pengguna"
                                       id="emailPengguna"
                                       maxlength="100"
                                       required>
                            </div>

                            <div class="form-group" id="grupPasswordPengguna">
                                <label>Password Awal</label>
                                <input class="form-control"
                                       type="password"
                                       name="password_pengguna"
                                       id="passwordPengguna"
                                       minlength="8">
                                <small class="help-text">
                                    Minimal 8 karakter. Password hanya dimasukkan saat membuat akun baru.
                                </small>
                            </div>

                            <div class="form-group">
                                <label>Hak Akses</label>
                                <select class="form-control"
                                        name="role_pengguna"
                                        id="rolePengguna">
                                    <option value="kasir">Kasir</option>
                                    <option value="admin">Admin</option>
                                </select>
                            </div>

                            <div class="form-group" id="grupStatusPengguna" style="display:none;">
                                <label>Status Akun</label>
                                <select class="form-control"
                                        name="status_akun"
                                        id="statusPengguna">
                                    <option value="aktif">Aktif</option>
                                    <option value="nonaktif">Nonaktif</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="button"
                                    class="btn btn-secondary"
                                    onclick="resetFormPengguna()">
                                Batal / Reset
                            </button>
                            <button type="submit" class="btn btn-primary" id="tombolSimpanPengguna">
                                Tambah Pengguna
                            </button>
                        </div>
                    </form>
                </div>

            <?php endif; ?>

        </section>
    </div>
</main>

<script>
    function togglePassword(button) {
        const input = button.parentElement.querySelector('input');

        if (input.type === 'password') {
            input.type = 'text';
            button.textContent = 'Sembunyi';
        } else {
            input.type = 'password';
            button.textContent = 'Lihat';
        }
    }

    function previewGambar(input, imageId, placeholderId) {
        const image = document.getElementById(imageId);
        const placeholder = document.getElementById(placeholderId);

        if (!input.files || !input.files[0]) {
            return;
        }

        const file = input.files[0];

        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            alert('Pilih gambar JPG, PNG, atau WEBP.');
            input.value = '';
            return;
        }

        if (file.size > 2 * 1024 * 1024) {
            alert('Ukuran gambar maksimal 2 MB.');
            input.value = '';
            return;
        }

        image.src = URL.createObjectURL(file);
        image.style.display = 'block';

        if (placeholder) {
            placeholder.style.display = 'none';
        }
    }

    function isiFormEdit(data) {
        document.getElementById('formPengguna').scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });

        document.getElementById('judulFormPengguna').textContent =
            'Edit Data Pengguna';

        document.getElementById('aksiPengguna').value = 'edit_pengguna';
        document.getElementById('idPengguna').value = data.id;
        document.getElementById('namaPengguna').value = data.nama;
        document.getElementById('usernamePengguna').value = data.username;
        document.getElementById('emailPengguna').value = data.email;
        document.getElementById('rolePengguna').value = data.role;
        document.getElementById('statusPengguna').value = data.status;

        document.getElementById('grupStatusPengguna').style.display = 'block';
        document.getElementById('grupPasswordPengguna').style.display = 'none';
        document.getElementById('passwordPengguna').required = false;

        document.getElementById('tombolSimpanPengguna').textContent =
            'Simpan Perubahan';
    }

    function resetFormPengguna() {
        document.getElementById('formAkun').reset();

        document.getElementById('judulFormPengguna').textContent =
            'Tambah Pengguna Baru';

        document.getElementById('aksiPengguna').value = 'tambah_pengguna';
        document.getElementById('idPengguna').value = '';

        document.getElementById('grupStatusPengguna').style.display = 'none';
        document.getElementById('grupPasswordPengguna').style.display = 'block';
        document.getElementById('passwordPengguna').required = true;

        document.getElementById('tombolSimpanPengguna').textContent =
            'Tambah Pengguna';
    }
</script>

</body>
</html>

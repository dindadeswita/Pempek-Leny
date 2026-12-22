<?php

session_start();
require_once "../config/database.php";

// ===============================
// CEK LOGIN
// ===============================

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

$nama_admin = $_SESSION['nama'] ?? 'Admin';


// ===============================
// FUNGSI BANTU
// ===============================

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($angka)
{
    return 'Rp ' . number_format(
        (float) $angka,
        0,
        ',',
        '.'
    );
}


// ===============================
// VARIABEL NOTIFIKASI
// ===============================

$pesan = '';
$error = '';


// ===============================
// TAMBAH PROMO
// ===============================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['tambah_promo'])
) {
    $kode = strtoupper(trim($_POST['kode_promo'] ?? ''));
    $nama = trim($_POST['nama_promo'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $tipe = $_POST['tipe_diskon'] ?? '';
    $nilai = (float) ($_POST['nilai_diskon'] ?? 0);
    $minimal = (float) ($_POST['minimal_pembelian'] ?? 0);
    $mulai = $_POST['tanggal_mulai'] ?? '';
    $selesai = $_POST['tanggal_selesai'] ?? '';
    $status = $_POST['status'] ?? 'aktif';

    if (
        $kode === '' ||
        $nama === '' ||
        !in_array($tipe, ['persen', 'nominal'], true) ||
        $nilai <= 0 ||
        $minimal < 0 ||
        $mulai === '' ||
        $selesai === '' ||
        !in_array($status, ['aktif', 'nonaktif'], true)
    ) {
        $error = 'Mohon lengkapi data promo dengan benar.';

    } elseif (
        $tipe === 'persen' &&
        $nilai > 100
    ) {
        $error = 'Diskon persentase tidak boleh lebih dari 100%.';

    } elseif ($selesai < $mulai) {
        $error = 'Tanggal selesai tidak boleh sebelum tanggal mulai.';

    } else {
        $stmt = mysqli_prepare($conn, "
            INSERT INTO promo (
                kode_promo,
                nama_promo,
                deskripsi,
                tipe_diskon,
                nilai_diskon,
                minimal_pembelian,
                tanggal_mulai,
                tanggal_selesai,
                status
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");

        if ($stmt) {
            mysqli_stmt_bind_param(
                $stmt,
                "ssssddsss",
                $kode,
                $nama,
                $deskripsi,
                $tipe,
                $nilai,
                $minimal,
                $mulai,
                $selesai,
                $status
            );

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                header("Location: promo.php?pesan=tambah");
                exit;

            } else {
                $error = mysqli_errno($conn) === 1062
                    ? 'Kode promo sudah digunakan. Gunakan kode lain.'
                    : 'Promo gagal disimpan. Silakan periksa data.';
            }

            mysqli_stmt_close($stmt);

        } else {
            $error = 'Terjadi kesalahan saat menyiapkan data promo.';
        }
    }
}


// ===============================
// EDIT PROMO
// ===============================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['edit_promo'])
) {
    $id = (int) ($_POST['id'] ?? 0);
    $kode = strtoupper(trim($_POST['kode_promo'] ?? ''));
    $nama = trim($_POST['nama_promo'] ?? '');
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $tipe = $_POST['tipe_diskon'] ?? '';
    $nilai = (float) ($_POST['nilai_diskon'] ?? 0);
    $minimal = (float) ($_POST['minimal_pembelian'] ?? 0);
    $mulai = $_POST['tanggal_mulai'] ?? '';
    $selesai = $_POST['tanggal_selesai'] ?? '';
    $status = $_POST['status'] ?? 'aktif';

    if (
        $id <= 0 ||
        $kode === '' ||
        $nama === '' ||
        !in_array($tipe, ['persen', 'nominal'], true) ||
        $nilai <= 0 ||
        $minimal < 0 ||
        $mulai === '' ||
        $selesai === '' ||
        !in_array($status, ['aktif', 'nonaktif'], true)
    ) {
        $error = 'Mohon lengkapi data promo dengan benar.';

    } elseif (
        $tipe === 'persen' &&
        $nilai > 100
    ) {
        $error = 'Diskon persentase tidak boleh lebih dari 100%.';

    } elseif ($selesai < $mulai) {
        $error = 'Tanggal selesai tidak boleh sebelum tanggal mulai.';

    } else {
        $stmt = mysqli_prepare($conn, "
            UPDATE promo SET
                kode_promo = ?,
                nama_promo = ?,
                deskripsi = ?,
                tipe_diskon = ?,
                nilai_diskon = ?,
                minimal_pembelian = ?,
                tanggal_mulai = ?,
                tanggal_selesai = ?,
                status = ?
            WHERE id = ?
        ");

        if ($stmt) {
            mysqli_stmt_bind_param(
                $stmt,
                "ssssddsssi",
                $kode,
                $nama,
                $deskripsi,
                $tipe,
                $nilai,
                $minimal,
                $mulai,
                $selesai,
                $status,
                $id
            );

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                header("Location: promo.php?pesan=edit");
                exit;

            } else {
                $error = mysqli_errno($conn) === 1062
                    ? 'Kode promo sudah digunakan promo lain.'
                    : 'Promo gagal diperbarui.';
            }

            mysqli_stmt_close($stmt);

        } else {
            $error = 'Terjadi kesalahan saat memperbarui promo.';
        }
    }
}


// ===============================
// HAPUS PROMO
// ===============================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['hapus_promo'])
) {
    $id = (int) ($_POST['id'] ?? 0);

    if ($id > 0) {
        $stmt = mysqli_prepare(
            $conn,
            "DELETE FROM promo WHERE id = ?"
        );

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                header("Location: promo.php?pesan=hapus");
                exit;

            } else {
                $error = 'Promo gagal dihapus.';
            }

            mysqli_stmt_close($stmt);
        }
    }
}


// ===============================
// AKTIFKAN / NONAKTIFKAN PROMO
// ===============================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['ubah_status'])
) {
    $id = (int) ($_POST['id'] ?? 0);
    $status_baru = $_POST['status_baru'] ?? '';

    if (
        $id > 0 &&
        in_array($status_baru, ['aktif', 'nonaktif'], true)
    ) {
        $stmt = mysqli_prepare(
            $conn,
            "UPDATE promo SET status = ? WHERE id = ?"
        );

        if ($stmt) {
            mysqli_stmt_bind_param(
                $stmt,
                "si",
                $status_baru,
                $id
            );

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);

                header("Location: promo.php?pesan=status");
                exit;

            } else {
                $error = 'Status promo gagal diperbarui.';
            }

            mysqli_stmt_close($stmt);
        }
    }
}


// ===============================
// NOTIFIKASI
// ===============================

if (isset($_GET['pesan'])) {
    $pesan = match ($_GET['pesan']) {
        'tambah' => 'Promo berhasil ditambahkan.',
        'edit' => 'Perubahan promo berhasil disimpan.',
        'hapus' => 'Promo berhasil dihapus.',
        'status' => 'Status promo berhasil diubah.',
        default => ''
    };
}


// ===============================
// AMBIL DATA PROMO
// ===============================

$query_promo = mysqli_query($conn, "
    SELECT *
    FROM promo
    ORDER BY created_at DESC, id DESC
");

if (!$query_promo) {
    die(
        'Gagal mengambil data promo: ' .
        e(mysqli_error($conn))
    );
}

$daftar_promo = [];

$jumlah_promo = 0;
$jumlah_aktif = 0;
$jumlah_nonaktif = 0;
$jumlah_berjalan = 0;

$hari_ini = date('Y-m-d');

while ($row = mysqli_fetch_assoc($query_promo)) {
    $daftar_promo[] = $row;
    $jumlah_promo++;

    if ($row['status'] === 'aktif') {
        $jumlah_aktif++;

        if (
            $hari_ini >= $row['tanggal_mulai'] &&
            $hari_ini <= $row['tanggal_selesai']
        ) {
            $jumlah_berjalan++;
        }
    } else {
        $jumlah_nonaktif++;
    }
}


// ===============================
// DATA PROMO UNTUK DIEDIT
// ===============================

$data_edit = null;

if (isset($_GET['edit'])) {
    $id_edit = (int) $_GET['edit'];

    $stmt = mysqli_prepare(
        $conn,
        "SELECT * FROM promo WHERE id = ?"
    );

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, "i", $id_edit);
        mysqli_stmt_execute($stmt);

        $hasil_edit = mysqli_stmt_get_result($stmt);
        $data_edit = mysqli_fetch_assoc($hasil_edit);

        mysqli_stmt_close($stmt);
    }
}


// ===============================
// PENCARIAN PROMO
// ===============================

$cari = trim($_GET['cari'] ?? '');
$filter_status = $_GET['status'] ?? 'semua';

$daftar_tampil = [];

foreach ($daftar_promo as $promo) {
    $cocok_cari = (
        $cari === '' ||
        stripos($promo['kode_promo'], $cari) !== false ||
        stripos($promo['nama_promo'], $cari) !== false
    );

    $cocok_status = (
        $filter_status === 'semua' ||
        $promo['status'] === $filter_status
    );

    if ($cocok_cari && $cocok_status) {
        $daftar_tampil[] = $promo;
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Promo - Pempek Leny</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link
        href="https://fonts.googleapis.com/css2?family=Lobster&family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: #f7f3ef;
            color: #3f291c;
        }

        /* ===============================
           SIDEBAR
           UKURAN DIPERTAHANKAN
        =============================== */

        .sidebar {
            position: fixed;
            width: 240px;
            height: 100vh;
            background: #6f3003;
            color: white;
            padding: 25px 17px;
        }

        .logo {
            text-align: center;
            margin-bottom: 35px;
        }

        .logo h1 {
            font-family: 'Lobster', cursive;
            font-size: 32px;
            font-weight: 400;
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


        /* ===============================
           AREA UTAMA
        =============================== */

        .main {
            margin-left: 240px;
            padding: 30px;
            min-height: 100vh;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
        }

        .topbar h2 {
            font-size: 24px;
            color: #542b12;
        }

        .topbar p {
            color: #8c7b70;
            font-size: 11px;
            margin-top: 5px;
        }

        .profile {
            background: white;
            padding: 8px 14px;
            border-radius: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 3px 15px rgba(0,0,0,.05);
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
        }

        .profile span {
            font-size: 11px;
            font-weight: 600;
        }


        /* ===============================
           BANNER PROMO
        =============================== */

        .promo-banner {
            position: relative;
            overflow: hidden;
            background: linear-gradient(120deg, #6f3003, #a95719);
            color: white;
            border-radius: 17px;
            padding: 27px 30px;
            margin-bottom: 23px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            box-shadow: 0 8px 24px rgba(111,48,3,.13);
        }

        .promo-banner::after {
            content: '%';
            position: absolute;
            right: 35px;
            top: -40px;
            font-size: 180px;
            font-weight: 700;
            line-height: 1;
            color: rgba(255,255,255,.07);
            pointer-events: none;
        }

        .banner-content {
            position: relative;
            z-index: 1;
        }

        .banner-label {
            display: inline-block;
            background: rgba(255,255,255,.15);
            border: 1px solid rgba(255,255,255,.2);
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 9px;
            letter-spacing: 1px;
            margin-bottom: 12px;
        }

        .promo-banner h3 {
            font-size: 22px;
            margin-bottom: 7px;
        }

        .promo-banner p {
            font-size: 11px;
            line-height: 1.8;
            color: #f5e6d9;
            max-width: 490px;
        }

        .banner-icon {
            position: relative;
            z-index: 1;
            width: 75px;
            height: 75px;
            min-width: 75px;
            border-radius: 20px;
            background: rgba(255,255,255,.13);
            border: 1px solid rgba(255,255,255,.17);
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 37px;
        }


        /* ===============================
           KARTU RINGKASAN
        =============================== */

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 17px;
            margin-bottom: 24px;
        }

        .summary-card {
            background: white;
            border-radius: 13px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 4px 18px rgba(0,0,0,.035);
        }

        .summary-icon {
            width: 47px;
            height: 47px;
            min-width: 47px;
            border-radius: 13px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .icon-total {
            background: #f5e5d8;
        }

        .icon-active {
            background: #e4f3e7;
        }

        .icon-inactive {
            background: #f1ebe6;
        }

        .summary-title {
            color: #8c7b70;
            font-size: 10px;
        }

        .summary-value {
            font-size: 23px;
            font-weight: 700;
            color: #542b12;
            margin-top: 3px;
        }


        /* ===============================
           LAYOUT KONTEN
        =============================== */

        .content-grid {
            display: grid;
            grid-template-columns: minmax(290px, .83fr) minmax(0, 1.65fr);
            gap: 20px;
            align-items: start;
        }

        .panel {
            background: white;
            border-radius: 15px;
            padding: 23px;
            box-shadow: 0 4px 18px rgba(0,0,0,.035);
            min-width: 0;
        }

        .panel-heading {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 22px;
        }

        .panel-heading-icon {
            width: 40px;
            height: 40px;
            min-width: 40px;
            background: #f5e5d8;
            border-radius: 11px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .panel-heading h3 {
            font-size: 15px;
            color: #542b12;
        }

        .panel-heading p {
            font-size: 10px;
            color: #9a897c;
            margin-top: 4px;
            line-height: 1.7;
        }


        /* ===============================
           FORM
        =============================== */

        .field {
            margin-bottom: 15px;
        }

        .field label {
            display: block;
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 7px;
            color: #5a4030;
        }

        .field input,
        .field select,
        .field textarea {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #e8ddd3;
            border-radius: 9px;
            font-family: inherit;
            font-size: 11px;
            background: #fffdfa;
            color: #3f291c;
            outline: none;
            transition: border-color .2s, box-shadow .2s;
        }

        .field input:focus,
        .field select:focus,
        .field textarea:focus {
            border-color: #a95719;
            box-shadow: 0 0 0 3px rgba(169,87,25,.09);
        }

        .field textarea {
            min-height: 80px;
            resize: vertical;
        }

        .field input::placeholder,
        .field textarea::placeholder {
            color: #b6a79a;
        }

        .two-col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
        }

        .form-note {
            font-size: 10px;
            color: #8c7b70;
            line-height: 1.8;
            background: #fbf6f0;
            border-radius: 9px;
            padding: 12px;
            margin: 5px 0 16px;
        }


        /* ===============================
           TOMBOL
        =============================== */

        .btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 6px;
            border: none;
            border-radius: 8px;
            padding: 10px 12px;
            font-family: inherit;
            font-size: 10px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: .2s;
        }

        .btn-primary {
            background: #8b3e05;
            color: white;
        }

        .btn-primary:hover {
            background: #6f3003;
        }

        .btn-secondary {
            background: #f2e7dc;
            color: #6f3003;
        }

        .btn-secondary:hover {
            background: #e9d5c2;
        }

        .btn-danger {
            background: #fff0ed;
            color: #a33322;
        }

        .btn-danger:hover {
            background: #fbe0da;
        }

        .btn-success {
            background: #e7f4e9;
            color: #287341;
        }

        .btn-success:hover {
            background: #d5ebd9;
        }

        .btn-full {
            width: 100%;
            padding: 12px;
            font-size: 11px;
        }

        .btn-cancel {
            margin-top: 8px;
        }


        /* ===============================
           NOTIFIKASI
        =============================== */

        .message {
            padding: 13px 16px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-size: 11px;
            display: flex;
            align-items: center;
            gap: 9px;
        }

        .success-message {
            background: #eaf5eb;
            color: #276b38;
            border: 1px solid #d5ead8;
        }

        .error-message {
            background: #fff0ed;
            color: #a33322;
            border: 1px solid #f4d8d2;
        }


        /* ===============================
           PENCARIAN DAN FILTER
        =============================== */

        .list-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 18px;
        }

        .list-heading h3 {
            color: #542b12;
            font-size: 15px;
        }

        .list-count {
            background: #f5e5d8;
            color: #7b3607;
            border-radius: 20px;
            padding: 5px 9px;
            font-size: 9px;
            font-weight: 600;
            white-space: nowrap;
        }

        .filter-form {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 130px auto;
            gap: 8px;
            margin-bottom: 19px;
        }

        .filter-form input,
        .filter-form select {
            width: 100%;
            min-width: 0;
            padding: 10px;
            border: 1px solid #e8ddd3;
            border-radius: 8px;
            font-family: inherit;
            font-size: 10px;
            background: #fffdfa;
            outline: none;
        }


        /* ===============================
           KARTU PROMO
        =============================== */

        .promo-list {
            display: grid;
            gap: 14px;
        }

        .promo-card {
            position: relative;
            border: 1px solid #eee5dd;
            border-radius: 13px;
            overflow: hidden;
            background: white;
            transition: box-shadow .2s, transform .2s;
        }

        .promo-card:hover {
            box-shadow: 0 7px 20px rgba(84,43,18,.07);
            transform: translateY(-1px);
        }

        .promo-card-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            padding: 16px;
        }

        .promo-main {
            min-width: 0;
        }

        .promo-code {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            background: #f8eee4;
            border: 1px dashed #d8b89c;
            color: #783705;
            padding: 7px 10px;
            border-radius: 7px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: .7px;
            overflow-wrap: anywhere;
        }

        .promo-name {
            color: #542b12;
            font-size: 13px;
            font-weight: 700;
            margin-top: 10px;
        }

        .promo-description {
            font-size: 10px;
            color: #928174;
            line-height: 1.7;
            margin-top: 5px;
            overflow-wrap: anywhere;
        }

        .discount-value {
            text-align: right;
            color: #8b3e05;
            font-size: 19px;
            font-weight: 700;
            white-space: nowrap;
        }

        .discount-caption {
            text-align: right;
            font-size: 9px;
            color: #9a897c;
            margin-top: 2px;
        }

        .promo-divider {
            border-top: 1px dashed #e8ddd3;
            position: relative;
        }

        .promo-divider::before,
        .promo-divider::after {
            content: '';
            position: absolute;
            top: -7px;
            width: 13px;
            height: 13px;
            border-radius: 50%;
            background: #f7f3ef;
            border: 1px solid #eee5dd;
        }

        .promo-divider::before {
            left: -7px;
        }

        .promo-divider::after {
            right: -7px;
        }

        .promo-card-bottom {
            padding: 14px 16px 16px;
        }

        .promo-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 15px;
        }

        .detail-label {
            font-size: 9px;
            color: #a09083;
            margin-bottom: 4px;
        }

        .detail-value {
            font-size: 10px;
            font-weight: 600;
            color: #5a4030;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            border-radius: 20px;
            padding: 6px 9px;
            font-size: 9px;
            font-weight: 600;
            white-space: nowrap;
        }

        .status-aktif {
            background: #e5f4e8;
            color: #287341;
        }

        .status-nonaktif {
            background: #f1eae4;
            color: #78685b;
        }

        .status-kedaluwarsa {
            background: #fff0ed;
            color: #a33322;
        }

        .promo-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 7px;
        }

        .promo-actions form {
            margin: 0;
        }

        .empty-state {
            padding: 40px 20px;
            text-align: center;
            border: 1px dashed #e4d5c8;
            border-radius: 12px;
            background: #fdfaf7;
        }

        .empty-icon {
            font-size: 35px;
            margin-bottom: 12px;
        }

        .empty-state h4 {
            font-size: 13px;
            color: #542b12;
            margin-bottom: 6px;
        }

        .empty-state p {
            font-size: 10px;
            color: #9a897c;
            line-height: 1.8;
        }


        /* ===============================
           RESPONSIVE
           SIDEBAR DESKTOP TETAP 240PX
        =============================== */

        @media (max-width: 1200px) {
            .content-grid {
                grid-template-columns: minmax(0, 1fr);
            }
        }

        @media (max-width: 1000px) {
            .summary-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .main {
                padding: 24px;
            }
        }

        @media (max-width: 700px) {
            .main {
                margin-left: 240px;
                padding: 16px;
            }

            .summary-grid {
                grid-template-columns: minmax(0, 1fr);
            }

            .promo-banner {
                padding: 20px;
            }

            .banner-icon {
                display: none;
            }

            .promo-banner h3 {
                font-size: 18px;
            }

            .topbar {
                align-items: flex-start;
            }

            .profile span {
                display: none;
            }

            .filter-form {
                grid-template-columns: minmax(0, 1fr);
            }

            .promo-card-top {
                flex-direction: column;
            }

            .discount-value,
            .discount-caption {
                text-align: left;
            }
        }

    </style>

</head>

<body>


<!-- ===============================
     SIDEBAR
     TETAP MENGIKUTI DASHBOARD
================================ -->

<aside class="sidebar">

    <div class="logo">
        <h1>Pempek Leny</h1>
        <p>ADMINISTRATOR</p>
    </div>

    <div class="menu-title">
        Menu Utama
    </div>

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

        <a href="promo.php" class="active">
            <span class="icon">🏷</span>
            Promo
        </a>

        <a href="inventory.php">
            <span class="icon">📦</span>
            Inventory
        </a>

    </nav>

    <div class="menu-title">
        Keuangan &amp; Laporan
    </div>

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

    <div class="menu-title">
        Sistem
    </div>

    <nav class="menu">

        <a href="pengaturan.php">
            <span class="icon">⚙</span>
            Pengaturan
        </a>

    </nav>

    <div class="logout">
        <a href="../auth/logout.php">
            ↪ Logout
        </a>
    </div>

</aside>


<!-- ===============================
     KONTEN UTAMA
================================ -->

<main class="main">


    <!-- HEADER -->

    <div class="topbar">

        <div>
            <h2>Manajemen Promo</h2>

            <p>
                Kelola diskon dan penawaran spesial Pempek Leny.
            </p>
        </div>

        <div class="profile">

            <div class="avatar">
                <?= e(strtoupper(substr($nama_admin, 0, 1))) ?>
            </div>

            <span>
                <?= e($nama_admin) ?>
            </span>

        </div>

    </div>


    <!-- BANNER -->

    <section class="promo-banner">

        <div class="banner-content">

            <span class="banner-label">
                PROMOTION MANAGEMENT
            </span>

            <h3>Promo Spesial Pempek Leny</h3>

            <p>
                Buat penawaran menarik untuk pelanggan, atur periode
                promo, dan kelola kode diskon yang dapat digunakan
                saat melakukan pemesanan online.
            </p>

        </div>

        <div class="banner-icon">
            🏷️
        </div>

    </section>


    <!-- NOTIFIKASI -->

    <?php if ($pesan !== ''): ?>

        <div class="message success-message">
            <span>✓</span>
            <?= e($pesan) ?>
        </div>

    <?php endif; ?>


    <?php if ($error !== ''): ?>

        <div class="message error-message">
            <span>!</span>
            <?= e($error) ?>
        </div>

    <?php endif; ?>


    <!-- RINGKASAN -->

    <section class="summary-grid">

        <div class="summary-card">

            <div class="summary-icon icon-total">
                🏷️
            </div>

            <div>
                <div class="summary-title">
                    Total Promo
                </div>

                <div class="summary-value">
                    <?= $jumlah_promo ?>
                </div>
            </div>

        </div>


        <div class="summary-card">

            <div class="summary-icon icon-active">
                ✓
            </div>

            <div>
                <div class="summary-title">
                    Promo Aktif Hari Ini
                </div>

                <div class="summary-value">
                    <?= $jumlah_berjalan ?>
                </div>
            </div>

        </div>


        <div class="summary-card">

            <div class="summary-icon icon-inactive">
                ◷
            </div>

            <div>
                <div class="summary-title">
                    Promo Nonaktif
                </div>

                <div class="summary-value">
                    <?= $jumlah_nonaktif ?>
                </div>
            </div>

        </div>

    </section>


    <!-- FORM DAN DAFTAR PROMO -->

    <section class="content-grid">


        <!-- FORM TAMBAH / EDIT -->

        <div class="panel">

            <div class="panel-heading">

                <div class="panel-heading-icon">
                    <?= $data_edit ? '✎' : '+' ?>
                </div>

                <div>

                    <h3>
                        <?= $data_edit ? 'Edit Promo' : 'Buat Promo Baru' ?>
                    </h3>

                    <p>
                        <?= $data_edit
                            ? 'Perbarui informasi promo yang dipilih.'
                            : 'Isi detail promo yang ingin ditawarkan kepada pelanggan.'
                        ?>
                    </p>

                </div>

            </div>


            <form
                method="POST"
                action="promo.php<?= $data_edit ? '?edit=' . (int)$data_edit['id'] : '' ?>"
            >

                <?php if ($data_edit): ?>

                    <input
                        type="hidden"
                        name="id"
                        value="<?= (int)$data_edit['id'] ?>"
                    >

                <?php endif; ?>


                <div class="field">

                    <label for="kode_promo">
                        Kode Promo
                    </label>

                    <input
                        type="text"
                        id="kode_promo"
                        name="kode_promo"
                        maxlength="50"
                        placeholder="Contoh: PEMPEK10"
                        value="<?= e($data_edit['kode_promo'] ?? '') ?>"
                        style="text-transform:uppercase"
                        required
                    >

                </div>


                <div class="field">

                    <label for="nama_promo">
                        Nama Promo
                    </label>

                    <input
                        type="text"
                        id="nama_promo"
                        name="nama_promo"
                        maxlength="100"
                        placeholder="Contoh: Diskon Pempek 10%"
                        value="<?= e($data_edit['nama_promo'] ?? '') ?>"
                        required
                    >

                </div>


                <div class="field">

                    <label for="deskripsi">
                        Deskripsi Promo
                    </label>

                    <textarea
                        id="deskripsi"
                        name="deskripsi"
                        placeholder="Jelaskan penawaran promo ini..."
                    ><?= e($data_edit['deskripsi'] ?? '') ?></textarea>

                </div>


                <div class="two-col">

                    <div class="field">

                        <label for="tipe_diskon">
                            Jenis Diskon
                        </label>

                        <select
                            id="tipe_diskon"
                            name="tipe_diskon"
                            required
                        >

                            <option
                                value="persen"
                                <?= ($data_edit['tipe_diskon'] ?? '') === 'persen' ? 'selected' : '' ?>
                            >
                                Persentase (%)
                            </option>

                            <option
                                value="nominal"
                                <?= ($data_edit['tipe_diskon'] ?? '') === 'nominal' ? 'selected' : '' ?>
                            >
                                Potongan Rupiah
                            </option>

                        </select>

                    </div>


                    <div class="field">

                        <label for="nilai_diskon">
                            Nilai Diskon
                        </label>

                        <input
                            type="number"
                            id="nilai_diskon"
                            name="nilai_diskon"
                            min="0.01"
                            step="0.01"
                            placeholder="Contoh: 10"
                            value="<?= e($data_edit['nilai_diskon'] ?? '') ?>"
                            required
                        >

                    </div>

                </div>


                <div class="field">

                    <label for="minimal_pembelian">
                        Minimal Pembelian (Rp)
                    </label>

                    <input
                        type="number"
                        id="minimal_pembelian"
                        name="minimal_pembelian"
                        min="0"
                        step="0.01"
                        placeholder="Contoh: 20000"
                        value="<?= e($data_edit['minimal_pembelian'] ?? '0') ?>"
                        required
                    >

                </div>


                <div class="two-col">

                    <div class="field">

                        <label for="tanggal_mulai">
                            Tanggal Mulai
                        </label>

                        <input
                            type="date"
                            id="tanggal_mulai"
                            name="tanggal_mulai"
                            value="<?= e($data_edit['tanggal_mulai'] ?? '') ?>"
                            required
                        >

                    </div>


                    <div class="field">

                        <label for="tanggal_selesai">
                            Tanggal Selesai
                        </label>

                        <input
                            type="date"
                            id="tanggal_selesai"
                            name="tanggal_selesai"
                            value="<?= e($data_edit['tanggal_selesai'] ?? '') ?>"
                            required
                        >

                    </div>

                </div>


                <div class="field">

                    <label for="status">
                        Status Promo
                    </label>

                    <select
                        id="status"
                        name="status"
                        required
                    >

                        <option
                            value="aktif"
                            <?= ($data_edit['status'] ?? 'aktif') === 'aktif' ? 'selected' : '' ?>
                        >
                            Aktif
                        </option>

                        <option
                            value="nonaktif"
                            <?= ($data_edit['status'] ?? '') === 'nonaktif' ? 'selected' : '' ?>
                        >
                            Nonaktif
                        </option>

                    </select>

                </div>


                <div class="form-note">
                    <strong>Catatan:</strong><br>
                    Diskon persentase maksimal 100%. Pastikan tanggal
                    mulai dan selesai sesuai periode promo yang diinginkan.
                </div>


                <button
                    type="submit"
                    name="<?= $data_edit ? 'edit_promo' : 'tambah_promo' ?>"
                    class="btn btn-primary btn-full"
                >
                    <?= $data_edit ? '✓ Simpan Perubahan' : '+ Tambahkan Promo' ?>
                </button>


                <?php if ($data_edit): ?>

                    <a
                        href="promo.php"
                        class="btn btn-secondary btn-full btn-cancel"
                    >
                        Batalkan Edit
                    </a>

                <?php endif; ?>

            </form>

        </div>


        <!-- DAFTAR PROMO -->

        <div class="panel">

            <div class="list-heading">

                <h3>Daftar Promo</h3>

                <span class="list-count">
                    <?= count($daftar_tampil) ?> promo
                </span>

            </div>


            <!-- PENCARIAN DAN FILTER -->

            <form
                method="GET"
                action="promo.php"
                class="filter-form"
            >

                <input
                    type="text"
                    name="cari"
                    placeholder="Cari kode atau nama promo..."
                    value="<?= e($cari) ?>"
                >

                <select name="status">

                    <option
                        value="semua"
                        <?= $filter_status === 'semua' ? 'selected' : '' ?>
                    >
                        Semua Status
                    </option>

                    <option
                        value="aktif"
                        <?= $filter_status === 'aktif' ? 'selected' : '' ?>
                    >
                        Aktif
                    </option>

                    <option
                        value="nonaktif"
                        <?= $filter_status === 'nonaktif' ? 'selected' : '' ?>
                    >
                        Nonaktif
                    </option>

                </select>

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Cari
                </button>

            </form>


            <!-- KARTU PROMO -->

            <?php if (count($daftar_tampil) > 0): ?>

                <div class="promo-list">

                    <?php foreach ($daftar_tampil as $promo): ?>

                        <?php

                        if ($promo['status'] !== 'aktif') {

                            $label_status = 'Nonaktif';
                            $class_status = 'status-nonaktif';

                        } elseif ($hari_ini < $promo['tanggal_mulai']) {

                            $label_status = 'Belum Mulai';
                            $class_status = 'status-kedaluwarsa';

                        } elseif ($hari_ini > $promo['tanggal_selesai']) {

                            $label_status = 'Kedaluwarsa';
                            $class_status = 'status-kedaluwarsa';

                        } else {

                            $label_status = 'Sedang Berjalan';
                            $class_status = 'status-aktif';

                        }


                        if ($promo['tipe_diskon'] === 'persen') {

                            $diskon_tampilan = rtrim(
                                rtrim(
                                    number_format(
                                        (float) $promo['nilai_diskon'],
                                        2,
                                        ',',
                                        '.'
                                    ),
                                    '0'
                                ),
                                ','
                            ) . '%';

                        } else {

                            $diskon_tampilan = rupiah(
                                $promo['nilai_diskon']
                            );

                        }

                        ?>

                        <article class="promo-card">


                            <div class="promo-card-top">

                                <div class="promo-main">

                                    <div class="promo-code">
                                        <span>🎟</span>
                                        <?= e($promo['kode_promo']) ?>
                                    </div>

                                    <div class="promo-name">
                                        <?= e($promo['nama_promo']) ?>
                                    </div>

                                    <div class="promo-description">
                                        <?= e(
                                            $promo['deskripsi'] !== ''
                                                ? ($promo['deskripsi'] ?? '')
                                                : 'Tidak ada deskripsi promo.'
                                        ) ?>
                                    </div>

                                </div>


                                <div>

                                    <div class="discount-value">
                                        <?= e($diskon_tampilan) ?>
                                    </div>

                                    <div class="discount-caption">
                                        Nilai diskon
                                    </div>

                                    <div style="margin-top:9px;text-align:right">
                                        <span class="status <?= e($class_status) ?>">
                                            <?= e($label_status) ?>
                                        </span>
                                    </div>

                                </div>

                            </div>


                            <div class="promo-divider"></div>


                            <div class="promo-card-bottom">

                                <div class="promo-details">

                                    <div>

                                        <div class="detail-label">
                                            Minimal Pembelian
                                        </div>

                                        <div class="detail-value">
                                            <?= rupiah($promo['minimal_pembelian']) ?>
                                        </div>

                                    </div>


                                    <div>

                                        <div class="detail-label">
                                            Periode Promo
                                        </div>

                                        <div class="detail-value">

                                            <?= e(
                                                date(
                                                    'd/m/Y',
                                                    strtotime($promo['tanggal_mulai'])
                                                )
                                            ) ?>

                                            –

                                            <?= e(
                                                date(
                                                    'd/m/Y',
                                                    strtotime($promo['tanggal_selesai'])
                                                )
                                            ) ?>

                                        </div>

                                    </div>

                                </div>


                                <div class="promo-actions">

                                    <a
                                        href="promo.php?edit=<?= (int) $promo['id'] ?>"
                                        class="btn btn-secondary"
                                    >
                                        ✎ Edit
                                    </a>


                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Yakin ingin mengubah status promo ini?')"
                                    >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int) $promo['id'] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="status_baru"
                                            value="<?= $promo['status'] === 'aktif' ? 'nonaktif' : 'aktif' ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="ubah_status"
                                            class="btn <?= $promo['status'] === 'aktif' ? 'btn-danger' : 'btn-success' ?>"
                                        >
                                            <?= $promo['status'] === 'aktif'
                                                ? 'Nonaktifkan'
                                                : 'Aktifkan' ?>
                                        </button>

                                    </form>


                                    <form
                                        method="POST"
                                        onsubmit="return confirm('Promo ini akan dihapus permanen. Lanjutkan?')"
                                    >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int) $promo['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="hapus_promo"
                                            class="btn btn-danger"
                                        >
                                            Hapus
                                        </button>

                                    </form>

                                </div>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php else: ?>

                <div class="empty-state">

                    <div class="empty-icon">
                        🎟️
                    </div>

                    <h4>Promo belum ditemukan</h4>

                    <p>
                        Belum ada promo yang sesuai dengan pencarianmu.
                        Tambahkan promo baru atau ubah filter pencarian.
                    </p>

                </div>

            <?php endif; ?>

        </div>

    </section>

</main>

</body>
</html>
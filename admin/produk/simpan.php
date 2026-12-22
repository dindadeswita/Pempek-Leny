<?php

session_start();

require_once "../../config/database.php";

// =====================================================
// FUNGSI REDIRECT JIKA GAGAL
// =====================================================

function kembaliDenganError($pesan, $nama_foto = null)
{
    if ($nama_foto !== null) {
        $path = "../../uploads/produk/" . $nama_foto;

        if (file_exists($path)) {
            unlink($path);
        }
    }

    header("Location: tambah.php?error=" . urlencode($pesan));
    exit;
}

// =====================================================
// CEK LOGIN
// =====================================================

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit;
}

// =====================================================
// AMBIL DATA FORM
// =====================================================

$nama_produk   = trim($_POST['nama_produk'] ?? '');
$nama_kategori = trim($_POST['nama_kategori'] ?? '');
$harga         = $_POST['harga'] ?? '';
$stok          = $_POST['stok'] ?? '';
$status        = $_POST['status'] ?? 'tersedia';
$deskripsi     = trim($_POST['deskripsi'] ?? '');

$varian = '';

// =====================================================
// VALIDASI DATA
// =====================================================

if ($nama_produk === '') {
    kembaliDenganError("Nama produk wajib diisi.");
}

if ($nama_kategori === '') {
    kembaliDenganError("Kategori produk wajib diisi.");
}

if (mb_strlen($nama_kategori) > 100) {
    kembaliDenganError("Nama kategori maksimal 100 karakter.");
}

if (!is_numeric($harga) || (float)$harga < 0) {
    kembaliDenganError("Harga produk tidak valid.");
}

if (filter_var($stok, FILTER_VALIDATE_INT) === false || (int)$stok < 0) {
    kembaliDenganError("Stok produk tidak valid.");
}

if (
    $status !== 'tersedia' &&
    $status !== 'tidak tersedia'
) {
    kembaliDenganError("Status produk tidak valid.");
}

$harga = (float)$harga;
$stok = (int)$stok;

// =====================================================
// UPLOAD FOTO PRODUK
// =====================================================

$nama_foto = null;

if (
    isset($_FILES['foto']) &&
    $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE
) {

    if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        kembaliDenganError("Foto gagal diupload.");
    }

    $tmp_file = $_FILES['foto']['tmp_name'];
    $ukuran = $_FILES['foto']['size'];

    if ($ukuran > 5 * 1024 * 1024) {
        kembaliDenganError("Ukuran foto maksimal 5 MB.");
    }

    $allowed_mime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $tmp_file);
    finfo_close($finfo);

    if (!isset($allowed_mime[$mime])) {
        kembaliDenganError("Format foto harus JPG, JPEG, PNG, atau WEBP.");
    }

    if (getimagesize($tmp_file) === false) {
        kembaliDenganError("File yang diupload bukan gambar yang valid.");
    }

    $extension = $allowed_mime[$mime];

    $folder_upload = "../../uploads/produk/";

    if (!is_dir($folder_upload)) {
        if (!mkdir($folder_upload, 0775, true)) {
            kembaliDenganError("Folder upload tidak dapat dibuat.");
        }
    }

    $nama_foto = 'produk_' . time() . '_' . bin2hex(random_bytes(5)) . '.' . $extension;

    $tujuan = $folder_upload . $nama_foto;

    if (!move_uploaded_file($tmp_file, $tujuan)) {
        kembaliDenganError("Foto gagal disimpan.");
    }
}

// =====================================================
// MULAI TRANSAKSI DATABASE
// =====================================================

mysqli_begin_transaction($conn);

try {

    // =================================================
    // CARI KATEGORI DI DATABASE
    // =================================================

    $stmt_kategori = mysqli_prepare($conn, "
        SELECT id, status
        FROM kategori
        WHERE LOWER(TRIM(nama_kategori)) = LOWER(?)
        LIMIT 1
        FOR UPDATE
    ");

    if (!$stmt_kategori) {
        throw new Exception("Gagal memeriksa kategori: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param(
        $stmt_kategori,
        "s",
        $nama_kategori
    );

    mysqli_stmt_execute($stmt_kategori);

    $result_kategori = mysqli_stmt_get_result($stmt_kategori);

    $kategori = mysqli_fetch_assoc($result_kategori);

    mysqli_stmt_close($stmt_kategori);

    // =================================================
    // JIKA KATEGORI BELUM ADA, BUAT KATEGORI BARU
    // =================================================

    if (!$kategori) {

        $stmt_buat_kategori = mysqli_prepare($conn, "
            INSERT INTO kategori
                (nama_kategori, deskripsi, status)
            VALUES
                (?, ?, 'aktif')
        ");

        if (!$stmt_buat_kategori) {
            throw new Exception("Gagal menyiapkan kategori baru: " . mysqli_error($conn));
        }

        $deskripsi_kategori = "Kategori produk " . $nama_kategori;

        mysqli_stmt_bind_param(
            $stmt_buat_kategori,
            "ss",
            $nama_kategori,
            $deskripsi_kategori
        );

        if (!mysqli_stmt_execute($stmt_buat_kategori)) {
            $error = mysqli_stmt_error($stmt_buat_kategori);
            mysqli_stmt_close($stmt_buat_kategori);

            throw new Exception("Kategori baru gagal dibuat: " . $error);
        }

        $kategori_id = mysqli_insert_id($conn);

        mysqli_stmt_close($stmt_buat_kategori);

    } else {

        // =============================================
        // KATEGORI SUDAH ADA
        // =============================================

        $kategori_id = (int)$kategori['id'];

        // Jika kategori sebelumnya nonaktif,
        // aktifkan kembali agar bisa digunakan.

        if ($kategori['status'] !== 'aktif') {

            $stmt_aktif = mysqli_prepare($conn, "
                UPDATE kategori
                SET status = 'aktif'
                WHERE id = ?
            ");

            if (!$stmt_aktif) {
                throw new Exception("Gagal mengaktifkan kategori.");
            }

            mysqli_stmt_bind_param(
                $stmt_aktif,
                "i",
                $kategori_id
            );

            if (!mysqli_stmt_execute($stmt_aktif)) {
                $error = mysqli_stmt_error($stmt_aktif);
                mysqli_stmt_close($stmt_aktif);

                throw new Exception("Kategori gagal diaktifkan: " . $error);
            }

            mysqli_stmt_close($stmt_aktif);
        }
    }

    // =================================================
    // SIMPAN PRODUK KE DATABASE
    // =================================================

    $stmt_produk = mysqli_prepare($conn, "
        INSERT INTO produk (
            kategori_id,
            nama_produk,
            foto,
            deskripsi,
            harga,
            stok,
            varian,
            status
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");

    if (!$stmt_produk) {
        throw new Exception("Gagal menyiapkan produk: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param(
        $stmt_produk,
        "isssdiss",
        $kategori_id,
        $nama_produk,
        $nama_foto,
        $deskripsi,
        $harga,
        $stok,
        $varian,
        $status
    );

    if (!mysqli_stmt_execute($stmt_produk)) {
        $error = mysqli_stmt_error($stmt_produk);
        mysqli_stmt_close($stmt_produk);

        throw new Exception("Produk gagal disimpan: " . $error);
    }

    mysqli_stmt_close($stmt_produk);

    // =================================================
    // SIMPAN TRANSAKSI
    // =================================================

    mysqli_commit($conn);

    // =================================================
    // BERHASIL
    // =================================================

    header(
        "Location: index.php?success=" .
        urlencode("Produk berhasil ditambahkan!")
    );

    exit;

} catch (Throwable $e) {

    // Batalkan seluruh perubahan database
    mysqli_rollback($conn);

    // Hapus foto jika penyimpanan gagal
    if ($nama_foto !== null) {

        $path_foto = "../../uploads/produk/" . $nama_foto;

        if (file_exists($path_foto)) {
            unlink($path_foto);
        }
    }

    header(
        "Location: tambah.php?error=" .
        urlencode($e->getMessage())
    );

    exit;
}

?>
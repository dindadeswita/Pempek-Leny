<?php

session_start();

require_once "../../config/database.php";


// ===============================
// CEK LOGIN
// ===============================

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit;
}


// ===============================
// AMBIL ID
// ===============================

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    header("Location: index.php?error=ID produk tidak valid");
    exit;
}


// ===============================
// AMBIL FOTO
// ===============================

$stmt = mysqli_prepare($conn, "
    SELECT foto
    FROM produk
    WHERE id = ?
");

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$produk = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);


if (!$produk) {
    header("Location: index.php?error=Produk tidak ditemukan");
    exit;
}


// ===============================
// HAPUS DATA DATABASE
// ===============================

$stmt = mysqli_prepare($conn, "
    DELETE FROM produk
    WHERE id = ?
");

mysqli_stmt_bind_param($stmt, "i", $id);


if (mysqli_stmt_execute($stmt)) {

    mysqli_stmt_close($stmt);


    // ===============================
    // HAPUS FOTO
    // ===============================

    if (!empty($produk['foto'])) {

        $file = "../../uploads/produk/" . $produk['foto'];

        if (file_exists($file)) {
            unlink($file);
        }

    }


    header(
        "Location: index.php?success=Produk berhasil dihapus"
    );

    exit;

} else {

    mysqli_stmt_close($stmt);

    header(
        "Location: index.php?error=Produk gagal dihapus"
    );

    exit;
}
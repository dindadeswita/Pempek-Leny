<?php

session_start();

require_once "../../config/database.php";


/* CEK LOGIN */

if (!isset($_SESSION['user'])) {

    header("Location: ../../auth/login.php");

    exit;

}


/* AMBIL ID */

$id_kategori = intval($_GET['id'] ?? 0);



/* VALIDASI */

if ($id_kategori <= 0) {

    echo "
    <script>
        alert('Kategori tidak valid!');
        window.location='index.php';
    </script>
    ";

    exit;

}



/* CEK APAKAH KATEGORI DIPAKAI PRODUK */

$cek = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS jumlah
     FROM produk
     WHERE id_kategori = ?"
);

mysqli_stmt_bind_param(
    $cek,
    "i",
    $id_kategori
);

mysqli_stmt_execute($cek);

$result = mysqli_stmt_get_result($cek);

$data = mysqli_fetch_assoc($result);



/* JIKA MASIH DIPAKAI */

if ($data['jumlah'] > 0) {

    echo "
    <script>
        alert('Kategori tidak dapat dihapus karena masih digunakan oleh produk!');
        window.location='index.php';
    </script>
    ";

    exit;

}



/* HAPUS KATEGORI */

$stmt = mysqli_prepare(
    $conn,
    "DELETE FROM kategori
     WHERE id_kategori = ?"
);

mysqli_stmt_bind_param(
    $stmt,
    "i",
    $id_kategori
);



/* HASIL */

if (mysqli_stmt_execute($stmt)) {

    echo "
    <script>
        alert('Kategori berhasil dihapus!');
        window.location='index.php';
    </script>
    ";

} else {

    echo "
    <script>
        alert('Kategori gagal dihapus!');
        window.location='index.php';
    </script>
    ";

}

?>
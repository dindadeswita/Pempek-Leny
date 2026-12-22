<?php

session_start();

require_once "../../config/database.php";


/* CEK LOGIN */

if (!isset($_SESSION['user'])) {

    header("Location: ../../auth/login.php");

    exit;

}


/* AMBIL DATA */

$nama_kategori = trim($_POST['nama_kategori'] ?? '');

$deskripsi = trim($_POST['deskripsi'] ?? '');



/* VALIDASI */

if ($nama_kategori == '') {

    echo "
    <script>
        alert('Nama kategori wajib diisi!');
        window.location='index.php';
    </script>
    ";

    exit;

}



/* CEK DUPLIKAT */

$cek = mysqli_prepare(
    $conn,
    "SELECT id_kategori
     FROM kategori
     WHERE nama_kategori = ?"
);

mysqli_stmt_bind_param(
    $cek,
    "s",
    $nama_kategori
);

mysqli_stmt_execute($cek);

$result = mysqli_stmt_get_result($cek);


if (mysqli_num_rows($result) > 0) {

    echo "
    <script>
        alert('Kategori tersebut sudah ada!');
        window.location='index.php';
    </script>
    ";

    exit;

}



/* SIMPAN */

$stmt = mysqli_prepare(
    $conn,
    "INSERT INTO kategori
    (
        nama_kategori,
        deskripsi,
        status
    )
    VALUES
    (
        ?,
        ?,
        'aktif'
    )"
);


mysqli_stmt_bind_param(
    $stmt,
    "ss",
    $nama_kategori,
    $deskripsi
);



/* HASIL */

if (mysqli_stmt_execute($stmt)) {

    echo "
    <script>
        alert('Kategori berhasil ditambahkan!');
        window.location='index.php';
    </script>
    ";

} else {

    echo "
    <script>
        alert('Kategori gagal ditambahkan: " . mysqli_error($conn) . "');
        window.location='index.php';
    </script>
    ";

}

?>
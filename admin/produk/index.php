<?php

session_start();

require_once "../../config/database.php";


// =====================================================
// CEK LOGIN
// =====================================================

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit;
}


// =====================================================
// FILTER KATEGORI
// =====================================================

$kategori_filter = trim($_GET['kategori'] ?? '');


// =====================================================
// AMBIL DATA KATEGORI
// =====================================================

$query_kategori = mysqli_query($conn, "
    SELECT
        id,
        nama_kategori,
        deskripsi,
        status
    FROM kategori
    WHERE status = 'aktif'
    ORDER BY nama_kategori ASC
");


// =====================================================
// CEK ERROR QUERY KATEGORI
// =====================================================

if (!$query_kategori) {
    die("Query kategori gagal: " . mysqli_error($conn));
}


// =====================================================
// AMBIL DATA PRODUK
// =====================================================

if ($kategori_filter !== '') {

    // Produk berdasarkan kategori yang dipilih

    $stmt_produk = mysqli_prepare($conn, "
        SELECT
            produk.*,
            kategori.nama_kategori
        FROM produk
        LEFT JOIN kategori
            ON produk.kategori_id = kategori.id
        WHERE kategori.nama_kategori = ?
        ORDER BY produk.id DESC
    ");


    if (!$stmt_produk) {
        die("Query produk gagal: " . mysqli_error($conn));
    }


    mysqli_stmt_bind_param(
        $stmt_produk,
        "s",
        $kategori_filter
    );


    mysqli_stmt_execute($stmt_produk);


    $query_produk = mysqli_stmt_get_result($stmt_produk);


} else {

    // Semua produk

    $query_produk = mysqli_query($conn, "
        SELECT
            produk.*,
            kategori.nama_kategori
        FROM produk
        LEFT JOIN kategori
            ON produk.kategori_id = kategori.id
        ORDER BY produk.id DESC
    ");


    if (!$query_produk) {
        die("Query produk gagal: " . mysqli_error($conn));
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

    <title>Menu & Produk - Pempek Leny</title>


    <!-- =================================================
         GOOGLE FONT
    ================================================== -->

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com"
    >

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Lobster&family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >


    <style>

        /* =================================================
           RESET
        ================================================= */

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }


        /* =================================================
           BODY
        ================================================= */

        body {
            font-family: 'Poppins', sans-serif;
            background: #f7f3ef;
            color: #3f291c;
        }


        /* =================================================
           SIDEBAR
        ================================================= */

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 240px;
            height: 100vh;
            background: #6f3003;
            color: white;
            padding: 25px 17px;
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


        /* =================================================
           LOGOUT
        ================================================= */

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


        .logout a:hover {
            background: rgba(255,255,255,.1);
        }


        /* =================================================
           MAIN
        ================================================= */

        .main {
            margin-left: 240px;
            padding: 30px;
            min-height: 100vh;
        }


        /* =================================================
           TOPBAR
        ================================================= */

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            gap: 20px;
        }


        .topbar h2 {
            font-size: 24px;
            color: #3f291c;
        }


        .topbar p {
            color: #8c7b70;
            font-size: 11px;
            margin-top: 4px;
        }


        /* =================================================
           BUTTON
        ================================================= */

        .btn {
            display: inline-block;
            padding: 10px 16px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 11px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            font-family: 'Poppins', sans-serif;
        }


        .btn-primary {
            background: #8B3E05;
            color: white;
        }


        .btn-primary:hover {
            background: #6f3003;
        }


        .btn-edit {
            background: #f4e1d1;
            color: #8B3E05;
        }


        .btn-edit:hover {
            background: #ecd2be;
        }


        .btn-delete {
            background: #f8dddd;
            color: #a32929;
        }


        .btn-delete:hover {
            background: #f2caca;
        }


        /* =================================================
           ALERT
        ================================================= */

        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 11px;
        }


        .alert-success {
            background: #e7f5e9;
            color: #287438;
        }


        .alert-error {
            background: #fbe4e4;
            color: #a32929;
        }


        /* =================================================
           KATEGORI SECTION
        ================================================= */

        .category-section {
            margin-bottom: 28px;
        }


        .category-title {
            font-size: 16px;
            font-weight: 600;
            color: #542b12;
            margin-bottom: 13px;
        }


        .category-list {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }


        .category-btn {
            display: inline-block;
            padding: 9px 18px;
            border-radius: 22px;
            border: 1px solid #dccabc;
            background: white;
            color: #6f3003;
            text-decoration: none;
            font-size: 11px;
            font-weight: 500;
            transition: .2s;
        }


        .category-btn:hover {
            background: #f3e3d7;
            border-color: #8B3E05;
        }


        .category-btn.active {
            background: #8B3E05;
            border-color: #8B3E05;
            color: white;
        }


        /* =================================================
           PAGE HEADER
        ================================================= */

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
        }


        .page-header h3 {
            font-size: 17px;
            color: #542b12;
        }


        .current-category {
            margin-top: 4px;
            font-size: 10px;
            color: #8c7b70;
        }


        .current-category strong {
            color: #8B3E05;
        }


        /* =================================================
           PRODUCT GRID
        ================================================= */

        .product-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
        }


        /* =================================================
           PRODUCT CARD
        ================================================= */

        .product-card {
            background: white;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 4px 18px rgba(0,0,0,.05);
            transition: .2s;
        }


        .product-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 7px 22px rgba(0,0,0,.08);
        }


        /* =================================================
           PRODUCT IMAGE
        ================================================= */

        .product-image {
            width: 100%;
            height: 180px;
            background: #eee5de;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }


        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }


        .no-image {
            color: #9b8c82;
            font-size: 11px;
        }


        /* =================================================
           PRODUCT CONTENT
        ================================================= */

        .product-content {
            padding: 16px;
        }


        .category {
            font-size: 9px;
            color: #9b8c82;
            margin-bottom: 5px;
        }


        .product-name {
            font-size: 14px;
            font-weight: 600;
            color: #542b12;
            margin-bottom: 6px;
        }


        .description {
            font-size: 10px;
            color: #8c7b70;
            line-height: 1.6;
            min-height: 48px;
            margin-bottom: 10px;
        }


        .price {
            font-size: 14px;
            font-weight: 700;
            color: #8B3E05;
            margin-bottom: 10px;
        }


        /* =================================================
           PRODUCT INFO
        ================================================= */

        .product-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 13px;
        }


        .stock {
            font-size: 10px;
            color: #6d625b;
        }


        .stock strong {
            color: #542b12;
        }


        /* =================================================
           STATUS
        ================================================= */

        .status {
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 8px;
        }


        .status-available {
            background: #e7f5e9;
            color: #287438;
        }


        .status-unavailable {
            background: #fbe4e4;
            color: #a32929;
        }


        /* =================================================
           PRODUCT ACTION
        ================================================= */

        .product-actions {
            display: flex;
            gap: 7px;
        }


        .product-actions .btn {
            flex: 1;
            text-align: center;
            padding: 8px 5px;
            font-size: 9px;
        }


        /* =================================================
           EMPTY
        ================================================= */

        .empty {
            background: white;
            padding: 55px 30px;
            text-align: center;
            border-radius: 13px;
            color: #9b8c82;
            font-size: 12px;
        }


        .empty strong {
            color: #8B3E05;
        }


        /* =================================================
           RESPONSIVE
        ================================================= */

        @media(max-width: 1200px) {

            .product-grid {
                grid-template-columns: repeat(3, 1fr);
            }

        }


        @media(max-width: 900px) {

            .sidebar {
                width: 200px;
            }

            .main {
                margin-left: 200px;
            }

            .product-grid {
                grid-template-columns: repeat(2, 1fr);
            }

        }


        @media(max-width: 650px) {

            .sidebar {
                display: none;
            }

            .main {
                margin-left: 0;
                padding: 20px;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .product-grid {
                grid-template-columns: 1fr;
            }

            .category-list {
                gap: 7px;
            }

        }

    </style>

</head>


<body>


<!-- =====================================================
     SIDEBAR
====================================================== -->

<aside class="sidebar">


    <div class="logo">

        <h1>Pempek Leny</h1>

        <p>ADMINISTRATOR</p>

    </div>


    <div class="menu-title">
        Menu Utama
    </div>


    <nav class="menu">


        <a href="../dashboard.php">

            <span class="icon">⌂</span>

            Dashboard

        </a>


        <a
            href="index.php"
            class="active"
        >

            <span class="icon">▣</span>

            Menu & Produk

        </a>


        <a href="../pesanan.php">

            <span class="icon">🛒</span>

            Pesanan

        </a>


        <a href="../kasir.php">

            <span class="icon">▤</span>

            Kasir / POS

        </a>


        <a href="../promo.php">

            <span class="icon">🏷</span>

            Promo

        </a>


        <a href="../inventory.php">

            <span class="icon">📦</span>

            Inventory

        </a>


    </nav>


    <div class="menu-title">
        Keuangan & Laporan
    </div>


    <nav class="menu">


        <a href="../keuangan.php">

            <span class="icon">Rp</span>

            Keuangan

        </a>


        <a href="../laporan.php">

            <span class="icon">▥</span>

            Laporan

        </a>


    </nav>


    <div class="menu-title">
        Sistem
    </div>


    <nav class="menu">


        <a href="../pengaturan.php">

            <span class="icon">⚙</span>

            Pengaturan

        </a>


    </nav>


    <div class="logout">


        <a href="../../auth/logout.php">

            ↪ Logout

        </a>


    </div>


</aside>


<!-- =====================================================
     MAIN
====================================================== -->

<main class="main">


    <!-- =================================================
         TOPBAR
    ================================================== -->

    <div class="topbar">


        <div>

            <h2>
                Menu & Produk
            </h2>

            <p>
                Kelola menu, harga, stok, kategori, dan foto produk.
            </p>

        </div>


        <a
            href="tambah.php"
            class="btn btn-primary"
        >
            + Tambah Produk
        </a>


    </div>


    <!-- =================================================
         PESAN BERHASIL
    ================================================== -->

    <?php if (isset($_GET['success'])): ?>

        <div class="alert alert-success">

            <?= htmlspecialchars($_GET['success']); ?>

        </div>

    <?php endif; ?>


    <!-- =================================================
         PESAN ERROR
    ================================================== -->

    <?php if (isset($_GET['error'])): ?>

        <div class="alert alert-error">

            <?= htmlspecialchars($_GET['error']); ?>

        </div>

    <?php endif; ?>


    <!-- =================================================
         KATEGORI
    ================================================== -->

    <div class="category-section">


        <div class="category-title">
            Kategori Produk
        </div>


        <div class="category-list">


            <!-- SEMUA -->

            <a
                href="index.php"
                class="category-btn <?= $kategori_filter === '' ? 'active' : ''; ?>"
            >
                Semua
            </a>


            <!-- KATEGORI DARI DATABASE -->

            <?php if (mysqli_num_rows($query_kategori) > 0): ?>


                <?php while ($kategori = mysqli_fetch_assoc($query_kategori)): ?>


                    <?php

                    $nama_kategori = $kategori['nama_kategori'];

                    $is_active =
                        strcasecmp(
                            $kategori_filter,
                            $nama_kategori
                        ) === 0;

                    ?>


                    <a
                        href="index.php?kategori=<?= urlencode($nama_kategori); ?>"
                        class="category-btn <?= $is_active ? 'active' : ''; ?>"
                    >

                        <?= htmlspecialchars($nama_kategori); ?>

                    </a>


                <?php endwhile; ?>


            <?php endif; ?>


        </div>


    </div>


    <!-- =================================================
         HEADER DAFTAR PRODUK
    ================================================== -->

    <div class="page-header">


        <div>


            <h3>
                Daftar Produk
            </h3>


            <?php if ($kategori_filter !== ''): ?>

                <div class="current-category">

                    Menampilkan kategori:

                    <strong>
                        <?= htmlspecialchars($kategori_filter); ?>
                    </strong>

                </div>

            <?php endif; ?>


        </div>


    </div>


    <!-- =================================================
         DAFTAR PRODUK
    ================================================== -->

    <?php if (mysqli_num_rows($query_produk) > 0): ?>


        <div class="product-grid">


            <?php while ($produk = mysqli_fetch_assoc($query_produk)): ?>


                <div class="product-card">


                    <!-- FOTO PRODUK -->

                    <div class="product-image">


                        <?php if (!empty($produk['foto'])): ?>


                            <img
                                src="../../uploads/produk/<?= htmlspecialchars($produk['foto']); ?>"
                                alt="<?= htmlspecialchars($produk['nama_produk']); ?>"
                            >


                        <?php else: ?>


                            <div class="no-image">

                                Tidak ada foto

                            </div>


                        <?php endif; ?>


                    </div>


                    <!-- INFORMASI PRODUK -->

                    <div class="product-content">


                        <!-- KATEGORI -->

                        <div class="category">

                            <?= htmlspecialchars(
                                $produk['nama_kategori'] ?? 'Tanpa kategori'
                            ); ?>

                        </div>


                        <!-- NAMA -->

                        <div class="product-name">

                            <?= htmlspecialchars(
                                $produk['nama_produk']
                            ); ?>

                        </div>


                        <!-- DESKRIPSI -->

                        <div class="description">

                            <?= !empty($produk['deskripsi'])
                                ? htmlspecialchars($produk['deskripsi'])
                                : '-';
                            ?>

                        </div>


                        <!-- HARGA -->

                        <div class="price">

                            Rp <?= number_format(
                                (float) $produk['harga'],
                                0,
                                ',',
                                '.'
                            ); ?>

                        </div>


                        <!-- STOK DAN STATUS -->

                        <div class="product-info">


                            <div class="stock">

                                Stok:

                                <strong>
                                    <?= (int) $produk['stok']; ?>
                                </strong>

                            </div>


                            <?php if ($produk['status'] === 'tersedia'): ?>


                                <span class="status status-available">

                                    Tersedia

                                </span>


                            <?php else: ?>


                                <span class="status status-unavailable">

                                    Tidak tersedia

                                </span>


                            <?php endif; ?>


                        </div>


                        <!-- TOMBOL -->

                        <div class="product-actions">


                            <a
                                href="edit.php?id=<?= (int) $produk['id']; ?>"
                                class="btn btn-edit"
                            >
                                Edit
                            </a>


                            <a
                                href="hapus.php?id=<?= (int) $produk['id']; ?>"
                                class="btn btn-delete"
                                onclick="return confirm('Yakin ingin menghapus produk ini?');"
                            >
                                Hapus
                            </a>


                        </div>


                    </div>


                </div>


            <?php endwhile; ?>


        </div>


    <?php else: ?>


        <!-- =================================================
             JIKA BELUM ADA PRODUK
        ================================================== -->

        <div class="empty">


            <?php if ($kategori_filter !== ''): ?>


                Belum ada produk dalam kategori

                <strong>
                    <?= htmlspecialchars($kategori_filter); ?>
                </strong>.


                <br><br>


                Silakan tambahkan produk ke kategori tersebut.


            <?php else: ?>


                Belum ada produk.


                <br><br>


                Silakan tambahkan produk pertama kamu.


            <?php endif; ?>


        </div>


    <?php endif; ?>


</main>


</body>

</html>
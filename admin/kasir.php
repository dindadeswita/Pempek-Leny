
<?php
session_start();
require_once "../config/database.php";

// =====================================================
// CEK LOGIN
// =====================================================
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

// =====================================================
// AMBIL PRODUK
// =====================================================
$query_produk = mysqli_query($conn, "
    SELECT id, nama_produk, foto, deskripsi, harga, stok, varian, status
    FROM produk
    WHERE status = 'tersedia'
    ORDER BY nama_produk ASC
");

if (!$query_produk) {
    die("Gagal mengambil data produk: " . mysqli_error($conn));
}

// =====================================================
// MENENTUKAN KATEGORI OTOMATIS
// =====================================================
function tentukanKategori($nama, $varian)
{
    $teks = strtolower(trim((string)$nama . ' ' . (string)$varian));

    if (
        strpos($teks, 'minuman') !== false ||
        strpos($teks, 'air mineral') !== false ||
        strpos($teks, 'aqua') !== false ||
        strpos($teks, 'es teh') !== false ||
        strpos($teks, 'teh') !== false ||
        strpos($teks, 'es jeruk') !== false ||
        strpos($teks, 'jeruk') !== false ||
        strpos($teks, 'kopi') !== false
    ) {
        return 'minuman';
    }

    if (
        strpos($teks, 'makanan berkuah') !== false ||
        strpos($teks, 'berkuah') !== false ||
        strpos($teks, 'model') !== false ||
        strpos($teks, 'tekwan') !== false ||
        strpos($teks, 'sop') !== false ||
        strpos($teks, 'kuah') !== false
    ) {
        return 'makanan_berkuah';
    }

    if (
        strpos($teks, 'paket pempek') !== false ||
        strpos($teks, 'paket') !== false ||
        strpos($teks, 'package') !== false ||
        strpos($teks, 'packages') !== false
    ) {
        return 'paket_pempek';
    }

    if (
        strpos($teks, 'pempek') !== false ||
        strpos($teks, 'lenjer') !== false ||
        strpos($teks, 'kapal selam') !== false ||
        strpos($teks, 'adaan') !== false ||
        strpos($teks, 'kulit') !== false
    ) {
        return 'pempek';
    }

    return 'lainnya';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Kasir / POS - Pempek Leny</title>

    <link
        href="https://fonts.googleapis.com/css2?family=Lobster&family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <style>
        /* =====================================================
           RESET DAN DASAR
        ===================================================== */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --sidebar-width: 240px;
            --cokelat: #8B3E05;
            --cokelat-gelap: #6f3003;
            --cokelat-teks: #542b12;
            --latar: #f7f3ef;
            --garis: #eaded5;
            --teks-redup: #8c7b70;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: var(--latar);
            color: #3f291c;
            min-height: 100vh;
        }

        button,
        input,
        select {
            font: inherit;
        }

        /* =====================================================
           SIDEBAR
           UKURAN SAMA PERSIS DENGAN DASHBOARD
        ===================================================== */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 240px;
            height: 100vh;
            background: #6f3003;
            color: white;
            padding: 25px 17px;
            z-index: 1000;
            overflow-y: auto;
            overflow-x: hidden;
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

        .menu {
            width: 100%;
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
            font-weight: 400;
            line-height: normal;
        }

        .menu a:hover,
        .menu a.active {
            background: rgba(255,255,255,.15);
        }

        .icon {
            display: inline-block;
            width: 20px;
            min-width: 20px;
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
            font-weight: 400;
        }

        .logout a:hover {
            background: rgba(255,255,255,.12);
        }

        /* =====================================================
           KONTEN UTAMA
           MENGIKUTI DASHBOARD: MARGIN 240PX, PADDING 30PX
        ===================================================== */
        .main {
            margin-left: 240px;
            width: calc(100% - 240px);
            min-height: 100vh;
            padding: 30px;
        }

        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        /* Ukuran judul sama dengan Dashboard */
        .topbar h2 {
            font-size: 24px;
            font-weight: 700;
            color: #3f291c;
            line-height: normal;
        }

        .topbar p {
            color: #8c7b70;
            font-size: 11px;
            margin-top: 4px;
        }

        .history-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 17px;
            background: var(--cokelat);
            color: white;
            border-radius: 9px;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
            transition: background .2s ease;
        }

        .history-btn:hover {
            background: var(--cokelat-gelap);
        }

        /* =====================================================
           LAYOUT KASIR
        ===================================================== */
        .pos-container {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 380px;
            gap: 22px;
            align-items: start;
        }

        .product-section,
        .cart-section {
            min-width: 0;
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 18px rgba(0,0,0,.045);
        }

        .section-title {
            font-size: 19px;
            font-weight: 600;
            color: var(--cokelat-teks);
            margin-bottom: 20px;
        }

        /* =====================================================
           KATEGORI
        ===================================================== */
        .category-wrapper {
            width: 100%;
            margin-bottom: 22px;
        }

        .category-title {
            font-size: 13px;
            font-weight: 600;
            color: var(--cokelat-teks);
            margin-bottom: 12px;
        }

        .category-buttons {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 8px;
            width: 100%;
        }

        .category-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-width: 0;
            min-height: 42px;
            padding: 8px 5px;
            border: 1px solid #dfcec1;
            background: white;
            color: var(--cokelat);
            border-radius: 24px;
            font-size: 10px;
            font-weight: 600;
            line-height: 1.3;
            text-align: center;
            cursor: pointer;
            overflow-wrap: anywhere;
            transition: .2s;
        }

        .category-btn:hover {
            background: #f7eee8;
        }

        .category-btn.active {
            background: var(--cokelat);
            color: white;
            border-color: var(--cokelat);
        }

        /* =====================================================
           GRID PRODUK
        ===================================================== */
        .product-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 15px;
            align-items: stretch;
        }

        .product-card {
            display: flex;
            flex-direction: column;
            min-width: 0;
            height: 100%;
            border: 1px solid var(--garis);
            border-radius: 13px;
            overflow: hidden;
            background: white;
            transition: box-shadow .2s ease, transform .2s ease;
        }

        .product-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,.07);
        }

        .product-card.hidden {
            display: none;
        }

        .product-image {
            width: 100%;
            height: 150px;
            flex-shrink: 0;
            background: #f2eae4;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        .product-image img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .no-image {
            color: #9b8c82;
            font-size: 11px;
            text-align: center;
            padding: 10px;
        }

        .product-content {
            display: flex;
            flex-direction: column;
            flex: 1;
            padding: 13px;
        }

        .product-name {
            min-height: 38px;
            color: var(--cokelat-teks);
            font-size: 12px;
            font-weight: 600;
            line-height: 1.55;
            overflow-wrap: anywhere;
        }

        .product-price {
            color: var(--cokelat);
            font-size: 13px;
            font-weight: 700;
            margin-top: 7px;
        }

        .product-stock {
            color: var(--teks-redup);
            font-size: 10px;
            margin-top: 5px;
        }

        .product-quantity {
            margin-top: auto;
            padding-top: 12px;
        }

        .quantity-buttons {
            display: grid;
            grid-template-columns: 34px minmax(20px, 1fr) 34px;
            align-items: center;
            justify-items: center;
            gap: 8px;
            border-top: 1px solid var(--garis);
            padding-top: 12px;
        }

        .quantity-btn {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border: none;
            border-radius: 9px;
            font-size: 18px;
            font-weight: 600;
            cursor: pointer;
            transition: .2s;
        }

        .quantity-minus {
            background: #f1eae5;
            color: var(--cokelat-teks);
        }

        .quantity-minus:hover:not(:disabled) {
            background: #e3d5cb;
        }

        .quantity-plus {
            background: var(--cokelat);
            color: white;
        }

        .quantity-plus:hover:not(:disabled) {
            background: var(--cokelat-gelap);
        }

        .quantity-btn:disabled {
            opacity: .45;
            cursor: not-allowed;
        }

        .quantity-number {
            min-width: 20px;
            color: var(--cokelat-teks);
            font-size: 12px;
            font-weight: 600;
            text-align: center;
        }

        .empty-products {
            grid-column: 1 / -1;
            padding: 35px 15px;
            text-align: center;
            color: var(--teks-redup);
            font-size: 12px;
            line-height: 1.8;
        }

        /* =====================================================
           KERANJANG
        ===================================================== */
        .cart-section {
            position: sticky;
            top: 20px;
        }

        .cart-title {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            margin-bottom: 18px;
        }

        .cart-title h3 {
            color: var(--cokelat-teks);
            font-size: 18px;
            font-weight: 600;
        }

        .cart-count {
            flex-shrink: 0;
            background: var(--cokelat);
            color: white;
            padding: 7px 11px;
            border-radius: 20px;
            font-size: 10px;
            font-weight: 600;
        }

        .cart-items {
            max-height: 310px;
            overflow-y: auto;
            margin-bottom: 15px;
        }

        .empty-cart {
            padding: 30px 10px;
            color: #9b8c82;
            font-size: 12px;
            text-align: center;
            line-height: 1.8;
        }

        .cart-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 0;
            border-bottom: 1px solid #eee5de;
        }

        .cart-item-image {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 55px;
            height: 55px;
            flex-shrink: 0;
            border-radius: 8px;
            object-fit: cover;
            background: #f1eae5;
        }

        .cart-item-info {
            flex: 1;
            min-width: 0;
        }

        .cart-item-name {
            color: var(--cokelat-teks);
            font-size: 11px;
            font-weight: 600;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .cart-item-price,
        .cart-quantity {
            color: var(--teks-redup);
            font-size: 10px;
            margin-top: 4px;
        }

        .cart-item-subtotal {
            color: var(--cokelat);
            font-size: 11px;
            font-weight: 700;
            text-align: right;
            white-space: nowrap;
        }

        /* =====================================================
           TOTAL
        ===================================================== */
        .total-box {
            border-top: 1px solid var(--garis);
            padding-top: 17px;
            margin-top: 10px;
            margin-bottom: 20px;
        }

        .total-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .total-label {
            color: var(--teks-redup);
            font-size: 13px;
        }

        .total-price {
            color: var(--cokelat);
            font-size: 23px;
            font-weight: 700;
            white-space: nowrap;
        }

        /* =====================================================
           FORM CHECKOUT
        ===================================================== */
        .customer-form {
            margin-top: 5px;
        }

        .form-group {
            margin-bottom: 15px;
        }

        .form-group label {
            display: block;
            color: var(--cokelat-teks);
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 7px;
        }

        .form-group input,
        .form-group select {
            display: block;
            width: 100%;
            min-height: 44px;
            padding: 11px 12px;
            border: 1px solid #ddd2ca;
            border-radius: 8px;
            background: white;
            color: #3f291c;
            font-size: 12px;
            outline: none;
        }

        .form-group input:focus,
        .form-group select:focus {
            border-color: var(--cokelat);
        }

        #mejaGroup {
            display: none;
        }

        .checkout-btn {
            width: 100%;
            min-height: 48px;
            padding: 12px;
            margin-top: 3px;
            border: none;
            border-radius: 9px;
            background: var(--cokelat);
            color: white;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: .2s;
        }

        .checkout-btn:hover:not(:disabled) {
            background: var(--cokelat-gelap);
        }

        .checkout-btn:disabled {
            background: #b9aaa0;
            cursor: not-allowed;
        }

        /* =====================================================
           RESPONSIVE
           SIDEBAR TETAP 240PX SEPERTI DASHBOARD
        ===================================================== */
        @media (max-width: 1350px) {
            .main {
                padding: 24px;
            }

            .pos-container {
                grid-template-columns: minmax(0, 1fr) 340px;
                gap: 18px;
            }

            .product-section,
            .cart-section {
                padding: 20px;
            }

            .product-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 12px;
            }

            .category-buttons {
                gap: 6px;
            }

            .category-btn {
                font-size: 9px;
                padding-left: 3px;
                padding-right: 3px;
            }
        }

        @media (max-width: 1100px) {
            .main {
                padding: 20px;
            }

            .pos-container {
                grid-template-columns: minmax(0, 1fr);
            }

            .cart-section {
                position: static;
            }

            .product-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .category-btn {
                font-size: 10px;
            }
        }

        @media (max-width: 760px) {
            .main {
                padding: 18px;
            }

            .topbar h2 {
                font-size: 24px;
            }

            .product-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .category-buttons {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .category-btn {
                font-size: 10px;
            }
        }

        @media (max-width: 560px) {
            .main {
                padding: 15px;
            }

            .topbar {
                align-items: flex-start;
            }

            .topbar h2 {
                font-size: 24px;
            }

            .topbar p {
                font-size: 11px;
            }

            .history-btn {
                padding: 10px 12px;
                font-size: 11px;
            }

            .product-section,
            .cart-section {
                padding: 16px;
            }

            .product-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .product-image {
                height: 125px;
            }

            .product-content {
                padding: 10px;
            }

            .category-buttons {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .category-btn {
                min-height: 40px;
            }

            .cart-title h3 {
                font-size: 16px;
            }
        }
    </style>
</head>

<body>

<!-- =====================================================
     SIDEBAR
===================================================== -->
<aside class="sidebar">

    <div class="logo">
        <h1>Pempek Leny</h1>
        <p>ADMINISTRATOR</p>
    </div>

    <div class="menu-title">Menu Utama</div>

    <nav class="menu">
        <a href="dashboard.php">
            <span class="icon">⌂</span>
            <span>Dashboard</span>
        </a>

        <a href="produk/index.php">
            <span class="icon">▣</span>
            <span>Menu &amp; Produk</span>
        </a>

        <a href="pesanan.php">
            <span class="icon">🛒</span>
            <span>Pesanan</span>
        </a>

        <a href="kasir.php" class="active">
            <span class="icon">▤</span>
            <span>Kasir / POS</span>
        </a>

        <a href="promo.php">
            <span class="icon">🏷</span>
            <span>Promo</span>
        </a>

        <a href="inventory.php">
            <span class="icon">📦</span>
            <span>Inventory</span>
        </a>
    </nav>

    <div class="menu-title">Keuangan &amp; Laporan</div>

    <nav class="menu">
        <a href="keuangan.php">
            <span class="icon">Rp</span>
            <span>Keuangan</span>
        </a>

        <a href="laporan.php">
            <span class="icon">▥</span>
            <span>Laporan</span>
        </a>
    </nav>

    <div class="menu-title">Sistem</div>

    <nav class="menu">
        <a href="pengaturan.php">
            <span class="icon">⚙</span>
            <span>Pengaturan</span>
        </a>
    </nav>

    <div class="logout">
        <a href="../auth/logout.php">↪ Logout</a>
    </div>

</aside>

<!-- =====================================================
     KONTEN UTAMA
===================================================== -->
<main class="main">

    <div class="topbar">
        <div>
            <h2>Kasir / POS</h2>
            <p>Kelola transaksi pelanggan langsung di outlet.</p>
        </div>

        <a href="riwayat_pesanan.php" class="history-btn">
            ↻ Riwayat Pesanan
        </a>
    </div>

    <div class="pos-container">

        <!-- PILIH PRODUK -->
        <section class="product-section">

            <div class="section-title">Pilih Menu</div>

            <div class="category-wrapper">
                <div class="category-title">Kategori Produk</div>

                <div class="category-buttons">
                    <button
                        type="button"
                        class="category-btn active"
                        data-category="semua"
                        onclick="filterKategori('semua', this)"
                    >Semua</button>

                    <button
                        type="button"
                        class="category-btn"
                        data-category="makanan_berkuah"
                        onclick="filterKategori('makanan_berkuah', this)"
                    >Makanan Berkuah</button>

                    <button
                        type="button"
                        class="category-btn"
                        data-category="minuman"
                        onclick="filterKategori('minuman', this)"
                    >Minuman</button>

                    <button
                        type="button"
                        class="category-btn"
                        data-category="paket_pempek"
                        onclick="filterKategori('paket_pempek', this)"
                    >Paket Pempek</button>

                    <button
                        type="button"
                        class="category-btn"
                        data-category="pempek"
                        onclick="filterKategori('pempek', this)"
                    >Pempek</button>
                </div>
            </div>

            <div class="product-grid" id="productGrid">

                <?php if (mysqli_num_rows($query_produk) > 0): ?>

                    <?php while ($produk = mysqli_fetch_assoc($query_produk)): ?>

                        <?php
                        $id_produk = (int)$produk['id'];
                        $nama_produk = $produk['nama_produk'];
                        $harga_produk = (float)$produk['harga'];
                        $stok_produk = (int)$produk['stok'];
                        $foto_produk = $produk['foto'] ?? '';
                        $varian_produk = $produk['varian'] ?? '';

                        $kategori_produk = tentukanKategori(
                            $nama_produk,
                            $varian_produk
                        );

                        $nama_aman = htmlspecialchars(
                            $nama_produk,
                            ENT_QUOTES,
                            'UTF-8'
                        );

                        $foto_aman = htmlspecialchars(
                            $foto_produk,
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        ?>

                        <div
                            class="product-card"
                            data-id="<?= $id_produk; ?>"
                            data-nama="<?= $nama_aman; ?>"
                            data-harga="<?= $harga_produk; ?>"
                            data-stok="<?= $stok_produk; ?>"
                            data-foto="<?= $foto_aman; ?>"
                            data-category="<?= htmlspecialchars($kategori_produk, ENT_QUOTES, 'UTF-8'); ?>"
                        >

                            <div class="product-image">
                                <?php if (!empty($foto_produk)): ?>
                                    <img
                                        src="../uploads/produk/<?= $foto_aman; ?>"
                                        alt="<?= $nama_aman; ?>"
                                        loading="lazy"
                                    >
                                <?php else: ?>
                                    <div class="no-image">Tidak ada foto</div>
                                <?php endif; ?>
                            </div>

                            <div class="product-content">

                                <div class="product-name">
                                    <?= $nama_aman; ?>
                                </div>

                                <div class="product-price">
                                    Rp <?= number_format($harga_produk, 0, ',', '.'); ?>
                                </div>

                                <div class="product-stock">
                                    Stok: <?= $stok_produk; ?>
                                </div>

                                <div class="product-quantity">
                                    <div class="quantity-buttons">

                                        <button
                                            type="button"
                                            class="quantity-btn quantity-minus"
                                            onclick="kurangiProduk(<?= $id_produk; ?>)"
                                            disabled
                                            aria-label="Kurangi jumlah"
                                        >−</button>

                                        <span
                                            class="quantity-number"
                                            id="quantity<?= $id_produk; ?>"
                                        >0</span>

                                        <button
                                            type="button"
                                            class="quantity-btn quantity-plus"
                                            onclick="tambahProduk(<?= $id_produk; ?>)"
                                            <?= $stok_produk <= 0 ? 'disabled' : ''; ?>
                                            aria-label="Tambah jumlah"
                                        >+</button>

                                    </div>
                                </div>

                            </div>
                        </div>

                    <?php endwhile; ?>

                <?php else: ?>

                    <div class="empty-products">
                        Belum ada produk yang tersedia.<br>
                        Tambahkan produk melalui halaman Menu &amp; Produk.
                    </div>

                <?php endif; ?>

            </div>
        </section>

        <!-- KERANJANG PESANAN -->
        <section class="cart-section">

            <div class="cart-title">
                <h3>🛒 Keranjang Pesanan</h3>
                <span class="cart-count" id="cartCount">0 item</span>
            </div>

            <div class="cart-items" id="cartItems">
                <div class="empty-cart">
                    Belum ada menu yang dipilih.<br>
                    Gunakan tombol + pada menu.
                </div>
            </div>

            <div class="total-box">
                <div class="total-row">
                    <span class="total-label">Total</span>
                    <span class="total-price" id="totalPrice">Rp 0</span>
                </div>
            </div>

            <form
                action="proses_kasir.php"
                method="POST"
                id="checkoutForm"
                class="customer-form"
            >

                <input type="hidden" name="cart" id="cartData">

                <div class="form-group">
                    <label for="namaPelanggan">Nama Pelanggan</label>
                    <input
                        type="text"
                        name="nama_pelanggan"
                        id="namaPelanggan"
                        placeholder="Contoh: Zahra"
                    >
                </div>

                <div class="form-group">
                    <label for="tipePesanan">Jenis Pesanan</label>
                    <select name="tipe_pesanan" id="tipePesanan" required>
                        <option value="take_away">Take Away</option>
                        <option value="dine_in">Dine In</option>
                    </select>
                </div>

                <div class="form-group" id="mejaGroup">
                    <label for="nomorMeja">Nomor Meja</label>
                    <select name="nomor_meja" id="nomorMeja">
                        <option value="">-- Pilih Nomor Meja --</option>

                        <?php for ($i = 1; $i <= 20; $i++): ?>
                            <option value="<?= $i; ?>">Meja <?= $i; ?></option>
                        <?php endfor; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="metodePembayaran">Sistem Pembayaran</label>
                    <select
                        name="metode_pembayaran"
                        id="metodePembayaran"
                        required
                    >
                        <option value="tunai">Tunai</option>
                        <option value="qris">QRIS</option>
                    </select>
                </div>

                <button
                    type="submit"
                    class="checkout-btn"
                    id="checkoutBtn"
                    disabled
                >
                    Checkout &amp; Cetak Struk
                </button>

            </form>
        </section>

    </div>
</main>

<script>
    // =====================================================
    // DATA KERANJANG
    // =====================================================
    let cart = [];

    // =====================================================
    // FILTER KATEGORI
    // =====================================================
    function filterKategori(kategori, tombol) {
        document.querySelectorAll('.category-btn').forEach(function(btn) {
            btn.classList.remove('active');
        });

        if (tombol) {
            tombol.classList.add('active');
        }

        const semuaProduk = document.querySelectorAll('.product-card');
        let jumlahTerlihat = 0;

        semuaProduk.forEach(function(card) {
            const kategoriProduk = String(
                card.dataset.category || ''
            ).toLowerCase();

            const cocok =
                kategori === 'semua' ||
                kategoriProduk === kategori;

            card.classList.toggle('hidden', !cocok);

            if (cocok) {
                jumlahTerlihat++;
            }
        });

        const grid = document.getElementById('productGrid');
        const pesanLama = document.getElementById('emptyCategoryMessage');

        if (pesanLama) {
            pesanLama.remove();
        }

        if (jumlahTerlihat === 0 && semuaProduk.length > 0) {
            const pesan = document.createElement('div');
            pesan.id = 'emptyCategoryMessage';
            pesan.className = 'empty-products';
            pesan.textContent = 'Belum ada produk dalam kategori ini.';
            grid.appendChild(pesan);
        }
    }

    // =====================================================
    // FORMAT RUPIAH
    // =====================================================
    function formatRupiah(angka) {
        return 'Rp ' + Number(angka).toLocaleString('id-ID');
    }

    // =====================================================
    // AMBIL DATA PRODUK
    // =====================================================
    function ambilDataProduk(id) {
        const card = document.querySelector(
            '.product-card[data-id="' + id + '"]'
        );

        if (!card) {
            return null;
        }

        return {
            id: Number(card.dataset.id),
            nama: card.dataset.nama,
            harga: Number(card.dataset.harga),
            stok: Number(card.dataset.stok),
            foto: card.dataset.foto
        };
    }

    // =====================================================
    // TAMBAH PRODUK KE KERANJANG
    // =====================================================
    function tambahProduk(id) {
        const produk = ambilDataProduk(id);

        if (!produk) {
            alert('Data produk tidak ditemukan.');
            return;
        }

        if (produk.stok <= 0) {
            alert('Stok produk habis.');
            return;
        }

        const item = cart.find(function(item) {
            return Number(item.id) === Number(id);
        });

        if (item) {
            if (item.qty >= produk.stok) {
                alert('Jumlah melebihi stok yang tersedia.');
                return;
            }

            item.qty++;
        } else {
            cart.push({
                id: produk.id,
                nama: produk.nama,
                harga: produk.harga,
                stok: produk.stok,
                foto: produk.foto,
                qty: 1
            });
        }

        renderCart();
    }

    // =====================================================
    // KURANGI PRODUK
    // =====================================================
    function kurangiProduk(id) {
        const item = cart.find(function(item) {
            return Number(item.id) === Number(id);
        });

        if (!item) {
            return;
        }

        item.qty--;

        if (item.qty <= 0) {
            cart = cart.filter(function(item) {
                return Number(item.id) !== Number(id);
            });
        }

        renderCart();
    }

    // =====================================================
    // PERBARUI ANGKA PADA KARTU PRODUK
    // =====================================================
    function updateQuantityCards() {
        document.querySelectorAll('.product-card').forEach(function(card) {
            const id = Number(card.dataset.id);

            const item = cart.find(function(item) {
                return Number(item.id) === id;
            });

            const jumlah = item ? item.qty : 0;
            const stok = Number(card.dataset.stok);

            const quantityElement = card.querySelector('.quantity-number');
            const minusButton = card.querySelector('.quantity-minus');
            const plusButton = card.querySelector('.quantity-plus');

            if (quantityElement) {
                quantityElement.textContent = jumlah;
            }

            if (minusButton) {
                minusButton.disabled = jumlah === 0;
            }

            if (plusButton) {
                plusButton.disabled = stok <= 0 || jumlah >= stok;
            }
        });
    }

    // =====================================================
    // TAMPILKAN KERANJANG
    // =====================================================
    function renderCart() {
        const cartItems = document.getElementById('cartItems');
        const cartCount = document.getElementById('cartCount');
        const totalPrice = document.getElementById('totalPrice');
        const cartData = document.getElementById('cartData');
        const checkoutBtn = document.getElementById('checkoutBtn');

        let total = 0;
        let jumlahItem = 0;

        updateQuantityCards();

        if (cart.length === 0) {
            cartItems.innerHTML = `
                <div class="empty-cart">
                    Belum ada menu yang dipilih.<br>
                    Gunakan tombol + pada menu.
                </div>
            `;

            cartCount.textContent = '0 item';
            totalPrice.textContent = 'Rp 0';
            cartData.value = '';
            checkoutBtn.disabled = true;
            return;
        }

        let html = '';

        cart.forEach(function(item) {
            const subtotal = item.harga * item.qty;

            total += subtotal;
            jumlahItem += item.qty;

            let gambar = '';

            if (item.foto) {
                const img = document.createElement('img');
                img.className = 'cart-item-image';
                img.src = '../uploads/produk/' + item.foto;
                img.alt = item.nama;

                gambar = img.outerHTML;
            } else {
                gambar = '<div class="cart-item-image"></div>';
            }

            const namaAman = document.createElement('span');
            namaAman.textContent = item.nama;

            html += `
                <div class="cart-item">
                    ${gambar}

                    <div class="cart-item-info">
                        <div class="cart-item-name">
                            ${namaAman.innerHTML}
                        </div>

                        <div class="cart-item-price">
                            ${formatRupiah(item.harga)}
                        </div>

                        <div class="cart-quantity">
                            Jumlah: ${item.qty}
                        </div>
                    </div>

                    <div class="cart-item-subtotal">
                        ${formatRupiah(subtotal)}
                    </div>
                </div>
            `;
        });

        cartItems.innerHTML = html;
        cartCount.textContent = jumlahItem + ' item';
        totalPrice.textContent = formatRupiah(total);
        cartData.value = JSON.stringify(cart);
        checkoutBtn.disabled = false;
    }

    // =====================================================
    // DINE IN / TAKE AWAY
    // =====================================================
    document.getElementById('tipePesanan').addEventListener(
        'change',
        function() {
            const mejaGroup = document.getElementById('mejaGroup');
            const nomorMeja = document.getElementById('nomorMeja');

            if (this.value === 'dine_in') {
                mejaGroup.style.display = 'block';
                nomorMeja.required = true;
            } else {
                mejaGroup.style.display = 'none';
                nomorMeja.required = false;
                nomorMeja.value = '';
            }
        }
    );

    // =====================================================
    // VALIDASI CHECKOUT
    // =====================================================
    document.getElementById('checkoutForm').addEventListener(
        'submit',
        function(e) {
            if (cart.length === 0) {
                e.preventDefault();
                alert('Silakan pilih menu terlebih dahulu.');
                return;
            }

            const tipe = document.getElementById('tipePesanan').value;

            if (tipe === 'dine_in') {
                const meja = document.getElementById('nomorMeja').value;

                if (meja === '') {
                    e.preventDefault();
                    alert('Silakan pilih nomor meja.');
                    return;
                }
            }

            document.getElementById('cartData').value = JSON.stringify(cart);
            document.getElementById('checkoutBtn').disabled = true;
        }
    );

    // =====================================================
    // TAMPILAN AWAL
    // =====================================================
    renderCart();

    filterKategori(
        'semua',
        document.querySelector('.category-btn[data-category="semua"]')
    );
</script>

</body>
</html>

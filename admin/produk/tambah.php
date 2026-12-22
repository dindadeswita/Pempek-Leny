<?php
session_start();
require_once "../../config/database.php";

// Cek login
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit;
}

// Ambil kategori aktif dari database
$query_kategori = mysqli_query($conn, "
    SELECT nama_kategori
    FROM kategori
    WHERE status = 'aktif'
    ORDER BY nama_kategori ASC
");

if (!$query_kategori) {
    die("Gagal mengambil kategori: " . mysqli_error($conn));
}

$kategori_list = [];
while ($row = mysqli_fetch_assoc($query_kategori)) {
    $kategori_list[] = $row['nama_kategori'];
}

$error = $_GET['error'] ?? '';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Produk - Pempek Leny</title>

    <link href="https://fonts.googleapis.com/css2?family=Lobster&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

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

        .main {
            margin-left: 240px;
            padding: 30px;
            min-height: 100vh;
        }

        .topbar {
            margin-bottom: 25px;
        }

        .topbar h2 {
            font-size: 24px;
        }

        .topbar p {
            color: #8c7b70;
            font-size: 11px;
            margin-top: 4px;
        }

        .form-container {
            max-width: 1020px;
            background: white;
            border-radius: 14px;
            padding: 30px;
            box-shadow: 0 4px 18px rgba(0,0,0,.05);
        }

        .form-group {
            margin-bottom: 18px;
        }

        label {
            display: block;
            font-size: 11px;
            font-weight: 600;
            margin-bottom: 7px;
            color: #542b12;
        }

        input,
        textarea,
        select {
            width: 100%;
            padding: 11px 12px;
            border: 1px solid #ddd2ca;
            border-radius: 8px;
            font-family: 'Poppins', sans-serif;
            font-size: 11px;
            outline: none;
        }

        input:focus,
        textarea:focus,
        select:focus {
            border-color: #8B3E05;
        }

        textarea {
            min-height: 100px;
            resize: vertical;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .category-info {
            font-size: 10px;
            color: #8c7b70;
            margin-top: 7px;
            line-height: 1.6;
        }

        .image-box {
            border: 2px dashed #d8c9bf;
            border-radius: 10px;
            padding: 25px;
            text-align: center;
            background: #faf8f6;
        }

        .image-box p {
            font-size: 10px;
            color: #8c7b70;
            margin-bottom: 10px;
        }

        .image-box input {
            background: white;
        }

        .actions {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        .btn {
            padding: 11px 18px;
            border-radius: 8px;
            border: none;
            text-decoration: none;
            font-family: 'Poppins', sans-serif;
            font-size: 11px;
            font-weight: 600;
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
            background: #eee5de;
            color: #542b12;
        }

        .alert-error {
            background: #fbe4e4;
            color: #a32929;
            padding: 12px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 11px;
        }

        @media(max-width:800px) {
            .sidebar {
                display: none;
            }

            .main {
                margin-left: 0;
                padding: 20px;
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .form-container {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<aside class="sidebar">

    <div class="logo">
        <h1>Pempek Leny</h1>
        <p>ADMINISTRATOR</p>
    </div>

    <div class="menu-title">Menu Utama</div>

    <nav class="menu">
        <a href="../dashboard.php">
            <span class="icon">⌂</span>
            Dashboard
        </a>

        <a href="index.php" class="active">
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

    <div class="menu-title">Keuangan & Laporan</div>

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

    <div class="menu-title">Sistem</div>

    <nav class="menu">
        <a href="../pengaturan.php">
            <span class="icon">⚙</span>
            Pengaturan
        </a>
    </nav>

    <div class="logout">
        <a href="../../auth/logout.php">↪ Logout</a>
    </div>

</aside>

<main class="main">

    <div class="topbar">
        <h2>Tambah Produk</h2>
        <p>Tambahkan menu baru ke Pempek Leny.</p>
    </div>

    <div class="form-container">

        <?php if ($error !== ''): ?>
            <div class="alert-error">
                <?= htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form action="simpan.php" method="POST" enctype="multipart/form-data">

            <div class="form-group">
                <label>Nama Produk</label>

                <input
                    type="text"
                    name="nama_produk"
                    placeholder="Contoh: Pempek Kapal Selam"
                    maxlength="150"
                    required
                >
            </div>

            <div class="form-row">

                <div class="form-group">
                    <label>Kategori Produk</label>

                    <input
                        type="text"
                        name="nama_kategori"
                        list="daftar_kategori"
                        placeholder="Pilih atau ketik kategori baru..."
                        maxlength="100"
                        autocomplete="off"
                        required
                    >

                    <datalist id="daftar_kategori">
                        <?php foreach ($kategori_list as $nama): ?>
                            <option value="<?= htmlspecialchars($nama); ?>">
                        <?php endforeach; ?>
                    </datalist>

                    <div class="category-info">
                        Pilih kategori yang tersedia atau ketik nama kategori baru.
                        Kategori baru akan otomatis disimpan ke database.
                    </div>
                </div>

                <div class="form-group">
                    <label>Harga</label>

                    <input
                        type="number"
                        name="harga"
                        min="0"
                        step="1"
                        placeholder="Contoh: 15000"
                        required
                    >
                </div>

            </div>

            <div class="form-row">

                <div class="form-group">
                    <label>Stok</label>

                    <input
                        type="number"
                        name="stok"
                        min="0"
                        value="0"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Status</label>

                    <select name="status" required>
                        <option value="tersedia">Tersedia</option>
                        <option value="tidak tersedia">Tidak tersedia</option>
                    </select>
                </div>

            </div>

            <div class="form-group">
                <label>Deskripsi Produk</label>

                <textarea
                    name="deskripsi"
                    placeholder="Contoh: Pempek ikan tenggiri dengan isian telur."
                ></textarea>
            </div>

            <div class="form-group">
                <label>Foto Produk</label>

                <div class="image-box">
                    <p>Pilih foto produk langsung dari komputer.</p>

                    <input
                        type="file"
                        name="foto"
                        accept="image/jpeg,image/png,image/webp"
                    >
                </div>
            </div>

            <div class="actions">

                <button type="submit" class="btn btn-primary">
                    Simpan Produk
                </button>

                <a href="index.php" class="btn btn-secondary">
                    Batal
                </a>

            </div>

        </form>

    </div>

</main>

</body>
</html>
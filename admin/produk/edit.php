
<?php
session_start();
require_once "../../config/database.php";

// CEK LOGIN
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit;
}

// CEK ID PRODUK
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: index.php?error=" . urlencode("ID produk tidak valid"));
    exit;
}

// AMBIL DATA PRODUK
$stmt = mysqli_prepare($conn, "SELECT * FROM produk WHERE id = ? LIMIT 1");

if (!$stmt) {
    die("Gagal menyiapkan query produk: " . mysqli_error($conn));
}

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$produk = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$produk) {
    header("Location: index.php?error=" . urlencode("Produk tidak ditemukan"));
    exit;
}

// AMBIL KATEGORI
$query_kategori = mysqli_query(
    $conn,
    "SELECT * FROM kategori
     WHERE status = 'aktif'
     ORDER BY nama_kategori ASC"
);

if (!$query_kategori) {
    die("Gagal mengambil kategori: " . mysqli_error($conn));
}

$error = $_GET['error'] ?? '';

// NORMALISASI STATUS AGAR PILIHAN SESUAI DATA DATABASE
$status_produk = strtolower(trim((string) ($produk['status'] ?? '')));

// Mendukung data lama yang mungkin menggunakan variasi penulisan.
if ($status_produk === 'tidak tersedia') {
    $status_produk = 'tidak tersedia';
} elseif ($status_produk === 'tersedia') {
    $status_produk = 'tersedia';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Produk - Pempek Leny</title>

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
            overflow-y: auto;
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
            background: rgba(255, 255, 255, .15);
        }

        .icon {
            width: 20px;
            text-align: center;
        }

        .logout {
            margin-top: 30px;
        }

        .logout a {
            display: block;
            text-align: center;
            border: 1px solid rgba(255, 255, 255, .3);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            padding: 10px;
            font-size: 11px;
        }

        .main {
            margin-left: 240px;
            padding: 30px;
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
            max-width: 850px;
            background: white;
            border-radius: 14px;
            padding: 25px;
            box-shadow: 0 4px 18px rgba(0, 0, 0, .05);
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
            background: white;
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

        .current-image {
            margin-bottom: 12px;
        }

        .current-image img {
            width: 180px;
            height: 130px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid #ddd2ca;
        }

        .no-image {
            color: #9b8c82;
            font-size: 10px;
        }

        .image-box {
            border: 2px dashed #d8c9bf;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            background: #faf8f6;
        }

        .image-box p {
            font-size: 10px;
            color: #8c7b70;
            margin-bottom: 10px;
        }

        .actions {
            display: flex;
            gap: 10px;
            margin-top: 25px;
        }

        .btn {
            display: inline-block;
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

        .alert {
            padding: 12px;
            margin-bottom: 18px;
            border-radius: 8px;
            background: #fff0ed;
            color: #a22b1c;
            font-size: 12px;
        }

        @media (max-width: 800px) {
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
        <a href="../dashboard.php"><span class="icon">⌂</span>Dashboard</a>
        <a href="index.php" class="active"><span class="icon">▣</span>Menu &amp; Produk</a>
        <a href="../pesanan.php"><span class="icon">🛒</span>Pesanan</a>
        <a href="../kasir.php"><span class="icon">▤</span>Kasir / POS</a>
        <a href="../promo.php"><span class="icon">🏷</span>Promo</a>
        <a href="../inventory.php"><span class="icon">📦</span>Inventory</a>
    </nav>

    <div class="menu-title">Keuangan &amp; Laporan</div>
    <nav class="menu">
        <a href="../keuangan.php"><span class="icon">Rp</span>Keuangan</a>
        <a href="../laporan.php"><span class="icon">▥</span>Laporan</a>
    </nav>

    <div class="menu-title">Sistem</div>
    <nav class="menu">
        <a href="../pengaturan.php"><span class="icon">⚙</span>Pengaturan</a>
    </nav>

    <div class="logout">
        <a href="../../auth/logout.php">↪ Logout</a>
    </div>
</aside>

<main class="main">
    <div class="topbar">
        <h2>Edit Produk</h2>
        <p>Ubah informasi produk Pempek Leny, termasuk harga dan stok.</p>
    </div>

    <div class="form-container">

        <?php if ($error !== ''): ?>
            <div class="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        <?php endif; ?>

        <form action="update.php" method="POST" enctype="multipart/form-data">

            <input type="hidden" name="id" value="<?= (int) $produk['id']; ?>">

            <div class="form-group">
                <label for="nama_produk">Nama Produk</label>
                <input
                    type="text"
                    id="nama_produk"
                    name="nama_produk"
                    value="<?= htmlspecialchars($produk['nama_produk'], ENT_QUOTES, 'UTF-8'); ?>"
                    required
                >
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="kategori_id">Kategori</label>
                    <select id="kategori_id" name="kategori_id" required>
                        <option value="">-- Pilih Kategori --</option>

                        <?php while ($kategori = mysqli_fetch_assoc($query_kategori)): ?>
                            <option
                                value="<?= (int) $kategori['id']; ?>"
                                <?= ((int) $kategori['id'] === (int) $produk['kategori_id']) ? 'selected' : ''; ?>
                            >
                                <?= htmlspecialchars($kategori['nama_kategori'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="harga">Harga</label>
                    <input
                        type="number"
                        id="harga"
                        name="harga"
                        min="0"
                        step="0.01"
                        value="<?= htmlspecialchars((string) $produk['harga'], ENT_QUOTES, 'UTF-8'); ?>"
                        required
                    >
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="stok">Stok Produk</label>
                    <input
                        type="number"
                        id="stok"
                        name="stok"
                        min="0"
                        step="1"
                        value="<?= (int) $produk['stok']; ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="status">Status Ketersediaan</label>
                    <select id="status" name="status" required>
                        <option
                            value="tersedia"
                            <?= $status_produk === 'tersedia' ? 'selected' : ''; ?>
                        >
                            Tersedia
                        </option>

                        <option
                            value="tidak tersedia"
                            <?= $status_produk === 'tidak tersedia' ? 'selected' : ''; ?>
                        >
                            Tidak tersedia
                        </option>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="varian">Varian</label>
                <input
                    type="text"
                    id="varian"
                    name="varian"
                    value="<?= htmlspecialchars($produk['varian'] ?? '', ENT_QUOTES, 'UTF-8'); ?>"
                    placeholder="Contoh: Kecil, Sedang, Besar"
                >
            </div>

            <div class="form-group">
                <label for="deskripsi">Deskripsi Produk</label>
                <textarea
                    id="deskripsi"
                    name="deskripsi"
                    placeholder="Deskripsi produk"
                ><?= htmlspecialchars($produk['deskripsi'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
            </div>

            <div class="form-group">
                <label>Foto Produk Saat Ini</label>
                <div class="current-image">
                    <?php if (!empty($produk['foto'])): ?>
                        <img
                            src="../../uploads/produk/<?= rawurlencode(basename($produk['foto'])); ?>"
                            alt="<?= htmlspecialchars($produk['nama_produk'], ENT_QUOTES, 'UTF-8'); ?>"
                        >
                    <?php else: ?>
                        <div class="no-image">Produk belum memiliki foto.</div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-group">
                <label for="foto">Ganti Foto Produk</label>
                <div class="image-box">
                    <p>Kosongkan jika tidak ingin mengganti foto.</p>
                    <input
                        type="file"
                        id="foto"
                        name="foto"
                        accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    >
                </div>
            </div>

            <div class="actions">
                <button type="submit" class="btn btn-primary">
                    Simpan Perubahan
                </button>

                <a href="index.php" class="btn btn-secondary">Batal</a>
            </div>

        </form>
    </div>
</main>

</body>
</html>

<?php
require_once '_init.php';

if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
    header('Location: ../auth/login.php');
    exit;
}

$pageTitle = 'Beranda';
$active = 'home';

$cats = $conn->query("
    SELECT id, nama_kategori
    FROM kategori
    WHERE status = 'aktif'
    ORDER BY nama_kategori
");

$products = $conn->query("
    SELECT p.*, k.nama_kategori
    FROM produk p
    JOIN kategori k ON k.id = p.kategori_id
    WHERE p.status = 'tersedia'
      AND p.stok > 0
      AND k.status = 'aktif'
    ORDER BY p.created_at DESC
    LIMIT 8
");

$promo = $conn->query("
    SELECT *
    FROM promo
    WHERE status = 'aktif'
      AND CURDATE() BETWEEN tanggal_mulai AND tanggal_selesai
    ORDER BY id DESC
");

require '_header.php';
?>

<section class="hero">
    <div>
        <span>SELAMAT DATANG, <?= h($_SESSION['nama'] ?? 'Pelanggan') ?>!</span>
        <h1>Pempek lezat, dibuat dengan hati.</h1>
        <p>
            Nikmati pempek khas Palembang dengan cuko yang menggugah selera.
            Pilih menu favoritmu dan pesan dengan mudah.
        </p>
        <a class="btn light" href="menu.php">Lihat Menu</a>
    </div>

    <div class="hero-art">🍽️</div>
</section>

<?php if ($promo && $promo->num_rows): ?>
    <div class="section-head">
        <h2>Promo Spesial</h2>
    </div>

    <div class="category-row">
        <?php while ($pr = $promo->fetch_assoc()): ?>
            <div class="category">
                <b><?= h($pr['nama_promo']) ?></b>

                <p><?= h($pr['deskripsi']) ?></p>

                <span class="price"><?= h($pr['kode_promo']) ?></span>

                <div class="muted">
                    Min. belanja <?= rp($pr['minimal_pembelian']) ?>
                </div>
            </div>
        <?php endwhile; ?>
    </div>
<?php endif; ?>

<div class="section-head">
    <h2>Kategori Menu</h2>
    <a href="menu.php">Lihat semua →</a>
</div>

<div class="category-row">
    <?php if ($cats): ?>
        <?php while ($c = $cats->fetch_assoc()): ?>
            <a
                class="category"
                href="menu.php?kategori=<?= (int) $c['id'] ?>"
            ><?= h($c['nama_kategori']) ?></a>
        <?php endwhile; ?>
    <?php endif; ?>
</div>

<div class="section-head">
    <h2>Menu Pilihan</h2>
    <a href="menu.php">Lihat semua →</a>
</div>

<div class="grid">
    <?php if ($products && $products->num_rows): ?>

        <?php while ($p = $products->fetch_assoc()): ?>
            <article class="product">
                <?php $img = product_image($p['foto']); ?>

                <a href="detail.php?id=<?= (int) $p['id'] ?>">
                    <?php if ($img): ?>
                        <img
                            src="<?= h($img) ?>"
                            alt="<?= h($p['nama_produk']) ?>"
                            onerror="this.style.display='none'"
                        >
                    <?php else: ?>
                        <div style="height:175px;display:grid;place-items:center;font-size:50px">
                            🍽️
                        </div>
                    <?php endif; ?>
                </a>

                <div class="product-body">
                    <h3><?= h($p['nama_produk']) ?></h3>

                    <p>
                        <?= h(mb_strimwidth($p['deskripsi'] ?? '', 0, 80, '…')) ?>
                    </p>

                    <span class="price"><?= rp($p['harga']) ?></span>

                    <div class="product-bottom">
                        <span class="stock">
                            Stok <?= (int) $p['stok'] ?>
                        </span>

                        <a class="btn" href="detail.php?id=<?= (int) $p['id'] ?>">
                            Pilih
                        </a>
                    </div>
                </div>
            </article>
        <?php endwhile; ?>

    <?php else: ?>
        <p>Belum ada produk tersedia. Silakan cek kembali nanti.</p>
    <?php endif; ?>
</div>

<?php require '_footer.php'; ?>
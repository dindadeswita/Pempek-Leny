<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

$nama = $_SESSION['nama'] ?? 'Admin';

function queryDashboard($conn, $sql)
{
    $result = mysqli_query($conn, $sql);
    if (!$result) {
        error_log("Query dashboard gagal: " . mysqli_error($conn));
        return false;
    }
    return $result;
}

function getDashboardValue($conn, $sql, $field, $default = 0)
{
    $result = queryDashboard($conn, $sql);
    if (!$result) return $default;

    $row = mysqli_fetch_assoc($result);
    return $row[$field] ?? $default;
}

function formatRupiah($angka)
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function hDashboard($nilai)
{
    return htmlspecialchars((string)$nilai, ENT_QUOTES, 'UTF-8');
}

// ======================================
// TOTAL PENJUALAN ONLINE DAN POS
// ======================================
$total_penjualan_online = getDashboardValue($conn, "
    SELECT COALESCE(SUM(total), 0) AS total
    FROM pesanan
    WHERE status_pembayaran = 'dibayar'
      AND status_pesanan <> 'dibatalkan'
", 'total');

$total_penjualan_pos = getDashboardValue($conn, "
    SELECT COALESCE(SUM(total), 0) AS total
    FROM transaksi
    WHERE status_pembayaran = 'sudah_bayar'
", 'total');

$total_penjualan = (float)$total_penjualan_online
                 + (float)$total_penjualan_pos;

$total_pemasukan = $total_penjualan;

// ======================================
// JUMLAH PESANAN
// ======================================
$jumlah_pesanan_online = getDashboardValue($conn, "
    SELECT COUNT(*) AS jumlah
    FROM pesanan
    WHERE status_pesanan <> 'dibatalkan'
", 'jumlah');

$jumlah_pesanan_pos = getDashboardValue($conn, "
    SELECT COUNT(*) AS jumlah
    FROM transaksi
", 'jumlah');

$jumlah_pesanan = (int)$jumlah_pesanan_online
                + (int)$jumlah_pesanan_pos;

// ======================================
// JUMLAH PRODUK DAN STOK MENIPIS
// ======================================
$jumlah_produk = getDashboardValue(
    $conn,
    "SELECT COUNT(*) AS jumlah FROM produk",
    'jumlah'
);

$stok_menipis = getDashboardValue($conn, "
    SELECT COUNT(*) AS jumlah
    FROM inventory
    WHERE stok <= stok_minimum
", 'jumlah');

// ======================================
// PENGELUARAN BULAN INI
// PENTING: tabel keuangan menggunakan
// kolom tipe dan jumlah, bukan jenis/nominal.
// ======================================
$tanggal_awal_bulan = date('Y-m-01');
$tanggal_hari_ini = date('Y-m-d');

$stmt = mysqli_prepare($conn, "
    SELECT COALESCE(SUM(jumlah), 0) AS total
    FROM keuangan
    WHERE LOWER(TRIM(tipe)) = 'pengeluaran'
      AND tanggal BETWEEN ? AND ?
");

$total_pengeluaran = 0;

if ($stmt) {
    mysqli_stmt_bind_param(
        $stmt,
        "ss",
        $tanggal_awal_bulan,
        $tanggal_hari_ini
    );

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);

    $total_pengeluaran = (float)($row['total'] ?? 0);
    mysqli_stmt_close($stmt);
}

// ======================================
// PESANAN TERBARU ONLINE DAN POS
// ======================================
$query_terbaru = queryDashboard($conn, "
    SELECT *
    FROM (
        SELECT
            nomor_pesanan,
            sumber_pesanan,
            tipe_pesanan,
            nomor_meja,
            status_pesanan,
            total,
            created_at
        FROM pesanan

        UNION ALL

        SELECT
            nomor_pesanan,
            'pos' AS sumber_pesanan,
            tipe_pesanan,
            nomor_meja,
            CASE
                WHEN status_pembayaran = 'sudah_bayar'
                    THEN 'selesai'
                ELSE 'menunggu_pembayaran'
            END AS status_pesanan,
            total,
            created_at
        FROM transaksi
    ) AS gabungan_pesanan
    ORDER BY created_at DESC
    LIMIT 5
");

// ======================================
// PRODUK TERLARIS ONLINE DAN POS
// ======================================
$query_terlaris = queryDashboard($conn, "
    SELECT
        data_produk.nama_produk,
        SUM(data_produk.jumlah) AS jumlah_terjual
    FROM (
        SELECT
            dp.produk_id AS id_produk,
            dp.nama_produk,
            dp.jumlah
        FROM detail_pesanan dp
        INNER JOIN pesanan p ON dp.pesanan_id = p.id
        WHERE p.status_pesanan <> 'dibatalkan'

        UNION ALL

        SELECT
            td.id_produk,
            td.nama_produk,
            td.jumlah
        FROM transaksi_detail td
        INNER JOIN transaksi t
            ON td.id_transaksi = t.id_transaksi
        WHERE t.status_pembayaran = 'sudah_bayar'
    ) AS data_produk
    GROUP BY data_produk.id_produk, data_produk.nama_produk
    ORDER BY jumlah_terjual DESC
    LIMIT 5
");

// ======================================
// GRAFIK PENJUALAN 7 HARI TERAKHIR
// ======================================
$data_penjualan_harian = [];

$query_grafik_penjualan = queryDashboard($conn, "
    SELECT tanggal, SUM(total) AS total
    FROM (
        SELECT DATE(created_at) AS tanggal, total
        FROM pesanan
        WHERE status_pembayaran = 'dibayar'
          AND status_pesanan <> 'dibatalkan'

        UNION ALL

        SELECT DATE(created_at) AS tanggal, total
        FROM transaksi
        WHERE status_pembayaran = 'sudah_bayar'
    ) AS penjualan_gabungan
    WHERE tanggal BETWEEN DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                      AND CURDATE()
    GROUP BY tanggal
    ORDER BY tanggal
");

if ($query_grafik_penjualan) {
    while ($row = mysqli_fetch_assoc($query_grafik_penjualan)) {
        $data_penjualan_harian[$row['tanggal']] = (float)$row['total'];
    }
}

// ======================================
// GRAFIK ARUS KAS 7 HARI TERAKHIR
// Pemasukan: transaksi dan pesanan online
// Pengeluaran: tabel keuangan (tipe, jumlah)
// ======================================
$data_arus_kas = [];

$periode_grafik = new DatePeriod(
    new DateTime(date('Y-m-d', strtotime('-6 days'))),
    new DateInterval('P1D'),
    (new DateTime(date('Y-m-d')))->modify('+1 day')
);

foreach ($periode_grafik as $hari) {
    $tanggal = $hari->format('Y-m-d');

    $data_arus_kas[$tanggal] = [
        'pemasukan' => 0,
        'pengeluaran' => 0
    ];
}

// Pemasukan online
$query = queryDashboard($conn, "
    SELECT DATE(created_at) AS tanggal, SUM(total) AS total
    FROM pesanan
    WHERE status_pembayaran = 'dibayar'
      AND status_pesanan <> 'dibatalkan'
      AND DATE(created_at) BETWEEN DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                               AND CURDATE()
    GROUP BY DATE(created_at)
");

if ($query) {
    while ($row = mysqli_fetch_assoc($query)) {
        $tanggal = $row['tanggal'];
        if (isset($data_arus_kas[$tanggal])) {
            $data_arus_kas[$tanggal]['pemasukan'] += (float)$row['total'];
        }
    }
}

// Pemasukan POS
$query = queryDashboard($conn, "
    SELECT DATE(created_at) AS tanggal, SUM(total) AS total
    FROM transaksi
    WHERE status_pembayaran = 'sudah_bayar'
      AND DATE(created_at) BETWEEN DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                               AND CURDATE()
    GROUP BY DATE(created_at)
");

if ($query) {
    while ($row = mysqli_fetch_assoc($query)) {
        $tanggal = $row['tanggal'];
        if (isset($data_arus_kas[$tanggal])) {
            $data_arus_kas[$tanggal]['pemasukan'] += (float)$row['total'];
        }
    }
}

// Pengeluaran dari tabel keuangan
$query = mysqli_prepare($conn, "
    SELECT DATE(tanggal) AS tanggal, SUM(jumlah) AS total
    FROM keuangan
    WHERE LOWER(TRIM(tipe)) = 'pengeluaran'
      AND tanggal BETWEEN DATE_SUB(CURDATE(), INTERVAL 6 DAY)
                      AND CURDATE()
    GROUP BY DATE(tanggal)
");

if ($query) {
    mysqli_stmt_execute($query);
    $result = mysqli_stmt_get_result($query);

    while ($row = mysqli_fetch_assoc($result)) {
        $tanggal = $row['tanggal'];
        if (isset($data_arus_kas[$tanggal])) {
            $data_arus_kas[$tanggal]['pengeluaran'] = (float)$row['total'];
        }
    }

    mysqli_stmt_close($query);
}

// Siapkan data grafik
$labels_penjualan = [];
$data_grafik_penjualan = [];

$labels_kas = [];
$data_pemasukan_grafik = [];
$data_pengeluaran_grafik = [];

foreach ($periode_grafik as $hari) {
    $tanggal = $hari->format('Y-m-d');
    $label = $hari->format('d M');

    $labels_penjualan[] = $label;
    $data_grafik_penjualan[] =
        (float)($data_penjualan_harian[$tanggal] ?? 0);

    $labels_kas[] = $label;
    $data_pemasukan_grafik[] =
        (float)($data_arus_kas[$tanggal]['pemasukan'] ?? 0);
    $data_pengeluaran_grafik[] =
        (float)($data_arus_kas[$tanggal]['pengeluaran'] ?? 0);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Pempek Leny</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Lobster&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:'Poppins',sans-serif;background:#f7f3ef;color:#3f291c}
        .sidebar{position:fixed;width:240px;height:100vh;background:#6f3003;color:white;padding:25px 17px}
        .logo{text-align:center;margin-bottom:35px}
        .logo h1{font-family:'Lobster',cursive;font-size:32px;font-weight:400}
        .logo p{font-size:9px;letter-spacing:1px;opacity:.7}
        .menu-title{font-size:9px;text-transform:uppercase;opacity:.55;margin:20px 12px 8px}
        .menu a{display:flex;align-items:center;gap:12px;color:white;text-decoration:none;padding:11px 13px;border-radius:8px;font-size:12px;margin-bottom:4px}
        .menu a:hover,.menu a.active{background:rgba(255,255,255,.15)}
        .icon{width:20px;text-align:center}
        .logout{position:absolute;bottom:22px;left:17px;right:17px}
        .logout a{display:block;text-align:center;border:1px solid rgba(255,255,255,.3);color:white;text-decoration:none;border-radius:8px;padding:10px;font-size:11px}
        .main{margin-left:240px;padding:30px}
        .topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:25px;gap:15px}
        .topbar h2{font-size:24px}
        .topbar p{color:#8c7b70;font-size:11px;margin-top:4px}
        .profile{background:white;padding:8px 14px;border-radius:30px;display:flex;align-items:center;gap:10px;box-shadow:0 3px 15px rgba(0,0,0,.05)}
        .avatar{width:34px;height:34px;border-radius:50%;background:#8B3E05;color:white;display:flex;align-items:center;justify-content:center;font-weight:600}
        .profile span{font-size:11px;font-weight:600}
        .cards{display:grid;grid-template-columns:repeat(4,1fr);gap:17px;margin-bottom:20px}
        .card{background:white;padding:20px;border-radius:13px;box-shadow:0 4px 18px rgba(0,0,0,.04)}
        .card-title{color:#8c7b70;font-size:10px}
        .card-value{font-size:22px;font-weight:700;color:#542b12;margin-top:7px}
        .charts{display:grid;grid-template-columns:1.5fr 1fr;gap:20px;margin-bottom:20px}
        .panel{background:white;border-radius:13px;padding:20px;box-shadow:0 4px 18px rgba(0,0,0,.04);min-width:0}
        .panel h3{font-size:15px;color:#542b12;margin-bottom:18px}
        .chart-container{position:relative;width:100%;height:260px}
        .bottom{display:grid;grid-template-columns:1.4fr 1fr;gap:20px}
        .order{display:flex;justify-content:space-between;align-items:center;padding:12px 0;border-bottom:1px solid #eee8e3;gap:10px}
        .order:last-child{border:none}
        .order-id{font-size:11px;font-weight:600}
        .order-info{font-size:10px;color:#8c7b70;margin-top:3px}
        .order-price{color:#8B3E05;font-size:11px;font-weight:600;white-space:nowrap}
        .badge{display:inline-block;padding:3px 7px;background:#f5e5d8;color:#8B3E05;border-radius:20px;font-size:8px;margin-top:4px}
        .best-product{display:flex;justify-content:space-between;padding:13px 0;border-bottom:1px solid #eee8e3}
        .best-product:last-child{border:none}
        .product-name{font-size:11px;font-weight:600}
        .sold{color:#8c7b70;font-size:9px;margin-top:3px}
        .stock-alert{margin-top:20px;padding:13px;background:#fff5e8;border-radius:9px;font-size:10px}
        .empty{font-size:11px;color:#8c7b70;padding:12px 0}
        @media(max-width:1000px){.cards{grid-template-columns:repeat(2,1fr)}.charts,.bottom{grid-template-columns:1fr}}
        @media(max-width:700px){.sidebar{position:relative;width:100%;height:auto}.logout{position:static;margin-top:20px}.main{margin-left:0;padding:18px}.cards{grid-template-columns:1fr 1fr}.topbar{align-items:flex-start;flex-direction:column}}
    </style>
</head>
<body>
<aside class="sidebar">
    <div class="logo"><h1>Pempek Leny</h1><p>ADMINISTRATOR</p></div>

    <div class="menu-title">Menu Utama</div>
    <nav class="menu">
        <a href="dashboard.php" class="active"><span class="icon">⌂</span>Dashboard</a>
        <a href="produk/index.php"><span class="icon">▣</span>Menu & Produk</a>
        <a href="pesanan.php"><span class="icon">🛒</span>Pesanan</a>
        <a href="kasir.php"><span class="icon">▤</span>Kasir / POS</a>
        <a href="promo.php"><span class="icon">🏷</span>Promo</a>
        <a href="inventory.php"><span class="icon">📦</span>Inventory</a>
    </nav>

    <div class="menu-title">Keuangan & Laporan</div>
    <nav class="menu">
        <a href="keuangan.php"><span class="icon">Rp</span>Keuangan</a>
        <a href="laporan.php"><span class="icon">▥</span>Laporan</a>
    </nav>

    <div class="menu-title">Sistem</div>
    <nav class="menu"><a href="pengaturan.php"><span class="icon">⚙</span>Pengaturan</a></nav>

    <div class="logout"><a href="../auth/logout.php">↪ Logout</a></div>
</aside>

<main class="main">
    <div class="topbar">
        <div>
            <h2>Dashboard</h2>
            <p>Selamat datang kembali, <?= hDashboard($nama) ?></p>
        </div>
        <div class="profile">
            <div class="avatar"><?= hDashboard(strtoupper(substr($nama, 0, 1))) ?></div>
            <span><?= hDashboard($nama) ?></span>
        </div>
    </div>

    <div class="cards">
        <div class="card">
            <div class="card-title">Total Penjualan</div>
            <div class="card-value"><?= formatRupiah($total_penjualan) ?></div>
        </div>

        <div class="card">
            <div class="card-title">Jumlah Pesanan</div>
            <div class="card-value"><?= number_format($jumlah_pesanan, 0, ',', '.') ?></div>
        </div>

        <div class="card">
            <div class="card-title">Pemasukan</div>
            <div class="card-value"><?= formatRupiah($total_pemasukan) ?></div>
        </div>

        <div class="card">
            <div class="card-title">Pengeluaran Bulan Ini</div>
            <div class="card-value"><?= formatRupiah($total_pengeluaran) ?></div>
        </div>
    </div>

    <div class="charts">
        <div class="panel">
            <h3>Grafik Penjualan (7 Hari Terakhir)</h3>
            <div class="chart-container"><canvas id="grafikPenjualan"></canvas></div>
        </div>

        <div class="panel">
            <h3>Arus Kas (7 Hari Terakhir)</h3>
            <div class="chart-container"><canvas id="grafikKas"></canvas></div>
        </div>
    </div>

    <div class="bottom">
        <div class="panel">
            <h3>Pesanan Terbaru</h3>

            <?php if ($query_terbaru && mysqli_num_rows($query_terbaru) > 0): ?>
                <?php while ($pesanan = mysqli_fetch_assoc($query_terbaru)): ?>
                    <div class="order">
                        <div>
                            <div class="order-id"><?= hDashboard($pesanan['nomor_pesanan'] ?? '-') ?></div>
                            <div class="order-info">
                                <?= hDashboard(ucfirst($pesanan['sumber_pesanan'] ?? '-')) ?>
                                •
                                <?= hDashboard(ucfirst(str_replace('_', ' ', $pesanan['tipe_pesanan'] ?? '-'))) ?>

                                <?php if (!empty($pesanan['nomor_meja'])): ?>
                                    • Meja <?= hDashboard($pesanan['nomor_meja']) ?>
                                <?php endif; ?>
                            </div>
                            <span class="badge">
                                <?= hDashboard(ucfirst(str_replace('_', ' ', $pesanan['status_pesanan'] ?? '-'))) ?>
                            </span>
                        </div>

                        <div class="order-price"><?= formatRupiah($pesanan['total'] ?? 0) ?></div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="empty">Belum ada data pesanan.</p>
            <?php endif; ?>
        </div>

        <div class="panel">
            <h3>Produk Terlaris</h3>

            <?php if ($query_terlaris && mysqli_num_rows($query_terlaris) > 0): ?>
                <?php while ($produk = mysqli_fetch_assoc($query_terlaris)): ?>
                    <div class="best-product">
                        <div>
                            <div class="product-name"><?= hDashboard($produk['nama_produk'] ?? '-') ?></div>
                            <div class="sold"><?= number_format((int)($produk['jumlah_terjual'] ?? 0), 0, ',', '.') ?> terjual</div>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="empty">Belum ada data produk terjual.</p>
            <?php endif; ?>

            <div class="stock-alert">
                <strong>Perhatian Stok</strong><br>
                <?= number_format((int)$stok_menipis, 0, ',', '.') ?> bahan inventory memiliki stok menipis.
                <br><br>
                <a href="inventory.php" style="color:#8B3E05;text-decoration:none;font-weight:600">Lihat Inventory →</a>
            </div>
        </div>
    </div>
</main>

<script>
if (typeof Chart !== 'undefined') {
    new Chart(document.getElementById('grafikPenjualan'), {
        type: 'line',
        data: {
            labels: <?= json_encode($labels_penjualan) ?>,
            datasets: [{
                label: 'Penjualan',
                data: <?= json_encode($data_grafik_penjualan) ?>,
                borderColor: '#8B3E05',
                backgroundColor: 'rgba(139,62,5,.12)',
                fill: true,
                tension: .3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: value => 'Rp ' + Number(value).toLocaleString('id-ID')
                    }
                }
            }
        }
    });

    new Chart(document.getElementById('grafikKas'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($labels_kas) ?>,
            datasets: [
                {
                    label: 'Pemasukan',
                    data: <?= json_encode($data_pemasukan_grafik) ?>,
                    backgroundColor: '#91c9f7'
                },
                {
                    label: 'Pengeluaran',
                    data: <?= json_encode($data_pengeluaran_grafik) ?>,
                    backgroundColor: '#ff9eb1'
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: value => 'Rp ' + Number(value).toLocaleString('id-ID')
                    }
                }
            }
        }
    });
}
</script>
</body>
</html>
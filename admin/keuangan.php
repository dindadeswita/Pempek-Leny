
<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

$nama = $_SESSION['nama'] ?? 'Admin';
$pesan = '';
$error = '';

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function h($nilai) {
    return htmlspecialchars((string)$nilai, ENT_QUOTES, 'UTF-8');
}

// ========================================
// SIMPAN PENGELUARAN
// ========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_pengeluaran'])) {
    $kategori = trim($_POST['kategori'] ?? '');
    $nominal = (float)($_POST['nominal'] ?? 0);
    $keterangan = trim($_POST['keterangan'] ?? '');
    $tanggal = trim($_POST['tanggal'] ?? date('Y-m-d'));

    $kategori_valid = [
        'Pembelian Bahan Baku',
        'Gaji',
        'Transportasi',
        'Listrik',
        'Air',
        'Operasional',
        'Lainnya'
    ];

    $tanggal_obj = DateTime::createFromFormat('Y-m-d', $tanggal);
    $tanggal_valid = $tanggal_obj &&
        $tanggal_obj->format('Y-m-d') === $tanggal;

    if (!in_array($kategori, $kategori_valid, true)) {
        $error = 'Kategori pengeluaran tidak valid.';
    } elseif ($nominal <= 0) {
        $error = 'Nominal pengeluaran harus lebih dari nol.';
    } elseif (!$tanggal_valid) {
        $error = 'Tanggal pengeluaran tidak valid.';
    } else {
        $tipe = 'pengeluaran';

        $stmt = mysqli_prepare(
            $conn,
            "INSERT INTO keuangan
            (tipe, kategori, jumlah, keterangan, tanggal)
            VALUES (?, ?, ?, ?, ?)"
        );

        if ($stmt) {
            mysqli_stmt_bind_param(
                $stmt,
                "ssdss",
                $tipe,
                $kategori,
                $nominal,
                $keterangan,
                $tanggal
            );

            if (mysqli_stmt_execute($stmt)) {
                mysqli_stmt_close($stmt);
                header("Location: keuangan.php?berhasil=1");
                exit;
            }

            $error = 'Pengeluaran gagal disimpan: ' .
                mysqli_stmt_error($stmt);

            mysqli_stmt_close($stmt);
        } else {
            $error = 'Query penyimpanan gagal: ' .
                mysqli_error($conn);
        }
    }
}

if (isset($_GET['berhasil'])) {
    $pesan = 'Pengeluaran berhasil disimpan.';
}

// ========================================
// FILTER TANGGAL
// ========================================
$tanggal_awal = $_GET['awal'] ?? date('Y-m-01');
$tanggal_akhir = $_GET['akhir'] ?? date('Y-m-d');

$awal_obj = DateTime::createFromFormat('Y-m-d', $tanggal_awal);
$akhir_obj = DateTime::createFromFormat('Y-m-d', $tanggal_akhir);

if (
    !$awal_obj ||
    $awal_obj->format('Y-m-d') !== $tanggal_awal ||
    !$akhir_obj ||
    $akhir_obj->format('Y-m-d') !== $tanggal_akhir ||
    $tanggal_awal > $tanggal_akhir
) {
    $tanggal_awal = date('Y-m-01');
    $tanggal_akhir = date('Y-m-d');
}

// ========================================
// TOTAL PEMASUKAN
// Gabungan penjualan kasir/POS dan online
// yang sudah dibayar.
// ========================================
$total_pemasukan = 0;

$stmt = mysqli_prepare($conn, "
    SELECT COALESCE(SUM(nominal), 0) AS total
    FROM (
        SELECT total AS nominal
        FROM transaksi
        WHERE status_pembayaran = 'sudah_bayar'
          AND DATE(created_at) BETWEEN ? AND ?

        UNION ALL

        SELECT total AS nominal
        FROM pesanan
        WHERE status_pembayaran = 'dibayar'
          AND status_pesanan <> 'dibatalkan'
          AND DATE(created_at) BETWEEN ? AND ?
    ) AS semua_pemasukan
");

if ($stmt) {
    mysqli_stmt_bind_param(
        $stmt,
        "ssss",
        $tanggal_awal,
        $tanggal_akhir,
        $tanggal_awal,
        $tanggal_akhir
    );

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);

    $total_pemasukan = (float)($row['total'] ?? 0);

    mysqli_stmt_close($stmt);
}

// ========================================
// TOTAL PENGELUARAN
// HANYA dari tabel keuangan.
// Tidak menambahkan inventory_transaksi
// agar nominal tidak dihitung dua kali.
// ========================================
$total_pengeluaran = 0;

$stmt = mysqli_prepare($conn, "
    SELECT COALESCE(SUM(jumlah), 0) AS total
    FROM keuangan
    WHERE LOWER(TRIM(tipe)) = 'pengeluaran'
      AND tanggal BETWEEN ? AND ?
");

if ($stmt) {
    mysqli_stmt_bind_param(
        $stmt,
        "ss",
        $tanggal_awal,
        $tanggal_akhir
    );

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);

    $total_pengeluaran = (float)($row['total'] ?? 0);

    mysqli_stmt_close($stmt);
}

// ========================================
// SALDO BERSIH
// ========================================
$saldo_bersih = $total_pemasukan - $total_pengeluaran;

// ========================================
// RIWAYAT KEUANGAN
// Pengeluaran manual, penjualan kasir,
// dan penjualan online.
// ========================================
$riwayat = [];

$stmt = mysqli_prepare($conn, "
    SELECT
        tanggal,
        tipe AS jenis,
        kategori,
        keterangan,
        jumlah AS nominal
    FROM keuangan
    WHERE tanggal BETWEEN ? AND ?

    UNION ALL

    SELECT
        DATE(created_at) AS tanggal,
        'pemasukan' AS jenis,
        'Penjualan Kasir/POS' AS kategori,
        CONCAT(
            'Pesanan ',
            nomor_pesanan,
            ' (',
            COALESCE(metode_pembayaran, '-'),
            ')'
        ) AS keterangan,
        total AS nominal
    FROM transaksi
    WHERE status_pembayaran = 'sudah_bayar'
      AND DATE(created_at) BETWEEN ? AND ?

    UNION ALL

    SELECT
        DATE(created_at) AS tanggal,
        'pemasukan' AS jenis,
        'Penjualan Online' AS kategori,
        CONCAT(
            'Pesanan ',
            nomor_pesanan,
            ' (',
            COALESCE(metode_pembayaran, 'belum dicantumkan'),
            ')'
        ) AS keterangan,
        total AS nominal
    FROM pesanan
    WHERE status_pembayaran = 'dibayar'
      AND status_pesanan <> 'dibatalkan'
      AND DATE(created_at) BETWEEN ? AND ?

    ORDER BY tanggal DESC
");

if ($stmt) {
    mysqli_stmt_bind_param(
        $stmt,
        "ssssss",
        $tanggal_awal,
        $tanggal_akhir,
        $tanggal_awal,
        $tanggal_akhir,
        $tanggal_awal,
        $tanggal_akhir
    );

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $riwayat[] = $row;
    }

    mysqli_stmt_close($stmt);
}

// ========================================
// GRAFIK PENGELUARAN PER KATEGORI
// Sumbernya sama dengan total pengeluaran.
// ========================================
$kategori_labels = [];
$kategori_data = [];

$stmt = mysqli_prepare($conn, "
    SELECT
        kategori,
        SUM(jumlah) AS total
    FROM keuangan
    WHERE LOWER(TRIM(tipe)) = 'pengeluaran'
      AND tanggal BETWEEN ? AND ?
    GROUP BY kategori
    ORDER BY total DESC
");

if ($stmt) {
    mysqli_stmt_bind_param(
        $stmt,
        "ss",
        $tanggal_awal,
        $tanggal_akhir
    );

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result)) {
        $kategori_labels[] = $row['kategori'] ?: 'Lainnya';
        $kategori_data[] = (float)$row['total'];
    }

    mysqli_stmt_close($stmt);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Keuangan - Pempek Leny</title>

    <link href="https://fonts.googleapis.com/css2?family=Lobster&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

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

        /* SIDEBAR TETAP */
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
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            gap: 15px;
        }

        .topbar h2 {
            font-size: 24px;
        }

        .topbar p {
            color: #8c7b70;
            font-size: 11px;
            margin-top: 4px;
        }

        .profile {
            background: white;
            padding: 8px 14px;
            border-radius: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            background: #8B3E05;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }

        .profile span {
            font-size: 11px;
            font-weight: 600;
        }

        .cards {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 17px;
            margin-bottom: 20px;
        }

        .card,
        .panel {
            background: white;
            padding: 22px;
            border-radius: 13px;
            box-shadow: 0 4px 18px rgba(0,0,0,.04);
            min-width: 0;
        }

        .card-title {
            color: #8c7b70;
            font-size: 11px;
        }

        .card-value {
            font-size: 22px;
            font-weight: 700;
            color: #542b12;
            margin-top: 8px;
        }

        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1.15fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        .panel h3 {
            font-size: 15px;
            color: #542b12;
            margin-bottom: 18px;
        }

        label {
            display: block;
            font-size: 11px;
            margin-bottom: 6px;
            color: #6e594a;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #e6dcd3;
            border-radius: 8px;
            font-family: inherit;
            font-size: 12px;
            background: #fff;
        }

        .form-group {
            margin-bottom: 14px;
        }

        .btn {
            border: 0;
            border-radius: 8px;
            background: #7b3908;
            color: white;
            padding: 11px 16px;
            font-family: inherit;
            font-size: 12px;
            cursor: pointer;
        }

        .btn:hover {
            background: #542b12;
        }

        .filter {
            display: flex;
            align-items: end;
            gap: 10px;
            margin-bottom: 18px;
            flex-wrap: wrap;
        }

        .filter .form-group {
            margin: 0;
        }

        .filter input {
            min-width: 140px;
        }

        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }

        th,
        td {
            text-align: left;
            padding: 12px 10px;
            border-bottom: 1px solid #eee8e3;
            white-space: nowrap;
        }

        th {
            color: #8c7b70;
            font-weight: 500;
            background: #fffaf6;
        }

        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 10px;
        }

        .badge-in {
            background: #e4f5e9;
            color: #24753d;
        }

        .badge-out {
            background: #ffebe7;
            color: #b34230;
        }

        .alert {
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-size: 12px;
        }

        .success {
            background: #e4f5e9;
            color: #24753d;
        }

        .error {
            background: #ffebe7;
            color: #b34230;
        }

        .chart-box {
            height: 260px;
            position: relative;
        }

        .muted {
            color: #8c7b70;
            font-size: 11px;
        }

        @media(max-width: 1100px) {
            .cards {
                grid-template-columns: 1fr 1fr;
            }

            .content-grid {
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
        <a href="dashboard.php"><span class="icon">⌂</span>Dashboard</a>
        <a href="produk/index.php"><span class="icon">▣</span>Menu & Produk</a>
        <a href="pesanan.php"><span class="icon">🛒</span>Pesanan</a>
        <a href="kasir.php"><span class="icon">▤</span>Kasir / POS</a>
        <a href="promo.php"><span class="icon">🏷</span>Promo</a>
        <a href="inventory.php"><span class="icon">📦</span>Inventory</a>
    </nav>

    <div class="menu-title">Keuangan & Laporan</div>

    <nav class="menu">
        <a href="keuangan.php" class="active"><span class="icon">Rp</span>Keuangan</a>
        <a href="laporan.php"><span class="icon">▥</span>Laporan</a>
    </nav>

    <div class="menu-title">Sistem</div>

    <nav class="menu">
        <a href="pengaturan.php"><span class="icon">⚙</span>Pengaturan</a>
    </nav>

    <div class="logout">
        <a href="../auth/logout.php">↪ Logout</a>
    </div>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h2>Keuangan</h2>
            <p>Kelola pemasukan dan pengeluaran Pempek Leny.</p>
        </div>

        <div class="profile">
            <div class="avatar">
                <?= h(strtoupper(substr($nama, 0, 1))) ?>
            </div>
            <span><?= h($nama) ?></span>
        </div>
    </div>

    <?php if ($pesan): ?>
        <div class="alert success"><?= h($pesan) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error"><?= h($error) ?></div>
    <?php endif; ?>

    <form class="filter" method="get">
        <div class="form-group">
            <label>Dari tanggal</label>
            <input
                type="date"
                name="awal"
                value="<?= h($tanggal_awal) ?>"
                required
            >
        </div>

        <div class="form-group">
            <label>Sampai tanggal</label>
            <input
                type="date"
                name="akhir"
                value="<?= h($tanggal_akhir) ?>"
                required
            >
        </div>

        <button class="btn" type="submit">Tampilkan</button>
    </form>

    <div class="cards">
        <div class="card">
            <div class="card-title">Pemasukan Penjualan</div>
            <div class="card-value"><?= rupiah($total_pemasukan) ?></div>
        </div>

        <div class="card">
            <div class="card-title">Total Pengeluaran</div>
            <div class="card-value"><?= rupiah($total_pengeluaran) ?></div>
        </div>

        <div class="card">
            <div class="card-title">Saldo Bersih</div>
            <div class="card-value"><?= rupiah($saldo_bersih) ?></div>
        </div>
    </div>

    <div class="content-grid">

        <section class="panel">
            <h3>Tambah Pengeluaran</h3>

            <form method="post">
                <div class="form-group">
                    <label>Kategori pengeluaran</label>
                    <select name="kategori" required>
                        <option value="">Pilih kategori</option>
                        <option>Pembelian Bahan Baku</option>
                        <option>Gaji</option>
                        <option>Transportasi</option>
                        <option>Listrik</option>
                        <option>Air</option>
                        <option>Operasional</option>
                        <option>Lainnya</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Nominal (Rp)</label>
                    <input
                        type="number"
                        name="nominal"
                        min="1"
                        step="1"
                        placeholder="Contoh: 150000"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Tanggal pengeluaran</label>
                    <input
                        type="date"
                        name="tanggal"
                        value="<?= date('Y-m-d') ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Keterangan</label>
                    <textarea
                        name="keterangan"
                        rows="3"
                        placeholder="Contoh: Pembelian ikan dan tepung"
                    ></textarea>
                </div>

                <button
                    class="btn"
                    type="submit"
                    name="simpan_pengeluaran"
                >
                    Simpan Pengeluaran
                </button>
            </form>
        </section>

        <section class="panel">
            <h3>Pengeluaran Berdasarkan Kategori</h3>

            <?php if (count($kategori_labels) > 0): ?>
                <div class="chart-box">
                    <canvas id="grafikKategori"></canvas>
                </div>
            <?php else: ?>
                <p class="muted">
                    Belum ada pengeluaran pada periode ini.
                </p>
            <?php endif; ?>
        </section>

    </div>

    <section class="panel">
        <h3>Riwayat Keuangan</h3>

        <p class="muted" style="margin-bottom:15px">
            Menampilkan catatan pada
            <?= h($tanggal_awal) ?> sampai <?= h($tanggal_akhir) ?>.
        </p>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Jenis</th>
                        <th>Kategori</th>
                        <th>Keterangan</th>
                        <th>Nominal</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (count($riwayat) > 0): ?>
                        <?php foreach ($riwayat as $item): ?>
                            <tr>
                                <td><?= h($item['tanggal']) ?></td>

                                <td>
                                    <span class="badge <?= strtolower($item['jenis']) === 'pemasukan' ? 'badge-in' : 'badge-out' ?>">
                                        <?= h(ucfirst($item['jenis'])) ?>
                                    </span>
                                </td>

                                <td><?= h($item['kategori'] ?: '-') ?></td>

                                <td><?= h($item['keterangan'] ?: '-') ?></td>

                                <td><?= rupiah($item['nominal']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="muted">
                                Belum ada catatan keuangan pada periode ini.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<?php if (count($kategori_labels) > 0): ?>
<script>
const kategoriLabels = <?= json_encode($kategori_labels) ?>;
const kategoriData = <?= json_encode($kategori_data) ?>;

if (typeof Chart !== 'undefined') {
    new Chart(document.getElementById('grafikKategori'), {
        type: 'doughnut',
        data: {
            labels: kategoriLabels,
            datasets: [{
                data: kategoriData,
                backgroundColor: [
                    '#7b3908',
                    '#d99b58',
                    '#8c6b52',
                    '#b9a08a',
                    '#e6c7a8',
                    '#a95d32',
                    '#d6b46a'
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.label + ': Rp ' +
                                Number(context.raw).toLocaleString('id-ID');
                        }
                    }
                }
            }
        }
    });
}
</script>
<?php endif; ?>

</body>
</html>

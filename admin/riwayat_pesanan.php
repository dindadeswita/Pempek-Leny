
<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

$db = $conn ?? $koneksi ?? $mysqli ?? null;

if (!$db) {
    die("Koneksi database tidak ditemukan. Periksa config/database.php.");
}

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka) {
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function formatTanggal($tanggal) {
    $bulan = [
        1 => 'JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN',
        'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES'
    ];

    $waktu = strtotime($tanggal);

    if (!$waktu) {
        return '-';
    }

    return date('d', $waktu) . ' ' . $bulan[(int)date('n', $waktu)];
}

function formatWaktu($tanggal) {
    $waktu = strtotime($tanggal);
    return $waktu ? date('H:i', $waktu) : '-';
}

// =============================================
// FILTER PENCARIAN
// =============================================
$keyword = trim($_GET['cari'] ?? '');
$status = trim($_GET['status'] ?? '');

// =============================================
// QUERY TRANSAKSI KASIR
// =============================================
$sql = "SELECT
            id_transaksi,
            nomor_pesanan,
            nama_pelanggan,
            tipe_pesanan,
            nomor_meja,
            metode_pembayaran,
            total,
            bayar,
            kembalian,
            status_pembayaran,
            created_at
        FROM transaksi
        WHERE 1=1";

$types = "";
$params = [];

if ($keyword !== '') {
    $sql .= " AND (
        nomor_pesanan LIKE ?
        OR nama_pelanggan LIKE ?
    )";

    $like = "%" . $keyword . "%";
    $types .= "ss";
    $params[] = $like;
    $params[] = $like;
}

if ($status !== '') {
    $sql .= " AND status_pembayaran = ?";
    $types .= "s";
    $params[] = $status;
}

$sql .= " ORDER BY created_at DESC, id_transaksi DESC";

$stmt = mysqli_prepare($db, $sql);

if (!$stmt) {
    die("Gagal menyiapkan riwayat transaksi: " . e(mysqli_error($db)));
}

if (!empty($params)) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

if (!mysqli_stmt_execute($stmt)) {
    die("Gagal mengambil riwayat transaksi: " . e(mysqli_stmt_error($stmt)));
}

$result = mysqli_stmt_get_result($stmt);

// =============================================
// KELOMPOKKAN TRANSAKSI PER TANGGAL
// =============================================
$kelompokTransaksi = [];
$totalTransaksi = 0;
$totalPenjualan = 0;

while ($transaksi = mysqli_fetch_assoc($result)) {
    $idTransaksi = (int)$transaksi['id_transaksi'];
    $tanggal = date('Y-m-d', strtotime($transaksi['created_at']));

    $sqlDetail = "SELECT nama_produk, jumlah
                  FROM transaksi_detail
                  WHERE id_transaksi = ?
                  ORDER BY id_detail ASC";

    $stmtDetail = mysqli_prepare($db, $sqlDetail);

    if (!$stmtDetail) {
        die("Gagal menyiapkan detail transaksi: " . e(mysqli_error($db)));
    }

    mysqli_stmt_bind_param($stmtDetail, "i", $idTransaksi);
    mysqli_stmt_execute($stmtDetail);
    $resultDetail = mysqli_stmt_get_result($stmtDetail);

    $produkTransaksi = [];

    while ($detail = mysqli_fetch_assoc($resultDetail)) {
        $produkTransaksi[] = [
            'nama' => $detail['nama_produk'],
            'jumlah' => (int)$detail['jumlah']
        ];
    }

    mysqli_stmt_close($stmtDetail);

    $transaksi['produk'] = $produkTransaksi;

    if (!isset($kelompokTransaksi[$tanggal])) {
        $kelompokTransaksi[$tanggal] = [
            'total' => 0,
            'jumlah' => 0,
            'transaksi' => []
        ];
    }

    $kelompokTransaksi[$tanggal]['total'] += (float)$transaksi['total'];
    $kelompokTransaksi[$tanggal]['jumlah']++;
    $kelompokTransaksi[$tanggal]['transaksi'][] = $transaksi;

    $totalTransaksi++;

    if ($transaksi['status_pembayaran'] === 'sudah_bayar') {
        $totalPenjualan += (float)$transaksi['total'];
    }
}

mysqli_stmt_close($stmt);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Riwayat Transaksi | Pempek Leny</title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Lobster&display=swap" rel="stylesheet">

<style>
*{box-sizing:border-box}
body{margin:0;background:#f8f5f1;color:#39291f;font-family:'Poppins',sans-serif;font-size:13px}

/* SIDEBAR TETAP, TANPA MENU RIWAYAT PESANAN */
.sidebar{position:fixed;top:0;left:0;width:240px;height:100vh;background:#6f3003;color:white;padding:25px 17px;overflow-y:auto}
.logo{text-align:center;margin-bottom:35px}
.logo h1{font-family:'Lobster',cursive;font-size:32px;font-weight:400;margin:0}
.logo p{font-size:9px;letter-spacing:1px;opacity:.7;margin:5px 0 0}
.menu-title{font-size:9px;text-transform:uppercase;opacity:.55;margin:20px 12px 8px}
.menu a{display:flex;align-items:center;gap:12px;color:white;text-decoration:none;padding:11px 13px;border-radius:8px;font-size:12px;margin-bottom:4px}
.menu a:hover,.menu a.active{background:rgba(255,255,255,.17)}
.icon{width:20px;min-width:20px;text-align:center}
.logout{position:absolute;bottom:22px;left:17px;right:17px}
.logout a{display:block;text-align:center;border:1px solid rgba(255,255,255,.3);color:white;text-decoration:none;border-radius:8px;padding:10px;font-size:11px}

.main{margin-left:240px;padding:30px;min-height:100vh}
.topbar{display:flex;justify-content:space-between;align-items:center;gap:15px;margin-bottom:24px;flex-wrap:wrap}
.topbar h2{font-size:24px;margin:0;font-weight:600}
.topbar p{color:#8c7b70;font-size:11px;margin-top:4px}

.btn{display:inline-block;border:0;border-radius:8px;padding:10px 13px;font-family:inherit;font-size:11px;font-weight:600;text-decoration:none;cursor:pointer;text-align:center}
.btn-primary{background:#6f3003;color:white}
.btn-light{background:#f2e8de;color:#6f3003}
.btn-print{background:#e9f5e8;color:#28622a}

.summary{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px;margin-bottom:22px}
.summary-card{background:white;border-radius:14px;padding:20px;box-shadow:0 4px 18px rgba(69,40,20,.04)}
.summary-label{color:#8c7b70;font-size:12px}
.summary-value{font-size:22px;font-weight:700;margin-top:8px}

.filter-card{background:white;border-radius:14px;padding:18px;margin-bottom:22px;box-shadow:0 4px 18px rgba(69,40,20,.04)}
.filters{display:flex;gap:10px;flex-wrap:wrap}
input,select{font-family:inherit;font-size:12px;padding:11px 12px;border:1px solid #e5d9ce;border-radius:8px;background:white;min-width:150px}
.filters input{flex:1}

.transaction-date{margin:25px 0 12px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.transaction-date h3{font-size:15px;margin:0;font-weight:700}
.date-total{font-size:12px;color:#8c7b70}

.transaction-card{background:white;border-radius:12px;padding:19px 20px;margin-bottom:12px;box-shadow:0 4px 18px rgba(69,40,20,.04)}
.transaction-head{display:flex;justify-content:space-between;align-items:flex-start;gap:15px;flex-wrap:wrap;margin-bottom:13px}
.transaction-amount{font-size:18px;font-weight:700;color:#39291f}
.transaction-time{color:#8c7b70;font-size:11px;margin-top:4px}
.transaction-number{display:inline-block;background:#f7eee6;color:#6f3003;border-radius:6px;padding:5px 9px;font-size:11px;font-weight:600}
.transaction-info{border-top:1px solid #f0e8e1;padding-top:12px}
.info-row{display:flex;gap:8px;margin:7px 0;line-height:1.7}
.info-label{min-width:92px;color:#8c7b70}
.info-value{color:#39291f;overflow-wrap:anywhere}
.badge{display:inline-block;padding:5px 9px;border-radius:20px;font-size:10px;font-weight:600}
.badge.ok{background:#e8f5e9;color:#27632b}
.badge.wait{background:#fff3d7;color:#8b5a00}
.badge.other{background:#fde8e7;color:#a52a2a}
.transaction-actions{display:flex;justify-content:flex-end;margin-top:13px}
.empty{background:white;border-radius:12px;text-align:center;color:#8c7b70;padding:38px 20px}

@media(max-width:900px){.main{padding:22px}}
@media(max-width:650px){
    .main{padding:16px}
    .topbar h2{font-size:20px}
    .summary{grid-template-columns:1fr}
    .filters input,.filters select{width:100%}
    .transaction-card{padding:15px}
    .info-row{flex-direction:column;gap:1px}
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="logo">
        <h1>Pempek Leny</h1>
        <p>ADMIN PANEL</p>
    </div>

    <div class="menu">
        <div class="menu-title">Menu Utama</div>
        <a href="dashboard.php"><span class="icon">▦</span>Dashboard</a>
        <a href="produk/index.php"><span class="icon">🍽</span>Menu &amp; Produk</a>
        <a href="pesanan.php"><span class="icon">🧾</span>Pesanan</a>
        <a href="kasir.php"><span class="icon">🛒</span>Kasir</a>
        <a href="promo.php"><span class="icon">🏷</span>Promo</a>

        <div class="menu-title">Operasional</div>
        <a href="inventory.php"><span class="icon">📦</span>Inventory</a>
        <a href="keuangan.php"><span class="icon">💰</span>Keuangan</a>
        <a href="laporan.php"><span class="icon">📊</span>Laporan Penjualan</a>
        <a href="pengaturan.php"><span class="icon">⚙</span>Pengaturan</a>
    </div>

    <div class="logout">
        <a href="../auth/logout.php">↪ Keluar</a>
    </div>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h2>Riwayat Transaksi</h2>
            <p>Daftar transaksi kasir berdasarkan tanggal.</p>
        </div>

        <a class="btn btn-primary" href="kasir.php">
            Kembali ke Kasir
        </a>
    </div>

    <div class="summary">
        <div class="summary-card">
            <div class="summary-label">Total Transaksi</div>
            <div class="summary-value">
                <?= number_format($totalTransaksi, 0, ',', '.') ?>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-label">Total Penjualan Dibayar</div>
            <div class="summary-value"><?= rupiah($totalPenjualan) ?></div>
        </div>
    </div>

    <div class="filter-card">
        <form class="filters" method="GET" action="riwayat_pesanan.php">

            <input
                type="text"
                name="cari"
                placeholder="Cari nomor transaksi atau nama pelanggan..."
                value="<?= e($keyword) ?>"
            >

            <select name="status">
                <option value="">Semua Status Pembayaran</option>
                <option value="sudah_bayar" <?= $status === 'sudah_bayar' ? 'selected' : '' ?>>
                    Sudah Bayar
                </option>
                <option value="belum_bayar" <?= $status === 'belum_bayar' ? 'selected' : '' ?>>
                    Belum Bayar
                </option>
            </select>

            <button class="btn btn-primary" type="submit">Cari</button>
            <a class="btn btn-light" href="riwayat_pesanan.php">Reset</a>
        </form>
    </div>

    <?php if (empty($kelompokTransaksi)): ?>

        <div class="empty">
            <div style="font-size:32px;margin-bottom:10px;">🧾</div>
            <strong>Belum ada riwayat transaksi</strong>
            <p>Transaksi yang disimpan melalui kasir akan muncul di sini.</p>
        </div>

    <?php else: ?>

        <?php foreach ($kelompokTransaksi as $tanggal => $grup): ?>

            <div class="transaction-date">
                <h3><?= e(formatTanggal($tanggal)) ?></h3>
                <div class="date-total">
                    <?= rupiah($grup['total']) ?>
                    (<?= $grup['jumlah'] ?> transaksi)
                </div>
            </div>

            <?php foreach ($grup['transaksi'] as $transaksi): ?>

                <?php
                $statusBayar = strtolower((string)$transaksi['status_pembayaran']);

                if ($statusBayar === 'sudah_bayar') {
                    $labelStatus = 'Paid';
                    $kelasStatus = 'ok';
                } elseif ($statusBayar === 'belum_bayar') {
                    $labelStatus = 'Belum Dibayar';
                    $kelasStatus = 'wait';
                } else {
                    $labelStatus = ucfirst(str_replace('_', ' ', $statusBayar));
                    $kelasStatus = 'other';
                }

                $nomorTransaksi = $transaksi['nomor_pesanan']
                    ?: ('#' . $transaksi['id_transaksi']);

                $daftarProduk = [];

                foreach ($transaksi['produk'] as $produk) {
                    $daftarProduk[] = $produk['nama'] . ': ' . $produk['jumlah'];
                }
                ?>

                <div class="transaction-card">

                    <div class="transaction-head">
                        <div>
                            <div class="transaction-amount">
                                <?= rupiah($transaksi['total']) ?>
                            </div>

                            <div class="transaction-time">
                                <?= e(formatWaktu($transaksi['created_at'])) ?>
                                &nbsp; | &nbsp;
                                <?= e($transaksi['metode_pembayaran']) ?>
                            </div>
                        </div>

                        <span class="transaction-number">
                            #<?= e($nomorTransaksi) ?>
                        </span>
                    </div>

                    <div class="transaction-info">

                        <div class="info-row">
                            <div class="info-label">Nama</div>
                            <div class="info-value">
                                <?= e($transaksi['nama_pelanggan'] ?: '-') ?>
                            </div>
                        </div>

                        <div class="info-row">
                            <div class="info-label">Produk</div>
                            <div class="info-value">
                                <?= !empty($daftarProduk)
                                    ? e(implode(', ', $daftarProduk))
                                    : 'Detail produk tidak tersedia.' ?>
                            </div>
                        </div>

                        <div class="info-row">
                            <div class="info-label">Tipe Pesanan</div>
                            <div class="info-value">
                                <?= e($transaksi['tipe_pesanan'] ?: 'Take Away') ?>
                                <?php if (!empty($transaksi['nomor_meja'])): ?>
                                    — Meja <?= e($transaksi['nomor_meja']) ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="info-row">
                            <div class="info-label">Status</div>
                            <div class="info-value">
                                <span class="badge <?= e($kelasStatus) ?>">
                                    <?= e($labelStatus) ?>
                                </span>
                            </div>
                        </div>

                        <?php if ($statusBayar === 'sudah_bayar'): ?>
                            <div class="info-row">
                                <div class="info-label">Bayar</div>
                                <div class="info-value">
                                    <?= rupiah($transaksi['bayar']) ?>
                                </div>
                            </div>

                            <?php if ((float)$transaksi['kembalian'] > 0): ?>
                                <div class="info-row">
                                    <div class="info-label">Kembalian</div>
                                    <div class="info-value">
                                        <?= rupiah($transaksi['kembalian']) ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>

                    </div>

                    <div class="transaction-actions">
                        <a
                            class="btn btn-print"
                            target="_blank"
                            href="struk.php?id=<?= (int)$transaksi['id_transaksi'] ?>"
                        >
                            Cetak Struk
                        </a>
                    </div>

                </div>

            <?php endforeach; ?>

        <?php endforeach; ?>

    <?php endif; ?>

</main>

</body>
</html>

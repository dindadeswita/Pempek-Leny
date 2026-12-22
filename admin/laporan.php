
<?php
session_start();
require_once "../config/database.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

$namaAdmin = $_SESSION['nama'] ?? 'Administrator';

/* =====================================================
   FUNGSI DASAR
===================================================== */

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rp($value) {
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}

function tanggalIndonesia($tanggal) {
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April',
        'Mei', 'Juni', 'Juli', 'Agustus',
        'September', 'Oktober', 'November', 'Desember'
    ];

    $waktu = strtotime($tanggal);

    return date('d', $waktu) . ' ' .
        $bulan[(int)date('n', $waktu)] . ' ' .
        date('Y', $waktu);
}

function ambilData($conn, $sql, $types = '', $params = []) {
    $data = [];

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        error_log("Laporan: " . mysqli_error($conn));
        return $data;
    }

    if ($types !== '') {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    if (mysqli_stmt_execute($stmt)) {
        $result = mysqli_stmt_get_result($stmt);

        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $data[] = $row;
            }
        }
    } else {
        error_log("Laporan: " . mysqli_stmt_error($stmt));
    }

    mysqli_stmt_close($stmt);

    return $data;
}

function ambilSatu($conn, $sql, $types = '', $params = []) {
    $data = ambilData($conn, $sql, $types, $params);
    return $data[0] ?? [];
}

/* =====================================================
   FILTER PERIODE
===================================================== */

$tanggalAwal = $_GET['awal'] ?? date('Y-m-01');
$tanggalAkhir = $_GET['akhir'] ?? date('Y-m-d');

$awalObj = DateTime::createFromFormat('!Y-m-d', $tanggalAwal);
$akhirObj = DateTime::createFromFormat('!Y-m-d', $tanggalAkhir);

if (
    !$awalObj ||
    $awalObj->format('Y-m-d') !== $tanggalAwal ||
    !$akhirObj ||
    $akhirObj->format('Y-m-d') !== $tanggalAkhir ||
    $tanggalAwal > $tanggalAkhir
) {
    $tanggalAwal = date('Y-m-01');
    $tanggalAkhir = date('Y-m-d');

    $awalObj = new DateTime($tanggalAwal);
    $akhirObj = new DateTime($tanggalAkhir);
}

$jumlahHari = (int)$awalObj->diff($akhirObj)->days + 1;

$modeRekap = $jumlahHari > 62 ? 'bulan' : 'hari';

$periodeText = tanggalIndonesia($tanggalAwal) .
    ' - ' . tanggalIndonesia($tanggalAkhir);

/* =====================================================
   INFORMASI USAHA
===================================================== */

$usaha = ambilSatu(
    $conn,
    "SELECT nama_usaha, alamat_usaha, nomor_whatsapp
     FROM pengaturan_aplikasi
     ORDER BY id ASC LIMIT 1"
);

$namaUsaha = $usaha['nama_usaha'] ?? 'Pempek Leny';
$alamatUsaha = $usaha['alamat_usaha'] ?? '';
$teleponUsaha = $usaha['nomor_whatsapp'] ?? '';

/* =====================================================
   TOTAL PENJUALAN POS
===================================================== */

$penjualan = ambilSatu(
    $conn,
    "SELECT
        COUNT(*) AS jumlah_transaksi,
        COALESCE(SUM(total), 0) AS total_penjualan
     FROM transaksi
     WHERE status_pembayaran = 'sudah_bayar'
       AND DATE(created_at) BETWEEN ? AND ?",
    "ss",
    [$tanggalAwal, $tanggalAkhir]
);

$jumlahTransaksi = (int)($penjualan['jumlah_transaksi'] ?? 0);
$totalPenjualan = (float)($penjualan['total_penjualan'] ?? 0);

/*
 * Mengikuti dasar laporan sebelumnya:
 * penjualan yang dihitung berasal dari transaksi POS
 * dengan status pembayaran sudah_bayar.
 */

$totalPemasukan = $totalPenjualan;

/* =====================================================
   PENGELUARAN KEUANGAN
===================================================== */

$pengeluaran = ambilSatu(
    $conn,
    "SELECT COALESCE(SUM(jumlah), 0) AS total
     FROM keuangan
     WHERE LOWER(TRIM(tipe)) = 'pengeluaran'
       AND tanggal BETWEEN ? AND ?",
    "ss",
    [$tanggalAwal, $tanggalAkhir]
);

$totalPengeluaranManual = (float)($pengeluaran['total'] ?? 0);

/* =====================================================
   PENGELUARAN PEMBELIAN INVENTORY
===================================================== */

$inventory = ambilSatu(
    $conn,
    "SELECT
        COALESCE(
            SUM(it.jumlah * i.harga_satuan),
            0
        ) AS total
     FROM inventory_transaksi it
     INNER JOIN inventory i
        ON it.id_inventory = i.id
     WHERE it.jenis = 'masuk'
       AND DATE(it.created_at) BETWEEN ? AND ?",
    "ss",
    [$tanggalAwal, $tanggalAkhir]
);

$totalPengeluaranInventory = (float)($inventory['total'] ?? 0);

$totalPengeluaran = $totalPengeluaranManual +
    $totalPengeluaranInventory;

$labaRugi = $totalPemasukan - $totalPengeluaran;

/* =====================================================
   DATA PENJUALAN PER TANGGAL
===================================================== */

$dataPenjualan = ambilData(
    $conn,
    "SELECT
        DATE(created_at) AS tanggal,
        COUNT(*) AS jumlah_transaksi,
        COALESCE(SUM(total), 0) AS total
     FROM transaksi
     WHERE status_pembayaran = 'sudah_bayar'
       AND DATE(created_at) BETWEEN ? AND ?
     GROUP BY DATE(created_at)
     ORDER BY tanggal ASC",
    "ss",
    [$tanggalAwal, $tanggalAkhir]
);

$mapPenjualan = [];

foreach ($dataPenjualan as $row) {
    $mapPenjualan[$row['tanggal']] = [
        'jumlah' => (int)$row['jumlah_transaksi'],
        'total' => (float)$row['total']
    ];
}

/* =====================================================
   DATA PENGELUARAN PER TANGGAL
===================================================== */

$dataPengeluaran = ambilData(
    $conn,
    "SELECT
        tanggal,
        COALESCE(SUM(jumlah), 0) AS total
     FROM keuangan
     WHERE LOWER(TRIM(tipe)) = 'pengeluaran'
       AND tanggal BETWEEN ? AND ?
     GROUP BY tanggal
     ORDER BY tanggal ASC",
    "ss",
    [$tanggalAwal, $tanggalAkhir]
);

$mapPengeluaran = [];

foreach ($dataPengeluaran as $row) {
    $mapPengeluaran[$row['tanggal']] = (float)$row['total'];
}

/* =====================================================
   DATA INVENTORY PER TANGGAL
===================================================== */

$dataInventory = ambilData(
    $conn,
    "SELECT
        DATE(it.created_at) AS tanggal,
        COALESCE(
            SUM(it.jumlah * i.harga_satuan),
            0
        ) AS total
     FROM inventory_transaksi it
     INNER JOIN inventory i
        ON it.id_inventory = i.id
     WHERE it.jenis = 'masuk'
       AND DATE(it.created_at) BETWEEN ? AND ?
     GROUP BY DATE(it.created_at)
     ORDER BY tanggal ASC",
    "ss",
    [$tanggalAwal, $tanggalAkhir]
);

$mapInventory = [];

foreach ($dataInventory as $row) {
    $mapInventory[$row['tanggal']] = (float)$row['total'];
}

/* =====================================================
   REKAPITULASI PER TANGGAL
===================================================== */

$rekapHarian = [];

$rentangTanggal = new DatePeriod(
    new DateTime($tanggalAwal),
    new DateInterval('P1D'),
    (new DateTime($tanggalAkhir))->modify('+1 day')
);

foreach ($rentangTanggal as $hari) {

    $tanggal = $hari->format('Y-m-d');

    $nilaiPenjualan = $mapPenjualan[$tanggal]['total'] ?? 0;
    $jumlah = $mapPenjualan[$tanggal]['jumlah'] ?? 0;

    $nilaiPengeluaran =
        ($mapPengeluaran[$tanggal] ?? 0) +
        ($mapInventory[$tanggal] ?? 0);

    $rekapHarian[$tanggal] = [
        'jumlah' => $jumlah,
        'penjualan' => $nilaiPenjualan,
        'pengeluaran' => $nilaiPengeluaran,
        'laba' => $nilaiPenjualan - $nilaiPengeluaran
    ];
}

/* =====================================================
   KELOMPOKKAN HARIAN / BULANAN
===================================================== */

$rekapTabel = [];

foreach ($rekapHarian as $tanggal => $data) {

    $kunci = $modeRekap === 'bulan'
        ? date('Y-m', strtotime($tanggal))
        : $tanggal;

    if (!isset($rekapTabel[$kunci])) {
        $rekapTabel[$kunci] = [
            'periode' => $kunci,
            'jumlah' => 0,
            'penjualan' => 0,
            'pengeluaran' => 0,
            'laba' => 0
        ];
    }

    $rekapTabel[$kunci]['jumlah'] += $data['jumlah'];
    $rekapTabel[$kunci]['penjualan'] += $data['penjualan'];
    $rekapTabel[$kunci]['pengeluaran'] += $data['pengeluaran'];
    $rekapTabel[$kunci]['laba'] += $data['laba'];
}

/* =====================================================
   REKAP PENGELUARAN BERDASARKAN KATEGORI
===================================================== */

$rekapKategori = ambilData(
    $conn,
    "SELECT
        kategori,
        COUNT(*) AS jumlah,
        COALESCE(SUM(jumlah), 0) AS total
     FROM keuangan
     WHERE LOWER(TRIM(tipe)) = 'pengeluaran'
       AND tanggal BETWEEN ? AND ?
     GROUP BY kategori
     ORDER BY total DESC",
    "ss",
    [$tanggalAwal, $tanggalAkhir]
);

/* =====================================================
   REKAP PRODUK TERLARIS
===================================================== */

$produkTerlaris = ambilData(
    $conn,
    "SELECT
        nama_produk,
        SUM(jumlah) AS jumlah_terjual,
        SUM(subtotal) AS total_penjualan
     FROM transaksi_detail
     WHERE id_transaksi IN (
        SELECT id_transaksi
        FROM transaksi
        WHERE status_pembayaran = 'sudah_bayar'
          AND DATE(created_at) BETWEEN ? AND ?
     )
     GROUP BY nama_produk
     ORDER BY jumlah_terjual DESC
     LIMIT 5",
    "ss",
    [$tanggalAwal, $tanggalAkhir]
);

/* =====================================================
   DATA GRAFIK
===================================================== */

$labelGrafik = [];
$grafikPenjualan = [];
$grafikPengeluaran = [];

foreach ($rekapTabel as $row) {

    if ($modeRekap === 'bulan') {
        $label = date('M Y', strtotime($row['periode'] . '-01'));
    } else {
        $label = date('d/m', strtotime($row['periode']));
    }

    $labelGrafik[] = $label;
    $grafikPenjualan[] = (float)$row['penjualan'];
    $grafikPengeluaran[] = (float)$row['pengeluaran'];
}

?>

<!DOCTYPE html>
<html lang="id">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Laporan Usaha - <?= h($namaUsaha) ?></title>

<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>

/* =====================================================
   DASAR WEBSITE
===================================================== */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Poppins', sans-serif;
    background: #f5f1ed;
    color: #382719;
}

.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: 240px;
    height: 100vh;
    background: #6f3003;
    color: white;
    padding: 25px 17px;
    z-index: 10;
}

.logo {
    text-align: center;
    margin-bottom: 35px;
}

.logo h1 {
    font-family: Georgia, serif;
    font-style: italic;
    font-size: 29px;
}

.logo p {
    font-size: 9px;
    letter-spacing: 1px;
}

.menu-title {
    font-size: 9px;
    text-transform: uppercase;
    opacity: .6;
    margin: 20px 12px 8px;
}

.menu a {
    display: flex;
    gap: 12px;
    align-items: center;
    padding: 12px;
    color: white;
    text-decoration: none;
    border-radius: 8px;
    font-size: 12px;
    margin-bottom: 4px;
}

.menu a:hover,
.menu a.active {
    background: rgba(255,255,255,.17);
}

.menu .icon {
    width: 20px;
    text-align: center;
}

.logout {
    position: absolute;
    bottom: 20px;
    left: 17px;
    right: 17px;
}

.logout a {
    display: block;
    text-align: center;
    color: white;
    border: 1px solid rgba(255,255,255,.3);
    border-radius: 8px;
    padding: 10px;
    text-decoration: none;
    font-size: 11px;
}

/* =====================================================
   KONTEN
===================================================== */

.main {
    margin-left: 240px;
    padding: 30px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 22px;
}

.topbar h2 {
    font-size: 24px;
}

.topbar p {
    color: #948477;
    font-size: 11px;
    margin-top: 4px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 10px;
    background: white;
    padding: 8px 15px;
    border-radius: 30px;
    font-size: 11px;
    font-weight: 600;
}

.avatar {
    width: 34px;
    height: 34px;
    background: #8B3E05;
    color: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* =====================================================
   FILTER
===================================================== */

.filter {
    display: flex;
    align-items: end;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 22px;
}

.filter label {
    display: block;
    font-size: 11px;
    margin-bottom: 6px;
}

.filter input {
    padding: 11px;
    border: 1px solid #e3d8cf;
    border-radius: 8px;
    font-family: inherit;
}

.btn {
    background: #8B3E05;
    color: white;
    border: none;
    padding: 11px 17px;
    border-radius: 8px;
    font-family: inherit;
    font-size: 11px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
}

.btn:hover {
    background: #6f3003;
}

.btn-light {
    background: white;
    color: #6f3003;
    border: 1px solid #e2d6cc;
}

/* =====================================================
   RINGKASAN KEUANGAN
===================================================== */

.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 20px;
}

.summary-card {
    background: white;
    padding: 19px;
    border-radius: 10px;
    box-shadow: 0 3px 12px rgba(0,0,0,.035);
}

.summary-label {
    color: #8c7b70;
    font-size: 11px;
}

.summary-value {
    font-size: 18px;
    font-weight: 700;
    color: #63330f;
    margin-top: 9px;
}

.summary-note {
    color: #998b81;
    font-size: 9px;
    margin-top: 5px;
}

/* =====================================================
   PANEL
===================================================== */

.panel {
    background: white;
    padding: 22px;
    border-radius: 11px;
    margin-bottom: 20px;
    box-shadow: 0 3px 12px rgba(0,0,0,.035);
}

.panel-heading {
    margin-bottom: 15px;
}

.panel-heading h3 {
    font-size: 14px;
    color: #60330f;
}

.panel-heading p {
    font-size: 10px;
    color: #97887e;
    margin-top: 4px;
}

/* =====================================================
   TABEL
===================================================== */

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    font-size: 11px;
}

th {
    background: #f1e8df;
    color: #53341e;
    font-weight: 600;
    padding: 12px 10px;
    border: 1px solid #dfd3c8;
    text-align: left;
    white-space: nowrap;
}

td {
    padding: 11px 10px;
    border: 1px solid #e6dfd8;
    color: #4f4034;
}

.text-center {
    text-align: center;
}

.text-right {
    text-align: right;
}

.total-row td {
    background: #f5ede5;
    font-weight: 700;
    color: #543015;
}

.positive {
    color: #287443;
    font-weight: 600;
}

.negative {
    color: #b23b32;
    font-weight: 600;
}

.empty {
    text-align: center;
    padding: 25px;
    color: #999;
}

/* =====================================================
   GRAFIK
===================================================== */

.chart-container {
    position: relative;
    width: 100%;
    height: 320px;
}

/* =====================================================
   TANDA TANGAN
===================================================== */

.signature-area {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 40px;
    margin-top: 35px;
}

.signature {
    text-align: center;
    font-size: 10px;
}

.signature .space {
    height: 75px;
}

.signature strong {
    display: inline-block;
    min-width: 180px;
    border-bottom: 1px solid #333;
    padding-bottom: 5px;
}

/* =====================================================
   RESPONSIVE
===================================================== */

@media(max-width: 1000px) {
    .summary-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 700px) {
    .sidebar {
        display: none;
    }

    .main {
        margin-left: 0;
        padding: 18px;
    }

    .summary-grid {
        grid-template-columns: 1fr 1fr;
    }

    .profile {
        display: none;
    }

    .filter > div {
        width: 100%;
    }

    .filter input {
        width: 100%;
    }
}

/* =====================================================
   FORMAT CETAK PROFESIONAL
===================================================== */

@page {
    size: A4 landscape;
    margin: 12mm 13mm 13mm 13mm;
}

@media print {

    html,
    body {
        width: 100%;
        margin: 0 !important;
        padding: 0 !important;
        background: white !important;
        color: #222 !important;
        font-family: Arial, Helvetica, sans-serif !important;
        font-size: 10px;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    .sidebar,
    .screen-only,
    .topbar,
    .filter,
    .profile {
        display: none !important;
    }

    .main {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        max-width: none !important;
    }

    /* KOP LAPORAN */

    .print-header {
        display: block !important;
        text-align: center;
        border-bottom: 2px solid #63330f;
        padding-bottom: 10px;
        margin-bottom: 15px;
    }

    .print-header h1 {
        font-size: 21px;
        font-weight: 700;
        letter-spacing: 1.5px;
        color: #63330f;
        margin-bottom: 5px;
    }

    .print-header h2 {
        font-size: 13px;
        font-weight: 700;
        letter-spacing: .5px;
        margin-bottom: 5px;
        color: #222;
    }

    .print-header p {
        font-size: 9px;
        line-height: 1.6;
        color: #444;
    }

    .print-page-heading {
        display: block !important;
        border-bottom: 1px solid #999;
        padding-bottom: 8px;
        margin-bottom: 13px;
    }

    .print-page-heading h2 {
        font-size: 13px;
        color: #63330f;
        margin-bottom: 4px;
    }

    .print-page-heading p {
        font-size: 9px;
        color: #555;
    }

    /* RINGKASAN */

    .summary-grid {
        grid-template-columns: repeat(4, 1fr) !important;
        gap: 8px !important;
        margin-bottom: 14px !important;
    }

    .summary-card {
        border: 1px solid #bfb8b1;
        border-radius: 0 !important;
        padding: 11px !important;
        box-shadow: none !important;
        background: #fff !important;
    }

    .summary-label {
        font-size: 9px;
        color: #444;
    }

    .summary-value {
        font-size: 15px;
        margin-top: 6px;
        color: #333;
    }

    .summary-note {
        font-size: 8px;
    }

    /* PANEL */

    .panel {
        padding: 0 !important;
        margin: 0 0 13px 0 !important;
        border: none !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        background: white !important;
    }

    .panel-heading {
        margin-bottom: 8px;
    }

    .panel-heading h3 {
        font-size: 10px;
        font-weight: 700;
        letter-spacing: .3px;
        color: #222;
    }

    .panel-heading p {
        font-size: 8px;
        color: #555;
    }

    /* TABEL */

    .table-wrap {
        overflow: visible !important;
    }

    table {
        width: 100% !important;
        border-collapse: collapse !important;
        table-layout: auto;
        font-size: 9px !important;
    }

    thead {
        display: table-header-group;
    }

    tfoot {
        display: table-footer-group;
    }

    tr {
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    th {
        background: #e9e2da !important;
        color: #222 !important;
        border: 1px solid #777 !important;
        font-size: 9px !important;
        padding: 8px 7px !important;
        white-space: normal !important;
    }

    td {
        border: 1px solid #999 !important;
        color: #222 !important;
        font-size: 9px !important;
        padding: 7px !important;
        background: white !important;
    }

    .total-row td {
        background: #eee8e1 !important;
        font-weight: 700 !important;
    }

    .positive {
        color: #222 !important;
    }

    .negative {
        color: #222 !important;
    }

    /* HALAMAN KEDUA */

    .page-break {
        break-before: page !important;
        page-break-before: always !important;
    }

    /* GRAFIK */

    .chart-container {
        height: 235px !important;
        width: 100% !important;
        position: relative !important;
    }

    .chart-panel {
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    /* TANDA TANGAN */

    .signature-area {
        margin-top: 18px !important;
        gap: 30px;
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }

    .signature {
        font-size: 9px;
    }

    .signature .space {
        height: 55px;
    }

    .signature strong {
        min-width: 160px;
    }

    /* FOOTER */

    .print-footer {
        display: block !important;
        border-top: 1px solid #999;
        padding-top: 7px;
        margin-top: 12px;
        text-align: center;
        font-size: 8px;
        color: #555;
    }

}

.print-header,
.print-page-heading,
.print-footer {
    display: none;
}

</style>
</head>

<body>

<!-- =================================================
     SIDEBAR WEBSITE
================================================= -->

<aside class="sidebar screen-only">

    <div class="logo">
        <h1>Pempek Leny</h1>
        <p>ADMINISTRATOR</p>
    </div>

    <div class="menu-title">Menu Utama</div>

    <nav class="menu">

        <a href="dashboard.php">
            <span class="icon">⌂</span> Dashboard
        </a>

        <a href="produk/index.php">
            <span class="icon">▣</span> Menu &amp; Produk
        </a>

        <a href="pesanan.php">
            <span class="icon">🛒</span> Pesanan
        </a>

        <a href="kasir.php">
            <span class="icon">▤</span> Kasir / POS
        </a>

        <a href="promo.php">
            <span class="icon">🏷</span> Promo
        </a>

        <a href="inventory.php">
            <span class="icon">📦</span> Inventory
        </a>

    </nav>

    <div class="menu-title">Keuangan &amp; Laporan</div>

    <nav class="menu">

        <a href="keuangan.php">
            <span class="icon">Rp</span> Keuangan
        </a>

        <a href="laporan.php" class="active">
            <span class="icon">▥</span> Laporan
        </a>

    </nav>

    <div class="menu-title">Sistem</div>

    <nav class="menu">

        <a href="pengaturan.php">
            <span class="icon">⚙</span> Pengaturan
        </a>

    </nav>

    <div class="logout">
        <a href="../auth/logout.php">↪ Logout</a>
    </div>

</aside>


<!-- =================================================
     KONTEN UTAMA
================================================= -->

<main class="main">

    <!-- KOP RESMI LAPORAN -->

    <div class="print-header">

        <h1><?= h(strtoupper($namaUsaha)) ?></h1>

        <h2>LAPORAN REKAPITULASI PENJUALAN DAN KEUANGAN</h2>

        <?php if ($alamatUsaha !== ''): ?>
            <p><?= h($alamatUsaha) ?></p>
        <?php endif; ?>

        <?php if ($teleponUsaha !== ''): ?>
            <p>Telepon: <?= h($teleponUsaha) ?></p>
        <?php endif; ?>

        <p>PERIODE: <?= h(strtoupper($periodeText)) ?></p>

    </div>


    <!-- HALAMAN WEBSITE -->

    <div class="topbar screen-only">

        <div>
            <h2>Laporan Usaha</h2>
            <p>Rekapitulasi dan analisis keuangan Pempek Leny.</p>
        </div>

        <div class="profile">
            <div class="avatar">
                <?= h(strtoupper(substr($namaAdmin, 0, 1))) ?>
            </div>

            <?= h($namaAdmin) ?>
        </div>

    </div>


    <!-- FILTER DAN TOMBOL -->

    <form method="GET" class="filter screen-only">

        <div>
            <label>Dari Tanggal</label>

            <input
                type="date"
                name="awal"
                value="<?= h($tanggalAwal) ?>"
                required
            >
        </div>

        <div>
            <label>Sampai Tanggal</label>

            <input
                type="date"
                name="akhir"
                value="<?= h($tanggalAkhir) ?>"
                required
            >
        </div>

        <button type="submit" class="btn">
            Tampilkan Laporan
        </button>

        <button
            type="button"
            class="btn"
            onclick="window.print()"
        >
            Cetak / Simpan PDF
        </button>

    </form>


    <!-- =================================================
         RINGKASAN KEUANGAN
    ================================================== -->

    <div class="summary-grid">

        <div class="summary-card">

            <div class="summary-label">TOTAL PENJUALAN</div>

            <div class="summary-value">
                <?= rp($totalPenjualan) ?>
            </div>

            <div class="summary-note">
                Penjualan POS lunas
            </div>

        </div>


        <div class="summary-card">

            <div class="summary-label">TOTAL TRANSAKSI</div>

            <div class="summary-value">
                <?= number_format($jumlahTransaksi, 0, ',', '.') ?>
            </div>

            <div class="summary-note">
                Transaksi berhasil dibayar
            </div>

        </div>


        <div class="summary-card">

            <div class="summary-label">TOTAL PENGELUARAN</div>

            <div class="summary-value">
                <?= rp($totalPengeluaran) ?>
            </div>

            <div class="summary-note">
                Operasional dan inventory
            </div>

        </div>


        <div class="summary-card">

            <div class="summary-label">
                <?= $labaRugi >= 0 ? 'LABA BERSIH SEDERHANA' : 'RUGI' ?>
            </div>

            <div class="summary-value">
                <?= rp(abs($labaRugi)) ?>
            </div>

            <div class="summary-note">
                <?= $labaRugi >= 0 ? 'Surplus periode laporan' : 'Defisit periode laporan' ?>
            </div>

        </div>

    </div>


    <!-- =================================================
         TABEL UTAMA
    ================================================== -->

    <section class="panel">

        <div class="panel-heading">

            <h3>
                I. REKAPITULASI PENJUALAN DAN KEUANGAN
            </h3>

            <p>
                Periode: <?= h($periodeText) ?>
                | Rekap berdasarkan <?= $modeRekap === 'bulan' ? 'bulan' : 'tanggal' ?>
            </p>

        </div>

        <div class="table-wrap">

            <table>

                <thead>

                    <tr>
                        <th class="text-center" style="width:5%">
                            NO.
                        </th>

                        <th style="width:22%">
                            PERIODE
                        </th>

                        <th class="text-center" style="width:15%">
                            JUMLAH TRANSAKSI
                        </th>

                        <th class="text-right">
                            PENJUALAN
                        </th>

                        <th class="text-right">
                            PENGELUARAN
                        </th>

                        <th class="text-right">
                            LABA / RUGI
                        </th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (count($rekapTabel) > 0): ?>

                        <?php $no = 1; ?>

                        <?php foreach ($rekapTabel as $row): ?>

                            <?php

                            if ($modeRekap === 'bulan') {
                                $labelPeriode = date(
                                    'F Y',
                                    strtotime($row['periode'] . '-01')
                                );
                            } else {
                                $labelPeriode = tanggalIndonesia($row['periode']);
                            }

                            ?>

                            <tr>

                                <td class="text-center">
                                    <?= $no++ ?>
                                </td>

                                <td>
                                    <?= h($labelPeriode) ?>
                                </td>

                                <td class="text-center">
                                    <?= number_format($row['jumlah'], 0, ',', '.') ?>
                                </td>

                                <td class="text-right">
                                    <?= rp($row['penjualan']) ?>
                                </td>

                                <td class="text-right">
                                    <?= rp($row['pengeluaran']) ?>
                                </td>

                                <td class="text-right">
                                    <?= rp($row['laba']) ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="empty">
                                Tidak terdapat transaksi pada periode laporan.
                            </td>
                        </tr>

                    <?php endif; ?>

                    <tr class="total-row">

                        <td colspan="2" class="text-center">
                            TOTAL KESELURUHAN
                        </td>

                        <td class="text-center">
                            <?= number_format($jumlahTransaksi, 0, ',', '.') ?>
                        </td>

                        <td class="text-right">
                            <?= rp($totalPenjualan) ?>
                        </td>

                        <td class="text-right">
                            <?= rp($totalPengeluaran) ?>
                        </td>

                        <td class="text-right">
                            <?= rp($labaRugi) ?>
                        </td>

                    </tr>

                </tbody>

            </table>

        </div>

    </section>


    <!-- =================================================
         HALAMAN KEDUA UNTUK CETAK
    ================================================== -->

    <div class="page-break">

        <div class="print-page-heading">

            <h2><?= h(strtoupper($namaUsaha)) ?></h2>

            <p>
                LAMPIRAN LAPORAN REKAPITULASI PENJUALAN DAN KEUANGAN
            </p>

            <p>
                Periode: <?= h($periodeText) ?>
            </p>

        </div>


        <!-- REKAP PENGELUARAN -->

        <section class="panel">

            <div class="panel-heading">

                <h3>
                    II. REKAPITULASI PENGELUARAN BERDASARKAN KATEGORI
                </h3>

                <p>
                    Rincian pengeluaran operasional yang tercatat pada sistem.
                </p>

            </div>

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>

                            <th class="text-center" style="width:8%">
                                NO.
                            </th>

                            <th>
                                KATEGORI PENGELUARAN
                            </th>

                            <th class="text-center" style="width:20%">
                                JUMLAH CATATAN
                            </th>

                            <th class="text-right" style="width:30%">
                                TOTAL PENGELUARAN
                            </th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($rekapKategori) > 0): ?>

                            <?php
                            $no = 1;
                            $totalKategori = 0;
                            $jumlahCatatan = 0;
                            ?>

                            <?php foreach ($rekapKategori as $row): ?>

                                <?php
                                $totalKategori += (float)$row['total'];
                                $jumlahCatatan += (int)$row['jumlah'];
                                ?>

                                <tr>

                                    <td class="text-center">
                                        <?= $no++ ?>
                                    </td>

                                    <td>
                                        <?= h($row['kategori']) ?>
                                    </td>

                                    <td class="text-center">
                                        <?= number_format($row['jumlah'], 0, ',', '.') ?>
                                    </td>

                                    <td class="text-right">
                                        <?= rp($row['total']) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <tr class="total-row">

                                <td colspan="2" class="text-center">
                                    TOTAL PENGELUARAN OPERASIONAL
                                </td>

                                <td class="text-center">
                                    <?= number_format($jumlahCatatan, 0, ',', '.') ?>
                                </td>

                                <td class="text-right">
                                    <?= rp($totalKategori) ?>
                                </td>

                            </tr>

                        <?php else: ?>

                            <tr>
                                <td colspan="4" class="empty">
                                    Belum terdapat catatan pengeluaran.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <?php if ($totalPengeluaranInventory > 0): ?>

                <p style="font-size:9px; margin-top:9px;">
                    Pengeluaran pembelian inventory:
                    <strong><?= rp($totalPengeluaranInventory) ?></strong>
                </p>

            <?php endif; ?>

        </section>


        <!-- PRODUK TERLARIS -->

        <section class="panel">

            <div class="panel-heading">

                <h3>
                    III. REKAPITULASI PRODUK TERLARIS
                </h3>

                <p>
                    Lima produk dengan jumlah penjualan tertinggi pada periode laporan.
                </p>

            </div>

            <div class="table-wrap">

                <table>

                    <thead>

                        <tr>

                            <th class="text-center" style="width:10%">
                                PERINGKAT
                            </th>

                            <th>
                                NAMA PRODUK
                            </th>

                            <th class="text-center" style="width:20%">
                                JUMLAH TERJUAL
                            </th>

                            <th class="text-right" style="width:30%">
                                NILAI PENJUALAN
                            </th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($produkTerlaris) > 0): ?>

                            <?php $no = 1; ?>

                            <?php foreach ($produkTerlaris as $row): ?>

                                <tr>

                                    <td class="text-center">
                                        <?= $no++ ?>
                                    </td>

                                    <td>
                                        <?= h($row['nama_produk']) ?>
                                    </td>

                                    <td class="text-center">
                                        <?= number_format(
                                            $row['jumlah_terjual'],
                                            0,
                                            ',',
                                            '.'
                                        ) ?> pcs
                                    </td>

                                    <td class="text-right">
                                        <?= rp($row['total_penjualan']) ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="4" class="empty">
                                    Belum terdapat data produk terjual.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>


        <!-- GRAFIK -->

        <section class="panel chart-panel">

            <div class="panel-heading">

                <h3>
                    IV. GRAFIK PERBANDINGAN PENJUALAN DAN PENGELUARAN
                </h3>

                <p>
                    Perbandingan kinerja keuangan berdasarkan
                    <?= $modeRekap === 'bulan' ? 'bulan' : 'tanggal' ?>.
                </p>

            </div>

            <div class="chart-container">

                <canvas id="grafikLaporan"></canvas>

            </div>

        </section>


        <!-- KESIMPULAN -->

        <section class="panel">

            <div class="panel-heading">

                <h3>
                    V. KESIMPULAN LAPORAN
                </h3>

            </div>

            <table>

                <tbody>

                    <tr>
                        <td>Total Penjualan</td>

                        <td class="text-right">
                            <?= rp($totalPenjualan) ?>
                        </td>
                    </tr>

                    <tr>
                        <td>Total Pengeluaran</td>

                        <td class="text-right">
                            <?= rp($totalPengeluaran) ?>
                        </td>
                    </tr>

                    <tr class="total-row">

                        <td>
                            <?= $labaRugi >= 0 ? 'LABA / SURPLUS' : 'RUGI / DEFISIT' ?>
                        </td>

                        <td class="text-right">
                            <?= rp(abs($labaRugi)) ?>
                        </td>

                    </tr>

                </tbody>

            </table>

            <p style="font-size:8px; margin-top:8px; line-height:1.6;">
                Catatan: Laba/rugi sederhana dihitung dari total penjualan
                dikurangi pengeluaran operasional dan pembelian inventory
                yang tercatat dalam sistem selama periode laporan.
            </p>

        </section>


        <!-- TANDA TANGAN -->

        <div class="signature-area">

            <div class="signature">

                <p>Mengetahui,</p>

                <p>Pemilik Usaha</p>

                <div class="space"></div>

                <strong>( .................................... )</strong>

            </div>


            <div class="signature">

                <p>
                    Dicetak pada <?= tanggalIndonesia(date('Y-m-d')) ?>
                </p>

                <p>Administrator</p>

                <div class="space"></div>

                <strong>( <?= h($namaAdmin) ?> )</strong>

            </div>

        </div>


        <div class="print-footer">

            <?= h($namaUsaha) ?> |
            Laporan Rekapitulasi Penjualan dan Keuangan |
            <?= h($periodeText) ?>

        </div>

    </div>

</main>


<!-- =================================================
     GRAFIK
===================================================== -->

<script>

const labels = <?= json_encode($labelGrafik) ?>;

const penjualan = <?= json_encode($grafikPenjualan) ?>;

const pengeluaran = <?= json_encode($grafikPengeluaran) ?>;

const canvas = document.getElementById('grafikLaporan');

const grafik = new Chart(canvas, {

    type: 'bar',

    data: {

        labels: labels,

        datasets: [

            {
                label: 'Penjualan',
                data: penjualan,
                backgroundColor: '#8B3E05',
                borderColor: '#6f3003',
                borderWidth: 1,
                borderRadius: 3
            },

            {
                label: 'Pengeluaran',
                data: pengeluaran,
                backgroundColor: '#d9a58b',
                borderColor: '#b97d5c',
                borderWidth: 1,
                borderRadius: 3
            }

        ]

    },

    options: {

        responsive: true,

        maintainAspectRatio: false,

        animation: false,

        plugins: {

            legend: {
                position: 'top',
                labels: {
                    boxWidth: 12,
                    font: {
                        size: 10
                    }
                }
            },

            tooltip: {

                callbacks: {

                    label: function(context) {

                        return context.dataset.label + ': Rp ' +
                            Number(context.raw).toLocaleString('id-ID');

                    }

                }

            }

        },

        scales: {

            x: {

                ticks: {
                    font: {
                        size: 9
                    }
                },

                grid: {
                    display: false
                }

            },

            y: {

                beginAtZero: true,

                ticks: {

                    font: {
                        size: 9
                    },

                    callback: function(value) {

                        return 'Rp ' +
                            Number(value).toLocaleString('id-ID');

                    }

                }

            }

        }

    }

});

window.addEventListener('beforeprint', function() {
    grafik.resize();
});

window.addEventListener('afterprint', function() {
    grafik.resize();
});

</script>

</body>
</html>

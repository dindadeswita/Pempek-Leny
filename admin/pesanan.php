<?php
session_start();
require_once "../config/database.php";
require_once "../config/orders.php";
require_once "../config/midtrans.php";

// =============================================
// CEK LOGIN
// =============================================
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

$nama = $_SESSION['nama'] ?? 'Admin';

// =============================================
// FUNGSI BANTU
// =============================================
function e($value)
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function rupiah($angka)
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function queryPesanan($conn, $sql)
{
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        error_log("Query pesanan gagal: " . mysqli_error($conn));
        return false;
    }

    return $result;
}

function labelStatus($status)
{
    $labels = [
        'menunggu_pembayaran' => 'Menunggu Pembayaran',
        'diproses' => 'Diproses',
        'sedang_disiapkan' => 'Sedang Disiapkan',
        'siap_diambil' => 'Siap Diambil',
        'selesai' => 'Selesai',
        'dibatalkan' => 'Dibatalkan',
        'menunggu' => 'Menunggu Pembayaran',
        'dibayar' => 'Dibayar',
        'gagal' => 'Gagal',
        'sudah_bayar' => 'Sudah Dibayar',
        'belum_bayar' => 'Belum Dibayar'
    ];

    return $labels[$status] ?? ucfirst(str_replace('_', ' ', (string)$status));
}

function kelasStatus($status)
{
    $kelas = [
        'menunggu_pembayaran' => 'pending',
        'menunggu' => 'pending',
        'diproses' => 'processing',
        'sedang_disiapkan' => 'preparing',
        'siap_diambil' => 'ready',
        'selesai' => 'completed',
        'dibatalkan' => 'cancelled',
        'dibayar' => 'paid',
        'sudah_bayar' => 'paid',
        'belum_bayar' => 'pending',
        'gagal' => 'cancelled'
    ];

    return $kelas[$status] ?? 'neutral';
}

// =============================================
// BACA STATUS YANG DIDUKUNG DATABASE
// =============================================
$status_valid = [];

$hasil_enum = queryPesanan(
    $conn,
    "SHOW COLUMNS FROM pesanan LIKE 'status_pesanan'"
);

if ($hasil_enum && ($kolom = mysqli_fetch_assoc($hasil_enum))) {
    if (preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $kolom['Type'], $matches)) {
        $status_valid = $matches[1];
    }
}

if (empty($status_valid)) {
    $status_valid = [
        'menunggu_pembayaran',
        'diproses',
        'sedang_disiapkan',
        'siap_diambil',
        'selesai',
        'dibatalkan'
    ];
}

// =============================================
// BANTU: AMBIL SATU PESANAN ONLINE
// =============================================
function ambilPesananOnline($conn, $id)
{
    $stmt = mysqli_prepare($conn, "SELECT * FROM pesanan WHERE id = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }
    mysqli_stmt_bind_param($stmt, "i", $id);
    mysqli_stmt_execute($stmt);
    $data = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $data ?: null;
}

function setFlash($type, $message)
{
    $_SESSION['pesanan_flash'] = ['type' => $type, 'message' => $message];
}

// =============================================
// PROSES AKSI PESANAN ONLINE
// (konfirmasi tunai, cek status QRIS Midtrans, ubah status)
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_pesanan = filter_var($_POST['id_pesanan'] ?? '', FILTER_VALIDATE_INT);
    $pesanan = $id_pesanan ? ambilPesananOnline($conn, $id_pesanan) : null;

    if (!$pesanan) {
        setFlash('error', 'Pesanan tidak ditemukan.');
        header("Location: pesanan.php");
        exit;
    }

    $sudah_dibayar = $pesanan['status_pembayaran'] === 'dibayar';
    $dibatalkan = $pesanan['status_pesanan'] === 'dibatalkan';

    // --- Konfirmasi pembayaran tunai ---
    if (isset($_POST['konfirmasi_tunai'])) {
        if ($dibatalkan) {
            setFlash('error', 'Pesanan sudah dibatalkan, pembayaran tidak dapat dikonfirmasi.');
        } elseif ($pesanan['metode_pembayaran'] !== 'cash') {
            setFlash('error', 'Pesanan ini dibayar lewat ' . payment_label($pesanan['metode_pembayaran']) . ', bukan tunai.');
        } elseif ($sudah_dibayar) {
            setFlash('error', 'Pesanan ini sudah ditandai dibayar.');
        } else {
            order_mark_paid($conn, $id_pesanan);
            setFlash('success', 'Pembayaran tunai dikonfirmasi. Pesanan masuk ke status Diproses.');
        }
        header("Location: pesanan.php");
        exit;
    }

    // --- Cek status QRIS langsung ke Midtrans ---
    if (isset($_POST['cek_midtrans'])) {
        if ($pesanan['metode_pembayaran'] !== 'qris') {
            setFlash('error', 'Pesanan ini bukan pembayaran QRIS.');
        } elseif ($sudah_dibayar || $dibatalkan) {
            setFlash('error', 'Status pesanan ini sudah final.');
        } elseif (!mt_ready()) {
            setFlash('error', 'Kunci Midtrans belum dikonfigurasi (config/config.local.php).');
        } else {
            $hasil = mt_sync_order($conn, $pesanan);
            if ($hasil === 'dibayar') {
                setFlash('success', 'Pembayaran QRIS sudah diterima Midtrans. Pesanan masuk ke status Diproses.');
            } elseif ($hasil === 'gagal') {
                setFlash('error', 'Pembayaran QRIS gagal/kedaluwarsa. Pesanan dibatalkan dan stok dikembalikan.');
            } else {
                setFlash('success', 'Pelanggan belum menyelesaikan pembayaran QRIS.');
            }
        }
        header("Location: pesanan.php");
        exit;
    }

    // --- Ubah status pesanan ---
    if (isset($_POST['ubah_status'])) {
        $status_baru = $_POST['status_pesanan'] ?? '';

        if (!in_array($status_baru, $status_valid, true)) {
            setFlash('error', 'Data status tidak valid.');
        } elseif ($dibatalkan) {
            setFlash('error', 'Pesanan yang sudah dibatalkan tidak dapat diubah lagi.');
        } elseif ($status_baru === 'dibatalkan') {
            // Batalkan lewat fungsi bersama agar stok produk ikut dikembalikan
            if (order_cancel($conn, $id_pesanan, 'dibatalkan admin')) {
                setFlash('success', 'Pesanan dibatalkan dan stok produk dikembalikan.');
            } else {
                setFlash('error', 'Pesanan gagal dibatalkan.');
            }
        } elseif (!$sudah_dibayar && $status_baru !== 'menunggu_pembayaran') {
            $petunjuk = $pesanan['metode_pembayaran'] === 'qris'
                ? 'Tunggu pelanggan menyelesaikan pembayaran QRIS.'
                : 'Konfirmasi pembayaran tunai terlebih dahulu.';
            setFlash('error', 'Pesanan belum dibayar. ' . $petunjuk);
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE pesanan SET status_pesanan = ? WHERE id = ?");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, "si", $status_baru, $id_pesanan);
                if (mysqli_stmt_execute($stmt)) {
                    setFlash('success', 'Status pesanan berhasil diperbarui.');
                } else {
                    setFlash('error', 'Status gagal diperbarui.');
                }
                mysqli_stmt_close($stmt);
            } else {
                setFlash('error', 'Tidak dapat memproses perubahan status.');
            }
        }
        header("Location: pesanan.php");
        exit;
    }

    header("Location: pesanan.php");
    exit;
}

// =============================================
// SINKRON PESANAN QRIS YANG LEWAT BATAS WAKTU BAYAR
// (membantu saat webhook Midtrans tidak sampai, mis. di localhost)
// =============================================
if (mt_ready()) {
    $batas_menit = (int) app_config('midtrans.expiry_minutes', 60) + 2;
    $res_kadaluarsa = queryPesanan(
        $conn,
        "SELECT * FROM pesanan
         WHERE metode_pembayaran = 'qris'
           AND status_pembayaran = 'menunggu'
           AND status_pesanan = 'menunggu_pembayaran'
           AND created_at < (NOW() - INTERVAL {$batas_menit} MINUTE)
         ORDER BY created_at ASC
         LIMIT 5"
    );

    if ($res_kadaluarsa) {
        while ($p_kadaluarsa = mysqli_fetch_assoc($res_kadaluarsa)) {
            mt_sync_order($conn, $p_kadaluarsa);
        }
    }
}

// =============================================
// AMBIL NOTIFIKASI
// =============================================
$flash = $_SESSION['pesanan_flash'] ?? null;
unset($_SESSION['pesanan_flash']);

// =============================================
// AMBIL PESANAN ONLINE DAN POS
// =============================================
$sql_pesanan = "
    SELECT
        p.id AS id_sumber,
        p.nomor_pesanan,
        p.nomor_antrean,
        p.tipe_pesanan,
        p.nomor_meja,
        p.sumber_pesanan,
        p.status_pembayaran,
        p.status_pesanan,
        p.subtotal,
        p.diskon,
        p.total,
        p.metode_pembayaran,
        p.catatan,
        p.created_at,
        'online' AS jenis_data
    FROM pesanan p

    UNION ALL

    SELECT
        t.id_transaksi AS id_sumber,
        t.nomor_pesanan,
        NULL AS nomor_antrean,
        t.tipe_pesanan,
        t.nomor_meja,
        'pos' AS sumber_pesanan,
        CASE
            WHEN t.status_pembayaran = 'sudah_bayar'
                THEN 'dibayar'
            ELSE 'menunggu'
        END AS status_pembayaran,
        CASE
            WHEN t.status_pembayaran = 'sudah_bayar'
                THEN 'selesai'
            ELSE 'menunggu_pembayaran'
        END AS status_pesanan,
        t.total AS subtotal,
        0 AS diskon,
        t.total,
        t.metode_pembayaran,
        NULL AS catatan,
        t.created_at,
        'pos' AS jenis_data
    FROM transaksi t

    ORDER BY created_at DESC
";

$hasil_pesanan = queryPesanan($conn, $sql_pesanan);
$semua_pesanan = [];

if ($hasil_pesanan) {
    while ($row = mysqli_fetch_assoc($hasil_pesanan)) {
        $semua_pesanan[] = $row;
    }
}

// =============================================
// PENCARIAN DAN FILTER
// =============================================
$cari = trim($_GET['cari'] ?? '');
$filter_tipe = $_GET['tipe'] ?? '';
$filter_bayar = $_GET['pembayaran'] ?? '';
$filter_status = $_GET['status'] ?? '';

$daftar_pesanan = [];

foreach ($semua_pesanan as $row) {
    if (
        $cari !== '' &&
        stripos((string)$row['nomor_pesanan'], $cari) === false
    ) {
        continue;
    }

    if ($filter_tipe !== '' && $row['tipe_pesanan'] !== $filter_tipe) {
        continue;
    }

    if (
        $filter_bayar !== '' &&
        $row['status_pembayaran'] !== $filter_bayar
    ) {
        continue;
    }

    if (
        $filter_status !== '' &&
        $row['status_pesanan'] !== $filter_status
    ) {
        continue;
    }

    $daftar_pesanan[] = $row;
}

// =============================================
// RINGKASAN PESANAN
// =============================================
$total_pesanan = count($semua_pesanan);
$total_pending = 0;
$total_diproses = 0;
$total_selesai = 0;
$total_dibatalkan = 0;
$total_pendapatan = 0;

foreach ($semua_pesanan as $row) {
    $status = $row['status_pesanan'];

    if (in_array($status, ['menunggu_pembayaran', 'menunggu'], true)) {
        $total_pending++;
    }

    if (in_array($status, ['diproses', 'sedang_disiapkan'], true)) {
        $total_diproses++;
    }

    if ($status === 'selesai') {
        $total_selesai++;
    }

    if ($status === 'dibatalkan') {
        $total_dibatalkan++;
    }

    if (
        in_array($row['status_pembayaran'], ['dibayar', 'sudah_bayar'], true)
        && $status !== 'dibatalkan'
    ) {
        $total_pendapatan += (float)$row['total'];
    }
}

// =============================================
// DETAIL PESANAN
// =============================================
$detail_pesanan = null;
$detail_item = [];
$detail_bayar = null;
$error_detail = '';

if (isset($_GET['detail'], $_GET['id'])) {
    $jenis_detail = $_GET['detail'];
    $id_detail = filter_var($_GET['id'], FILTER_VALIDATE_INT);

    if ($id_detail && in_array($jenis_detail, ['online', 'pos'], true)) {
        if ($jenis_detail === 'online') {
            $stmt = mysqli_prepare(
                $conn,
                "SELECT * FROM pesanan WHERE id = ? LIMIT 1"
            );
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "SELECT * FROM transaksi WHERE id_transaksi = ? LIMIT 1"
            );
        }

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id_detail);
            mysqli_stmt_execute($stmt);

            $result_detail = mysqli_stmt_get_result($stmt);
            $detail_pesanan = mysqli_fetch_assoc($result_detail);

            mysqli_stmt_close($stmt);
        }

        if ($detail_pesanan && $jenis_detail === 'online') {
            $stmt_bayar = mysqli_prepare(
                $conn,
                "SELECT payment_type, midtrans_status, paid_at
                 FROM pembayaran
                 WHERE pesanan_id = ?
                 ORDER BY id DESC LIMIT 1"
            );
            if ($stmt_bayar) {
                mysqli_stmt_bind_param($stmt_bayar, "i", $id_detail);
                mysqli_stmt_execute($stmt_bayar);
                $detail_bayar = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_bayar)) ?: null;
                mysqli_stmt_close($stmt_bayar);
            }
        }

        if ($detail_pesanan) {
            if ($jenis_detail === 'online') {
                $stmt_item = mysqli_prepare(
                    $conn,
                    "SELECT nama_produk, harga, jumlah, subtotal
                     FROM detail_pesanan
                     WHERE pesanan_id = ?"
                );
            } else {
                $stmt_item = mysqli_prepare(
                    $conn,
                    "SELECT nama_produk, harga, jumlah, subtotal
                     FROM transaksi_detail
                     WHERE id_transaksi = ?"
                );
            }

            if ($stmt_item) {
                mysqli_stmt_bind_param($stmt_item, "i", $id_detail);
                mysqli_stmt_execute($stmt_item);

                $result_item = mysqli_stmt_get_result($stmt_item);

                while ($item = mysqli_fetch_assoc($result_item)) {
                    $detail_item[] = $item;
                }

                mysqli_stmt_close($stmt_item);
            }
        } else {
            $error_detail = 'Detail pesanan tidak ditemukan.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan - Pempek Leny</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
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

        /* SIDEBAR: UKURAN TETAP SEPERTI DASHBOARD */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 240px;
            min-width: 240px;
            max-width: 240px;
            height: 100vh;
            background: #6f3003;
            color: white;
            padding: 25px 17px;
            z-index: 100;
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
            white-space: nowrap;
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
            width: 100%;
            color: white;
            text-decoration: none;
            padding: 11px 13px;
            border-radius: 8px;
            font-size: 12px;
            margin-bottom: 4px;
            white-space: nowrap;
        }

        .menu a:hover,
        .menu a.active {
            background: rgba(255, 255, 255, .15);
        }

        .icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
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
            border: 1px solid rgba(255, 255, 255, .3);
            color: white;
            text-decoration: none;
            border-radius: 8px;
            padding: 10px;
            font-size: 11px;
        }

        /* KONTEN UTAMA */
        
/* MAIN - SIDEBAR TETAP 240PX */

.main {
    margin-left: 240px;
    width: calc(100% - 240px);
    min-width: 0;
    padding: 8px 30px 30px;
    box-sizing: border-box;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-top: 0;
    margin-bottom: 25px;
    padding-top: 0;
}

.topbar h2 {
    font-size: 24px;
    line-height: 1.4;
    color: #3f291c;
    margin: 0;
}


.topbar p {
    color: #8c7b70;
    font-size: 11px;
    margin-top: 4px;
    line-height: 1.5;
}


        .profile {
            background: white;
            padding: 8px 14px;
            border-radius: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 3px 15px rgba(0, 0, 0, .05);
            flex-shrink: 0;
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

        /* RINGKASAN */
        .cards {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 22px;
        }

        .summary-card {
            background: white;
            padding: 19px;
            border-radius: 13px;
            box-shadow: 0 4px 18px rgba(0, 0, 0, .04);
            min-width: 0;
        }

        .summary-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }

        .summary-title {
            color: #8c7b70;
            font-size: 10px;
        }

        .summary-icon {
            width: 34px;
            height: 34px;
            border-radius: 10px;
            background: #f5e8dc;
            color: #8B3E05;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
            flex-shrink: 0;
        }

        .summary-value {
            font-size: 25px;
            font-weight: 700;
            color: #542b12;
            margin-top: 8px;
            overflow-wrap: anywhere;
        }

        .summary-note {
            color: #8c7b70;
            font-size: 9px;
            margin-top: 3px;
        }

        /* PANEL */
        .panel {
            background: white;
            border-radius: 13px;
            padding: 22px;
            box-shadow: 0 4px 18px rgba(0, 0, 0, .04);
            min-width: 0;
        }

        .panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }

        .panel-heading h3 {
            font-size: 16px;
            color: #542b12;
        }

        .panel-heading p {
            font-size: 10px;
            color: #8c7b70;
            margin-top: 4px;
        }

        .count-label {
            background: #f5e8dc;
            color: #8B3E05;
            border-radius: 20px;
            padding: 6px 11px;
            font-size: 10px;
            white-space: nowrap;
        }

        /* FILTER */
        .filter-form {
            display: grid;
            grid-template-columns: minmax(180px, 1fr) 145px 165px 175px auto;
            gap: 9px;
            margin-bottom: 17px;
        }

        .filter-form input,
        .filter-form select {
            width: 100%;
            min-width: 0;
            height: 39px;
            border: 1px solid #e8e1db;
            border-radius: 8px;
            padding: 0 11px;
            background: white;
            color: #4c392d;
            font-family: inherit;
            font-size: 10px;
            outline: none;
        }

        .filter-form input:focus,
        .filter-form select:focus {
            border-color: #9b592e;
        }

        .btn {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 6px;
            border: none;
            border-radius: 8px;
            padding: 10px 13px;
            font-family: inherit;
            font-size: 10px;
            font-weight: 500;
            text-decoration: none;
            cursor: pointer;
            white-space: nowrap;
        }

        .btn-primary {
            background: #8B3E05;
            color: white;
        }

        .btn-primary:hover {
            background: #6f3003;
        }

        .btn-ok {
            background: #2f7d46;
            color: white;
        }

        .btn-ok:hover {
            background: #256338;
        }

        .btn-light {
            background: #f5f0eb;
            color: #67452e;
        }

        .btn-light:hover {
            background: #eaded3;
        }

        /* TAB STATUS */
        .status-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 15px;
        }

        .status-tab {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 1px solid #eee8e3;
            padding: 7px 11px;
            border-radius: 20px;
            color: #746459;
            font-size: 9px;
            text-decoration: none;
            background: white;
        }

        .status-tab.active {
            color: white;
            background: #6f3003;
            border-color: #6f3003;
        }

        .tab-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            background: #c6b9ad;
        }

        .status-tab.active .tab-dot {
            background: white;
        }

        /* TABEL PESANAN */
        .table-wrap {
            width: 100%;
            overflow-x: auto;
            border: 1px solid #eee8e3;
            border-radius: 9px;
        }

        .order-table {
            width: 100%;
            min-width: 1050px;
            border-collapse: collapse;
            text-align: left;
        }

        .order-table thead {
            background: #faf8f6;
        }

        .order-table th {
            color: #998779;
            font-size: 9px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: .3px;
            padding: 14px 12px;
            border-bottom: 1px solid #eee8e3;
            white-space: nowrap;
        }

        .order-table td {
            padding: 14px 12px;
            border-bottom: 1px solid #f0ebe7;
            vertical-align: middle;
            font-size: 10px;
        }

        .order-table tbody tr:last-child td {
            border-bottom: none;
        }

        .order-table tbody tr:hover {
            background: #fdfbf9;
        }

        .order-number {
            font-weight: 700;
            color: #3f291c;
            white-space: nowrap;
        }

        .order-sub {
            color: #9a8a7e;
            font-size: 9px;
            margin-top: 4px;
        }

        .type-label {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #6e5949;
            white-space: nowrap;
        }

        .source-label {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 15px;
            background: #f5e8dc;
            color: #8B3E05;
            font-size: 9px;
        }

        .status-badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 9px;
            white-space: nowrap;
        }

        .status-pending {
            color: #a36a0a;
            background: #fff3d8;
        }

        .status-processing,
        .status-preparing {
            color: #2868b3;
            background: #e5f0ff;
        }

        .status-ready {
            color: #087d5b;
            background: #dcf8ec;
        }

        .status-completed,
        .status-paid {
            color: #07825a;
            background: #dcf8ec;
        }

        .status-cancelled {
            color: #b54152;
            background: #ffe5e8;
        }

        .status-neutral {
            color: #6c625a;
            background: #f0eeec;
        }

        .amount {
            color: #542b12;
            font-weight: 700;
            white-space: nowrap;
        }

        .date-text {
            white-space: nowrap;
            color: #6e5949;
        }

        .date-sub {
            color: #9a8a7e;
            font-size: 9px;
            margin-top: 3px;
        }

        .actions {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .actions .btn {
            padding: 7px 9px;
            font-size: 9px;
        }

        .status-form {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .status-form select {
            max-width: 145px;
            min-width: 125px;
            height: 31px;
            border: 1px solid #e8e1db;
            border-radius: 6px;
            padding: 0 5px;
            font-family: inherit;
            font-size: 9px;
            background: white;
            color: #4c392d;
        }

        .empty-state {
            padding: 45px 15px;
            text-align: center;
            color: #9a8a7e;
        }

        .empty-icon {
            font-size: 32px;
            margin-bottom: 10px;
        }

        .empty-state h4 {
            font-size: 13px;
            color: #67452e;
            margin-bottom: 5px;
        }

        .empty-state p {
            font-size: 10px;
        }

        /* NOTIFIKASI */
        .alert {
            padding: 12px 15px;
            border-radius: 8px;
            font-size: 11px;
            margin-bottom: 17px;
        }

        .alert-success {
            background: #e1f7ec;
            color: #087d5b;
            border: 1px solid #c7eedc;
        }

        .alert-error {
            background: #ffebeb;
            color: #a52c39;
            border: 1px solid #f7d1d4;
        }

        /* DETAIL PESANAN */
        .detail-panel {
            margin-bottom: 20px;
            border: 1px solid #eaded3;
        }

        .detail-info {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }

        .detail-field {
            background: #faf7f4;
            padding: 13px;
            border-radius: 8px;
            min-width: 0;
        }

        .detail-field span {
            display: block;
            font-size: 9px;
            color: #8c7b70;
            margin-bottom: 5px;
        }

        .detail-field strong {
            font-size: 11px;
            color: #542b12;
            overflow-wrap: anywhere;
        }

        .detail-items {
            width: 100%;
            border-collapse: collapse;
        }

        .detail-items th,
        .detail-items td {
            padding: 11px 9px;
            border-bottom: 1px solid #eee8e3;
            text-align: left;
            font-size: 10px;
        }

        .detail-items th {
            color: #8c7b70;
            font-weight: 600;
        }

        .detail-total {
            text-align: right;
            font-weight: 700;
            color: #542b12;
            padding-top: 15px;
        }

        .detail-footer {
            margin-top: 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        /* RESPONSIVE: SIDEBAR TIDAK BERUBAH UKURAN */
        @media (max-width: 1200px) {
            .main {
                padding: 20px 24px 24px;
            }

            .cards {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .filter-form {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .filter-form input {
                grid-column: 1 / -1;
            }
        }

        @media (max-width: 700px) {
            .main {
                padding: 18px;
            }

            .topbar {
                align-items: flex-start;
            }

            .topbar h2 {
                font-size: 21px;
            }

            .profile {
                padding: 6px 9px;
            }

            .profile span {
                display: none;
            }

            .cards {
                gap: 10px;
            }

            .summary-card {
                padding: 13px;
            }

            .summary-value {
                font-size: 19px;
            }

            .panel {
                padding: 15px;
            }

            .detail-info {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
    </style>
</head>

<body>

<!-- SIDEBAR -->
<aside class="sidebar">
    <div class="logo">
        <h1>Pempek Leny</h1>
        <p>ADMINISTRATOR</p>
    </div>

    <div class="menu-title">Menu Utama</div>

    <nav class="menu">
        <a href="dashboard.php">
            <span class="icon">⌂</span>
            Dashboard
        </a>

        <a href="produk/index.php">
            <span class="icon">▣</span>
            Menu &amp; Produk
        </a>

        <a href="pesanan.php" class="active">
            <span class="icon">🛒</span>
            Pesanan
        </a>

        <a href="kasir.php">
            <span class="icon">▤</span>
            Kasir / POS
        </a>

        <a href="promo.php">
            <span class="icon">🏷</span>
            Promo
        </a>

        <a href="inventory.php">
            <span class="icon">📦</span>
            Inventory
        </a>
    </nav>

    <div class="menu-title">Keuangan &amp; Laporan</div>

    <nav class="menu">
        <a href="keuangan.php">
            <span class="icon">Rp</span>
            Keuangan
        </a>

        <a href="laporan.php">
            <span class="icon">▥</span>
            Laporan
        </a>
    </nav>

    <div class="menu-title">Sistem</div>

    <nav class="menu">
        <a href="pengaturan.php">
            <span class="icon">⚙</span>
            Pengaturan
        </a>
    </nav>

    <div class="logout">
        <a href="../auth/logout.php">↪ Logout</a>
    </div>
</aside>

<!-- KONTEN UTAMA -->
<main class="main">

    <header class="topbar">
        <div>
            <h2>Pesanan</h2>
            <p>Kelola pesanan online dan transaksi kasir Pempek Leny.</p>
        </div>

        <div class="profile">
            <div class="avatar">
                <?= e(strtoupper(substr($nama, 0, 1))); ?>
            </div>

            <span><?= e($nama); ?></span>
        </div>
    </header>

    <?php if ($flash): ?>
        <div class="alert <?= $flash['type'] === 'success' ? 'alert-success' : 'alert-error'; ?>">
            <?= e($flash['message']); ?>
        </div>
    <?php endif; ?>

    <!-- RINGKASAN PESANAN -->
    <section class="cards">

        <div class="summary-card">
            <div class="summary-top">
                <div class="summary-title">Total Pesanan</div>
                <div class="summary-icon">▤</div>
            </div>

            <div class="summary-value">
                <?= number_format($total_pesanan, 0, ',', '.'); ?>
            </div>

            <div class="summary-note">Online dan kasir / POS</div>
        </div>

        <div class="summary-card">
            <div class="summary-top">
                <div class="summary-title">Menunggu Pembayaran</div>
                <div class="summary-icon">◷</div>
            </div>

            <div class="summary-value">
                <?= number_format($total_pending, 0, ',', '.'); ?>
            </div>

            <div class="summary-note">Perlu diperhatikan</div>
        </div>

        <div class="summary-card">
            <div class="summary-top">
                <div class="summary-title">Sedang Diproses</div>
                <div class="summary-icon">◉</div>
            </div>

            <div class="summary-value">
                <?= number_format($total_diproses, 0, ',', '.'); ?>
            </div>

            <div class="summary-note">Diproses atau disiapkan</div>
        </div>

        <div class="summary-card">
            <div class="summary-top">
                <div class="summary-title">Pesanan Selesai</div>
                <div class="summary-icon">✓</div>
            </div>

            <div class="summary-value">
                <?= number_format($total_selesai, 0, ',', '.'); ?>
            </div>

            <div class="summary-note">
                Pendapatan dibayar: <?= rupiah($total_pendapatan); ?>
            </div>
        </div>

    </section>

    <!-- DETAIL PESANAN -->
    <?php if (isset($_GET['detail'])): ?>
        <section class="panel detail-panel">

            <div class="panel-heading">
                <div>
                    <h3>Detail Pesanan</h3>
                    <p>Rincian produk dan informasi transaksi.</p>
                </div>

                <a href="pesanan.php" class="btn btn-light">
                    ← Kembali ke Pesanan
                </a>
            </div>

            <?php if ($detail_pesanan): ?>

                <div class="detail-info">

                    <div class="detail-field">
                        <span>Nomor Pesanan</span>
                        <strong>
                            <?= e($detail_pesanan['nomor_pesanan'] ?? '-'); ?>
                        </strong>
                    </div>

                    <div class="detail-field">
                        <span>Tipe Pesanan</span>
                        <strong>
                            <?= e(
                                ($detail_pesanan['tipe_pesanan'] ?? '') === 'dine_in'
                                ? 'Makan di Tempat'
                                : 'Bawa Pulang'
                            ); ?>
                        </strong>
                    </div>

                    <div class="detail-field">
                        <span>Nomor Meja</span>
                        <strong>
                            <?= e($detail_pesanan['nomor_meja'] ?? '-'); ?>
                        </strong>
                    </div>

                    <div class="detail-field">
                        <span>Metode Pembayaran</span>
                        <strong>
                            <?= e(payment_label($detail_pesanan['metode_pembayaran'] ?? '')); ?>
                        </strong>
                    </div>

                    <div class="detail-field">
                        <span>Waktu Pesanan</span>
                        <strong>
                            <?= e(
                                !empty($detail_pesanan['created_at'])
                                ? date('d/m/Y H:i', strtotime($detail_pesanan['created_at']))
                                : '-'
                            ); ?>
                        </strong>
                    </div>

                    <div class="detail-field">
                        <span>Status Pembayaran</span>
                        <strong>
                            <?= e(labelStatus($detail_pesanan['status_pembayaran'] ?? '')); ?>
                        </strong>
                    </div>

                    <?php if ($detail_bayar && ($detail_pesanan['metode_pembayaran'] ?? '') === 'qris'): ?>
                        <div class="detail-field">
                            <span>Status Midtrans</span>
                            <strong>
                                <?= e($detail_bayar['midtrans_status'] ?: 'belum dibayar'); ?>
                                <?= !empty($detail_bayar['payment_type']) ? ' (' . e($detail_bayar['payment_type']) . ')' : ''; ?>
                            </strong>
                        </div>
                    <?php endif; ?>

                    <?php if ($detail_bayar && !empty($detail_bayar['paid_at'])): ?>
                        <div class="detail-field">
                            <span>Waktu Dibayar</span>
                            <strong>
                                <?= e(date('d/m/Y H:i', strtotime($detail_bayar['paid_at']))); ?>
                            </strong>
                        </div>
                    <?php endif; ?>

                </div>

                <h4 style="font-size:13px;color:#542b12;margin-bottom:12px;">
                    Produk yang Dipesan
                </h4>

                <div class="table-wrap">
                    <table class="detail-items">
                        <thead>
                            <tr>
                                <th>Nama Produk</th>
                                <th>Harga</th>
                                <th>Jumlah</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (count($detail_item) > 0): ?>
                                <?php foreach ($detail_item as $item): ?>
                                    <tr>
                                        <td><?= e($item['nama_produk']); ?></td>
                                        <td><?= rupiah($item['harga']); ?></td>
                                        <td>
                                            <?= number_format((int)$item['jumlah'], 0, ',', '.'); ?>
                                        </td>
                                        <td><?= rupiah($item['subtotal']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" style="text-align:center;color:#999;">
                                        Tidak ada rincian produk.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="detail-total">
                    Total Pesanan: <?= rupiah($detail_pesanan['total'] ?? 0); ?>
                </div>

                <?php if (!empty($detail_pesanan['catatan'])): ?>
                    <div class="detail-field" style="margin-top:15px;">
                        <span>Catatan Pelanggan</span>
                        <strong><?= e($detail_pesanan['catatan']); ?></strong>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <p style="font-size:11px;color:#a52c39;">
                    <?= e($error_detail ?: 'Detail pesanan tidak ditemukan.'); ?>
                </p>
            <?php endif; ?>

        </section>
    <?php endif; ?>

    <!-- DAFTAR PESANAN -->
    <section class="panel">

        <div class="panel-heading">
            <div>
                <h3>Semua Pesanan</h3>
                <p>Pantau pembayaran, proses pesanan, dan penyelesaian transaksi.</p>
            </div>

            <span class="count-label">
                <?= number_format(count($daftar_pesanan), 0, ',', '.'); ?> pesanan
            </span>
        </div>

        <!-- FILTER -->
        <form action="pesanan.php" method="GET" class="filter-form">

            <input
                type="text"
                name="cari"
                placeholder="Cari nomor pesanan..."
                value="<?= e($cari); ?>"
            >

            <select name="tipe">
                <option value="">Semua Tipe</option>

                <option value="dine_in" <?= $filter_tipe === 'dine_in' ? 'selected' : ''; ?>>
                    Makan di Tempat
                </option>

                <option value="take_away" <?= $filter_tipe === 'take_away' ? 'selected' : ''; ?>>
                    Bawa Pulang
                </option>
            </select>

            <select name="pembayaran">
                <option value="">Semua Pembayaran</option>

                <option value="menunggu" <?= $filter_bayar === 'menunggu' ? 'selected' : ''; ?>>
                    Menunggu
                </option>

                <option value="dibayar" <?= $filter_bayar === 'dibayar' ? 'selected' : ''; ?>>
                    Dibayar
                </option>

                <option value="sudah_bayar" <?= $filter_bayar === 'sudah_bayar' ? 'selected' : ''; ?>>
                    Sudah Dibayar (POS)
                </option>

                <option value="belum_bayar" <?= $filter_bayar === 'belum_bayar' ? 'selected' : ''; ?>>
                    Belum Dibayar (POS)
                </option>

                <option value="gagal" <?= $filter_bayar === 'gagal' ? 'selected' : ''; ?>>
                    Gagal
                </option>
            </select>

            <select name="status">
                <option value="">Semua Status</option>

                <?php foreach ($status_valid as $status): ?>
                    <option
                        value="<?= e($status); ?>"
                        <?= $filter_status === $status ? 'selected' : ''; ?>
                    >
                        <?= e(labelStatus($status)); ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn btn-primary">
                ⌕ Cari
            </button>

        </form>

        <!-- TAB STATUS -->
        <div class="status-tabs">

            <a
                href="pesanan.php"
                class="status-tab <?= $filter_status === '' ? 'active' : ''; ?>"
            >
                <span class="tab-dot"></span>
                Semua (<?= $total_pesanan; ?>)
            </a>

            <?php
            $tab_status = [
                'menunggu_pembayaran' => 'Menunggu Pembayaran',
                'diproses' => 'Diproses',
                'sedang_disiapkan' => 'Disiapkan',
                'siap_diambil' => 'Siap Diambil',
                'selesai' => 'Selesai',
                'dibatalkan' => 'Dibatalkan'
            ];
            ?>

            <?php foreach ($tab_status as $nilai_status => $label_status): ?>
                <?php if (in_array($nilai_status, $status_valid, true)): ?>

                    <?php
                    $jumlah_tab = 0;

                    foreach ($semua_pesanan as $item_pesanan) {
                        if ($item_pesanan['status_pesanan'] === $nilai_status) {
                            $jumlah_tab++;
                        }
                    }
                    ?>

                    <a
                        href="pesanan.php?status=<?= urlencode($nilai_status); ?>"
                        class="status-tab <?= $filter_status === $nilai_status ? 'active' : ''; ?>"
                    >
                        <span class="tab-dot"></span>
                        <?= e($label_status); ?> (<?= $jumlah_tab; ?>)
                    </a>

                <?php endif; ?>
            <?php endforeach; ?>

        </div>

        <!-- TABEL -->
        <div class="table-wrap">

            <table class="order-table">

                <thead>
                    <tr>
                        <th>Nomor Pesanan</th>
                        <th>Sumber</th>
                        <th>Tipe Pesanan</th>
                        <th>Antrean / Meja</th>
                        <th>Status Pesanan</th>
                        <th>Total</th>
                        <th>Pembayaran</th>
                        <th>Tanggal &amp; Waktu</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($daftar_pesanan) > 0): ?>

                    <?php foreach ($daftar_pesanan as $row): ?>

                        <?php
                        $is_online = $row['jenis_data'] === 'online';
                        $status = $row['status_pesanan'];
                        $status_bayar = $row['status_pembayaran'];
                        ?>

                        <tr>

                            <td>
                                <div class="order-number">
                                    #<?= e($row['nomor_pesanan']); ?>
                                </div>

                                <div class="order-sub">
                                    <?= $is_online ? 'Pesanan pelanggan' : 'Transaksi kasir'; ?>
                                </div>
                            </td>

                            <td>
                                <span class="source-label">
                                    <?= $is_online ? 'Online' : 'POS'; ?>
                                </span>
                            </td>

                            <td>
                                <span class="type-label">
                                    <?= ($row['tipe_pesanan'] ?? '') === 'dine_in'
                                        ? '♧ Makan di Tempat'
                                        : '▣ Bawa Pulang'; ?>
                                </span>
                            </td>

                            <td>
                                <?php if (!empty($row['nomor_antrean'])): ?>
                                    <div class="order-number">
                                        Antrean <?= e($row['nomor_antrean']); ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($row['nomor_meja'])): ?>
                                    <div class="order-sub">
                                        Meja <?= e($row['nomor_meja']); ?>
                                    </div>
                                <?php elseif (empty($row['nomor_antrean'])): ?>
                                    <span style="color:#9a8a7e;">-</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="status-badge status-<?= e(kelasStatus($status)); ?>">
                                    <?= e(labelStatus($status)); ?>
                                </span>
                            </td>

                            <td>
                                <span class="amount">
                                    <?= rupiah($row['total']); ?>
                                </span>
                            </td>

                            <td>
                                <span class="status-badge status-<?= e(kelasStatus($status_bayar)); ?>">
                                    <?= e(labelStatus($status_bayar)); ?>
                                </span>

                                <div class="order-sub">
                                    <?= e(payment_label($row['metode_pembayaran'] ?? '')); ?>
                                </div>
                            </td>

                            <td>
                                <div class="date-text">
                                    <?= e(
                                        !empty($row['created_at'])
                                        ? date('H:i', strtotime($row['created_at']))
                                        : '-'
                                    ); ?>
                                </div>

                                <div class="date-sub">
                                    <?= e(
                                        !empty($row['created_at'])
                                        ? date('d M Y', strtotime($row['created_at']))
                                        : '-'
                                    ); ?>
                                </div>
                            </td>

                            <td>
                                <div class="actions">

                                    <a
                                        class="btn btn-light"
                                        href="pesanan.php?detail=<?= e($row['jenis_data']); ?>&amp;id=<?= (int)$row['id_sumber']; ?>"
                                    >
                                        Detail
                                    </a>

                                    <?php if ($is_online): ?>

                                        <?php
                                        $bayar_ok = $status_bayar === 'dibayar';
                                        $batal = $status === 'dibatalkan';
                                        $metode_row = $row['metode_pembayaran'] ?? '';
                                        ?>

                                        <?php if ($batal): ?>

                                            <span class="order-sub">Pesanan dibatalkan</span>

                                        <?php else: ?>

                                            <?php if (!$bayar_ok && $metode_row === 'cash'): ?>
                                                <form
                                                    action="pesanan.php"
                                                    method="POST"
                                                    onsubmit="return confirm('Konfirmasi pembayaran tunai sudah diterima?');"
                                                >
                                                    <input type="hidden" name="id_pesanan" value="<?= (int)$row['id_sumber']; ?>">
                                                    <button type="submit" name="konfirmasi_tunai" value="1" class="btn btn-ok">
                                                        Konfirmasi Tunai
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if (!$bayar_ok && $metode_row === 'qris'): ?>
                                                <form action="pesanan.php" method="POST">
                                                    <input type="hidden" name="id_pesanan" value="<?= (int)$row['id_sumber']; ?>">
                                                    <button type="submit" name="cek_midtrans" value="1" class="btn btn-light">
                                                        Cek QRIS
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <form
                                                action="pesanan.php"
                                                method="POST"
                                                class="status-form"
                                            >
                                                <input
                                                    type="hidden"
                                                    name="id_pesanan"
                                                    value="<?= (int)$row['id_sumber']; ?>"
                                                >

                                                <select
                                                    name="status_pesanan"
                                                    aria-label="Ubah status pesanan"
                                                >
                                                    <?php foreach ($status_valid as $status_option): ?>
                                                        <?php
                                                        // Pesanan yang belum dibayar hanya boleh tetap menunggu atau dibatalkan
                                                        if (
                                                            !$bayar_ok
                                                            && !in_array($status_option, ['menunggu_pembayaran', 'dibatalkan'], true)
                                                        ) {
                                                            continue;
                                                        }
                                                        ?>
                                                        <option
                                                            value="<?= e($status_option); ?>"
                                                            <?= $status === $status_option ? 'selected' : ''; ?>
                                                        >
                                                            <?= e(labelStatus($status_option)); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>

                                                <button
                                                    type="submit"
                                                    name="ubah_status"
                                                    value="1"
                                                    class="btn btn-primary"
                                                >
                                                    Simpan
                                                </button>
                                            </form>

                                        <?php endif; ?>

                                    <?php endif; ?>

                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="9">

                            <div class="empty-state">
                                <div class="empty-icon">▤</div>

                                <h4>Pesanan tidak ditemukan</h4>

                                <p>
                                    Belum ada pesanan yang cocok dengan pencarian atau filter kamu.
                                </p>

                                <a
                                    href="pesanan.php"
                                    class="btn btn-light"
                                    style="margin-top:12px;"
                                >
                                    Tampilkan Semua Pesanan
                                </a>
                            </div>

                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>
            </table>

        </div>
    </section>

</main>

</body>
</html>

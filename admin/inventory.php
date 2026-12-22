
<?php
session_start();
require_once "../config/database.php";

// ===============================
// CEK LOGIN
// ===============================
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

$nama = $_SESSION['nama'] ?? 'Admin';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn->set_charset("utf8mb4");

// ===============================
// FUNGSI BANTU
// ===============================
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rupiah($angka)
{
    return 'Rp ' . number_format((float)$angka, 0, ',', '.');
}

function statusStok($stok, $minimum)
{
    if ((float)$stok <= 0) {
        return 'habis';
    }

    if ((float)$stok <= (float)$minimum) {
        return 'menipis';
    }

    return 'tersedia';
}

function redirectInventory()
{
    header("Location: inventory.php");
    exit;
}

// ===============================
// TOKEN FORM
// ===============================
if (empty($_SESSION['inventory_csrf'])) {
    $_SESSION['inventory_csrf'] = bin2hex(random_bytes(32));
}

$pesan = '';
$jenis_pesan = 'success';

// ===============================
// PROSES FORM
// ===============================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (
            !isset($_POST['csrf_token']) ||
            !hash_equals(
                $_SESSION['inventory_csrf'],
                $_POST['csrf_token']
            )
        ) {
            throw new Exception(
                "Sesi formulir tidak valid. Silakan muat ulang halaman."
            );
        }

        $aksi = $_POST['aksi'] ?? '';

        // ===============================
        // TAMBAH INVENTARIS
        // ===============================
        if ($aksi === 'tambah') {
            $nama_bahan = trim($_POST['nama_bahan'] ?? '');
            $kategori = trim($_POST['kategori'] ?? '');
            $satuan = trim($_POST['satuan'] ?? '');
            $stok = (float)($_POST['stok_awal'] ?? 0);
            $stok_minimum = (float)($_POST['stok_minimum'] ?? 0);
            $harga_satuan = (float)($_POST['harga_satuan'] ?? 0);

            $kategori_valid = [
                'Bahan Baku',
                'Kemasan',
                'Operasional'
            ];

            if (
                $nama_bahan === '' ||
                $satuan === '' ||
                !in_array($kategori, $kategori_valid, true)
            ) {
                throw new Exception(
                    "Nama bahan, kategori, dan satuan wajib diisi."
                );
            }

            if (
                strlen($nama_bahan) > 150 ||
                strlen($satuan) > 30
            ) {
                throw new Exception(
                    "Nama bahan atau satuan terlalu panjang."
                );
            }

            if (
                $stok < 0 ||
                $stok_minimum < 0 ||
                $harga_satuan < 0
            ) {
                throw new Exception(
                    "Stok, stok minimum, dan harga tidak boleh negatif."
                );
            }

            $status = statusStok($stok, $stok_minimum);

            $conn->begin_transaction();

            $stmt = $conn->prepare("
                INSERT INTO inventory
                (
                    nama_bahan,
                    satuan,
                    stok,
                    stok_minimum,
                    harga_satuan,
                    status,
                    kategori
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "ssdddss",
                $nama_bahan,
                $satuan,
                $stok,
                $stok_minimum,
                $harga_satuan,
                $status,
                $kategori
            );

            $stmt->execute();
            $id_baru = $conn->insert_id;
            $stmt->close();

            // Catat stok awal sebagai stok masuk
            if ($stok > 0) {
                $keterangan = "Pencatatan stok awal inventaris";

                $stmt = $conn->prepare("
                    INSERT INTO inventory_transaksi
                    (
                        id_inventory,
                        jenis,
                        jumlah,
                        stok_sebelum,
                        stok_sesudah,
                        keterangan
                    )
                    VALUES (?, 'masuk', ?, 0, ?, ?)
                ");

                $stmt->bind_param(
                    "idds",
                    $id_baru,
                    $stok,
                    $stok,
                    $keterangan
                );

                $stmt->execute();
                $stmt->close();
            }

            $conn->commit();

            $_SESSION['inventory_flash'] = [
                'jenis' => 'success',
                'pesan' => 'Inventaris berhasil ditambahkan.'
            ];

            redirectInventory();
        }

        // ===============================
        // EDIT INVENTARIS
        // ===============================
        elseif ($aksi === 'edit') {
            $id = (int)($_POST['id_inventory'] ?? 0);
            $nama_bahan = trim($_POST['nama_bahan'] ?? '');
            $kategori = trim($_POST['kategori'] ?? '');
            $satuan = trim($_POST['satuan'] ?? '');
            $stok_minimum = (float)($_POST['stok_minimum'] ?? 0);
            $harga_satuan = (float)($_POST['harga_satuan'] ?? 0);

            $kategori_valid = [
                'Bahan Baku',
                'Kemasan',
                'Operasional'
            ];

            if (
                $id <= 0 ||
                $nama_bahan === '' ||
                $satuan === '' ||
                !in_array($kategori, $kategori_valid, true)
            ) {
                throw new Exception(
                    "Data inventaris yang diubah belum lengkap."
                );
            }

            if (
                strlen($nama_bahan) > 150 ||
                strlen($satuan) > 30 ||
                $stok_minimum < 0 ||
                $harga_satuan < 0
            ) {
                throw new Exception(
                    "Periksa kembali nama, satuan, stok minimum, dan harga."
                );
            }

            $conn->begin_transaction();

            $stmt = $conn->prepare("
                SELECT stok
                FROM inventory
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $id);
            $stmt->execute();
            $data_edit = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$data_edit) {
                throw new Exception(
                    "Data inventaris tidak ditemukan."
                );
            }

            $stok_sekarang = (float)$data_edit['stok'];
            $status = statusStok($stok_sekarang, $stok_minimum);

            $stmt = $conn->prepare("
                UPDATE inventory
                SET
                    nama_bahan = ?,
                    kategori = ?,
                    satuan = ?,
                    stok_minimum = ?,
                    harga_satuan = ?,
                    status = ?
                WHERE id = ?
            ");

            $stmt->bind_param(
                "sssddsi",
                $nama_bahan,
                $kategori,
                $satuan,
                $stok_minimum,
                $harga_satuan,
                $status,
                $id
            );

            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $_SESSION['inventory_flash'] = [
                'jenis' => 'success',
                'pesan' => 'Data inventaris berhasil diperbarui.'
            ];

            redirectInventory();
        }

        // ===============================
        // TRANSAKSI STOK
        // ===============================
        elseif ($aksi === 'transaksi') {
            $id = (int)($_POST['id_inventory'] ?? 0);
            $jenis = $_POST['jenis'] ?? '';
            $jumlah = (float)($_POST['jumlah'] ?? 0);
            $keterangan = trim($_POST['keterangan'] ?? '');

            if (
                $id <= 0 ||
                !in_array($jenis, ['masuk', 'keluar'], true) ||
                $jumlah <= 0
            ) {
                throw new Exception(
                    "Pilih inventaris, jenis transaksi, dan jumlah yang benar."
                );
            }

            $conn->begin_transaction();

            $stmt = $conn->prepare("
                SELECT id, nama_bahan, stok, stok_minimum
                FROM inventory
                WHERE id = ?
                FOR UPDATE
            ");

            $stmt->bind_param("i", $id);
            $stmt->execute();
            $bahan = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$bahan) {
                throw new Exception(
                    "Data inventaris tidak ditemukan."
                );
            }

            $stok_sebelum = (float)$bahan['stok'];
            $stok_minimum = (float)$bahan['stok_minimum'];

            if (
                $jenis === 'keluar' &&
                $jumlah > $stok_sebelum
            ) {
                throw new Exception(
                    "Stok tidak mencukupi. Stok saat ini adalah " .
                    $stok_sebelum . " " . $bahan['nama_bahan'] . "."
                );
            }

            if ($jenis === 'masuk') {
                $stok_sesudah = $stok_sebelum + $jumlah;
            } else {
                $stok_sesudah = $stok_sebelum - $jumlah;
            }

            $status = statusStok(
                $stok_sesudah,
                $stok_minimum
            );

            $stmt = $conn->prepare("
                UPDATE inventory
                SET stok = ?, status = ?
                WHERE id = ?
            ");

            $stmt->bind_param(
                "dsi",
                $stok_sesudah,
                $status,
                $id
            );

            $stmt->execute();
            $stmt->close();

            $stmt = $conn->prepare("
                INSERT INTO inventory_transaksi
                (
                    id_inventory,
                    jenis,
                    jumlah,
                    stok_sebelum,
                    stok_sesudah,
                    keterangan
                )
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->bind_param(
                "isddds",
                $id,
                $jenis,
                $jumlah,
                $stok_sebelum,
                $stok_sesudah,
                $keterangan
            );

            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $_SESSION['inventory_flash'] = [
                'jenis' => 'success',
                'pesan' => 'Transaksi stok berhasil dicatat.'
            ];

            redirectInventory();
        }

        // ===============================
        // HAPUS INVENTARIS
        // ===============================
        elseif ($aksi === 'hapus') {
            $id = (int)($_POST['id_inventory'] ?? 0);

            if ($id <= 0) {
                throw new Exception("ID inventaris tidak valid.");
            }

            $stmt = $conn->prepare("
                SELECT COUNT(*) AS total
                FROM inventory_transaksi
                WHERE id_inventory = ?
            ");

            $stmt->bind_param("i", $id);
            $stmt->execute();

            $jumlah_transaksi = (int)$stmt
                ->get_result()
                ->fetch_assoc()['total'];

            $stmt->close();

            if ($jumlah_transaksi > 0) {
                throw new Exception(
                    "Inventaris memiliki riwayat transaksi dan tidak dapat dihapus. " .
                    "Data ini dipertahankan agar riwayat stok tidak hilang."
                );
            }

            $stmt = $conn->prepare("
                DELETE FROM inventory
                WHERE id = ?
            ");

            $stmt->bind_param("i", $id);
            $stmt->execute();

            if ($stmt->affected_rows === 0) {
                $stmt->close();

                throw new Exception(
                    "Data inventaris tidak ditemukan."
                );
            }

            $stmt->close();

            $_SESSION['inventory_flash'] = [
                'jenis' => 'success',
                'pesan' => 'Inventaris berhasil dihapus.'
            ];

            redirectInventory();
        }

        else {
            throw new Exception("Aksi tidak dikenali.");
        }

    } catch (Throwable $err) {
        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
            // Tidak ada transaksi yang perlu dibatalkan.
        }

        $_SESSION['inventory_flash'] = [
            'jenis' => 'error',
            'pesan' => $err->getMessage()
        ];

        redirectInventory();
    }
}

// ===============================
// NOTIFIKASI
// ===============================
if (isset($_SESSION['inventory_flash'])) {
    $pesan = $_SESSION['inventory_flash']['pesan'];
    $jenis_pesan = $_SESSION['inventory_flash']['jenis'];

    unset($_SESSION['inventory_flash']);
}

// ===============================
// FILTER INVENTARIS
// ===============================
$cari = trim($_GET['cari'] ?? '');
$filter_kategori = trim($_GET['kategori'] ?? '');
$filter_status = trim($_GET['status'] ?? '');

$kategori_valid = [
    'Bahan Baku',
    'Kemasan',
    'Operasional'
];

$status_valid = [
    'tersedia',
    'menipis',
    'habis'
];

$sql = "SELECT * FROM inventory WHERE 1=1";
$params = [];
$types = "";

if ($cari !== '') {
    $sql .= " AND (nama_bahan LIKE ? OR satuan LIKE ?)";

    $keyword = "%" . $cari . "%";

    $params[] = $keyword;
    $params[] = $keyword;
    $types .= "ss";
}

if (in_array($filter_kategori, $kategori_valid, true)) {
    $sql .= " AND kategori = ?";
    $params[] = $filter_kategori;
    $types .= "s";
}

if (in_array($filter_status, $status_valid, true)) {
    $sql .= " AND status = ?";
    $params[] = $filter_status;
    $types .= "s";
}

$sql .= " ORDER BY nama_bahan ASC";

$stmt = $conn->prepare($sql);

if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$daftar_inventory = [];

while ($row = $result->fetch_assoc()) {
    $daftar_inventory[] = $row;
}

$stmt->close();

// ===============================
// RINGKASAN INVENTARIS
// ===============================
$ringkasan = $conn->query("
    SELECT
        COUNT(*) AS total_bahan,
        COALESCE(SUM(stok), 0) AS total_stok,
        COALESCE(SUM(
            CASE WHEN status = 'menipis' THEN 1 ELSE 0 END
        ), 0) AS total_menipis,
        COALESCE(SUM(
            CASE WHEN status = 'habis' THEN 1 ELSE 0 END
        ), 0) AS total_habis
    FROM inventory
")->fetch_assoc();

// ===============================
// TOTAL TRANSAKSI STOK
// ===============================
$total_masuk = $conn->query("
    SELECT COALESCE(SUM(jumlah), 0) AS total
    FROM inventory_transaksi
    WHERE jenis = 'masuk'
")->fetch_assoc()['total'];

$total_keluar = $conn->query("
    SELECT COALESCE(SUM(jumlah), 0) AS total
    FROM inventory_transaksi
    WHERE jenis = 'keluar'
")->fetch_assoc()['total'];

// ===============================
// RIWAYAT TRANSAKSI
// ===============================
$riwayat = $conn->query("
    SELECT
        t.id_transaksi_inventory,
        t.id_inventory,
        t.jenis,
        t.jumlah,
        t.stok_sebelum,
        t.stok_sesudah,
        t.keterangan,
        t.created_at,
        i.nama_bahan,
        i.satuan
    FROM inventory_transaksi t
    INNER JOIN inventory i
        ON i.id = t.id_inventory
    ORDER BY t.id_transaksi_inventory DESC
    LIMIT 15
");

// ===============================
// MODE EDIT
// ===============================
$data_edit = null;

if (isset($_GET['edit'])) {
    $id_edit = (int)$_GET['edit'];

    if ($id_edit > 0) {
        $stmt = $conn->prepare("
            SELECT *
            FROM inventory
            WHERE id = ?
        ");

        $stmt->bind_param("i", $id_edit);
        $stmt->execute();

        $data_edit = $stmt->get_result()->fetch_assoc();

        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Inventory - Pempek Leny</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link
        href="https://fonts.googleapis.com/css2?family=Lobster&family=Poppins:wght@400;500;600;700&display=swap"
        rel="stylesheet"
    >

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

        /* ===============================
           SIDEBAR
           DISAMAKAN DENGAN DASHBOARD
        =============================== */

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

        /* ===============================
           MAIN
        =============================== */

        .main {
            margin-left: 240px;
            padding: 30px;
            min-height: 100vh;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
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

        .profile {
            background: white;
            padding: 8px 14px;
            border-radius: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 3px 15px rgba(0,0,0,.05);
            white-space: nowrap;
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

        /* ===============================
           NOTIFIKASI
        =============================== */

        .alert {
            padding: 13px 16px;
            border-radius: 9px;
            margin-bottom: 20px;
            font-size: 12px;
        }

        .alert.success {
            background: #e7f6e9;
            color: #246a32;
        }

        .alert.error {
            background: #ffeded;
            color: #a12626;
        }

        /* ===============================
           KARTU RINGKASAN
        =============================== */

        .cards {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 17px;
            margin-bottom: 20px;
        }

        .card {
            background: white;
            padding: 20px;
            border-radius: 13px;
            box-shadow: 0 4px 18px rgba(0,0,0,.04);
            min-width: 0;
        }

        .card-title {
            color: #8c7b70;
            font-size: 10px;
        }

        .card-value {
            font-size: 22px;
            font-weight: 700;
            color: #542b12;
            margin-top: 7px;
            overflow-wrap: anywhere;
        }

        .card-note {
            color: #9a8b7f;
            font-size: 10px;
            margin-top: 5px;
        }

        /* ===============================
           PANEL
        =============================== */

        .panel {
            background: white;
            border-radius: 13px;
            padding: 20px;
            box-shadow: 0 4px 18px rgba(0,0,0,.04);
            margin-bottom: 20px;
            min-width: 0;
        }

        .panel-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            margin-bottom: 18px;
        }

        .panel h3 {
            font-size: 15px;
            color: #542b12;
        }

        .panel-description {
            color: #8c7b70;
            font-size: 10px;
            margin-top: 5px;
        }

        .hint {
            margin-bottom: 18px;
            padding: 13px;
            background: #fff5e8;
            border-radius: 9px;
            color: #795536;
            font-size: 10px;
            line-height: 1.8;
        }

        /* ===============================
           FORM
        =============================== */

        .form-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 7px;
            min-width: 0;
        }

        .field label {
            font-size: 11px;
            font-weight: 600;
            color: #665448;
        }

        .field input,
        .field select,
        .field textarea {
            width: 100%;
            min-width: 0;
            padding: 11px 12px;
            border: 1px solid #e5dcd2;
            border-radius: 8px;
            background: #fffdfb;
            color: #3d2c20;
            font-family: inherit;
            font-size: 11px;
            outline: none;
        }

        .field input:focus,
        .field select:focus,
        .field textarea:focus {
            border-color: #9c6237;
        }

        .field textarea {
            min-height: 42px;
            resize: vertical;
        }

        .form-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 9px;
            margin-top: 18px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 10px 14px;
            border: none;
            border-radius: 8px;
            font-family: inherit;
            font-size: 10px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }

        .btn-primary {
            background: #743907;
            color: white;
        }

        .btn-primary:hover {
            background: #572a06;
        }

        .btn-light {
            background: #f3eee8;
            color: #64432c;
        }

        .btn-danger {
            background: #fff0ef;
            color: #b12b2b;
        }

        .btn-small {
            padding: 7px 10px;
            font-size: 9px;
        }

        /* ===============================
           FILTER
        =============================== */

        .filter-form {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 18px;
        }

        .filter-form input,
        .filter-form select {
            min-width: 145px;
            max-width: 100%;
            padding: 10px 12px;
            border: 1px solid #e5dcd2;
            background: white;
            border-radius: 8px;
            font-family: inherit;
            font-size: 10px;
            color: #4e392a;
        }

        /* ===============================
           TABEL
        =============================== */

        .table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 760px;
            border-collapse: collapse;
        }

        th {
            background: #faf6f1;
            color: #826b59;
            text-align: left;
            padding: 13px 12px;
            font-size: 10px;
            font-weight: 600;
            white-space: nowrap;
        }

        td {
            padding: 13px 12px;
            border-bottom: 1px solid #eee8e3;
            font-size: 10px;
            color: #58473a;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: #fffdfb;
        }

        .item-name {
            font-size: 11px;
            font-weight: 600;
            color: #49301e;
        }

        .subtext {
            color: #a09286;
            font-size: 9px;
            margin-top: 4px;
        }

        .badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 20px;
            font-size: 9px;
            font-weight: 600;
            white-space: nowrap;
        }

        .badge-tersedia,
        .badge-masuk {
            background: #e7f6e9;
            color: #26713a;
        }

        .badge-menipis {
            background: #fff3d9;
            color: #966400;
        }

        .badge-habis,
        .badge-keluar {
            background: #ffebeb;
            color: #b42a2a;
        }

        .action-group {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .action-group form {
            display: inline;
        }

        .empty {
            text-align: center;
            padding: 30px 15px;
            color: #9b8c80;
        }

        .section-count {
            color: #99887b;
            font-size: 10px;
            white-space: nowrap;
        }

        /* ===============================
           RESPONSIVE KONTEN
           SIDEBAR TETAP 240PX
        =============================== */

        @media (max-width: 1100px) {
            .cards {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .form-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            .main {
                padding: 18px;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .cards,
            .form-grid {
                grid-template-columns: 1fr;
            }

            .panel {
                padding: 15px;
            }
        }
    </style>
</head>

<body>

<!-- ===============================
     SIDEBAR
     STRUKTUR SAMA DENGAN DASHBOARD
================================= -->

<aside class="sidebar">

    <div class="logo">
        <h1>Pempek Leny</h1>
        <p>ADMINISTRATOR</p>
    </div>

    <div class="menu-title">
        Menu Utama
    </div>

    <nav class="menu">

        <a href="dashboard.php">
            <span class="icon">⌂</span>
            Dashboard
        </a>

        <a href="produk/index.php">
            <span class="icon">▣</span>
            Menu &amp; Produk
        </a>

        <a href="pesanan.php">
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

        <a href="inventory.php" class="active">
            <span class="icon">📦</span>
            Inventory
        </a>

    </nav>

    <div class="menu-title">
        Keuangan &amp; Laporan
    </div>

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

    <div class="menu-title">
        Sistem
    </div>

    <nav class="menu">

        <a href="pengaturan.php">
            <span class="icon">⚙</span>
            Pengaturan
        </a>

    </nav>

    <div class="logout">
        <a href="../auth/logout.php">
            ↪ Logout
        </a>
    </div>

</aside>

<!-- ===============================
     KONTEN INVENTORY
================================= -->

<main class="main">

    <div class="topbar">

        <div>
            <h2>Inventory</h2>
            <p>Kelola bahan baku, kemasan, dan persediaan Pempek Leny.</p>
        </div>

        <div class="profile">
            <div class="avatar">
                <?= e(strtoupper(substr($nama, 0, 1))) ?>
            </div>

            <span><?= e($nama) ?></span>
        </div>

    </div>

    <?php if ($pesan !== ''): ?>
        <div class="alert <?= e($jenis_pesan) ?>">
            <?= e($pesan) ?>
        </div>
    <?php endif; ?>

    <!-- RINGKASAN INVENTARIS -->

    <div class="cards">

        <div class="card">
            <div class="card-title">Total Jenis Inventaris</div>
            <div class="card-value">
                <?= number_format((int)$ringkasan['total_bahan']) ?>
            </div>
            <div class="card-note">Jumlah item terdaftar</div>
        </div>

        <div class="card">
            <div class="card-title">Stok Masuk</div>
            <div class="card-value">
                <?= number_format((float)$total_masuk, 2, ',', '.') ?>
            </div>
            <div class="card-note">Akumulasi jumlah stok masuk</div>
        </div>

        <div class="card">
            <div class="card-title">Stok Menipis</div>
            <div class="card-value">
                <?= number_format((int)$ringkasan['total_menipis']) ?>
            </div>
            <div class="card-note">Perlu diperiksa</div>
        </div>

        <div class="card">
            <div class="card-title">Stok Habis</div>
            <div class="card-value">
                <?= number_format((int)$ringkasan['total_habis']) ?>
            </div>
            <div class="card-note">Stok mencapai nol</div>
        </div>

    </div>

    <!-- FORM TAMBAH DAN EDIT -->

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h3>
                    <?= $data_edit ? 'Edit Inventaris' : 'Tambah Inventaris' ?>
                </h3>

                <p class="panel-description">
                    Lengkapi informasi bahan, kategori, satuan, dan harga.
                </p>
            </div>

            <?php if ($data_edit): ?>
                <a href="inventory.php" class="btn btn-light">
                    Batal Edit
                </a>
            <?php endif; ?>
        </div>

        <?php if (!$data_edit): ?>
            <div class="hint">
                <strong>Catatan:</strong>
                Stok awal yang lebih dari nol otomatis dicatat sebagai
                transaksi stok masuk.
            </div>
        <?php endif; ?>

        <form method="POST" action="inventory.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['inventory_csrf']) ?>"
            >

            <input
                type="hidden"
                name="aksi"
                value="<?= $data_edit ? 'edit' : 'tambah' ?>"
            >

            <?php if ($data_edit): ?>
                <input
                    type="hidden"
                    name="id_inventory"
                    value="<?= (int)$data_edit['id'] ?>"
                >
            <?php endif; ?>

            <div class="form-grid">

                <div class="field">
                    <label>Nama Bahan / Barang *</label>

                    <input
                        type="text"
                        name="nama_bahan"
                        maxlength="150"
                        placeholder="Contoh: Ikan Tenggiri"
                        value="<?= e($data_edit['nama_bahan'] ?? '') ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label>Kategori *</label>

                    <select name="kategori" required>
                        <option value="">Pilih kategori</option>

                        <?php
                        foreach (
                            ['Bahan Baku', 'Kemasan', 'Operasional']
                            as $opsi
                        ):
                        ?>
                            <option
                                value="<?= e($opsi) ?>"
                                <?= (($data_edit['kategori'] ?? '') === $opsi)
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= e($opsi) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>Satuan *</label>

                    <input
                        type="text"
                        name="satuan"
                        maxlength="30"
                        placeholder="Kg, Pcs, Botol"
                        value="<?= e($data_edit['satuan'] ?? '') ?>"
                        required
                    >
                </div>

                <?php if (!$data_edit): ?>
                    <div class="field">
                        <label>Stok Awal</label>

                        <input
                            type="number"
                            name="stok_awal"
                            min="0"
                            step="0.01"
                            value="0"
                            required
                        >
                    </div>
                <?php endif; ?>

                <div class="field">
                    <label>Stok Minimum *</label>

                    <input
                        type="number"
                        name="stok_minimum"
                        min="0"
                        step="0.01"
                        value="<?= e($data_edit['stok_minimum'] ?? '0') ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label>Harga Satuan (Rp) *</label>

                    <input
                        type="number"
                        name="harga_satuan"
                        min="0"
                        step="0.01"
                        value="<?= e($data_edit['harga_satuan'] ?? '0') ?>"
                        required
                    >
                </div>

            </div>

            <div class="form-actions">

                <button type="submit" class="btn btn-primary">
                    <?= $data_edit
                        ? 'Simpan Perubahan'
                        : '+ Tambah Inventaris' ?>
                </button>

                <?php if ($data_edit): ?>
                    <a href="inventory.php" class="btn btn-light">
                        Batal
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </section>

    <!-- FORM TRANSAKSI STOK -->

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h3>Catat Pergerakan Stok</h3>
                <p class="panel-description">
                    Catat penambahan dan pemakaian persediaan.
                </p>
            </div>
        </div>

        <div class="hint">
            <strong>Stok masuk:</strong> pembelian atau penambahan persediaan.
            <br>
            <strong>Stok keluar:</strong> pemakaian atau pengurangan persediaan.
            <br>
            Sistem menolak transaksi keluar jika stok tidak mencukupi.
        </div>

        <form
            method="POST"
            action="inventory.php"
            onsubmit="return confirm('Simpan transaksi stok ini?')"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['inventory_csrf']) ?>"
            >

            <input type="hidden" name="aksi" value="transaksi">

            <div class="form-grid">

                <div class="field">
                    <label>Pilih Bahan *</label>

                    <select name="id_inventory" required>
                        <option value="">Pilih inventaris</option>

                        <?php foreach ($daftar_inventory as $item): ?>
                            <option value="<?= (int)$item['id'] ?>">
                                <?= e($item['nama_bahan']) ?>
                                (Stok:
                                <?= e($item['stok']) ?>
                                <?= e($item['satuan']) ?>)
                            </option>
                        <?php endforeach; ?>

                    </select>
                </div>

                <div class="field">
                    <label>Jenis Transaksi *</label>

                    <select name="jenis" required>
                        <option value="">Pilih jenis transaksi</option>
                        <option value="masuk">Stok Masuk</option>
                        <option value="keluar">Stok Keluar</option>
                    </select>
                </div>

                <div class="field">
                    <label>Jumlah *</label>

                    <input
                        type="number"
                        name="jumlah"
                        min="0.01"
                        step="0.01"
                        placeholder="Masukkan jumlah"
                        required
                    >
                </div>

                <div class="field">
                    <label>Keterangan</label>

                    <textarea
                        name="keterangan"
                        placeholder="Contoh: Pembelian bahan baku"
                    ></textarea>
                </div>

            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    Simpan Transaksi
                </button>
            </div>

        </form>

    </section>

    <!-- DAFTAR INVENTARIS -->

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h3>Daftar Inventaris</h3>
                <p class="panel-description">
                    Informasi persediaan dan kondisi stok terkini.
                </p>
            </div>

            <span class="section-count">
                <?= count($daftar_inventory) ?> item
            </span>
        </div>

        <form method="GET" action="inventory.php" class="filter-form">

            <input
                type="text"
                name="cari"
                placeholder="Cari nama bahan..."
                value="<?= e($cari) ?>"
            >

            <select name="kategori">
                <option value="">Semua Kategori</option>

                <?php foreach (
                    ['Bahan Baku', 'Kemasan', 'Operasional']
                    as $opsi
                ): ?>
                    <option
                        value="<?= e($opsi) ?>"
                        <?= $filter_kategori === $opsi ? 'selected' : '' ?>
                    >
                        <?= e($opsi) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <select name="status">
                <option value="">Semua Status</option>

                <option
                    value="tersedia"
                    <?= $filter_status === 'tersedia' ? 'selected' : '' ?>
                >
                    Tersedia
                </option>

                <option
                    value="menipis"
                    <?= $filter_status === 'menipis' ? 'selected' : '' ?>
                >
                    Menipis
                </option>

                <option
                    value="habis"
                    <?= $filter_status === 'habis' ? 'selected' : '' ?>
                >
                    Habis
                </option>
            </select>

            <button type="submit" class="btn btn-primary">
                Cari / Filter
            </button>

            <a href="inventory.php" class="btn btn-light">
                Reset
            </a>

        </form>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Nama Bahan</th>
                        <th>Kategori</th>
                        <th>Stok</th>
                        <th>Stok Minimum</th>
                        <th>Harga Satuan</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (count($daftar_inventory) > 0): ?>

                        <?php foreach ($daftar_inventory as $index => $item): ?>

                            <?php
                            $status_tampil = statusStok(
                                $item['stok'],
                                $item['stok_minimum']
                            );
                            ?>

                            <tr>
                                <td><?= $index + 1 ?></td>

                                <td>
                                    <div class="item-name">
                                        <?= e($item['nama_bahan']) ?>
                                    </div>

                                    <div class="subtext">
                                        ID #<?= (int)$item['id'] ?>
                                    </div>
                                </td>

                                <td><?= e($item['kategori']) ?></td>

                                <td>
                                    <strong>
                                        <?= number_format(
                                            (float)$item['stok'],
                                            2,
                                            ',',
                                            '.'
                                        ) ?>
                                    </strong>
                                    <?= e($item['satuan']) ?>
                                </td>

                                <td>
                                    <?= number_format(
                                        (float)$item['stok_minimum'],
                                        2,
                                        ',',
                                        '.'
                                    ) ?>
                                    <?= e($item['satuan']) ?>
                                </td>

                                <td>
                                    <?= rupiah($item['harga_satuan']) ?>
                                </td>

                                <td>
                                    <span class="badge badge-<?= e($status_tampil) ?>">
                                        <?= ucfirst(e($status_tampil)) ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="action-group">

                                        <a
                                            href="inventory.php?edit=<?= (int)$item['id'] ?>"
                                            class="btn btn-light btn-small"
                                        >
                                            Edit
                                        </a>

                                        <form
                                            method="POST"
                                            action="inventory.php"
                                            onsubmit="return confirm('Hapus inventaris ini?')"
                                        >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['inventory_csrf']) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="aksi"
                                                value="hapus"
                                            >

                                            <input
                                                type="hidden"
                                                name="id_inventory"
                                                value="<?= (int)$item['id'] ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn btn-danger btn-small"
                                            >
                                                Hapus
                                            </button>

                                        </form>

                                    </div>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="empty">
                                Belum ada data inventaris yang sesuai.
                            </td>
                        </tr>

                    <?php endif; ?>

                </tbody>
            </table>

        </div>

    </section>

    <!-- RIWAYAT TRANSAKSI -->

    <section class="panel">

        <div class="panel-heading">
            <div>
                <h3>Riwayat Transaksi Stok</h3>
                <p class="panel-description">
                    15 transaksi stok terbaru.
                </p>
            </div>
        </div>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th>Nama Bahan</th>
                        <th>Jenis</th>
                        <th>Jumlah</th>
                        <th>Stok Sebelum</th>
                        <th>Stok Sesudah</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if ($riwayat->num_rows > 0): ?>

                        <?php while ($transaksi = $riwayat->fetch_assoc()): ?>

                            <tr>
                                <td>
                                    <?= e(date(
                                        'd/m/Y H:i',
                                        strtotime($transaksi['created_at'])
                                    )) ?>
                                </td>

                                <td>
                                    <div class="item-name">
                                        <?= e($transaksi['nama_bahan']) ?>
                                    </div>
                                </td>

                                <td>
                                    <span class="badge badge-<?= e($transaksi['jenis']) ?>">
                                        <?= $transaksi['jenis'] === 'masuk'
                                            ? 'Stok Masuk'
                                            : 'Stok Keluar' ?>
                                    </span>
                                </td>

                                <td>
                                    <?= number_format(
                                        (float)$transaksi['jumlah'],
                                        2,
                                        ',',
                                        '.'
                                    ) ?>
                                    <?= e($transaksi['satuan']) ?>
                                </td>

                                <td>
                                    <?= number_format(
                                        (float)$transaksi['stok_sebelum'],
                                        2,
                                        ',',
                                        '.'
                                    ) ?>
                                    <?= e($transaksi['satuan']) ?>
                                </td>

                                <td>
                                    <?= number_format(
                                        (float)$transaksi['stok_sesudah'],
                                        2,
                                        ',',
                                        '.'
                                    ) ?>
                                    <?= e($transaksi['satuan']) ?>
                                </td>

                                <td>
                                    <?= e($transaksi['keterangan'] ?: '-') ?>
                                </td>
                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="empty">
                                Belum ada riwayat transaksi stok.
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

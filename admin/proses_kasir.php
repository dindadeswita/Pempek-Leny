<?php
session_start();
require_once "../config/database.php";

// ========================================
// CEK LOGIN
// ========================================
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit;
}

// ========================================
// CEK METHOD POST
// ========================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: kasir.php");
    exit;
}

// ========================================
// AMBIL DATA FORM
// ========================================
$nama_pelanggan = trim($_POST['nama_pelanggan'] ?? '');
$tipe_pesanan = $_POST['tipe_pesanan'] ?? '';
$nomor_meja = trim($_POST['nomor_meja'] ?? '');
$metode_pembayaran = $_POST['metode_pembayaran'] ?? '';
$cart_json = $_POST['cart'] ?? '';

// ========================================
// VALIDASI KERANJANG
// ========================================
$cart = json_decode($cart_json, true);

if (!is_array($cart) || count($cart) === 0) {
    echo "<script>
        alert('Keranjang pesanan masih kosong atau tidak valid.');
        window.location.href='kasir.php';
    </script>";
    exit;
}

// ========================================
// VALIDASI TIPE PESANAN
// ========================================
if (!in_array($tipe_pesanan, ['dine_in', 'take_away'], true)) {
    echo "<script>
        alert('Jenis pesanan tidak valid.');
        window.location.href='kasir.php';
    </script>";
    exit;
}

if ($tipe_pesanan === 'dine_in') {
    if ($nomor_meja === '') {
        echo "<script>
            alert('Nomor meja wajib diisi untuk pesanan makan di tempat.');
            window.location.href='kasir.php';
        </script>";
        exit;
    }
} else {
    $nomor_meja = null;
}

// ========================================
// VALIDASI METODE PEMBAYARAN
// ========================================
if (!in_array($metode_pembayaran, ['tunai', 'qris'], true)) {
    echo "<script>
        alert('Metode pembayaran tidak valid.');
        window.location.href='kasir.php';
    </script>";
    exit;
}

// ========================================
// MULAI TRANSAKSI DATABASE
// ========================================
mysqli_begin_transaction($conn);

try {
    $total = 0;
    $detail_produk = [];

    // ====================================
    // PERIKSA PRODUK DAN STOK
    // ====================================
    foreach ($cart as $item) {
        if (!isset($item['id'], $item['qty'])) {
            throw new Exception("Data produk di keranjang tidak lengkap.");
        }

        $id_produk = (int) $item['id'];
        $jumlah = (int) $item['qty'];

        if ($id_produk <= 0 || $jumlah <= 0) {
            throw new Exception("ID produk atau jumlah produk tidak valid.");
        }

        $stmt_produk = mysqli_prepare(
            $conn,
            "SELECT id, nama_produk, harga, stok, status
             FROM produk
             WHERE id = ?
             FOR UPDATE"
        );

        if (!$stmt_produk) {
            throw new Exception("Gagal menyiapkan data produk: " . mysqli_error($conn));
        }

        mysqli_stmt_bind_param($stmt_produk, "i", $id_produk);

        if (!mysqli_stmt_execute($stmt_produk)) {
            throw new Exception("Gagal mengambil data produk.");
        }

        $result_produk = mysqli_stmt_get_result($stmt_produk);
        $produk = mysqli_fetch_assoc($result_produk);
        mysqli_stmt_close($stmt_produk);

        if (!$produk) {
            throw new Exception("Produk dengan ID $id_produk tidak ditemukan.");
        }

        if ($produk['status'] !== 'tersedia') {
            throw new Exception("Produk " . $produk['nama_produk'] . " sedang tidak tersedia.");
        }

        $stok = (int) $produk['stok'];

        if ($jumlah > $stok) {
            throw new Exception(
                "Stok " . $produk['nama_produk'] .
                " tidak mencukupi. Stok tersedia: $stok."
            );
        }

        $harga = (float) $produk['harga'];
        $subtotal = $harga * $jumlah;
        $total += $subtotal;

        $detail_produk[] = [
            'id_produk' => $id_produk,
            'nama_produk' => $produk['nama_produk'],
            'harga' => $harga,
            'jumlah' => $jumlah,
            'subtotal' => $subtotal
        ];
    }

    if ($total <= 0) {
        throw new Exception("Total transaksi tidak valid.");
    }

    // ====================================
    // PEMBAYARAN
    // Sistem menganggap pembayaran sesuai total
    // ====================================
    $bayar = $total;
    $kembalian = 0;

    // ====================================
    // BUAT NOMOR PESANAN
    // ====================================
    $nomor_pesanan = 'PL-' . date('ymd-His') . '-' . random_int(10, 99);

    // ====================================
    // SIMPAN TRANSAKSI UTAMA
    // ====================================
    $stmt_transaksi = mysqli_prepare(
        $conn,
        "INSERT INTO transaksi (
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
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'sudah_bayar', NOW())"
    );

    if (!$stmt_transaksi) {
        throw new Exception("Gagal menyiapkan transaksi: " . mysqli_error($conn));
    }

    mysqli_stmt_bind_param(
        $stmt_transaksi,
        "sssssddd",
        $nomor_pesanan,
        $nama_pelanggan,
        $tipe_pesanan,
        $nomor_meja,
        $metode_pembayaran,
        $total,
        $bayar,
        $kembalian
    );

    if (!mysqli_stmt_execute($stmt_transaksi)) {
        throw new Exception(
            "Gagal menyimpan transaksi: " . mysqli_stmt_error($stmt_transaksi)
        );
    }

    $id_transaksi = mysqli_insert_id($conn);
    mysqli_stmt_close($stmt_transaksi);

    // ====================================
    // SIMPAN DETAIL KE transaksi_detail
    // ====================================
   $stmt_detail = mysqli_prepare(
    $conn,
    "INSERT INTO transaksi_detail (
        id_transaksi,
        id_produk,
        nama_produk,
        harga,
        jumlah,
        subtotal
    ) VALUES (?, ?, ?, ?, ?, ?)"
);

if (!$stmt_detail) {
    throw new Exception(
        "Gagal menyiapkan detail transaksi: " . mysqli_error($conn)
    );
}

    // ====================================
    // SIMPAN DETAIL DAN KURANGI STOK
    // ====================================
    foreach ($detail_produk as $detail) {
        $id_produk = $detail['id_produk'];
        $nama_produk = $detail['nama_produk'];
        $harga = $detail['harga'];
        $jumlah = $detail['jumlah'];
        $subtotal = $detail['subtotal'];

        mysqli_stmt_bind_param(
            $stmt_detail,
            "iisdid",
            $id_transaksi,
            $id_produk,
            $nama_produk,
            $harga,
            $jumlah,
            $subtotal
        );

        if (!mysqli_stmt_execute($stmt_detail)) {
            throw new Exception(
                "Gagal menyimpan detail produk " . $nama_produk .
                ": " . mysqli_stmt_error($stmt_detail)
            );
        }

        $stmt_stok = mysqli_prepare(
            $conn,
            "UPDATE produk SET stok = stok - ? WHERE id = ? AND stok >= ?"
        );

        if (!$stmt_stok) {
            throw new Exception("Gagal menyiapkan pengurangan stok: " . mysqli_error($conn));
        }

        mysqli_stmt_bind_param(
            $stmt_stok,
            "iii",
            $jumlah,
            $id_produk,
            $jumlah
        );

        if (!mysqli_stmt_execute($stmt_stok)) {
            throw new Exception("Gagal mengurangi stok produk " . $nama_produk);
        }

        if (mysqli_stmt_affected_rows($stmt_stok) !== 1) {
            mysqli_stmt_close($stmt_stok);
            throw new Exception("Stok produk " . $nama_produk . " gagal diperbarui.");
        }

        mysqli_stmt_close($stmt_stok);
    }

    mysqli_stmt_close($stmt_detail);

    // ====================================
    // SIMPAN BERHASIL
    // ====================================
    mysqli_commit($conn);

    // Arahkan ke halaman struk
    header("Location: struk.php?id=" . $id_transaksi);
    exit;

} catch (Throwable $e) {
    mysqli_rollback($conn);

    error_log("Transaksi kasir gagal: " . $e->getMessage());

    $pesan_error = htmlspecialchars(
        $e->getMessage(),
        ENT_QUOTES,
        'UTF-8'
    );
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Transaksi Gagal</title>
        <style>
            * {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                padding: 20px;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                background: #f5f5f5;
                font-family: Arial, sans-serif;
            }

            .box {
                width: 100%;
                max-width: 500px;
                padding: 30px;
                border-radius: 12px;
                background: #fff;
                box-shadow: 0 5px 20px rgba(0,0,0,.1);
                text-align: center;
            }

            h2 {
                color: #c62828;
            }

            p {
                color: #555;
                line-height: 1.6;
                overflow-wrap: anywhere;
            }

            a {
                display: inline-block;
                margin-top: 15px;
                padding: 12px 20px;
                border-radius: 7px;
                background: #c62828;
                color: #fff;
                text-decoration: none;
            }
        </style>
    </head>
    <body>
        <div class="box">
            <h2>Transaksi Gagal</h2>
            <p><?= $pesan_error ?></p>
            <a href="kasir.php">Kembali ke Kasir</a>
        </div>
    </body>
    </html>
    <?php
}
?>

<?php

session_start();

require_once "../config/database.php";


// =====================================================
// CEK LOGIN
// =====================================================

if (!isset($_SESSION['user_id'])) {

    header("Location: ../auth/login.php");
    exit;

}


// =====================================================
// AMBIL ID TRANSAKSI
// =====================================================

$id_transaksi =
    isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;


if ($id_transaksi <= 0) {

    die("ID transaksi tidak valid.");

}


// =====================================================
// AMBIL DATA TRANSAKSI
// =====================================================

$stmt =
    mysqli_prepare(
        $conn,
        "
        SELECT *
        FROM transaksi
        WHERE id_transaksi = ?
        LIMIT 1
        "
    );


if (!$stmt) {

    die(
        "Gagal menyiapkan transaksi: " .
        mysqli_error($conn)
    );

}


mysqli_stmt_bind_param(
    $stmt,
    "i",
    $id_transaksi
);


mysqli_stmt_execute(
    $stmt
);


$result_transaksi =
    mysqli_stmt_get_result(
        $stmt
    );


$transaksi =
    mysqli_fetch_assoc(
        $result_transaksi
    );


mysqli_stmt_close(
    $stmt
);


if (!$transaksi) {

    die(
        "Data transaksi tidak ditemukan."
    );

}


// =====================================================
// AMBIL DETAIL TRANSAKSI
// =====================================================

$stmt_detail =
    mysqli_prepare(
        $conn,
        "
        SELECT *
        FROM transaksi_detail
        WHERE id_transaksi = ?
        ORDER BY id_detail ASC
        "
    );


if (!$stmt_detail) {

    die(
        "Gagal menyiapkan detail transaksi: " .
        mysqli_error($conn)
    );

}


mysqli_stmt_bind_param(
    $stmt_detail,
    "i",
    $id_transaksi
);


mysqli_stmt_execute(
    $stmt_detail
);


$result_detail =
    mysqli_stmt_get_result(
        $stmt_detail
    );


// =====================================================
// FORMAT DATA
// =====================================================

$nomor_pesanan =
    $transaksi['nomor_pesanan']
    ?? '-';

$nama_pelanggan =
    $transaksi['nama_pelanggan']
    ?? '-';

$tipe_pesanan =
    $transaksi['tipe_pesanan']
    ?? '-';

$nomor_meja =
    $transaksi['nomor_meja']
    ?? '';

$metode_pembayaran =
    $transaksi['metode_pembayaran']
    ?? '-';

$total =
    (float) (
        $transaksi['total']
        ?? 0
    );

$created_at =
    $transaksi['created_at']
    ?? date('Y-m-d H:i:s');

?>

<!DOCTYPE html>

<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Struk <?= htmlspecialchars($nomor_pesanan); ?>
    </title>


    <style>

        * {
            box-sizing: border-box;
        }


        body {

            margin: 0;

            padding: 20px;

            background: #eeeeee;

            font-family:
                Arial,
                Helvetica,
                sans-serif;

            color: #222;

        }


        .receipt {

            width: 380px;

            max-width: 100%;

            margin: 0 auto;

            background: white;

            padding: 25px;

            box-shadow:
                0 3px 15px
                rgba(0,0,0,.12);

        }


        .header {

            text-align: center;

            margin-bottom: 20px;

        }


        .header h1 {

            margin: 0;

            font-size: 25px;

            font-weight: 700;

        }


        .header p {

            margin: 5px 0;

            font-size: 13px;

            color: #666;

        }


        .line {

            border-top:
                1px dashed #777;

            margin: 15px 0;

        }


        .info {

            font-size: 13px;

        }


        .info-row {

            display: flex;

            justify-content: space-between;

            gap: 15px;

            margin-bottom: 6px;

        }


        .info-label {

            color: #666;

        }


        .info-value {

            text-align: right;

            font-weight: 500;

        }


        .item {

            margin-bottom: 13px;

        }


        .item-name {

            font-weight: 600;

            font-size: 14px;

            margin-bottom: 4px;

        }


        .item-detail {

            display: flex;

            justify-content: space-between;

            font-size: 13px;

            color: #555;

        }


        .total {

            display: flex;

            justify-content: space-between;

            font-size: 18px;

            font-weight: 700;

            margin-top: 10px;

        }


        .payment {

            display: flex;

            justify-content: space-between;

            margin-top: 12px;

            font-size: 13px;

        }


        .footer {

            text-align: center;

            margin-top: 25px;

            font-size: 12px;

            color: #777;

            line-height: 1.6;

        }


        .buttons {

            width: 380px;

            max-width: 100%;

            margin: 20px auto 0;

            display: flex;

            gap: 10px;

        }


        .buttons button,
        .buttons a {

            flex: 1;

            border: none;

            padding: 12px;

            border-radius: 7px;

            font-size: 14px;

            text-decoration: none;

            text-align: center;

            cursor: pointer;

        }


        .print-btn {

            background: #198754;

            color: white;

        }


        .back-btn {

            background: #6c757d;

            color: white;

        }


        @media print {

            @page {

                size: auto;

                margin: 0;

            }


            body {

                padding: 0;

                background: white;

            }


            .receipt {

                width: 100%;

                max-width: none;

                box-shadow: none;

                padding: 15px;

            }


            .buttons {

                display: none;

            }

        }

    </style>

</head>


<body>


<div class="receipt">


    <!-- =================================================
         HEADER
    ================================================= -->

    <div class="header">

        <h1>
            PEMPEK LENY
        </h1>

        <p>
            Struk Pembayaran
        </p>

    </div>


    <div class="line"></div>


    <!-- =================================================
         INFORMASI TRANSAKSI
    ================================================= -->

    <div class="info">


        <div class="info-row">

            <span class="info-label">
                No. Pesanan
            </span>

            <span class="info-value">
                <?= htmlspecialchars(
                    $nomor_pesanan
                ); ?>
            </span>

        </div>


        <div class="info-row">

            <span class="info-label">
                Tanggal
            </span>

            <span class="info-value">
                <?= htmlspecialchars(
                    $created_at
                ); ?>
            </span>

        </div>


        <div class="info-row">

            <span class="info-label">
                Pelanggan
            </span>

            <span class="info-value">
                <?= htmlspecialchars(
                    $nama_pelanggan
                ); ?>
            </span>

        </div>


        <div class="info-row">

            <span class="info-label">
                Tipe
            </span>

            <span class="info-value">

                <?php

                if (
                    $tipe_pesanan ===
                    'dine_in'
                ) {

                    echo 'Dine In';

                } else {

                    echo 'Take Away';

                }

                ?>

            </span>

        </div>


        <?php if (
            $tipe_pesanan === 'dine_in' &&
            $nomor_meja !== ''
        ): ?>

            <div class="info-row">

                <span class="info-label">
                    Meja
                </span>

                <span class="info-value">
                    <?= htmlspecialchars(
                        $nomor_meja
                    ); ?>
                </span>

            </div>

        <?php endif; ?>


        <div class="info-row">

            <span class="info-label">
                Pembayaran
            </span>

            <span class="info-value">
                <?= htmlspecialchars(
                    strtoupper(
                        $metode_pembayaran
                    )
                ); ?>
            </span>

        </div>


    </div>


    <div class="line"></div>


    <!-- =================================================
         DETAIL PRODUK
    ================================================= -->

    <?php while (
        $detail =
        mysqli_fetch_assoc(
            $result_detail
        )
    ): ?>


        <div class="item">


            <div class="item-name">

                <?= htmlspecialchars(
                    $detail['nama_produk']
                    ?? '-'
                ); ?>

            </div>


            <div class="item-detail">

                <span>

                    <?= (int) (
                        $detail['jumlah']
                        ?? 0
                    ); ?>

                    x

                    Rp

                    <?= number_format(
                        (float) (
                            $detail['harga']
                            ?? 0
                        ),
                        0,
                        ',',
                        '.'
                    ); ?>

                </span>


                <span>

                    Rp

                    <?= number_format(
                        (float) (
                            $detail['subtotal']
                            ?? 0
                        ),
                        0,
                        ',',
                        '.'
                    ); ?>

                </span>

            </div>


        </div>


    <?php endwhile; ?>


    <div class="line"></div>


    <!-- =================================================
         TOTAL
    ================================================= -->

    <div class="total">

        <span>
            TOTAL
        </span>

        <span>

            Rp

            <?= number_format(
                $total,
                0,
                ',',
                '.'
            ); ?>

        </span>

    </div>


    <div class="line"></div>


    <!-- =================================================
         FOOTER
    ================================================= -->

    <div class="footer">

        Terima kasih telah berbelanja
        di Pempek Leny.

        <br>

        Semoga hari Anda menyenangkan 😊

    </div>


</div>


<!-- =====================================================
     BUTTON
===================================================== -->

<div class="buttons">

    <button
        type="button"
        class="print-btn"
        onclick="window.print()"
    >

        🖨 Cetak Struk

    </button>


    <a
        href="kasir.php"
        class="back-btn"
    >

        ← Kembali ke Kasir

    </a>

</div>


<script>

    // =================================================
    // OTOMATIS BUKA PRINT DIALOG
    // =================================================

    window.addEventListener(
        'load',
        function () {

            setTimeout(
                function () {

                    window.print();

                },
                500
            );

        }
    );

</script>


</body>

</html>
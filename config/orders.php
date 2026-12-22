<?php
/**
 * Fungsi bersama untuk status pembayaran/pesanan online.
 * Dipakai oleh admin (konfirmasi tunai), webhook Midtrans, dan halaman pelanggan.
 */

function payment_label(?string $metode): string
{
    $m = strtolower((string) $metode);
    return [
        'cash' => 'Tunai', 'tunai' => 'Tunai',
        'qris' => 'QRIS',
    ][$m] ?? ($m === '' ? '-' : strtoupper($m));
}

/** Tandai pesanan online sudah dibayar (idempotent). Mengembalikan true jika ada perubahan. */
function order_mark_paid(mysqli $conn, int $orderId, array $extra = []): bool
{
    $st = $conn->prepare(
        "UPDATE pesanan
            SET status_pembayaran = 'dibayar',
                status_pesanan = IF(status_pesanan = 'menunggu_pembayaran', 'diproses', status_pesanan)
          WHERE id = ? AND status_pembayaran <> 'dibayar' AND status_pesanan <> 'dibatalkan'"
    );
    $st->bind_param('i', $orderId);
    $st->execute();
    $changed = $st->affected_rows > 0;

    $trx  = $extra['transaction_id'] ?? null;
    $type = $extra['payment_type'] ?? null;
    $ms   = $extra['midtrans_status'] ?? null;
    if ($changed || $extra) {
        $p = $conn->prepare(
            "UPDATE pembayaran
                SET status = 'dibayar',
                    paid_at = COALESCE(paid_at, NOW()),
                    midtrans_transaction_id = COALESCE(?, midtrans_transaction_id),
                    payment_type = COALESCE(?, payment_type),
                    midtrans_status = COALESCE(?, midtrans_status)
              WHERE pesanan_id = ?"
        );
        $p->bind_param('sssi', $trx, $type, $ms, $orderId);
        $p->execute();
    }
    return $changed;
}

/** Batalkan pesanan online & kembalikan stok sekali saja (idempotent). */
function order_cancel(mysqli $conn, int $orderId, string $reason = 'dibatalkan'): bool
{
    $conn->begin_transaction();
    try {
        $st = $conn->prepare(
            "UPDATE pesanan
                SET status_pesanan = 'dibatalkan',
                    status_pembayaran = IF(status_pembayaran = 'dibayar', status_pembayaran, 'gagal')
              WHERE id = ? AND status_pesanan <> 'dibatalkan'"
        );
        $st->bind_param('i', $orderId);
        $st->execute();
        if ($st->affected_rows < 1) {
            $conn->rollback();
            return false;
        }

        $conn->query(
            "UPDATE produk pr JOIN detail_pesanan d ON d.produk_id = pr.id
                SET pr.stok = pr.stok + d.jumlah
              WHERE d.pesanan_id = " . (int) $orderId
        );

        $p = $conn->prepare(
            "UPDATE pembayaran SET status = IF(status = 'dibayar', status, 'gagal'), midtrans_status = COALESCE(?, midtrans_status) WHERE pesanan_id = ?"
        );
        $p->bind_param('si', $reason, $orderId);
        $p->execute();

        $conn->commit();
        return true;
    } catch (Throwable $e) {
        $conn->rollback();
        error_log('order_cancel: ' . $e->getMessage());
        return false;
    }
}

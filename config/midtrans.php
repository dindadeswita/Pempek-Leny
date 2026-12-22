<?php
/**
 * Integrasi Midtrans Snap untuk QRIS (tanpa Composer, hanya cURL).
 */
require_once __DIR__ . '/app.php';
require_once __DIR__ . '/orders.php';

function mt_server_key(): string { return (string) app_config('midtrans.server_key', ''); }
function mt_client_key(): string { return (string) app_config('midtrans.client_key', ''); }
function mt_is_production(): bool { return (bool) app_config('midtrans.is_production', false); }

function mt_ready(): bool
{
    $k = mt_server_key();
    return $k !== '' && strpos($k, 'XXXX') === false && mt_client_key() !== '';
}

function mt_snap_js_url(): string
{
    return mt_is_production()
        ? 'https://app.midtrans.com/snap/snap.js'
        : 'https://app.sandbox.midtrans.com/snap/snap.js';
}

function mt_request(string $method, string $url, ?array $body = null): array
{
    $ch = curl_init($url);
    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
        'Authorization: Basic ' . base64_encode(mt_server_key() . ':'),
    ];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'code' => 0, 'error' => 'Koneksi ke Midtrans gagal: ' . $err, 'data' => []];
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) $data = [];
    $message = $data['error_messages'][0] ?? $data['status_message'] ?? '';
    if ($message === '') {
        // Tampilkan status HTTP agar penyebab penolakan API tidak tertutup pesan umum.
        $message = 'Midtrans mengembalikan HTTP ' . $code;
        if ($raw !== '') $message .= ' — ' . mb_substr(trim(strip_tags($raw)), 0, 500);
    }

    return [
        'ok' => $code >= 200 && $code < 300,
        'code' => $code,
        'data' => $data,
        'error' => $message,
    ];
}

/** Buat (atau pakai ulang) Snap token untuk pesanan. */
function mt_get_snap_token(mysqli $conn, array $order, array $customer): array
{
    $orderId = (int) $order['id'];

    $p = $conn->prepare("SELECT snap_token, midtrans_status FROM pembayaran WHERE pesanan_id = ? ORDER BY id DESC LIMIT 1");
    $p->bind_param('i', $orderId);
    $p->execute();
    $pay = $p->get_result()->fetch_assoc();
    if (!empty($pay['snap_token'])) {
        return ['ok' => true, 'token' => $pay['snap_token']];
    }

    $items = [];
    $sum = 0;
    $d = $conn->prepare("SELECT produk_id, nama_produk, harga, jumlah FROM detail_pesanan WHERE pesanan_id = ?");
    $d->bind_param('i', $orderId);
    $d->execute();
    $res = $d->get_result();
    while ($r = $res->fetch_assoc()) {
        $price = (int) round((float) $r['harga']);
        $qty = (int) $r['jumlah'];
        $items[] = ['id' => 'P' . $r['produk_id'], 'price' => $price, 'quantity' => $qty,
                    'name' => mb_substr($r['nama_produk'], 0, 50)];
        $sum += $price * $qty;
    }
    $gross = (int) round((float) $order['total']);
    if ($gross <= 0) {
        return ['ok' => false, 'error' => 'Total pesanan tidak valid untuk pembayaran Midtrans.'];
    }

    // Total item harus sama dengan gross_amount. Hindari mengirim harga diskon negatif
    // jika rincian detail pesanan tidak cocok dengan total yang tersimpan.
    if ($sum !== $gross) {
        $items = [[
            'id' => 'TOTAL-' . $orderId,
            'price' => $gross,
            'quantity' => 1,
            'name' => 'Total pesanan Pempek Leny',
        ]];
    }

    $phone = preg_replace('/[^0-9+]/', '', (string) ($customer['no_telp'] ?? ''));
    $payload = [
        'transaction_details' => ['order_id' => $order['nomor_pesanan'], 'gross_amount' => $gross],
        'item_details' => $items,
        'customer_details' => array_filter([
            'first_name' => mb_substr((string) ($customer['nama'] ?? 'Pelanggan'), 0, 50),
            'email' => $customer['email'] ?? null,
            'phone' => $phone ?: null,
        ]),
        'enabled_payments' => array_values((array) app_config('midtrans.enabled_payments', ['other_qris'])),
        'expiry' => ['unit' => 'minute', 'duration' => (int) app_config('midtrans.expiry_minutes', 60)],
        'callbacks' => ['finish' => app_base_url() . '/customer/lacak.php?id=' . $orderId],
    ];

    $url = mt_is_production()
        ? 'https://app.midtrans.com/snap/v1/transactions'
        : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
    $r = mt_request('POST', $url, $payload);
    if (!$r['ok'] || empty($r['data']['token'])) {
        $http = (int) ($r['code'] ?? 0);
        $detail = $r['error'] ?? 'Respons Midtrans tidak berisi token pembayaran.';
        return ['ok' => false, 'error' => ($http > 0 ? '[HTTP ' . $http . '] ' : '') . $detail];
    }

    $tok = $r['data']['token'];
    $u = $conn->prepare("UPDATE pembayaran SET snap_token = ? WHERE pesanan_id = ?");
    $u->bind_param('si', $tok, $orderId);
    $u->execute();
    return ['ok' => true, 'token' => $tok];
}

/** Terapkan hasil notifikasi / status Midtrans ke pesanan. Mengembalikan status internal. */
function mt_apply_status(mysqli $conn, array $order, array $n): string
{
    $trx = $n['transaction_status'] ?? '';
    $fraud = $n['fraud_status'] ?? 'accept';
    $extra = [
        'transaction_id' => $n['transaction_id'] ?? null,
        'payment_type' => $n['payment_type'] ?? null,
        'midtrans_status' => $trx ?: null,
    ];

    if ($trx === 'settlement' || ($trx === 'capture' && $fraud === 'accept')) {
        order_mark_paid($conn, (int) $order['id'], $extra);
        return 'dibayar';
    }
    if (in_array($trx, ['deny', 'cancel', 'expire', 'failure'], true)) {
        order_cancel($conn, (int) $order['id'], $trx);
        return 'gagal';
    }
    if ($trx !== '') {
        $u = $conn->prepare("UPDATE pembayaran SET midtrans_status = ?, payment_type = COALESCE(?, payment_type) WHERE pesanan_id = ?");
        $oid = (int) $order['id'];
        $u->bind_param('ssi', $trx, $extra['payment_type'], $oid);
        $u->execute();
    }
    return 'menunggu';
}

/** Tanya status langsung ke Midtrans (dipakai saat webhook belum sampai, mis. di localhost). */
function mt_sync_order(mysqli $conn, array $order): string
{
    $base = mt_is_production() ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
    $r = mt_request('GET', $base . '/v2/' . rawurlencode($order['nomor_pesanan']) . '/status');
    if (!$r['ok'] || empty($r['data']['transaction_status'])) {
        // Midtrans membalas 404 jika halaman bayar belum pernah dibuka (transaksi belum tercatat).
        // Kalau pesanan sudah lewat batas waktu bayar, batalkan & kembalikan stok.
        $notFound = (int) ($r['code'] ?? 0) === 404 || (string) ($r['data']['status_code'] ?? '') === '404';
        if ($notFound && ($order['status_pembayaran'] ?? '') === 'menunggu') {
            $limit = (int) app_config('midtrans.expiry_minutes', 60) + 2;
            $q = $conn->prepare("SELECT TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS umur FROM pesanan WHERE id = ?");
            $oid = (int) $order['id'];
            $q->bind_param('i', $oid);
            $q->execute();
            $umur = (int) ($q->get_result()->fetch_assoc()['umur'] ?? 0);
            if ($umur >= $limit) {
                order_cancel($conn, $oid, 'expire');
                return 'gagal';
            }
        }
        return 'menunggu';
    }
    return mt_apply_status($conn, $order, $r['data']);
}

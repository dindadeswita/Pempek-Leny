<?php
/**
 * Webhook Midtrans. Daftarkan URL ini di Midtrans Dashboard:
 * Settings > Configuration > Payment Notification URL
 *   https://DOMAIN-KAMU/midtrans/notify.php
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/midtrans.php';

header('Content-Type: application/json');

$n = json_decode(file_get_contents('php://input'), true);
if (!is_array($n) || empty($n['order_id']) || empty($n['signature_key'])) {
    http_response_code(400);
    echo json_encode(['status' => 'bad request']);
    exit;
}

$expected = hash('sha512', $n['order_id'] . ($n['status_code'] ?? '') . ($n['gross_amount'] ?? '') . mt_server_key());
if (!hash_equals($expected, (string) $n['signature_key'])) {
    http_response_code(403);
    echo json_encode(['status' => 'invalid signature']);
    exit;
}

$st = $conn->prepare("SELECT id, nomor_pesanan, total FROM pesanan WHERE nomor_pesanan = ? LIMIT 1");
$st->bind_param('s', $n['order_id']);
$st->execute();
$order = $st->get_result()->fetch_assoc();
if (!$order) {
    // Notifikasi tes dari dashboard Midtrans: balas 200 agar tidak dianggap gagal.
    echo json_encode(['status' => 'order not found']);
    exit;
}

if ((int) round((float) $order['total']) !== (int) round((float) ($n['gross_amount'] ?? 0))) {
    http_response_code(400);
    echo json_encode(['status' => 'amount mismatch']);
    exit;
}

echo json_encode(['status' => mt_apply_status($conn, $order, $n)]);

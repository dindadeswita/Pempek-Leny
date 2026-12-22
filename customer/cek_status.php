<?php
require_once '_init.php';
require_once __DIR__ . '/../config/midtrans.php';
header('Content-Type: application/json');
if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') { http_response_code(401); echo '{}'; exit; }

$id = (int) ($_GET['id'] ?? 0);
$uid = (int) $_SESSION['user_id'];
$st = $conn->prepare("SELECT * FROM pesanan WHERE id=? AND user_id=?");
$st->bind_param('ii', $id, $uid);
$st->execute();
$o = $st->get_result()->fetch_assoc();
if (!$o) { http_response_code(404); echo '{}'; exit; }

if ($o['metode_pembayaran'] === 'qris' && $o['status_pembayaran'] === 'menunggu' && mt_ready()) {
    mt_sync_order($conn, $o);
    $st->execute();
    $o = $st->get_result()->fetch_assoc();
}
echo json_encode(['status_pesanan' => $o['status_pesanan'], 'status_pembayaran' => $o['status_pembayaran']]);

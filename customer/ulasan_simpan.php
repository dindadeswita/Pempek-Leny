<?php
require_once '_init.php';
customer_required();
require_once __DIR__ . '/../config/schema.php';
ensure_schema($conn);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: pesanan.php'); exit; }

$uid = (int) $_SESSION['user_id'];
$id = (int) ($_POST['pesanan_id'] ?? 0);
$rating = (int) ($_POST['rating'] ?? 0);
$komentar = trim((string) ($_POST['komentar'] ?? ''));
$komentar = mb_substr($komentar, 0, 500);

$st = $conn->prepare("SELECT id FROM pesanan WHERE id=? AND user_id=? AND status_pesanan='selesai'");
$st->bind_param('ii', $id, $uid);
$st->execute();
if (!$st->get_result()->num_rows || $rating < 1 || $rating > 5 || $komentar === '') {
    header('Location: lacak.php?id=' . $id); exit;
}

$me = current_customer($conn);
$nama = $me['nama'] ?? ($_SESSION['nama'] ?? 'Pelanggan');
$ins = $conn->prepare("INSERT IGNORE INTO ulasan (user_id, pesanan_id, nama, rating, komentar) VALUES (?,?,?,?,?)");
$ins->bind_param('iisis', $uid, $id, $nama, $rating, $komentar);
$ins->execute();
header('Location: lacak.php?id=' . $id . '&ulasan=1');

<?php
require_once '_init.php';
customer_required();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php#ulasan'); exit; }

$uid = (int)$_SESSION['user_id'];
$flash = function($type,$msg){ $_SESSION['flash_ulasan']=['type'=>$type,'msg'=>$msg]; header('Location: index.php#ulasan'); exit; };

if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) $flash('error','Sesi formulir tidak valid. Silakan muat ulang halaman.');

$rating = (int)($_POST['rating'] ?? 0);
$komentar = trim((string)($_POST['komentar'] ?? ''));
$len = mb_strlen($komentar);

if ($rating < 1 || $rating > 5) $flash('error','Pilih rating bintang 1 sampai 5.');
if ($len < 5)   $flash('error','Ulasan terlalu singkat (minimal 5 karakter).');
if ($len > 500) $flash('error','Ulasan terlalu panjang (maksimal 500 karakter).');

ensure_ulasan_table($conn);

// Hanya pelanggan yang pernah menyelesaikan pesanan yang boleh mengulas
$st = $conn->prepare("SELECT COUNT(*) c FROM pesanan WHERE user_id=? AND status_pesanan='selesai'");
$st->bind_param('i',$uid); $st->execute();
if ((int)$st->get_result()->fetch_assoc()['c'] < 1) $flash('error','Ulasan hanya dapat dikirim setelah Anda menyelesaikan minimal satu pesanan.');

$st = $conn->prepare("INSERT INTO ulasan (user_id,rating,komentar) VALUES (?,?,?)
                      ON DUPLICATE KEY UPDATE rating=VALUES(rating), komentar=VALUES(komentar)");
$st->bind_param('iis',$uid,$rating,$komentar);
if (!$st->execute()) $flash('error','Ulasan gagal disimpan. Coba lagi nanti.');

$flash('ok','Terima kasih! Ulasan Anda sudah tampil di halaman awal.');

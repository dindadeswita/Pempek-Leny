<?php
require_once '_init.php';
require_once __DIR__ . '/../config/orders.php';
customer_required();

$id  = (int) ($_GET['id'] ?? 0);
$uid = (int) $_SESSION['user_id'];
$st = $conn->prepare("SELECT * FROM pesanan WHERE id=? AND user_id=?");
$st->bind_param('ii', $id, $uid);
$st->execute();
$o = $st->get_result()->fetch_assoc();
if (!$o) { header('Location: pesanan.php'); exit; }

$isQris   = $o['metode_pembayaran'] === 'qris';
$sudahBayar = $o['status_pembayaran'] === 'dibayar';
$batal    = $o['status_pesanan'] === 'dibatalkan';

$pageTitle = 'Pesanan Berhasil';
$active = 'orders';
require '_header.php';
?>
<div class="panel empty">
  <div style="font-size:55px">✅</div>
  <h1>Pesanan berhasil dicatat!</h1>
  <p class="muted">Simpan nomor pesanan dan antrean berikut untuk memeriksa status pesananmu.</p>
  <div class="row" style="text-align:left;margin:25px 0">
    <div><small class="muted">Nomor Pesanan</small><h2><?= h($o['nomor_pesanan']) ?></h2></div>
    <div><small class="muted">Nomor Antrean</small><h2>#<?= h($o['nomor_antrean']) ?></h2></div>
  </div>
  <p>Tipe: <b><?= $o['tipe_pesanan'] === 'dine_in' ? 'Makan di Tempat · Meja ' . h($o['nomor_meja']) : 'Bawa Pulang · Ambil di outlet' ?></b></p>
  <p>Pembayaran: <b><?= h(payment_label($o['metode_pembayaran'])) ?></b></p>
  <div class="total"><span>Total</span><span><?= rp($o['total']) ?></span></div>

  <?php if ($batal): ?>
    <p class="notice error">Pesanan ini sudah dibatalkan.</p>
  <?php elseif ($sudahBayar): ?>
    <p class="notice">Pembayaran sudah kami terima. Pesananmu sedang diproses.</p>
  <?php elseif ($isQris): ?>
    <p class="muted">Pembayaran QRIS belum selesai. Selesaikan pembayaran agar pesananmu diproses.</p>
    <a class="btn" href="bayar.php?id=<?= $id ?>">Bayar dengan QRIS</a>
  <?php else: ?>
    <p class="muted">Silakan bayar <b>tunai di kasir outlet</b> dengan menyebutkan nomor pesanan atau antrean di atas. Pesanan mulai diproses setelah admin mengonfirmasi pembayaranmu.</p>
  <?php endif; ?>

  <p style="margin-top:18px"><a class="btn" href="lacak.php?id=<?= $id ?>">Lacak Pesanan</a> <a class="btn outline" href="index.php">Kembali ke Beranda</a></p>
</div>
<?php require '_footer.php'; ?>

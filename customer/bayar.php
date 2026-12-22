<?php
require_once '_init.php';
require_once __DIR__ . '/../config/midtrans.php';
customer_required();

$id = (int) ($_GET['id'] ?? 0);
$uid = (int) $_SESSION['user_id'];
$st = $conn->prepare("SELECT * FROM pesanan WHERE id=? AND user_id=?");
$st->bind_param('ii', $id, $uid);
$st->execute();
$o = $st->get_result()->fetch_assoc();
if (!$o) { header('Location: pesanan.php'); exit; }

// Sudah dibayar / batal / bukan QRIS -> arahkan ke halaman lacak
if ($o['metode_pembayaran'] !== 'qris' || $o['status_pembayaran'] === 'dibayar' || $o['status_pesanan'] === 'dibatalkan') {
    header('Location: lacak.php?id=' . $id); exit;
}

$error = '';
$token = '';
if (!mt_ready()) {
    $error = 'Pembayaran QRIS belum dikonfigurasi oleh pemilik toko. Silakan hubungi outlet atau pilih bayar tunai.';
} else {
    $r = mt_get_snap_token($conn, $o, current_customer($conn) ?: []);
    if ($r['ok']) $token = $r['token']; else $error = 'Gagal membuat pembayaran QRIS: ' . $r['error'];
}

$pageTitle = 'Pembayaran QRIS';
$active = 'orders';
require '_header.php';
?>
<div class="section-head"><h2>Pembayaran QRIS</h2><a href="lacak.php?id=<?= $id ?>">Lihat status pesanan</a></div>
<div class="panel empty">
  <div style="font-size:48px">📱</div>
  <h3>Pesanan <?= h($o['nomor_pesanan']) ?></h3>
  <p class="muted">Antrean #<?= h($o['nomor_antrean']) ?> · Selesaikan pembayaran dalam <?= (int) app_config('midtrans.expiry_minutes', 60) ?> menit.</p>
  <div class="total" style="justify-content:center;gap:16px"><span>Total bayar</span><span><?= rp($o['total']) ?></span></div>
  <?php if ($error): ?>
    <div class="notice error"><?= h($error) ?></div>
    <a class="btn outline" href="lacak.php?id=<?= $id ?>">Kembali</a>
  <?php else: ?>
    <p class="muted">Klik tombol di bawah untuk menampilkan kode QRIS, lalu scan dengan aplikasi bank atau e-wallet apa pun.</p>
    <button class="btn" id="payBtn" type="button">Bayar dengan QRIS</button>
    <p id="payMsg" class="muted" style="margin-top:14px"></p>
  <?php endif; ?>
</div>
<?php if (!$error): ?>
<script src="<?= h(mt_snap_js_url()) ?>" data-client-key="<?= h(mt_client_key()) ?>"></script>
<script>
const orderId = <?= $id ?>, token = <?= json_encode($token) ?>;
const msg = document.getElementById('payMsg');
function done(){ location.href = 'lacak.php?id=' + orderId + '&bayar=1'; }
function pay(){
  snap.pay(token, {
    onSuccess: done, onPending: done,
    onError: function(){ msg.textContent = 'Pembayaran gagal. Silakan coba lagi.'; },
    onClose: function(){ msg.textContent = 'Jendela pembayaran ditutup. Klik tombol untuk melanjutkan pembayaran.'; }
  });
}
document.getElementById('payBtn').addEventListener('click', pay);
pay();
</script>
<?php endif; ?>
<?php require '_footer.php'; ?>

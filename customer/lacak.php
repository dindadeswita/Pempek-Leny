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

$labels = [
    'menunggu_pembayaran' => 'Menunggu Pembayaran',
    'diproses'            => 'Diproses',
    'sedang_disiapkan'    => 'Sedang Disiapkan',
    'siap_diambil'        => 'Siap Diambil',
    'selesai'             => 'Selesai',
];
$orderKeys = array_keys($labels);
$current   = array_search($o['status_pesanan'], $orderKeys, true);
$batal     = $o['status_pesanan'] === 'dibatalkan';
$isQris    = $o['metode_pembayaran'] === 'qris';
$bayarLabel = ['menunggu' => 'Menunggu Pembayaran', 'dibayar' => 'Sudah Dibayar', 'gagal' => 'Gagal / Kedaluwarsa'][$o['status_pembayaran']] ?? ucfirst($o['status_pembayaran']);
$perluBayarQris = $isQris && $o['status_pembayaran'] === 'menunggu' && !$batal;
$final = $batal || $o['status_pesanan'] === 'selesai';

$details = $conn->prepare("SELECT nama_produk,harga,jumlah,subtotal FROM detail_pesanan WHERE pesanan_id=?");
$details->bind_param('i', $id);
$details->execute();
$items = $details->get_result();

$pageTitle = 'Lacak Pesanan';
$active = 'orders';
require '_header.php';
?>
<div class="section-head"><h2>Lacak Pesanan</h2><a href="pesanan.php">← Semua Pesanan</a></div>
<div class="panel">
  <?php if (isset($_GET['bayar']) && $perluBayarQris): ?>
    <div class="notice" id="cekMsg">Pembayaran sedang diverifikasi. Halaman ini akan diperbarui otomatis…</div>
  <?php endif; ?>

  <div class="row">
    <div><small class="muted">Nomor Pesanan</small><h3><?= h($o['nomor_pesanan']) ?></h3></div>
    <div><small class="muted">Nomor Antrean</small><h3>#<?= h($o['nomor_antrean']) ?></h3></div>
  </div>

  <div class="steps">
    <?php foreach ($labels as $key => $label):
        $idx = array_search($key, $orderKeys, true);
        $done = ($current !== false && $idx <= $current && !$batal); ?>
      <div class="step <?= $done ? 'done' : '' ?>"><?= $done ? '✓ ' : '○ ' ?><?= h($label) ?></div>
    <?php endforeach; ?>
  </div>

  <?php if ($batal): ?>
    <div class="notice error">Pesanan dibatalkan<?= $o['status_pembayaran'] === 'gagal' && $isQris ? ' (pembayaran QRIS gagal atau kedaluwarsa)' : '' ?>. Hubungi outlet jika perlu bantuan.</div>
  <?php endif; ?>

  <p><b>Tipe pesanan:</b> <?= $o['tipe_pesanan'] === 'dine_in' ? 'Makan di tempat · Meja ' . h($o['nomor_meja']) : 'Bawa pulang · Silakan ambil di outlet saat siap' ?></p>
  <p><b>Pembayaran:</b> <?= h(payment_label($o['metode_pembayaran'])) ?> · <?= h($bayarLabel) ?></p>
  <p><b>Total:</b> <?= rp($o['total']) ?></p>

  <?php if ($perluBayarQris): ?>
    <p><a class="btn" href="bayar.php?id=<?= $id ?>">Bayar dengan QRIS</a></p>
  <?php elseif (!$isQris && $o['status_pembayaran'] === 'menunggu' && !$batal): ?>
    <div class="notice">Silakan bayar <b>tunai di kasir outlet</b>. Status akan berubah setelah admin mengonfirmasi pembayaranmu.</div>
  <?php endif; ?>

  <h3>Detail pesanan</h3>
  <?php while ($it = $items->fetch_assoc()): ?>
    <p><?= h($it['nama_produk']) ?> × <?= (int) $it['jumlah'] ?> <span style="float:right"><?= rp($it['subtotal']) ?></span></p>
  <?php endwhile; ?>

  <p class="muted"><?= $final ? 'Pesanan ini sudah selesai diproses.' : 'Status diperbarui otomatis setiap beberapa detik.' ?></p>
  <a class="btn outline" href="lacak.php?id=<?= $id ?>">Muat Ulang Status</a>
  <?php if ($o['status_pesanan'] === 'selesai'): ?> <a class="btn" href="ulasan.php">Beri Ulasan</a><?php endif; ?>
</div>

<?php if (!$final): ?>
<script>
(function () {
  var id = <?= $id ?>, ps = <?= json_encode($o['status_pesanan']) ?>, pb = <?= json_encode($o['status_pembayaran']) ?>;
  function cek() {
    fetch('cek_status.php?id=' + id, { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (d && d.status_pesanan && (d.status_pesanan !== ps || d.status_pembayaran !== pb)) {
          location.href = 'lacak.php?id=' + id;
        }
      })
      .catch(function () {});
  }
  cek();
  setInterval(cek, 6000);
})();
</script>
<?php endif; ?>
<?php require '_footer.php'; ?>

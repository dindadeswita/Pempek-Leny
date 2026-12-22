<?php
require_once '_init.php';
require_once __DIR__ . '/../config/orders.php';
customer_required();

$uid = (int) $_SESSION['user_id'];
$st = $conn->prepare("SELECT * FROM pesanan WHERE user_id=? ORDER BY created_at DESC");
$st->bind_param('i', $uid);
$st->execute();
$orders = $st->get_result();

$bayarLabel = ['menunggu' => 'Menunggu', 'dibayar' => 'Sudah Dibayar', 'gagal' => 'Gagal'];
$pendingQris = [];

$pageTitle = 'Pesanan Saya';
$active = 'orders';
require '_header.php';
?>
<div class="section-head">
  <h2>Pesanan Saya</h2>
  <div style="display:flex;gap:8px"><a class="btn outline" href="ulasan.php">Beri ulasan</a><a class="btn" href="menu.php">Pesan lagi +</a></div>
</div>
<div class="panel">
<?php if (!$orders || !$orders->num_rows): ?>
  <div class="empty"><h3>Belum ada pesanan</h3><a class="btn" href="menu.php">Pilih Menu</a></div>
<?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Nomor Pesanan</th><th>Tanggal</th><th>Tipe</th><th>Total</th><th>Pembayaran</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php while ($o = $orders->fetch_assoc()):
        $batal = $o['status_pesanan'] === 'dibatalkan';
        $isQris = $o['metode_pembayaran'] === 'qris';
        $menunggu = $o['status_pembayaran'] === 'menunggu' && !$batal;
        if ($isQris && $menunggu) $pendingQris[] = [(int) $o['id'], $o['status_pesanan'], $o['status_pembayaran']];
    ?>
      <tr>
        <td><?= h($o['nomor_pesanan']) ?><br><small class="muted">Antrean #<?= h($o['nomor_antrean']) ?></small></td>
        <td><?= date('d-m-Y H:i', strtotime($o['created_at'])) ?></td>
        <td><?= $o['tipe_pesanan'] === 'dine_in' ? 'Makan di tempat' : 'Bawa pulang' ?></td>
        <td><?= rp($o['total']) ?></td>
        <td><?= h(payment_label($o['metode_pembayaran'])) ?><br><small class="muted"><?= h($bayarLabel[$o['status_pembayaran']] ?? ucfirst($o['status_pembayaran'])) ?></small></td>
        <td><?= h(ucwords(str_replace('_', ' ', $o['status_pesanan']))) ?></td>
        <td>
          <?php if ($isQris && $menunggu): ?><a class="btn" href="bayar.php?id=<?= (int) $o['id'] ?>">Bayar</a> <?php endif; ?>
          <a class="btn outline" href="lacak.php?id=<?= (int) $o['id'] ?>">Lacak</a>
        </td>
      </tr>
    <?php endwhile; ?>
    </tbody>
  </table></div>
<?php endif; ?>
</div>

<?php if ($pendingQris): ?>
<script>
// Cek status pembayaran QRIS yang masih menunggu, lalu muat ulang jika ada perubahan.
(function () {
  var list = <?= json_encode($pendingQris) ?>;
  function cek() {
    list.forEach(function (o) {
      fetch('cek_status.php?id=' + o[0], { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (d && d.status_pesanan && (d.status_pesanan !== o[1] || d.status_pembayaran !== o[2])) location.reload();
        })
        .catch(function () {});
    });
  }
  cek();
  setInterval(cek, 10000);
})();
</script>
<?php endif; ?>
<?php require '_footer.php'; ?>

<?php
require_once '_init.php';
require_once __DIR__ . '/../config/toko.php';
customer_required();
siapkan_tabel_toko($conn);

$uid = (int) $_SESSION['user_id'];
if (!current_customer($conn)) { header('Location: ../auth/logout.php'); exit; }

$err = '';
$input = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rating = (int) ($_POST['rating'] ?? 0);
    $komentar = trim($_POST['komentar'] ?? '');

    if (!token_sah()) {
        $err = 'Sesi formulir sudah berakhir. Silakan kirim ulang.';
    } elseif (isset($_POST['hapus'])) {
        $st = $conn->prepare("DELETE FROM ulasan WHERE user_id=?");
        $st->bind_param('i', $uid);
        $st->execute();
        header('Location: ulasan.php?info=dihapus');
        exit;
    } elseif ($rating < 1 || $rating > 5) {
        $err = 'Pilih rating 1 sampai 5 bintang.';
    } elseif (mb_strlen($komentar) < 5 || mb_strlen($komentar) > 500) {
        $err = 'Tulis ulasan antara 5 sampai 500 karakter.';
    } else {
        /* Status sengaja tidak diubah: ulasan yang disembunyikan admin tetap tersembunyi. */
        $st = $conn->prepare("INSERT INTO ulasan (user_id, rating, komentar) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE rating=VALUES(rating), komentar=VALUES(komentar)");
        $st->bind_param('iis', $uid, $rating, $komentar);
        $st->execute();
        header('Location: ulasan.php?info=tersimpan');
        exit;
    }
    $input = ['rating' => $rating, 'komentar' => $komentar];
}

$st = $conn->prepare("SELECT rating, komentar, status FROM ulasan WHERE user_id=?");
$st->bind_param('i', $uid);
$st->execute();
$milik = $st->get_result()->fetch_assoc();
$isi = $input ?? $milik ?? ['rating' => 0, 'komentar' => ''];

$pageTitle = 'Ulasan Saya';
$active = '';
require '_header.php';
$info = $_GET['info'] ?? '';
?>
<div class="section-head"><h2><?= $milik ? 'Ulasan Saya' : 'Beri Ulasan' ?></h2><a href="pesanan.php">Kembali ke pesanan</a></div>

<?php if ($info === 'tersimpan'): ?><div class="notice">Ulasan tersimpan. Terima kasih!</div><?php endif ?>
<?php if ($info === 'dihapus'): ?><div class="notice">Ulasan sudah dihapus.</div><?php endif ?>
<?php if ($err): ?><div class="notice error"><?= h($err) ?></div><?php endif ?>
<?php if ($milik && $milik['status'] === 'disembunyikan'): ?><div class="notice error">Ulasanmu sedang disembunyikan oleh admin dan tidak tampil di halaman depan.</div><?php endif ?>

<section class="panel" style="max-width:640px">
    <form method="post">
        <input type="hidden" name="token" value="<?= h(token_form()) ?>">
        <div class="field">
            <label id="labelRating">Rating</label>
            <div class="bintang-input" role="radiogroup" aria-labelledby="labelRating">
                <?php for ($i = 5; $i >= 1; $i--): ?>
                    <input type="radio" name="rating" id="r<?= $i ?>" value="<?= $i ?>" required <?= (int) $isi['rating'] === $i ? 'checked' : '' ?>>
                    <label for="r<?= $i ?>" title="<?= $i ?> bintang"><span aria-hidden="true">★</span><span class="sr"><?= $i ?> bintang</span></label>
                <?php endfor ?>
            </div>
        </div>
        <div class="field">
            <label for="komentar">Ceritakan pengalamanmu</label>
            <textarea id="komentar" name="komentar" rows="5" minlength="5" maxlength="500" required placeholder="Contoh: kulitnya renyah, cukonya pas."><?= h($isi['komentar']) ?></textarea>
            <small class="muted">Maksimal 500 karakter. Nama yang tampil disingkat, misalnya "Siti R."</small>
        </div>
        <button class="btn"><?= $milik ? 'Simpan perubahan' : 'Kirim ulasan' ?></button>
        <?php if ($milik): ?>
            <button class="btn outline" name="hapus" value="1" formnovalidate data-confirm="Hapus ulasanmu?">Hapus ulasan</button>
        <?php endif ?>
    </form>
</section>
<?php require '_footer.php'; ?>

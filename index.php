<?php
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/toko.php';

$masuk = !empty($_SESSION['user_id']);
$pelanggan = $masuk && ($_SESSION['role'] ?? '') === 'customer';

/* Pengguna yang sudah login langsung ke areanya, kecuali sedang melihat halaman depan. */
if ($masuk && !isset($_GET['preview'])) {
    header('Location: ' . ($pelanggan ? 'customer/index.php' : 'admin/dashboard.php'));
    exit;
}

siapkan_tabel_toko($conn);
$toko = info_toko($conn);

function h($v) { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$namaToko = $toko['nama_usaha'] ?: 'Pempek Leny';
$tentang = trim((string) ($toko['tentang_kami'] ?? ''));
if ($tentang === '') {
    $tentang = 'Nikmati pempek khas Palembang dengan cuko yang menggugah selera. Pilih menu favoritmu dan pesan dengan mudah.';
}
$hariBuka = daftar_hari_buka($toko['hari_buka'] ?? '');
$jamBuka = substr((string) ($toko['jam_buka'] ?? ''), 0, 5);
$jamTutup = substr((string) ($toko['jam_tutup'] ?? ''), 0, 5);
$jam = ($jamBuka !== '' && $jamTutup !== '') ? "$jamBuka – $jamTutup WIB" : '';
$status = toko_sedang_buka($toko);
$hariIni = HARI_TOKO[(int) (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('N') - 1];
$wa = link_whatsapp($toko['nomor_whatsapp'] ?? '');
$maps = preg_match('#^https?://#i', (string) ($toko['link_maps'] ?? '')) ? $toko['link_maps'] : '';

$ringkas = $conn->query("SELECT COUNT(*) AS jumlah, AVG(rating) AS rata FROM ulasan WHERE status='tampil'")->fetch_assoc();
$ulasan = $conn->query("SELECT u.rating, u.komentar, u.updated_at, p.nama
    FROM ulasan u JOIN users p ON p.id = u.user_id
    WHERE u.status='tampil' ORDER BY u.updated_at DESC, u.id DESC LIMIT 9");

/* Form login/daftar */
$form = $_GET['form'] ?? '';
if ($masuk || !in_array($form, ['login', 'register'], true)) $form = '';
$errorDaftar = $_SESSION['register_error'] ?? '';
$lama = $_SESSION['register_old'] ?? [];
unset($_SESSION['register_error'], $_SESSION['register_old']);

$dasar = $masuk ? '?preview=1&' : '?';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($namaToko) ?> - Pempek Khas Palembang</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Lobster&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/landing.css">
</head>
<body>

<header class="nav">
    <a class="merek" href="#atas">
        <?php if (!empty($toko['logo'])): ?><img src="<?= h($toko['logo']) ?>" alt=""><?php endif ?>
        <span><?= h($namaToko) ?></span>
    </a>
    <nav class="tautan" aria-label="Informasi toko">
        <a href="#tentang">Tentang Kami</a>
        <a href="#operasional">Operasional Toko</a>
        <a href="#ulasan">Ulasan Pelanggan</a>
    </nav>
    <div class="akun">
        <?php if ($masuk): ?>
            <a class="tombol utama" href="<?= $pelanggan ? 'customer/index.php' : 'admin/pengaturan.php?bagian=usaha' ?>">Kembali</a>
        <?php else: ?>
            <a class="tombol garis" href="?form=login" data-buka="login">Masuk</a>
            <a class="tombol utama" href="?form=register" data-buka="register">Daftar</a>
        <?php endif ?>
    </div>
</header>

<main id="atas">

    <section class="pembuka">
        <div class="pembuka-isi">
            <h1>Pempek hangat, cuko yang pas di lidah</h1>
            <p>Lihat menu dan pesan dari ponselmu, untuk makan di tempat atau dibawa pulang.</p>
            <div class="pembuka-aksi">
                <a class="tombol emas" href="<?= $pelanggan ? 'customer/menu.php' : $dasar . 'form=login' ?>" <?= $masuk ? '' : 'data-buka="login"' ?>>Pesan sekarang</a>
                <?php if ($status !== null): ?>
                    <a class="status <?= $status ? 'buka' : 'tutup' ?>" href="#operasional"><?= $status ? 'Sedang buka' : 'Sedang tutup' ?></a>
                <?php endif ?>
            </div>
        </div>
    </section>

    <section class="bagian tentang" id="tentang">
        <h2>Tentang Kami</h2>
        <p><?= nl2br(h($tentang)) ?></p>
    </section>

    <section class="operasional" id="operasional">
        <div class="bagian dua-kolom">
            <div>
                <h2>Operasional Toko</h2>
                <?php if ($hariBuka): ?>
                    <ul class="jadwal">
                        <?php foreach (HARI_TOKO as $hari): $aktif = in_array($hari, $hariBuka, true); ?>
                            <li class="<?= $hari === $hariIni ? 'hari-ini' : '' ?> <?= $aktif ? '' : 'libur' ?>">
                                <span><?= $hari ?><?= $hari === $hariIni ? ' (hari ini)' : '' ?></span>
                                <span><?= $aktif ? h($jam ?: 'Buka') : 'Libur' ?></span>
                            </li>
                        <?php endforeach ?>
                    </ul>
                <?php elseif ($jam): ?>
                    <p class="jam-tunggal">Jam buka <?= h($jam) ?></p>
                <?php else: ?>
                    <p>Jadwal buka belum dicantumkan.</p>
                <?php endif ?>
                <?php if (!empty($toko['catatan_operasional'])): ?>
                    <p class="catatan"><?= h($toko['catatan_operasional']) ?></p>
                <?php endif ?>
            </div>

            <div class="kontak">
                <h3>Alamat dan kontak</h3>
                <dl>
                    <dt>Alamat</dt>
                    <dd><?= !empty($toko['alamat_usaha']) ? nl2br(h($toko['alamat_usaha'])) : 'Belum dicantumkan' ?></dd>
                    <?php if ($wa): ?>
                        <dt>WhatsApp</dt>
                        <dd><a href="<?= h($wa) ?>" target="_blank" rel="noopener"><?= h($toko['nomor_whatsapp']) ?></a></dd>
                    <?php endif ?>
                    <?php if (!empty($toko['email_usaha'])): ?>
                        <dt>Email</dt>
                        <dd><a href="mailto:<?= h($toko['email_usaha']) ?>"><?= h($toko['email_usaha']) ?></a></dd>
                    <?php endif ?>
                </dl>
                <?php if ($maps): ?>
                    <a class="tombol emas" href="<?= h($maps) ?>" target="_blank" rel="noopener">Buka di Google Maps</a>
                <?php endif ?>
            </div>
        </div>
    </section>

    <section class="bagian" id="ulasan">
        <div class="ulasan-kepala">
            <div>
                <h2>Ulasan Pelanggan</h2>
                <?php if ($ringkas['jumlah']): ?>
                    <p class="rata"><span class="bintang" aria-hidden="true">★</span> <b><?= number_format((float) $ringkas['rata'], 1, ',', '.') ?></b> dari 5, berdasarkan <?= (int) $ringkas['jumlah'] ?> ulasan</p>
                <?php endif ?>
            </div>
            <?php if (!$masuk): ?>
                <a class="tombol garis" href="?form=login" data-buka="login">Masuk untuk memberi ulasan</a>
            <?php elseif ($pelanggan): ?>
                <a class="tombol garis" href="customer/ulasan.php">Tulis ulasan</a>
            <?php endif ?>
        </div>

        <?php if ($ulasan->num_rows): ?>
            <div class="daftar-ulasan">
                <?php while ($u = $ulasan->fetch_assoc()): $r = max(1, min(5, (int) $u['rating'])); ?>
                    <figure class="ulasan">
                        <div class="bintang" role="img" aria-label="<?= $r ?> dari 5 bintang"><?= str_repeat('★', $r) ?><span><?= str_repeat('★', 5 - $r) ?></span></div>
                        <blockquote><?= nl2br(h($u['komentar'])) ?></blockquote>
                        <figcaption><b><?= h(nama_publik($u['nama'])) ?></b> <time><?= date('d-m-Y', strtotime($u['updated_at'])) ?></time></figcaption>
                    </figure>
                <?php endwhile ?>
            </div>
        <?php else: ?>
            <p class="kosong">Belum ada ulasan. Sudah pernah mencicipi? Masuk dan jadilah yang pertama.</p>
        <?php endif ?>
    </section>
</main>

<footer class="kaki">© <?= date('Y') ?> <?= h($namaToko) ?>. Rasa tradisional, selalu di hati.</footer>

<?php if (!$masuk): ?>
<dialog id="dialogAkun" <?= $form ? 'open data-awal="' . h($form) . '"' : '' ?> aria-label="Masuk atau daftar">
    <button type="button" class="tutup-dialog" aria-label="Tutup">×</button>
    <p class="dialog-merek"><?= h($namaToko) ?></p>
    <div class="tab">
        <button type="button" data-tab="login">Masuk</button>
        <button type="button" data-tab="register">Daftar</button>
    </div>

    <form id="panel-login" action="auth/proses_login.php" method="post" <?= $form === 'register' ? 'hidden' : '' ?>>
        <?php if (isset($_GET['error'])): ?><p class="pesan salah" role="alert">Username/email atau password salah. Coba lagi.</p><?php endif ?>
        <?php if (isset($_GET['register'])): ?><p class="pesan sukses" role="status">Akun berhasil dibuat. Silakan masuk.</p><?php endif ?>
        <label>Username atau email<input name="login" required autocomplete="username"></label>
        <label>Password<span class="sandi"><input type="password" name="password" required autocomplete="current-password"><button type="button" class="lihat">Lihat</button></span></label>
        <button class="tombol utama penuh">Masuk</button>
    </form>

    <form id="panel-register" action="auth/proses_register.php" method="post" <?= $form === 'register' ? '' : 'hidden' ?>>
        <?php if ($errorDaftar): ?><p class="pesan salah" role="alert"><?= h($errorDaftar) ?></p><?php endif ?>
        <label>Nama lengkap<input name="nama" required maxlength="100" autocomplete="name" value="<?= h($lama['nama'] ?? '') ?>"></label>
        <label>Username<input name="username" required maxlength="50" autocomplete="username" value="<?= h($lama['username'] ?? '') ?>"></label>
        <label>Email<input type="email" name="email" required maxlength="100" autocomplete="email" value="<?= h($lama['email'] ?? '') ?>"></label>
        <label>Password (minimal 8 karakter)<span class="sandi"><input type="password" name="password" required minlength="8" autocomplete="new-password"><button type="button" class="lihat">Lihat</button></span></label>
        <button class="tombol utama penuh">Daftar</button>
    </form>
</dialog>

<script>
const dialog = document.getElementById('dialogAkun');
function tampilkan(nama) {
    ['login', 'register'].forEach(n => {
        document.getElementById('panel-' + n).hidden = n !== nama;
        dialog.querySelector('[data-tab="' + n + '"]').setAttribute('aria-pressed', n === nama);
    });
    if (!dialog.open) dialog.showModal();
    const kolom = document.querySelector('#panel-' + nama + ' input');
    if (kolom) kolom.focus();
}
document.querySelectorAll('[data-buka]').forEach(a => a.addEventListener('click', e => { e.preventDefault(); tampilkan(a.dataset.buka); }));
dialog.querySelectorAll('[data-tab]').forEach(b => b.addEventListener('click', () => tampilkan(b.dataset.tab)));
dialog.querySelector('.tutup-dialog').addEventListener('click', () => dialog.close());
dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
dialog.querySelectorAll('.lihat').forEach(b => b.addEventListener('click', () => {
    const i = b.previousElementSibling, sembunyi = i.type === 'password';
    i.type = sembunyi ? 'text' : 'password';
    b.textContent = sembunyi ? 'Sembunyikan' : 'Lihat';
}));
if (dialog.dataset.awal) { const awal = dialog.dataset.awal; dialog.removeAttribute('open'); tampilkan(awal); }
</script>
<?php endif ?>
</body>
</html>

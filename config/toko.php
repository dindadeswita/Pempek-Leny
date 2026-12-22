<?php
/* Fungsi bersama untuk informasi toko dan ulasan pelanggan.
   Dipakai oleh halaman depan, halaman pelanggan, dan admin. */

const HARI_TOKO = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

/* Menambahkan tabel/kolom yang dibutuhkan tanpa mengubah data lama. */
function siapkan_tabel_toko(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS pengaturan_aplikasi (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nama_usaha VARCHAR(150) NOT NULL DEFAULT 'Pempek Leny',
        alamat_usaha TEXT NULL,
        nomor_whatsapp VARCHAR(30) NULL,
        email_usaha VARCHAR(100) NULL,
        logo VARCHAR(255) NULL,
        jam_buka TIME NULL,
        jam_tutup TIME NULL,
        notifikasi_pesanan TINYINT(1) NOT NULL DEFAULT 1,
        notifikasi_stok TINYINT(1) NOT NULL DEFAULT 1,
        tema ENUM('terang','gelap') NOT NULL DEFAULT 'terang',
        format_tanggal VARCHAR(30) NOT NULL DEFAULT 'd-m-Y',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )");

    /* Tabel lama di sebagian instalasi belum punya semua kolom. CREATE TABLE IF NOT EXISTS
       tidak menambahkannya, jadi setiap kolom diperiksa satu per satu. */
    $kolomWajib = [
        'nama_usaha'          => "VARCHAR(150) NOT NULL DEFAULT 'Pempek Leny'",
        'alamat_usaha'        => 'TEXT NULL',
        'nomor_whatsapp'      => 'VARCHAR(30) NULL',
        'email_usaha'         => 'VARCHAR(100) NULL',
        'logo'                => 'VARCHAR(255) NULL',
        'jam_buka'            => 'TIME NULL',
        'jam_tutup'           => 'TIME NULL',
        'notifikasi_pesanan'  => 'TINYINT(1) NOT NULL DEFAULT 1',
        'notifikasi_stok'     => 'TINYINT(1) NOT NULL DEFAULT 1',
        'tema'                => "ENUM('terang','gelap') NOT NULL DEFAULT 'terang'",
        'format_tanggal'      => "VARCHAR(30) NOT NULL DEFAULT 'd-m-Y'",
        'tentang_kami'        => 'TEXT NULL',
        'hari_buka'           => 'VARCHAR(100) NULL',
        'catatan_operasional' => 'VARCHAR(255) NULL',
        'link_maps'           => 'VARCHAR(500) NULL',
    ];
    $ada = [];
    foreach ($conn->query("SHOW COLUMNS FROM pengaturan_aplikasi")->fetch_all(MYSQLI_ASSOC) as $k) {
        $ada[] = strtolower($k['Field']);
    }
    foreach ($kolomWajib as $kolom => $tipe) {
        if (!in_array($kolom, $ada, true) &&
            !$conn->query("ALTER TABLE pengaturan_aplikasi ADD COLUMN $kolom $tipe")) {
            throw new RuntimeException("Kolom $kolom gagal ditambahkan: " . $conn->error);
        }
    }

    $conn->query("CREATE TABLE IF NOT EXISTS ulasan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        rating TINYINT NOT NULL,
        komentar TEXT NOT NULL,
        status ENUM('tampil','disembunyikan') NOT NULL DEFAULT 'tampil',
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY satu_ulasan_per_pelanggan (user_id)
    ) DEFAULT CHARSET=utf8mb4");
}

function info_toko(mysqli $conn): array
{
    $baris = $conn->query("SELECT * FROM pengaturan_aplikasi ORDER BY id ASC LIMIT 1")->fetch_assoc();
    return $baris ?: ['nama_usaha' => 'Pempek Leny'];
}

function daftar_hari_buka(?string $teks): array
{
    return array_values(array_intersect(HARI_TOKO, explode(',', (string) $teks)));
}

/* true = buka, false = tutup, null = jadwal belum lengkap. Waktu WIB. */
function toko_sedang_buka(array $toko, ?DateTimeImmutable $kini = null): ?bool
{
    $hari  = daftar_hari_buka($toko['hari_buka'] ?? '');
    $buka  = substr((string) ($toko['jam_buka'] ?? ''), 0, 5);
    $tutup = substr((string) ($toko['jam_tutup'] ?? ''), 0, 5);
    if (!$hari || $buka === '' || $tutup === '') return null;

    $kini = $kini ?? new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    $jam = $kini->format('H:i');
    $indeks = (int) $kini->format('N') - 1;
    $hariIni = in_array(HARI_TOKO[$indeks], $hari, true);

    if ($buka < $tutup) return $hariIni && $jam >= $buka && $jam < $tutup;

    /* Jam tutup melewati tengah malam */
    $kemarin = in_array(HARI_TOKO[($indeks + 6) % 7], $hari, true);
    return ($hariIni && $jam >= $buka) || ($kemarin && $jam < $tutup);
}

function link_whatsapp(?string $nomor): string
{
    $angka = preg_replace('/\D+/', '', (string) $nomor);
    if ($angka === '') return '';
    if ($angka[0] === '0') $angka = '62' . substr($angka, 1);
    return 'https://wa.me/' . $angka;
}

/* "Siti Rahma Dewi" menjadi "Siti R." agar nama lengkap tidak terpampang publik. */
function nama_publik(?string $nama): string
{
    $bagian = preg_split('/\s+/', trim((string) $nama), -1, PREG_SPLIT_NO_EMPTY);
    if (!$bagian) return 'Pelanggan';
    return count($bagian) === 1
        ? $bagian[0]
        : $bagian[0] . ' ' . mb_strtoupper(mb_substr(end($bagian), 0, 1)) . '.';
}

function token_form(): string
{
    if (empty($_SESSION['token_form'])) $_SESSION['token_form'] = bin2hex(random_bytes(16));
    return $_SESSION['token_form'];
}

function token_sah(): bool
{
    return hash_equals($_SESSION['token_form'] ?? '', (string) ($_POST['token'] ?? '')) && !empty($_SESSION['token_form']);
}

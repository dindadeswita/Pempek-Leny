<?php
/**
 * Migrasi otomatis & aman diulang (idempotent).
 * Menambahkan tabel/kolom baru tanpa menghapus data yang sudah ada.
 */

function schema_table_exists(mysqli $c, string $t): bool
{
    $t = $c->real_escape_string($t);
    $r = $c->query("SHOW TABLES LIKE '$t'");
    return $r && $r->num_rows > 0;
}

function schema_column(mysqli $c, string $t, string $col): ?array
{
    $t = str_replace('`', '', $t);
    $col = $c->real_escape_string($col);
    $r = $c->query("SHOW COLUMNS FROM `$t` LIKE '$col'");
    return ($r && $r->num_rows) ? $r->fetch_assoc() : null;
}

function schema_add_column(mysqli $c, string $t, string $col, string $def): void
{
    if (schema_table_exists($c, $t) && !schema_column($c, $t, $col)) {
        $c->query("ALTER TABLE `$t` ADD COLUMN `$col` $def");
    }
}

/** Ubah kolom ENUM menjadi VARCHAR agar nilai baru (mis. 'dibayar', 'gagal') selalu bisa disimpan. */
function schema_enum_to_varchar(mysqli $c, string $t, string $col, string $def): void
{
    $info = schema_column($c, $t, $col);
    if ($info && stripos($info['Type'], 'enum') === 0) {
        $c->query("ALTER TABLE `$t` MODIFY `$col` $def");
    }
}

function ensure_schema(mysqli $c): void
{
    $marker = __DIR__ . '/.schema_v2';
    if (is_file($marker)) {
        return;
    }

    // Pengaturan usaha (dipakai halaman awal)
    $c->query("CREATE TABLE IF NOT EXISTS pengaturan_aplikasi (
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
    ) CHARACTER SET utf8mb4");
    schema_add_column($c, 'pengaturan_aplikasi', 'tentang_kami', 'TEXT NULL');
    schema_add_column($c, 'pengaturan_aplikasi', 'hari_operasional', "VARCHAR(100) NULL");
    if (schema_table_exists($c, 'pengaturan_aplikasi')) {
        $r = $c->query("SELECT COUNT(*) n FROM pengaturan_aplikasi");
        if ($r && (int) $r->fetch_assoc()['n'] === 0) {
            $c->query("INSERT INTO pengaturan_aplikasi (nama_usaha) VALUES ('Pempek Leny')");
        }
    }

    // Akun pengguna
    schema_add_column($c, 'users', 'status_akun', "ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif'");

    // Pembayaran + data Midtrans
    $c->query("CREATE TABLE IF NOT EXISTS pembayaran (
        id INT AUTO_INCREMENT PRIMARY KEY,
        pesanan_id INT NOT NULL,
        metode_pembayaran VARCHAR(30) NOT NULL,
        jumlah_bayar DECIMAL(12,2) NOT NULL DEFAULT 0,
        status VARCHAR(30) NOT NULL DEFAULT 'menunggu',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) CHARACTER SET utf8mb4");
    schema_add_column($c, 'pembayaran', 'snap_token', 'VARCHAR(255) NULL');
    schema_add_column($c, 'pembayaran', 'midtrans_transaction_id', 'VARCHAR(100) NULL');
    schema_add_column($c, 'pembayaran', 'midtrans_status', 'VARCHAR(30) NULL');
    schema_add_column($c, 'pembayaran', 'payment_type', 'VARCHAR(50) NULL');
    schema_add_column($c, 'pembayaran', 'paid_at', 'DATETIME NULL');
    schema_enum_to_varchar($c, 'pembayaran', 'status', "VARCHAR(30) NOT NULL DEFAULT 'menunggu'");
    schema_enum_to_varchar($c, 'pembayaran', 'metode_pembayaran', "VARCHAR(30) NOT NULL");
    schema_enum_to_varchar($c, 'pesanan', 'status_pembayaran', "VARCHAR(30) NOT NULL DEFAULT 'menunggu'");
    schema_enum_to_varchar($c, 'pesanan', 'metode_pembayaran', "VARCHAR(30) NULL");

    // Ulasan pelanggan
    $c->query("CREATE TABLE IF NOT EXISTS ulasan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        pesanan_id INT NULL,
        nama VARCHAR(100) NOT NULL,
        rating TINYINT NOT NULL,
        komentar TEXT NOT NULL,
        status ENUM('tampil','disembunyikan') NOT NULL DEFAULT 'tampil',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ulasan_status (status, created_at),
        UNIQUE KEY uq_ulasan_pesanan (pesanan_id)
    ) CHARACTER SET utf8mb4");

    @file_put_contents($marker, date('c'));
}

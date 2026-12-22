<?php
/* Tabel ulasan pelanggan dibuat otomatis jika belum ada. */
function siapkan_tabel_ulasan(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS ulasan_pelanggan (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        pesanan_id INT NOT NULL,
        rating TINYINT NOT NULL,
        komentar VARCHAR(500) NOT NULL,
        status ENUM('tampil','sembunyi') NOT NULL DEFAULT 'tampil',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY satu_ulasan_per_pesanan (pesanan_id)
    )");
}

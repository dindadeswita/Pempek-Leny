<?php
/**
 * Data untuk bagian informasi di halaman login & register:
 * tentang kami, operasional toko, dan ulasan pelanggan.
 * Semua query dibungkus try/catch agar halaman login tetap tampil
 * walaupun tabel/kolom belum termigrasi.
 */

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/schema.php';

function landing_data(): array
{
    global $conn;

    $data = [
        'usaha'   => [],
        'ulasan'  => [],
        'rata2'   => 0.0,
        'jumlah'  => 0,
    ];

    try {
        // Migrasi idempotent: memastikan tabel ulasan & kolom tentang_kami/hari_operasional ada.
        ensure_schema($conn);

        $r = $conn->query("SELECT * FROM pengaturan_aplikasi ORDER BY id ASC LIMIT 1");
        if ($r && $r->num_rows) {
            $data['usaha'] = $r->fetch_assoc();
        }

        $r = $conn->query("SELECT COUNT(*) AS n, COALESCE(AVG(rating),0) AS a FROM ulasan WHERE status='tampil'");
        if ($r) {
            $row = $r->fetch_assoc();
            $data['jumlah'] = (int) $row['n'];
            $data['rata2']  = round((float) $row['a'], 1);
        }

        $r = $conn->query(
            "SELECT nama, rating, komentar, created_at
             FROM ulasan WHERE status='tampil'
             ORDER BY created_at DESC, id DESC LIMIT 6"
        );
        if ($r) {
            while ($row = $r->fetch_assoc()) {
                $data['ulasan'][] = $row;
            }
        }
    } catch (Throwable $e) {
        // Biarkan data kosong; tampilan memakai teks bawaan.
    }

    return $data;
}

function lp_h($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/** Ubah 08xxx / +62xxx menjadi 62xxx untuk tautan wa.me. */
function lp_wa_number(string $no): string
{
    $d = preg_replace('/\D+/', '', $no);
    if ($d === '') {
        return '';
    }
    if (strpos($d, '0') === 0) {
        $d = '62' . substr($d, 1);
    }
    return $d;
}

/** Status buka/tutup saat ini (zona waktu WIB). Null bila jam belum diatur. */
function lp_status_buka(?string $buka, ?string $tutup): ?bool
{
    if (!$buka || !$tutup) {
        return null;
    }
    $now = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
    $m   = (int) $now->format('H') * 60 + (int) $now->format('i');
    $b   = (int) substr($buka, 0, 2) * 60 + (int) substr($buka, 3, 2);
    $t   = (int) substr($tutup, 0, 2) * 60 + (int) substr($tutup, 3, 2);

    if ($b === $t) {
        return true;
    }
    // Jam tutup lewat tengah malam (mis. 18:00 - 02:00)
    return $b < $t ? ($m >= $b && $m < $t) : ($m >= $b || $m < $t);
}

function lp_stars(int $n): string
{
    $n = max(0, min(5, $n));
    return str_repeat('★', $n) . str_repeat('☆', 5 - $n);
}

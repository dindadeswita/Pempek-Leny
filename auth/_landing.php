<?php
/**
 * Bagian informasi untuk halaman login & register.
 * Pemakaian:
 *   require_once '_landing.php';
 *   $lp = landing_data();
 *   landing_css();            // di dalam <style> / <head>
 *   landing_sections($lp);    // di bawah kartu login/register
 */

require_once __DIR__ . '/../config/landing.php';

function landing_css(): void
{
    ?>
    <style>

        html { scroll-behavior: smooth; }

        /* Susunan halaman: kartu form di layar pertama, info di bawahnya */

        body {
            flex-direction: column !important;
            justify-content: flex-start !important;
            align-items: center !important;
            padding-bottom: 50px !important;
        }

        .lp-hero {
            width: 100%;
            min-height: calc(100vh - 60px);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 18px;
        }

        .lp-scroll {
            color: #fff;
            text-decoration: none;
            font-size: 13px;
            font-weight: 500;
            text-shadow: 0 1px 6px rgba(0, 0, 0, 0.5);
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 2px;
            opacity: 0.92;
        }

        .lp-scroll:hover { opacity: 1; }

        .lp-scroll span { font-size: 18px; line-height: 1; animation: lp-bounce 1.6s infinite; }

        @keyframes lp-bounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(4px); }
        }

        .lp-wrap {
            width: 100%;
            max-width: 1040px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 22px;
            margin-top: 10px;
        }

        .lp-card {
            background: rgba(255, 255, 255, 0.96);
            border-radius: 20px;
            padding: 30px 32px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.25);
        }

        .lp-wide { grid-column: 1 / -1; }

        .lp-eyebrow {
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 1.4px;
            text-transform: uppercase;
            color: #b6702f;
            margin-bottom: 6px;
        }

        .lp-card h2 {
            font-family: 'Lobster', cursive;
            font-weight: 400;
            font-size: 30px;
            color: #8B3E05;
            line-height: 1.15;
            margin-bottom: 14px;
        }

        .lp-card p {
            font-size: 14px;
            line-height: 1.75;
            color: #4a3a2e;
        }

        /* OPERASIONAL */

        .lp-badge {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 5px 12px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 16px;
        }

        .lp-badge::before {
            content: "";
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: currentColor;
        }

        .lp-badge.open { background: #e8f5e9; color: #287a34; }
        .lp-badge.closed { background: #fbe8e5; color: #a32618; }

        .lp-info { list-style: none; display: grid; gap: 14px; }

        .lp-info li { display: flex; gap: 12px; align-items: flex-start; }

        .lp-ico {
            flex: 0 0 34px;
            height: 34px;
            border-radius: 10px;
            background: #fbefe3;
            color: #8B3E05;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .lp-ico svg { width: 17px; height: 17px; }

        .lp-info small {
            display: block;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            color: #9a8470;
        }

        .lp-info b, .lp-info a {
            font-size: 14px;
            font-weight: 500;
            color: #3b2a1c;
            line-height: 1.5;
            word-break: break-word;
        }

        .lp-info a { color: #8B3E05; font-weight: 600; text-decoration: none; }
        .lp-info a:hover { text-decoration: underline; }

        /* ULASAN */

        .lp-rating {
            display: flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }

        .lp-rating strong { font-size: 34px; font-weight: 700; color: #542b12; line-height: 1; }
        .lp-rating .lp-stars { font-size: 20px; }
        .lp-rating span.lp-count { font-size: 13px; color: #7a6652; }

        .lp-stars { color: #e8a317; letter-spacing: 2px; }

        .lp-reviews {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 14px;
        }

        .lp-review {
            background: #fffaf4;
            border: 1px solid #f0e2d2;
            border-radius: 14px;
            padding: 16px 18px;
        }

        .lp-review .lp-stars { font-size: 15px; }

        .lp-review p {
            font-size: 13px;
            margin: 8px 0 12px;
            display: -webkit-box;
            -webkit-line-clamp: 5;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .lp-who { display: flex; align-items: center; gap: 9px; }

        .lp-avatar {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #8B3E05;
            color: #fff;
            font-size: 13px;
            font-weight: 600;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .lp-who b { display: block; font-size: 13px; color: #3b2a1c; line-height: 1.2; }
        .lp-who small { font-size: 11px; color: #9a8470; }

        .lp-empty {
            text-align: center;
            padding: 22px 10px;
            color: #7a6652;
            font-size: 14px;
            background: #fffaf4;
            border: 1px dashed #e6cfb5;
            border-radius: 14px;
        }

        .lp-foot {
            width: 100%;
            text-align: center;
            font-size: 12px;
            color: rgba(255, 255, 255, 0.85);
            margin-top: 22px;
            text-shadow: 0 1px 4px rgba(0, 0, 0, 0.5);
        }

        @media (max-width: 860px) {
            .lp-wrap { grid-template-columns: 1fr; }
            .lp-reviews { grid-template-columns: 1fr; }
        }

        @media (max-width: 500px) {
            .lp-card { padding: 24px 22px; }
            .lp-card h2 { font-size: 26px; }
        }

    </style>
    <?php
}

function landing_sections(array $lp): void
{
    $u = $lp['usaha'];

    $nama    = trim((string) ($u['nama_usaha'] ?? '')) ?: 'Pempek Leny';
    $tentang = trim((string) ($u['tentang_kami'] ?? ''));
    $alamat  = trim((string) ($u['alamat_usaha'] ?? ''));
    $wa      = trim((string) ($u['nomor_whatsapp'] ?? ''));
    $email   = trim((string) ($u['email_usaha'] ?? ''));
    $hari    = trim((string) ($u['hari_operasional'] ?? '')) ?: 'Setiap hari';
    $buka    = !empty($u['jam_buka'])  ? substr($u['jam_buka'], 0, 5)  : '';
    $tutup   = !empty($u['jam_tutup']) ? substr($u['jam_tutup'], 0, 5) : '';
    $status  = lp_status_buka($buka ?: null, $tutup ?: null);
    $waNum   = lp_wa_number($wa);

    if ($tentang === '') {
        $tentang = $nama . ' menyajikan pempek khas Palembang dengan cita rasa tradisional '
            . 'dan bahan pilihan. Setiap hidangan dibuat dengan resep yang dijaga kualitasnya, '
            . 'lengkap dengan cuko yang khas, untuk dinikmati di tempat maupun dibawa pulang.';
    }

    $svg = [
        'hari'   => '<path d="M8 2v4M16 2v4M3 10h18M5 5h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2z"/>',
        'jam'    => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'alamat' => '<path d="M12 21s7-6.2 7-11a7 7 0 0 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'wa'     => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2z"/>',
        'email'  => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
    ];
    $ico = function (string $k) use ($svg): string {
        return '<span class="lp-ico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
            . 'stroke-linecap="round" stroke-linejoin="round">' . $svg[$k] . '</svg></span>';
    };
    ?>

    <section class="lp-wrap" id="info">

        <!-- TENTANG KAMI -->
        <article class="lp-card">
            <div class="lp-eyebrow">Kenali Kami</div>
            <h2>Tentang Kami</h2>
            <?php foreach (preg_split('/\R{2,}/', $tentang) as $par): ?>
                <p style="margin-bottom:10px"><?= nl2br(lp_h(trim($par))) ?></p>
            <?php endforeach; ?>
        </article>

        <!-- OPERASIONAL TOKO -->
        <article class="lp-card">
            <div class="lp-eyebrow">Kunjungi Kami</div>
            <h2>Operasional Toko</h2>

            <?php if ($status !== null): ?>
                <div class="lp-badge <?= $status ? 'open' : 'closed' ?>">
                    <?= $status ? 'Buka sekarang' : 'Sedang tutup' ?>
                </div>
            <?php endif; ?>

            <ul class="lp-info">
                <li>
                    <?= $ico('hari') ?>
                    <div><small>Hari Operasional</small><b><?= lp_h($hari) ?></b></div>
                </li>
                <li>
                    <?= $ico('jam') ?>
                    <div>
                        <small>Jam Buka</small>
                        <b><?= ($buka && $tutup) ? lp_h($buka . ' – ' . $tutup) . ' WIB' : 'Belum diatur' ?></b>
                    </div>
                </li>
                <?php if ($alamat !== ''): ?>
                    <li>
                        <?= $ico('alamat') ?>
                        <div>
                            <small>Alamat</small>
                            <a href="https://www.google.com/maps/search/?api=1&query=<?= rawurlencode($alamat) ?>"
                               target="_blank" rel="noopener"><?= nl2br(lp_h($alamat)) ?></a>
                        </div>
                    </li>
                <?php endif; ?>
                <?php if ($waNum !== ''): ?>
                    <li>
                        <?= $ico('wa') ?>
                        <div>
                            <small>WhatsApp</small>
                            <a href="https://wa.me/<?= lp_h($waNum) ?>" target="_blank" rel="noopener"><?= lp_h($wa) ?></a>
                        </div>
                    </li>
                <?php endif; ?>
                <?php if ($email !== ''): ?>
                    <li>
                        <?= $ico('email') ?>
                        <div><small>Email</small><a href="mailto:<?= lp_h($email) ?>"><?= lp_h($email) ?></a></div>
                    </li>
                <?php endif; ?>
            </ul>
        </article>

        <!-- ULASAN PELANGGAN -->
        <article class="lp-card lp-wide">
            <div class="lp-eyebrow">Kata Mereka</div>
            <h2>Ulasan Pelanggan</h2>

            <?php if ($lp['jumlah'] > 0): ?>
                <div class="lp-rating">
                    <strong><?= number_format($lp['rata2'], 1, ',', '.') ?></strong>
                    <span class="lp-stars"><?= lp_stars((int) round($lp['rata2'])) ?></span>
                    <span class="lp-count">dari <?= (int) $lp['jumlah'] ?> ulasan</span>
                </div>

                <div class="lp-reviews">
                    <?php foreach ($lp['ulasan'] as $rv):
                        $nm = trim((string) $rv['nama']) ?: 'Pelanggan';
                        $tgl = date('d M Y', strtotime($rv['created_at']));
                    ?>
                        <div class="lp-review">
                            <span class="lp-stars"><?= lp_stars((int) $rv['rating']) ?></span>
                            <p><?= nl2br(lp_h($rv['komentar'])) ?></p>
                            <div class="lp-who">
                                <span class="lp-avatar"><?= lp_h(mb_strtoupper(mb_substr($nm, 0, 1))) ?></span>
                                <div><b><?= lp_h($nm) ?></b><small><?= lp_h($tgl) ?></small></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="lp-empty">
                    Belum ada ulasan. Jadilah yang pertama memberi ulasan setelah pesananmu selesai.
                </div>
            <?php endif; ?>
        </article>

    </section>

    <div class="lp-foot">&copy; <?= date('Y') ?> <?= lp_h($nama) ?></div>

    <?php
}

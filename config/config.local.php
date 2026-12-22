<?php
return [
    'midtrans' => [
        // GANTI 2 BARIS INI dengan key sandbox kamu dari dashboard Midtrans
        'server_key'    => 'SB-Mid-server-YBmswdWidFq_2W2RkLlsK2lf',   // <- tempel Server Key di antara tanda kutip
        'client_key'    => 'Mid-client-Q-4l003bkCETWX_7',   // <- tempel Client Key di antara tanda kutip

        // Jangan diubah
        'is_production'    => false,
        'enabled_payments' => ['other_qris'],      // kalau QRIS error, ganti jadi ['gopay']
        'expiry_minutes'   => 60,
    ],
];

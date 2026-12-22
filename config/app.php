<?php
/**
 * Pembaca konfigurasi: config/config.local.php -> environment variable -> default.
 */
function app_config(string $path, $default = null)
{
    static $cfg = null;

    if ($cfg === null) {
        $file = __DIR__ . '/config.local.php';
        $cfg = is_file($file) ? (array) require $file : [];

        $env = [
            'db.host' => 'DB_HOST',
            'db.user' => 'DB_USER',
            'db.pass' => 'DB_PASS',
            'db.name' => 'DB_NAME',
            'midtrans.server_key' => 'MIDTRANS_SERVER_KEY',
            'midtrans.client_key' => 'MIDTRANS_CLIENT_KEY',
            'midtrans.is_production' => 'MIDTRANS_IS_PRODUCTION',
        ];
        foreach ($env as $key => $name) {
            $val = getenv($name);
            if ($val !== false && $val !== '') {
                [$a, $b] = explode('.', $key);
                if ($key === 'midtrans.is_production') {
                    $val = in_array(strtolower($val), ['1', 'true', 'yes'], true);
                }
                $cfg[$a][$b] = $val;
            }
        }
    }

    $node = $cfg;
    foreach (explode('.', $path) as $part) {
        if (!is_array($node) || !array_key_exists($part, $node)) {
            return $default;
        }
        $node = $node[$part];
    }
    return $node;
}

/** Alamat dasar aplikasi (mis. https://domain.com/pempek-leny), tanpa slash akhir. */
function app_base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $root = str_replace('\\', '/', realpath(__DIR__ . '/..'));
    $doc  = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $path = ($doc !== '' && strpos($root, $doc) === 0) ? substr($root, strlen($doc)) : '';
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $path;
}

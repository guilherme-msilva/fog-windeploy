<?php
/**
 * FOGWinDeploy - Core bootstrap & JSON storage helpers
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('FWD_ROOT', dirname(__DIR__, 2));
define('FWD_DATA', FWD_ROOT . '/data');
define('FWD_SCRIPTS', FWD_ROOT . '/scripts');
define('FWD_PROFILES', FWD_DATA . '/profiles');
define('FWD_JOBS', FWD_DATA . '/jobs');
define('FWD_LOGS', FWD_DATA . '/logs');
define('FWD_UPLOADS', FWD_DATA . '/uploads');
define('FWD_OUTPUT', FWD_DATA . '/output');
define('FWD_PROV', FWD_DATA . '/provisioning');

foreach ([FWD_DATA, FWD_PROFILES, FWD_JOBS, FWD_LOGS, FWD_UPLOADS, FWD_OUTPUT, FWD_PROV] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

function fwd_read_json(string $path, array $default = []): array {
    if (!file_exists($path)) {
        return $default;
    }
    $raw = @file_get_contents($path);
    if ($raw === false || trim($raw) === '') {
        return $default;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $default;
}

function fwd_write_json(string $path, array $data): bool {
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    return @file_put_contents($path, $json . "\n", LOCK_EX) !== false;
}

function fwd_settings(): array {
    $defaults = [
        'fog_url'              => 'https://localhost/fog',
        'fog_api_token'        => '',
        'fog_user_token'       => '',
        'fog_skip_tls_verify'  => false,
        'allowed_fog_users'    => [],
        'public_base_url'      => '',
        'iso_source_dir'       => '/images/isos',
        'winpe_target_dir'     => '/images/winpe',
        'samba_images_dir'     => '/images/winimages',
        'default_language'     => 'pt-BR',
        'default_input_locale' => '0416:00000416',
        'default_timezone'     => 'E. South America Standard Time',
    ];
    return array_replace($defaults, fwd_read_json(FWD_DATA . '/settings.json', []));
}

function fwd_csrf_token(): string {
    if (empty($_SESSION['fwd_csrf'])) {
        $_SESSION['fwd_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['fwd_csrf'];
}

function fwd_verify_csrf(): bool {
    $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return $token !== '' && hash_equals(fwd_csrf_token(), $token);
}

function h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

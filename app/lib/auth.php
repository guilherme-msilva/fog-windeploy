<?php
/**
 * FOGWinDeploy - Authentication (FOG 1.8 API + local fallback admin)
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function fwd_auth_config(): array {
    $path = FWD_DATA . '/auth.json';
    if (!file_exists($path)) {
        // Default fallback only if install.sh has not initialized auth.json yet
        return [
            'admin_user'      => 'admin',
            'admin_pass_hash' => password_hash('changeme', PASSWORD_DEFAULT),
        ];
    }
    return fwd_read_json($path, []);
}

function fwd_is_logged_in(): bool {
    return !empty($_SESSION['fwd_user']);
}

function fwd_require_auth(): void {
    if (!fwd_is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function fwd_current_user(): string {
    return (string)($_SESSION['fwd_user'] ?? '');
}

function fwd_sso_secret(): string {
    $path = FWD_DATA . '/sso.secret';
    if (!file_exists($path)) {
        return '';
    }
    return trim((string)file_get_contents($path));
}

function fwd_attempt_sso(string $token): bool {
    $secret = fwd_sso_secret();
    if ($secret === '' || strpos($token, '.') === false) {
        return false;
    }
    [$payloadB64, $sig] = explode('.', $token, 2);
    $expected = hash_hmac('sha256', $payloadB64, $secret);
    if (!hash_equals($expected, $sig)) {
        return false;
    }
    $payload = json_decode((string)base64_decode(strtr($payloadB64, '-_', '+/')), true);
    if (!is_array($payload) || empty($payload['user']) || empty($payload['exp'])) {
        return false;
    }
    if ((int)$payload['exp'] < time()) {
        return false;
    }
    $user = (string)$payload['user'];
    $settings = fwd_settings();
    $allowed = array_map('strtolower', array_filter(array_map('trim', (array)$settings['allowed_fog_users'])));
    if (!empty($allowed) && !in_array(strtolower($user), $allowed, true)) {
        return false;
    }
    $_SESSION['fwd_user'] = $user;
    $_SESSION['fwd_source'] = 'fog-sso';
    return true;
}

function fwd_attempt_login(string $username, string $password): array {
    $username = trim($username);
    if ($username === '' || $password === '') {
        return ['ok' => false, 'error' => 'Username and password are required.'];
    }

    // 1. Local fallback admin
    $auth = fwd_auth_config();
    if (!empty($auth['admin_user']) && !empty($auth['admin_pass_hash'])) {
        if (hash_equals((string)$auth['admin_user'], $username) && password_verify($password, (string)$auth['admin_pass_hash'])) {
            $_SESSION['fwd_user'] = $username;
            $_SESSION['fwd_source'] = 'local';
            return ['ok' => true];
        }
    }

    // 2. FOG 1.8 API check (Basic Auth against /api/v1/system/info if configured)
    $settings = fwd_settings();
    $allowed = array_map('strtolower', array_filter(array_map('trim', (array)$settings['allowed_fog_users'])));
    if (!empty($allowed) && !in_array(strtolower($username), $allowed, true)) {
        return ['ok' => false, 'error' => 'User is not allowed to access FOGWinDeploy.'];
    }

    $fogUrl = rtrim((string)$settings['fog_url'], '/');
    if ($fogUrl !== '' && function_exists('curl_init')) {
        $apiBase = preg_match('#/api/v1$#', $fogUrl) ? $fogUrl : $fogUrl . '/api/v1';
        $ch = curl_init($apiBase . '/system/info');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_USERPWD        => $username . ':' . $password,
            CURLOPT_SSL_VERIFYPEER => empty($settings['fog_skip_tls_verify']),
            CURLOPT_SSL_VERIFYHOST => empty($settings['fog_skip_tls_verify']) ? 2 : 0,
        ]);
        if (!empty($settings['fog_api_token'])) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['fog-api-token: ' . $settings['fog_api_token']]);
        }
        curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode >= 200 && $httpCode < 300) {
            $_SESSION['fwd_user'] = $username;
            $_SESSION['fwd_source'] = 'fog';
            return ['ok' => true];
        }
    }

    return ['ok' => false, 'error' => 'Invalid credentials.'];
}

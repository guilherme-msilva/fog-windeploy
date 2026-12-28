<?php
/**
 * FOGWinDeploy - Minimal i18n helper (en, pt-BR)
 */

declare(strict_types=1);

function fwd_available_languages(): array {
    return [
        'en'    => 'English',
        'pt-BR' => 'Português (BR)',
    ];
}

function fwd_current_lang(): string {
    $avail = fwd_available_languages();
    if (isset($_GET['lang']) && isset($avail[$_GET['lang']])) {
        $_SESSION['fwd_lang'] = $_GET['lang'];
        if (!headers_sent()) {
            setcookie('fwd_lang', $_GET['lang'], time() + 86400 * 365, '/');
        }
    }
    if (!empty($_SESSION['fwd_lang']) && isset($avail[$_SESSION['fwd_lang']])) {
        return $_SESSION['fwd_lang'];
    }
    if (!empty($_COOKIE['fwd_lang']) && isset($avail[$_COOKIE['fwd_lang']])) {
        $_SESSION['fwd_lang'] = $_COOKIE['fwd_lang'];
        return $_COOKIE['fwd_lang'];
    }
    $settings = fwd_settings();
    $def = (string)($settings['ui_language'] ?? 'en');
    return isset($avail[$def]) ? $def : 'en';
}

function fwd_translations(string $lang): array {
    static $cache = [];
    if (isset($cache[$lang])) {
        return $cache[$lang];
    }
    $enPath = dirname(__DIR__) . '/lang/en.php';
    $en = file_exists($enPath) ? require $enPath : [];
    if ($lang === 'en') {
        $cache[$lang] = $en;
        return $en;
    }
    $path = dirname(__DIR__) . '/lang/' . $lang . '.php';
    $local = file_exists($path) ? require $path : [];
    $cache[$lang] = array_replace($en, is_array($local) ? $local : []);
    return $cache[$lang];
}

function t(string $key, string ...$args): string {
    $dict = fwd_translations(fwd_current_lang());
    $text = (string)($dict[$key] ?? $key);
    return empty($args) ? $text : vsprintf($text, $args);
}

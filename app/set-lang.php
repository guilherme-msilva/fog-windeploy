<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/bootstrap.php';
require_once __DIR__ . '/lib/i18n.php';

$avail = fwd_available_languages();
$lang = (string)($_GET['lang'] ?? 'en');
if (isset($avail[$lang])) {
    $_SESSION['fwd_lang'] = $lang;
    setcookie('fwd_lang', $lang, time() + 86400 * 365, '/');
}

$return = (string)($_GET['return'] ?? 'index.php');
// Prevent open redirects
if ($return === '' || preg_match('#^https?://#i', $return) || str_starts_with($return, '//')) {
    $return = 'index.php';
}
header('Location: ' . $return);
exit;

<?php
/**
 * Public manifest endpoint for dynamic HTTPS mode.
 * Returns JSON list of linked provisioning packages for a given unattend profile ID.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/lib/packages.php';

header('Content-Type: application/json; charset=utf-8');
$profileId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['profile'] ?? ''));
if ($profileId === '') {
    echo json_encode(['packages' => []]);
    exit;
}

$profile = fwd_read_json(FWD_PROFILES . '/' . $profileId . '.json', []);
$linkedIds = (array)($profile['linked_packages'] ?? []);
$settings = fwd_settings();
$publicBase = rtrim((string)$settings['public_base_url'], '/');

$out = [];
foreach ($linkedIds as $pid) {
    $pkg = fwd_get_package((string)$pid);
    if (!$pkg) continue;
    $pkg['file_url'] = (!empty($pkg['filename']) && $publicBase !== '')
        ? $publicBase . '/files/' . rawurlencode($pkg['id']) . '/' . rawurlencode((string)$pkg['filename'])
        : '';
    $out[] = $pkg;
}

echo json_encode(['profile' => $profileId, 'packages' => $out], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

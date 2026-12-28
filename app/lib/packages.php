<?php
/**
 * FOGWinDeploy - Typed Provisioning Packages Library
 * Types: 'entra' (.ppkg), 'printer' (driver ZIP + INF + IPs), 'script' (.ps1/.cmd)
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

define('FWD_PACKAGES', FWD_DATA . '/packages');
if (!is_dir(FWD_PACKAGES)) {
    @mkdir(FWD_PACKAGES, 0775, true);
}

function fwd_list_packages(): array {
    $items = [];
    foreach (glob(FWD_PACKAGES . '/*.json') ?: [] as $file) {
        $d = fwd_read_json($file, []);
        if (!empty($d['id'])) {
            $items[] = $d;
        }
    }
    usort($items, fn($a, $b) => strcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? '')));
    return $items;
}

function fwd_get_package(string $id): ?array {
    $safe = preg_replace('/[^a-zA-Z0-9_-]/', '', $id);
    if ($safe === '') return null;
    $path = FWD_PACKAGES . '/' . $safe . '.json';
    if (!is_file($path)) return null;
    $d = fwd_read_json($path, []);
    return !empty($d['id']) ? $d : null;
}

function fwd_save_package(array $pkg): bool {
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '-', strtolower(trim((string)($pkg['id'] ?? $pkg['name'] ?? 'pkg'))));
    $pkg['id'] = $id;
    $pkg['updated_at'] = date('c');
    return fwd_write_json(FWD_PACKAGES . '/' . $id . '.json', $pkg);
}

function fwd_package_used_by_profiles(string $pkgId): array {
    $usedBy = [];
    foreach (glob(FWD_PROFILES . '/*.json') ?: [] as $file) {
        $p = fwd_read_json($file, []);
        $linked = (array)($p['linked_packages'] ?? []);
        if (in_array($pkgId, $linked, true)) {
            $usedBy[] = (string)($p['name'] ?? $p['id'] ?? basename($file, '.json'));
        }
    }
    return $usedBy;
}

function fwd_package_type_label(string $type): string {
    return match ($type) {
        'entra'   => 'Entra ID (.ppkg)',
        'printer' => 'Printer Driver & Ports',
        'script'  => 'Custom Script',
        default   => ucfirst($type),
    };
}

<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/layout.php';
fwd_require_auth();

$s = fwd_settings();
$flash = '';
$flashType = 'ok';
$winpeRoot = rtrim((string)$s['winpe_target_dir'], '/');

function fwd_fog_api_request(array $s, string $method, string $path, ?array $body = null): array {
    $fogUrl = rtrim((string)$s['fog_url'], '/');
    $fogToken = trim((string)$s['fog_api_token']);
    if ($fogUrl === '' || $fogToken === '' || !function_exists('curl_init')) {
        return ['code' => 0, 'body' => ''];
    }
    $apiBase = preg_match('#/api/v1$#', $fogUrl) ? $fogUrl : $fogUrl . '/api/v1';
    $headers = ['Content-Type: application/json'];
    if (str_starts_with($fogToken, 'fog_')) {
        $headers[] = 'Authorization: Bearer ' . $fogToken;
    } else {
        $headers[] = 'fog-api-token: ' . $fogToken;
        if (!empty($s['fog_user_token'])) {
            $headers[] = 'fog-user-token: ' . $s['fog_user_token'];
        }
    }
    $ch = curl_init($apiBase . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => empty($s['fog_skip_tls_verify']),
        CURLOPT_SSL_VERIFYHOST => empty($s['fog_skip_tls_verify']) ? 2 : 0,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $resp = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $resp];
}

function fwd_fog_find_pxe_id(array $s, string $name): ?int {
    $res = fwd_fog_api_request($s, 'GET', '/pxemenuoptions');
    if ($res['code'] < 200 || $res['code'] >= 300) return null;
    $data = json_decode($res['body'], true);
    $list = $data['pxemenuoptions'] ?? $data['data'] ?? $data ?? [];
    if (!is_array($list)) return null;
    foreach ($list as $item) {
        if (is_array($item) && ($item['name'] ?? '') === $name && !empty($item['id'])) {
            return (int)$item['id'];
        }
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && fwd_verify_csrf()) {
    $action = (string)($_POST['action'] ?? 'publish');

    if ($action === 'delete') {
        $entryName = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['entry_name'] ?? ''));
        $targetDir = $winpeRoot . '/' . $entryName;
        if ($entryName !== '' && is_dir($targetDir)) {
            exec('rm -rf ' . escapeshellarg($targetDir));
            $pxeId = fwd_fog_find_pxe_id($s, 'fogwindeploy-' . $entryName);
            $code = $pxeId ? fwd_fog_api_request($s, 'DELETE', '/pxemenuoptions/' . $pxeId)['code'] : 0;
            $flash = "Entry '$entryName' deleted." . ($code >= 200 && $code < 300 ? ' FOG iPXE menu entry removed.' : '');
        } else {
            $flash = 'Entry directory not found.';
            $flashType = 'err';
        }
    } else {
        $isoFile     = basename((string)($_POST['iso_file'] ?? ''));
        $entryName   = preg_replace('/[^a-zA-Z0-9_-]/', '-', trim((string)($_POST['entry_name'] ?? 'windows-deploy')));
        $description = trim((string)($_POST['menu_description'] ?? ''));
        $menuShowId  = (int)($_POST['menu_show_id'] ?? 1);
        $isoPath     = FWD_OUTPUT . '/' . $isoFile;

        if ($description === '') {
            $description = 'FOGWinDeploy: ' . $entryName . ' (' . $isoFile . ')';
        }

        if (!is_file($isoPath)) {
            $flash = 'Selected custom ISO not found.';
            $flashType = 'err';
        } else {
            $winpeDir = $winpeRoot . '/' . $entryName;
            $sambaDir = rtrim((string)$s['samba_images_dir'], '/');
            $jobId = 'pxe-' . date('Ymd-His');
            $logFile = FWD_LOGS . "/{$jobId}.log";
            $cmd = sprintf(
                'nohup bash %s %s %s %s > %s 2>&1 &',
                escapeshellarg(FWD_SCRIPTS . '/publish-winpe.sh'),
                escapeshellarg($isoPath),
                escapeshellarg($winpeDir),
                escapeshellarg($sambaDir),
                escapeshellarg($logFile)
            );
            exec($cmd);

            // Match FOG 1.8 boot scheme (${boot-url}) to avoid HTTPS->HTTP downgrade & iPXE 020c613c errors
            $scheme = parse_url((string)$s['fog_url'], PHP_URL_SCHEME) ?: 'https';
            $winpeUrl = $scheme . '://${fog-ip}/fogwindeploy/winpe/' . rawurlencode($entryName);
            $params = "kernel \${boot-url}/service/ipxe/wimboot\n"
                    . "imgfetch --name BCD {$winpeUrl}/BCD BCD\n"
                    . "imgfetch --name boot.sdi {$winpeUrl}/boot.sdi boot.sdi\n"
                    . "imgfetch --name boot.wim {$winpeUrl}/boot.wim boot.wim\n"
                    . "boot || goto MENU";

            $payload = [
                'name'        => 'fogwindeploy-' . $entryName,
                'description' => $description,
                'params'      => $params,
                'menuShowID'  => $menuShowId,
                'default'     => 0,
            ];

            // Look up existing numeric ID so PUT edits in place instead of returning HTTP 409
            $pxeId = fwd_fog_find_pxe_id($s, 'fogwindeploy-' . $entryName);
            if ($pxeId) {
                $httpCode = fwd_fog_api_request($s, 'PUT', '/pxemenuoptions/' . $pxeId . '/edit', $payload)['code'];
            } else {
                $httpCode = fwd_fog_api_request($s, 'POST', '/pxemenuoptions/create', $payload)['code'];
            }

            // Persist local metadata so Edit restores description, ISO and host scope
            $metaFile = FWD_DATA . '/winpe-entries.json';
            $meta = fwd_read_json($metaFile, []);
            $meta[$entryName] = [
                'description'  => $description,
                'iso'          => $isoFile,
                'menu_show_id' => $menuShowId,
                'updated_at'   => date('c'),
            ];
            fwd_write_json($metaFile, $meta);

            $apiMsg = ($httpCode >= 200 && $httpCode < 300)
                ? ' FOG iPXE menu entry created/updated automatically!'
                : ($httpCode === 0
                    ? ' (Configure FOG URL & API Token in Settings to auto-register the iPXE menu entry).'
                    : " (FOG API returned HTTP {$httpCode} — verify API token in Settings or add the iPXE entry manually).");

            $flash = "Publishing '$isoFile' to WinPE entry '$entryName' (target: $winpeDir) and Samba ($sambaDir)." . $apiMsg;
        }
    }
}

$metaAll = fwd_read_json(FWD_DATA . '/winpe-entries.json', []);
$editEntry = preg_replace('/[^a-zA-Z0-9_-]/', '-', (string)($_GET['edit'] ?? 'windows-deploy'));
$editMeta = $metaAll[$editEntry] ?? ['description' => '', 'iso' => '', 'menu_show_id' => 1];
$outputs = glob(FWD_OUTPUT . '/*.iso') ?: [];
$entries = is_dir($winpeRoot) ? array_values(array_filter(scandir($winpeRoot) ?: [], fn($d) => $d !== '.' && $d !== '..' && is_dir($winpeRoot . '/' . $d))) : [];

fwd_render_header(t('pxe.title'), 'pxe');
?>
<h1><?= h(t('pxe.title')) ?></h1>
<?php if ($flash): ?><div class="flash <?= h($flashType) ?>"><?= h($flash) ?></div><?php endif; ?>

<div class="card">
    <h2><?= h(t('pxe.publish_h2')) ?> <?= fwd_help('help.winpe_dir') ?></h2>
    <p class="muted">Extracts <code>boot.wim</code>, <code>BCD</code>, <code>boot.sdi</code>, and <code>bootx64.efi</code> to the FOG WinPE folder and copies <code>install.wim</code>/<code>install.esd</code> to your Samba share.</p>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
        <div class="grid">
            <div>
                <label>Custom ISO</label>
                <select name="iso_file" required>
                    <option value="">-- Select Custom ISO --</option>
                    <?php foreach ($outputs as $o): $bn = basename($o); ?>
                        <option value="<?= h($bn) ?>"><?= h($bn) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label><?= h(t('pxe.entry_name')) ?> <?= fwd_help('help.pxe_entry') ?></label>
                <input type="text" name="entry_name" value="<?= h($editEntry) ?>" required>
            </div>
        </div>
        <div class="grid" style="margin-top:10px;">
            <div>
                <label>Menu Description</label>
                <input type="text" name="menu_description" value="<?= h((string)$editMeta['description']) ?>" placeholder="e.g. Install Windows 11 24H2 (FOGWinDeploy)">
            </div>
            <div>
                <label>Menu Show With (Hosts)</label>
                <select name="menu_show_id">
                    <option value="1" <?= ((int)$editMeta['menu_show_id'] === 1) ? 'selected' : '' ?>>All Hosts</option>
                    <option value="2" <?= ((int)$editMeta['menu_show_id'] === 2) ? 'selected' : '' ?>>Only Registered Hosts</option>
                    <option value="3" <?= ((int)$editMeta['menu_show_id'] === 3) ? 'selected' : '' ?>>Only Non-Registered Hosts</option>
                    <option value="0" <?= ((int)$editMeta['menu_show_id'] === 0) ? 'selected' : '' ?>>Do Not List on Menu</option>
                </select>
            </div>
        </div>
        <div style="margin-top:16px;"><button class="btn" type="submit"><?= h(t('pxe.publish_btn')) ?></button></div>
    </form>
</div>

<div class="card">
    <h2><?= h(t('pxe.existing_h2')) ?> (<code><?= h($winpeRoot) ?></code>)</h2>
    <table>
        <thead><tr><th><?= h(t('pxe.entry_name')) ?></th><th>Path</th><th><?= h(t('common.actions')) ?></th></tr></thead>
        <tbody>
        <?php if (empty($entries)): ?>
            <tr><td colspan="3" class="muted">No WinPE entries published yet.</td></tr>
        <?php else: foreach ($entries as $e): ?>
            <tr>
                <td><strong><?= h($e) ?></strong></td>
                <td><code><?= h($winpeRoot . '/' . $e) ?></code></td>
                <td style="white-space:nowrap;">
                    <a class="btn btn-ghost" style="padding:5px 10px;font-size:.8rem;" href="pxe-manager.php?edit=<?= urlencode($e) ?>"><?= h(t('common.edit')) ?></a>
                    <form method="post" style="display:inline;" onsubmit="return confirm('Delete WinPE entry <?= h($e) ?>?');">
                        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="entry_name" value="<?= h($e) ?>">
                        <button class="btn btn-danger" style="padding:5px 10px;font-size:.8rem;" type="submit"><?= h(t('common.delete')) ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>
<?php fwd_render_footer(); ?>

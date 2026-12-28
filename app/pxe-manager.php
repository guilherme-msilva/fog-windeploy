<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/layout.php';
fwd_require_auth();

$s = fwd_settings();
$flash = '';
$flashType = 'ok';
$winpeRoot = rtrim((string)$s['winpe_target_dir'], '/');

function fwd_fog_api_request(array $s, string $method, string $path, ?array $body = null): int {
    $fogUrl = rtrim((string)$s['fog_url'], '/');
    $fogToken = trim((string)$s['fog_api_token']);
    if ($fogUrl === '' || $fogToken === '' || !function_exists('curl_init')) {
        return 0;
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
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && fwd_verify_csrf()) {
    $action = (string)($_POST['action'] ?? 'publish');

    if ($action === 'delete') {
        $entryName = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['entry_name'] ?? ''));
        $targetDir = $winpeRoot . '/' . $entryName;
        if ($entryName !== '' && is_dir($targetDir)) {
            exec('rm -rf ' . escapeshellarg($targetDir));
            $code = fwd_fog_api_request($s, 'DELETE', '/pxemenuoptions/' . rawurlencode('fogwindeploy-' . $entryName));
            $flash = "Entry '$entryName' deleted." . ($code >= 200 && $code < 300 ? ' FOG iPXE menu entry removed.' : '');
        } else {
            $flash = 'Entry directory not found.';
            $flashType = 'err';
        }
    } else {
        $isoFile   = basename((string)($_POST['iso_file'] ?? ''));
        $entryName = preg_replace('/[^a-zA-Z0-9_-]/', '-', trim((string)($_POST['entry_name'] ?? 'winpe-default')));
        $isoPath   = FWD_OUTPUT . '/' . $isoFile;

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

            $fogHost = parse_url((string)$s['fog_url'], PHP_URL_SCHEME) . '://' . parse_url((string)$s['fog_url'], PHP_URL_HOST);
            $winpeHttp = $fogHost . '/fogwindeploy/winpe/' . rawurlencode($entryName);
            $params = "kernel \${fog-ip}/fog/service/ipxe/wimboot\n"
                    . "imgfetch --name BCD {$winpeHttp}/BCD BCD\n"
                    . "imgfetch --name boot.sdi {$winpeHttp}/boot.sdi boot.sdi\n"
                    . "imgfetch --name boot.wim {$winpeHttp}/boot.wim boot.wim\n"
                    . "boot || goto MENU";

            $httpCode = fwd_fog_api_request($s, 'POST', '/pxemenuoptions/create', [
                'name'        => 'fogwindeploy-' . $entryName,
                'description' => 'FOGWinDeploy: ' . $entryName . ' (' . $isoFile . ')',
                'params'      => $params,
                'menuShowID'  => 1,
                'default'     => 0,
            ]);

            $apiMsg = ($httpCode >= 200 && $httpCode < 300)
                ? ' FOG iPXE menu entry created automatically!'
                : ($httpCode === 0
                    ? ' (Configure FOG URL & API Token in Settings to auto-register the iPXE menu entry).'
                    : " (FOG API returned HTTP {$httpCode} — verify API token in Settings or add the iPXE entry manually).");

            $flash = "Publishing '$isoFile' to WinPE entry '$entryName' (target: $winpeDir) and Samba ($sambaDir)." . $apiMsg;
        }
    }
}

$editEntry = preg_replace('/[^a-zA-Z0-9_-]/', '-', (string)($_GET['edit'] ?? 'windows-deploy'));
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

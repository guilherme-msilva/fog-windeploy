<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/layout.php';
fwd_require_auth();

$s = fwd_settings();
$flash = '';
$flashType = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && fwd_verify_csrf()) {
    $isoFile   = basename((string)($_POST['iso_file'] ?? ''));
    $entryName = preg_replace('/[^a-zA-Z0-9_-]/', '-', trim((string)($_POST['entry_name'] ?? 'winpe-default')));
    $isoPath   = FWD_OUTPUT . '/' . $isoFile;

    if (!is_file($isoPath)) {
        $flash = 'Selected custom ISO not found.';
        $flashType = 'err';
    } else {
        $winpeDir = rtrim((string)$s['winpe_target_dir'], '/') . '/' . $entryName;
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

        // Automatically create/update iPXE menu entry in FOG 1.8 via API
        $apiMsg = '';
        $fogUrl = rtrim((string)$s['fog_url'], '/');
        $fogToken = trim((string)$s['fog_api_token']);
        if ($fogUrl !== '' && $fogToken !== '' && function_exists('curl_init')) {
            $apiBase = preg_match('#/api/v1$#', $fogUrl) ? $fogUrl : $fogUrl . '/api/v1';
            $fogHost = parse_url($fogUrl, PHP_URL_SCHEME) . '://' . parse_url($fogUrl, PHP_URL_HOST);
            $winpeHttp = $fogHost . '/fogwindeploy/winpe/' . rawurlencode($entryName);
            $params = "kernel \${fog-ip}/fog/service/ipxe/wimboot\n"
                    . "imgfetch --name BCD {$winpeHttp}/BCD BCD\n"
                    . "imgfetch --name boot.sdi {$winpeHttp}/boot.sdi boot.sdi\n"
                    . "imgfetch --name boot.wim {$winpeHttp}/boot.wim boot.wim\n"
                    . "boot || goto MENU";

            $headers = ['Content-Type: application/json'];
            if (str_starts_with($fogToken, 'fog_')) {
                $headers[] = 'Authorization: Bearer ' . $fogToken;
            } else {
                $headers[] = 'fog-api-token: ' . $fogToken;
                if (!empty($s['fog_user_token'])) {
                    $headers[] = 'fog-user-token: ' . $s['fog_user_token'];
                }
            }

            $payload = json_encode([
                'name'        => 'fogwindeploy-' . $entryName,
                'description' => 'FOGWinDeploy: ' . $entryName . ' (' . $isoFile . ')',
                'params'      => $params,
                'menuShowID'  => 1,
                'default'     => 0,
            ]);

            $ch = curl_init($apiBase . '/pxemenuoptions/create');
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_SSL_VERIFYPEER => empty($s['fog_skip_tls_verify']),
                CURLOPT_SSL_VERIFYHOST => empty($s['fog_skip_tls_verify']) ? 2 : 0,
            ]);
            curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $apiMsg = ($httpCode >= 200 && $httpCode < 300)
                ? ' FOG iPXE menu entry created automatically!'
                : " (FOG API returned HTTP {$httpCode} — verify API token in Settings or add the iPXE entry manually).";
        } else {
            $apiMsg = ' (Configure FOG URL & API Token in Settings to auto-register the iPXE menu entry).';
        }

        $flash = "Publishing '$isoFile' to WinPE entry '$entryName' (target: $winpeDir) and Samba ($sambaDir)." . $apiMsg;
    }
}

$outputs = glob(FWD_OUTPUT . '/*.iso') ?: [];
$winpeRoot = rtrim((string)$s['winpe_target_dir'], '/');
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
                <label><?= h(t('pxe.entry_name')) ?> <?= fwd_help('help.samba_dir') ?></label>
                <input type="text" name="entry_name" value="windows-deploy" required>
            </div>
        </div>
        <div style="margin-top:16px;"><button class="btn" type="submit"><?= h(t('pxe.publish_btn')) ?></button></div>
    </form>
</div>

<div class="card">
    <h2><?= h(t('pxe.existing_h2')) ?> (<code><?= h($winpeRoot) ?></code>)</h2>
    <ul>
        <?php if (empty($entries)): ?>
            <li class="muted">No WinPE entries published yet.</li>
        <?php else: foreach ($entries as $e): ?>
            <li><strong><?= h($e) ?></strong> — <code><?= h($winpeRoot . '/' . $e) ?></code></li>
        <?php endforeach; endif; ?>
    </ul>
</div>
<?php fwd_render_footer(); ?>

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
        $flash = "Publishing '$isoFile' to WinPE entry '$entryName' (target: $winpeDir) and Samba ($sambaDir).";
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

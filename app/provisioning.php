<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/layout.php';
fwd_require_auth();

$configPath = FWD_PROV . '/config.json';
$flash = '';
$flashType = 'ok';
$s = fwd_settings();
$publicBase = rtrim((string)$s['public_base_url'], '/');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && fwd_verify_csrf()) {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_config') {
        $ports = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($_POST['printer_ports'] ?? '')))));
        $cfg = [
            'entraId' => [
                'enabled'           => !empty($_POST['entra_enabled']),
                'zipUrl'            => trim((string)($_POST['entra_zip_url'] ?? '')),
                'preferredPpkgName' => trim((string)($_POST['entra_ppkg_name'] ?? '')),
            ],
            'printers' => [
                'enabled'       => !empty($_POST['printers_enabled']),
                'driverZipUrl'  => trim((string)($_POST['driver_zip_url'] ?? '')),
                'driverInfName' => trim((string)($_POST['driver_inf_name'] ?? '')),
                'driverName'    => trim((string)($_POST['driver_name'] ?? '')),
                'ports'         => $ports,
            ],
            'cleanup' => [
                'removeScriptsFolder' => !empty($_POST['cleanup_enabled']),
                'scriptsFolderPath'   => trim((string)($_POST['cleanup_path'] ?? 'C:\\scripts')),
            ],
        ];
        if (fwd_write_json($configPath, $cfg)) {
            $flash = 'Provisioning config.json saved.';
        } else {
            $flash = 'Failed to save config.json.';
            $flashType = 'err';
        }
    }

    if ($action === 'upload' && isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string)$_FILES['file']['name']));
        $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
        if (!in_array($ext, ['zip', 'ppkg', 'ps1', 'json'], true)) {
            $flash = 'Allowed extensions: .zip, .ppkg, .ps1, .json';
            $flashType = 'err';
        } elseif (@move_uploaded_file($_FILES['file']['tmp_name'], FWD_PROV . '/' . $safe)) {
            $flash = "Uploaded $safe successfully.";
            if (!empty($_POST['auto_update_entra'])) {
                $cfg = fwd_read_json($configPath, []);
                $url = $publicBase !== '' ? $publicBase . '/files/' . $safe : $safe;
                $cfg['entraId']['zipUrl'] = $url;
                $cfg['entraId']['preferredPpkgName'] = pathinfo($safe, PATHINFO_FILENAME) . '.ppkg';
                fwd_write_json($configPath, $cfg);
                $flash .= ' Updated Entra ID URL in config.json.';
            }
        } else {
            $flash = 'Failed to move uploaded file.';
            $flashType = 'err';
        }
    }
}

$cfg = array_replace_recursive([
    'entraId'  => ['enabled' => false, 'zipUrl' => '', 'preferredPpkgName' => ''],
    'printers' => ['enabled' => false, 'driverZipUrl' => '', 'driverInfName' => '', 'driverName' => '', 'ports' => []],
    'cleanup'  => ['removeScriptsFolder' => true, 'scriptsFolderPath' => 'C:\\scripts'],
], fwd_read_json($configPath, []));

$files = array_values(array_filter(scandir(FWD_PROV) ?: [], fn($f) => $f !== '.' && $f !== '..' && is_file(FWD_PROV . '/' . $f)));

fwd_render_header(t('prov.title'), 'provisioning');
?>
<h1><?= h(t('prov.title')) ?></h1>
<?php if ($flash): ?><div class="flash <?= h($flashType) ?>"><?= h($flash) ?></div><?php endif; ?>

<div class="card">
    <h2><?= h(t('prov.config')) ?></h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
        <input type="hidden" name="action" value="save_config">

        <label class="check"><input type="checkbox" name="entra_enabled" <?= !empty($cfg['entraId']['enabled']) ? 'checked' : '' ?>> <?= h(t('prov.entra')) ?> <?= fwd_help('help.prov_entra') ?></label>
        <div class="grid">
            <div><label>Package ZIP URL</label><input type="text" name="entra_zip_url" value="<?= h((string)$cfg['entraId']['zipUrl']) ?>"></div>
            <div><label>Preferred .ppkg Filename</label><input type="text" name="entra_ppkg_name" value="<?= h((string)$cfg['entraId']['preferredPpkgName']) ?>"></div>
        </div>

        <label class="check"><input type="checkbox" name="printers_enabled" <?= !empty($cfg['printers']['enabled']) ? 'checked' : '' ?>> <?= h(t('prov.printers')) ?> <?= fwd_help('help.prov_printers') ?></label>
        <div class="grid">
            <div><label>Driver ZIP URL</label><input type="text" name="driver_zip_url" value="<?= h((string)$cfg['printers']['driverZipUrl']) ?>"></div>
            <div><label>INF Filename</label><input type="text" name="driver_inf_name" value="<?= h((string)$cfg['printers']['driverInfName']) ?>"></div>
            <div><label>Windows Driver Name</label><input type="text" name="driver_name" value="<?= h((string)$cfg['printers']['driverName']) ?>"></div>
        </div>
        <label>Printer IP Addresses / Ports (1 per line)</label>
        <textarea name="printer_ports"><?= h(implode("\n", (array)$cfg['printers']['ports'])) ?></textarea>

        <label class="check"><input type="checkbox" name="cleanup_enabled" <?= !empty($cfg['cleanup']['removeScriptsFolder']) ? 'checked' : '' ?>> <?= h(t('prov.cleanup')) ?> <?= fwd_help('help.prov_cleanup') ?></label>
        <label>Scripts Folder Path</label>
        <input type="text" name="cleanup_path" value="<?= h((string)$cfg['cleanup']['scriptsFolderPath']) ?>">

        <div style="margin-top:16px;"><button class="btn" type="submit"><?= h(t('common.save')) ?></button></div>
    </form>
</div>

<div class="card">
    <h2><?= h(t('prov.upload_h2')) ?></h2>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
        <input type="hidden" name="action" value="upload">
        <input type="file" name="file" accept=".zip,.ppkg,.ps1,.json" required>
        <label class="check"><input type="checkbox" name="auto_update_entra"> <?= h(t('prov.entra')) ?></label>
        <div style="margin-top:12px;"><button class="btn" type="submit"><?= h(t('common.upload')) ?></button></div>
    </form>
</div>

<div class="card">
    <h2><?= h(t('prov.files_h2')) ?></h2>
    <table>
        <thead><tr><th>Filename</th><th>Size</th><th>Modified</th></tr></thead>
        <tbody>
            <?php foreach ($files as $f): $p = FWD_PROV . '/' . $f; ?>
                <tr>
                    <td><?= h($f) ?></td>
                    <td><?= number_format(filesize($p) / 1024, 1) ?> KB</td>
                    <td><?= date('Y-m-d H:i', filemtime($p)) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php fwd_render_footer(); ?>

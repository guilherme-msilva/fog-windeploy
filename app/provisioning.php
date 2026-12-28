<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/layout.php';
require_once __DIR__ . '/lib/packages.php';
fwd_require_auth();

$flash = '';
$flashType = 'ok';
$mode = (string)($_GET['action'] ?? 'list'); // 'list' | 'new' | 'edit'
$editPkg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && fwd_verify_csrf()) {
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'delete') {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['pkg_id'] ?? ''));
        $usedBy = fwd_package_used_by_profiles($id);
        $force = !empty($_POST['force_delete']);
        if (!empty($usedBy) && !$force) {
            $flash = 'Package "' . $id . '" is linked to: ' . implode(', ', $usedBy) . '. Unlink it first or confirm force delete.';
            $flashType = 'warn';
        } elseif ($id !== '') {
            @unlink(FWD_PACKAGES . '/' . $id . '.json');
            $flash = "Package '$id' deleted.";
        }
        $mode = 'list';
    }

    if ($action === 'save') {
        $existingId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['pkg_id'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        $type = (string)($_POST['type'] ?? 'entra');
        if (!in_array($type, ['entra', 'printer', 'script'], true)) $type = 'entra';

        $id = $existingId !== '' ? $existingId : preg_replace('/[^a-zA-Z0-9_-]/', '-', strtolower($name !== '' ? $name : 'pkg-' . time()));
        $prev = fwd_get_package($id) ?? [];

        $pkgDir = FWD_PROV . '/' . $id;
        if (!is_dir($pkgDir)) @mkdir($pkgDir, 0775, true);

        $filename = (string)($prev['filename'] ?? '');
        if (isset($_FILES['pkg_file']) && $_FILES['pkg_file']['error'] === UPLOAD_ERR_OK) {
            $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string)$_FILES['pkg_file']['name']));
            $ext = strtolower(pathinfo($safe, PATHINFO_EXTENSION));
            if (in_array($ext, ['zip', 'ppkg', 'ps1', 'cmd', 'bat'], true)) {
                if (@move_uploaded_file($_FILES['pkg_file']['tmp_name'], $pkgDir . '/' . $safe)) {
                    $filename = $safe;
                }
            }
        }

        $ports = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($_POST['ports'] ?? '')))));
        $pkg = [
            'id'                  => $id,
            'name'                => $name !== '' ? $name : $id,
            'type'                => $type,
            'description'         => trim((string)($_POST['description'] ?? '')),
            'filename'            => $filename,
            'preferred_ppkg_name' => trim((string)($_POST['preferred_ppkg_name'] ?? '')),
            'driver_inf_name'     => trim((string)($_POST['driver_inf_name'] ?? '')),
            'driver_name'         => trim((string)($_POST['driver_name'] ?? '')),
            'ports'               => $ports,
            'script_content'      => (string)($_POST['script_content'] ?? ''),
        ];
        if (fwd_save_package($pkg)) {
            $flash = "Package '{$pkg['name']}' saved.";
            $mode = 'list';
        } else {
            $flash = 'Failed to save package.';
            $flashType = 'err';
        }
    }
}

if ($mode === 'edit') {
    $editPkg = fwd_get_package((string)($_GET['id'] ?? ''));
    if (!$editPkg) $mode = 'list';
}

$packages = fwd_list_packages();
fwd_render_header(t('prov.title'), 'provisioning');
?>

<div class="page-head">
    <h1><?= h(t('prov.title')) ?></h1>
    <?php if ($mode === 'list'): ?>
        <a href="provisioning.php?action=new" class="btn">+ New Package</a>
    <?php else: ?>
        <a href="provisioning.php" class="btn btn-ghost">&larr; Back to List</a>
    <?php endif; ?>
</div>

<?php if ($flash): ?><div class="flash <?= h($flashType) ?>"><?= h($flash) ?></div><?php endif; ?>

<?php if ($mode === 'list'): ?>
<div class="card">
    <h2>Provisioning Packages</h2>
    <table>
        <thead><tr><th>Name</th><th>Type</th><th>File</th><th>Used By</th><th><?= h(t('common.actions')) ?></th></tr></thead>
        <tbody>
        <?php if (empty($packages)): ?>
            <tr><td colspan="5" class="muted">No provisioning packages yet. Click <strong>+ New Package</strong> to create one.</td></tr>
        <?php else: foreach ($packages as $pkg):
            $usedBy = fwd_package_used_by_profiles((string)$pkg['id']);
        ?>
            <tr>
                <td><strong><?= h((string)$pkg['name']) ?></strong><?php if (!empty($pkg['description'])): ?><div class="muted"><?= h((string)$pkg['description']) ?></div><?php endif; ?></td>
                <td><span class="badge ok"><?= h(fwd_package_type_label((string)$pkg['type'])) ?></span></td>
                <td><code><?= h((string)($pkg['filename'] ?: '—')) ?></code></td>
                <td><?= empty($usedBy) ? '<span class="muted">Unused</span>' : h(implode(', ', $usedBy)) ?></td>
                <td style="white-space:nowrap;">
                    <a class="btn btn-ghost" style="padding:5px 10px;font-size:.8rem;" href="provisioning.php?action=edit&id=<?= urlencode((string)$pkg['id']) ?>"><?= h(t('common.edit')) ?></a>
                    <form method="post" style="display:inline;" onsubmit="return confirm('<?= empty($usedBy) ? 'Delete this package?' : 'This package is linked to: ' . h(implode(', ', $usedBy)) . '. Delete anyway?' ?>');">
                        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="pkg_id" value="<?= h((string)$pkg['id']) ?>">
                        <?php if (!empty($usedBy)): ?><input type="hidden" name="force_delete" value="1"><?php endif; ?>
                        <button class="btn btn-danger" style="padding:5px 10px;font-size:.8rem;" type="submit"><?= h(t('common.delete')) ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>

<?php else:
    $isEdit = $editPkg !== null;
    $p = $editPkg ?? ['id' => '', 'name' => '', 'type' => 'entra', 'description' => '', 'filename' => '', 'preferred_ppkg_name' => '', 'driver_inf_name' => '', 'driver_name' => '', 'ports' => [], 'script_content' => ''];
?>
<div class="flash <?= $isEdit ? 'warn' : 'ok' ?>">
    <?= $isEdit ? 'Editing package: <strong>' . h((string)$p['name']) . '</strong>' : 'Creating a <strong>new provisioning package</strong>' ?>
</div>

<div class="card">
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="pkg_id" value="<?= h((string)$p['id']) ?>">

        <div class="grid">
            <div><label>Package Name</label><input type="text" name="name" value="<?= h((string)$p['name']) ?>" required placeholder="e.g. Entra ID 2026 / Printers Lab A"></div>
            <div>
                <label>Package Type</label>
                <select name="type" id="pkgType" onchange="togglePkgFields()">
                    <option value="entra" <?= $p['type'] === 'entra' ? 'selected' : '' ?>>Entra ID (.ppkg / .zip)</option>
                    <option value="printer" <?= $p['type'] === 'printer' ? 'selected' : '' ?>>Printer Driver &amp; Ports</option>
                    <option value="script" <?= $p['type'] === 'script' ? 'selected' : '' ?>>Custom Script (.ps1 / .cmd)</option>
                </select>
            </div>
        </div>

        <label>Description (optional)</label>
        <input type="text" name="description" value="<?= h((string)$p['description']) ?>" placeholder="Short note about what this package installs">

        <label>Upload Package File (.zip / .ppkg / .ps1 / .cmd)<?php if (!empty($p['filename'])): ?> — current: <code><?= h((string)$p['filename']) ?></code><?php endif; ?></label>
        <input type="file" name="pkg_file" accept=".zip,.ppkg,.ps1,.cmd,.bat">

        <div id="fields-entra" style="margin-top:12px;">
            <label>Preferred .ppkg Filename inside ZIP <?= fwd_help('help.prov_entra') ?></label>
            <input type="text" name="preferred_ppkg_name" value="<?= h((string)$p['preferred_ppkg_name']) ?>" placeholder="e.g. AzureAD.ppkg">
        </div>

        <div id="fields-printer" style="margin-top:12px;">
            <div class="grid">
                <div><label>INF Filename <?= fwd_help('help.prov_printers') ?></label><input type="text" name="driver_inf_name" value="<?= h((string)$p['driver_inf_name']) ?>" placeholder="e.g. hpcu255u.inf"></div>
                <div><label>Windows Driver Name</label><input type="text" name="driver_name" value="<?= h((string)$p['driver_name']) ?>" placeholder="e.g. HP Universal Printing PCL 6"></div>
            </div>
            <label>Printer IP Addresses / Ports (1 per line)</label>
            <textarea name="ports"><?= h(implode("\n", (array)$p['ports'])) ?></textarea>
        </div>

        <div id="fields-script" style="margin-top:12px;">
            <label>Inline Script Content (optional if uploading a file)</label>
            <textarea name="script_content" style="min-height:160px;"><?= h((string)$p['script_content']) ?></textarea>
        </div>

        <div style="margin-top:18px;display:flex;gap:10px;">
            <button type="submit" class="btn"><?= h(t('common.save')) ?></button>
            <a href="provisioning.php" class="btn btn-ghost"><?= h(t('common.cancel')) ?></a>
        </div>
    </form>
</div>

<script>
function togglePkgFields() {
    const t = document.getElementById('pkgType').value;
    document.getElementById('fields-entra').style.display   = (t === 'entra')   ? 'block' : 'none';
    document.getElementById('fields-printer').style.display = (t === 'printer') ? 'block' : 'none';
    document.getElementById('fields-script').style.display  = (t === 'script')  ? 'block' : 'none';
}
togglePkgFields();
</script>
<?php endif; ?>

<?php fwd_render_footer(); ?>

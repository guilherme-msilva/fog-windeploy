<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/layout.php';
require_once __DIR__ . '/lib/unattend_gen.php';
require_once __DIR__ . '/lib/packages.php';
fwd_require_auth();

$s = fwd_settings();
$flash = '';
$flashType = 'ok';
$previewXml = '';
$mode = (string)($_GET['action'] ?? 'list'); // 'list' | 'new' | 'edit'

if (isset($_GET['download'])) {
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$_GET['download']);
    $p = fwd_read_json(FWD_PROFILES . '/' . $id . '.json', []);
    if (!empty($p)) {
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="autounattend-' . $id . '.xml"');
        echo fwd_generate_unattend_xml($p);
        exit;
    }
}

$editing = [
    'id' => '', 'name' => '', 'language' => $s['default_language'], 'input_locale' => $s['default_input_locale'],
    'timezone' => $s['default_timezone'], 'computer_name' => '*', 'create_local_admin' => true,
    'admin_user' => 'Admin', 'admin_password' => '', 'admin_group' => 'Administrators',
    'auto_logon_mode' => 'count', 'logon_count' => 1, 'hide_eula' => true, 'hide_wireless' => true,
    'hide_online_account' => true, 'hide_local_account' => true, 'skip_oobe' => true,
    'domain_join_enabled' => false, 'domain_name' => '', 'domain_user' => '', 'domain_password' => '', 'domain_ou' => '',
    'run_bootstrap' => true, 'delivery_mode' => 'https', 'linked_packages' => [], 'custom_commands' => [],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && fwd_verify_csrf()) {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'import_xml') {
        $rawXml = '';
        if (isset($_FILES['xml_file']) && $_FILES['xml_file']['error'] === UPLOAD_ERR_OK) {
            $rawXml = (string)file_get_contents($_FILES['xml_file']['tmp_name']);
        } elseif (!empty($_POST['xml_text'])) {
            $rawXml = (string)$_POST['xml_text'];
        }
        $parsed = $rawXml !== '' ? fwd_parse_unattend_xml($rawXml) : null;
        if ($parsed !== null) {
            $editing = array_replace($editing, $parsed);
            $editing['name'] = 'Imported Profile ' . date('Y-m-d');
            $mode = 'new';
            $flash = 'XML imported! Review the fields below (re-enter passwords if needed) and save.';
        } else {
            $flash = 'Could not parse the provided XML. Make sure it is a valid unattend.xml file.';
            $flashType = 'err';
        }
    } elseif ($action === 'delete') {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['profile_id'] ?? ''));
        if ($id !== '' && file_exists(FWD_PROFILES . '/' . $id . '.json')) {
            @unlink(FWD_PROFILES . '/' . $id . '.json');
            @unlink(FWD_PROFILES . '/' . $id . '.xml');
            $flash = "Profile '$id' deleted.";
        }
        $mode = 'list';
    } else {
        $existingId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['profile_id'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        $id = $existingId !== '' ? $existingId : preg_replace('/[^a-zA-Z0-9_-]/', '-', strtolower($name !== '' ? $name : 'profile'));
        $cmds = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)($_POST['custom_commands'] ?? '')))));
        $autoMode = (string)($_POST['auto_logon_mode'] ?? 'off');
        if (!in_array($autoMode, ['off', 'count', 'unlimited'], true)) $autoMode = 'off';
        $delivMode = (string)($_POST['delivery_mode'] ?? 'https');
        if (!in_array($delivMode, ['https', 'offline'], true)) $delivMode = 'https';
        $linked = array_values(array_filter(array_map('strval', (array)($_POST['linked_packages'] ?? []))));

        $profile = [
            'id'                  => $id,
            'name'                => $name !== '' ? $name : $id,
            'language'            => trim((string)($_POST['language'] ?? $s['default_language'])),
            'input_locale'        => trim((string)($_POST['input_locale'] ?? $s['default_input_locale'])),
            'timezone'            => trim((string)($_POST['timezone'] ?? $s['default_timezone'])),
            'computer_name'       => trim((string)($_POST['computer_name'] ?? '*')),
            'create_local_admin'  => !empty($_POST['create_local_admin']),
            'admin_user'          => trim((string)($_POST['admin_user'] ?? 'Admin')),
            'admin_password'      => (string)($_POST['admin_password'] ?? ''),
            'admin_group'         => trim((string)($_POST['admin_group'] ?? 'Administrators')),
            'auto_logon_mode'     => $autoMode,
            'logon_count'         => max(1, (int)($_POST['logon_count'] ?? 1)),
            'hide_eula'           => !empty($_POST['hide_eula']),
            'hide_wireless'       => !empty($_POST['hide_wireless']),
            'hide_online_account' => !empty($_POST['hide_online_account']),
            'hide_local_account'  => !empty($_POST['hide_local_account']),
            'skip_oobe'           => !empty($_POST['skip_oobe']),
            'domain_join_enabled' => !empty($_POST['domain_join_enabled']),
            'domain_name'         => trim((string)($_POST['domain_name'] ?? '')),
            'domain_user'         => trim((string)($_POST['domain_user'] ?? '')),
            'domain_password'     => (string)($_POST['domain_password'] ?? ''),
            'domain_ou'           => trim((string)($_POST['domain_ou'] ?? '')),
            'run_bootstrap'       => !empty($_POST['run_bootstrap']) || !empty($linked),
            'delivery_mode'       => $delivMode,
            'linked_packages'     => $linked,
            'custom_commands'     => $cmds,
        ];
        $editing = $profile;
        $xml = fwd_generate_unattend_xml($profile);
        if ($action === 'preview') {
            $previewXml = $xml;
            $mode = $existingId !== '' ? 'edit' : 'new';
        } else {
            fwd_write_json(FWD_PROFILES . '/' . $id . '.json', $profile);
            @file_put_contents(FWD_PROFILES . '/' . $id . '.xml', $xml);
            $flash = "Profile '{$profile['name']}' saved.";
            $mode = 'list';
        }
    }
}

if ($mode === 'edit' && empty($previewXml)) {
    $eid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['id'] ?? $_GET['edit'] ?? ''));
    $loaded = fwd_read_json(FWD_PROFILES . '/' . $eid . '.json', []);
    if (!empty($loaded)) {
        $editing = array_replace($editing, $loaded);
    } else {
        $mode = 'list';
    }
}

$profiles = [];
foreach (glob(FWD_PROFILES . '/*.json') ?: [] as $file) {
    $d = fwd_read_json($file, []);
    if (!empty($d['id'])) $profiles[] = $d;
}
$allPackages = fwd_list_packages();

fwd_render_header(t('nav.unattend'), 'unattend');
?>
<div class="page-head">
    <h1><?= h(t('unattend.title')) ?></h1>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php if ($mode === 'list'): ?>
            <button type="button" class="btn btn-ghost" onclick="document.getElementById('importModal').classList.add('open')"><?= h(t('unattend.import_btn')) ?></button>
            <a href="unattend.php?action=new" class="btn">+ New Profile</a>
        <?php else: ?>
            <button type="button" class="btn btn-ghost" onclick="applyPreset('auto')"><?= h(t('unattend.preset_auto')) ?></button>
            <button type="button" class="btn btn-ghost" onclick="applyPreset('interactive')"><?= h(t('unattend.preset_inter')) ?></button>
            <a href="unattend.php" class="btn btn-ghost">&larr; Back to List</a>
        <?php endif; ?>
    </div>
</div>
<?php if ($flash): ?><div class="flash <?= h($flashType) ?>"><?= h($flash) ?></div><?php endif; ?>

<?php if ($mode === 'list'): ?>
<div class="card">
    <h2><?= h(t('unattend.saved_profiles')) ?></h2>
    <table>
        <thead><tr><th><?= h(t('unattend.profile_name')) ?></th><th><?= h(t('unattend.language')) ?></th><th>OOBE</th><th>Packages</th><th>Delivery</th><th><?= h(t('common.actions')) ?></th></tr></thead>
        <tbody>
        <?php if (empty($profiles)): ?>
            <tr><td colspan="6" class="muted">No profiles yet. Click <strong>+ New Profile</strong> or <strong><?= h(t('unattend.import_btn')) ?></strong>.</td></tr>
        <?php else: foreach ($profiles as $p):
            $cnt = count((array)($p['linked_packages'] ?? []));
            $dm = (string)($p['delivery_mode'] ?? 'https');
        ?>
            <tr>
                <td><strong><?= h((string)$p['name']) ?></strong></td>
                <td><?= h((string)$p['language']) ?></td>
                <td><span class="badge <?= !empty($p['skip_oobe']) ? 'ok' : '' ?>"><?= !empty($p['skip_oobe']) ? h(t('unattend.mode_auto')) : h(t('unattend.mode_inter')) ?></span></td>
                <td><?= $cnt > 0 ? $cnt . ' linked' : '<span class="muted">None</span>' ?></td>
                <td><span class="badge"><?= strtoupper(h($dm)) ?></span></td>
                <td style="white-space:nowrap;">
                    <a class="btn btn-ghost" style="padding:5px 10px;font-size:.8rem;" href="unattend.php?action=edit&id=<?= urlencode((string)$p['id']) ?>"><?= h(t('common.edit')) ?></a>
                    <a class="btn" style="padding:5px 10px;font-size:.8rem;" href="?download=<?= urlencode((string)$p['id']) ?>">XML</a>
                    <form method="post" style="display:inline;" onsubmit="return confirm('Delete this profile?');">
                        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="profile_id" value="<?= h((string)$p['id']) ?>">
                        <button class="btn btn-danger" style="padding:5px 10px;font-size:.8rem;" type="submit"><?= h(t('common.delete')) ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; endif; ?>
        </tbody>
    </table>
</div>

<?php else: $isEdit = !empty($editing['id']); ?>
<div class="flash <?= $isEdit ? 'warn' : 'ok' ?>">
    <?= $isEdit ? 'Editing profile: <strong>' . h((string)$editing['name']) . '</strong>' : 'Creating a <strong>new unattend profile</strong>' ?>
</div>

<div class="card">
    <form method="post" id="unattendForm">
        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
        <input type="hidden" name="profile_id" value="<?= h((string)$editing['id']) ?>">

        <div class="tabs">
            <button type="button" class="tab-btn active" data-tab="t-gen"><?= h(t('unattend.tab_general')) ?></button>
            <button type="button" class="tab-btn" data-tab="t-acc"><?= h(t('unattend.tab_account')) ?></button>
            <button type="button" class="tab-btn" data-tab="t-oobe"><?= h(t('unattend.tab_oobe')) ?></button>
            <button type="button" class="tab-btn" data-tab="t-dom"><?= h(t('unattend.tab_domain')) ?></button>
            <button type="button" class="tab-btn" data-tab="t-scr"><?= h(t('unattend.tab_scripts')) ?></button>
        </div>

        <div class="tab-pane active" id="t-gen">
            <div class="grid">
                <div><label><?= h(t('unattend.profile_name')) ?></label><input type="text" name="name" value="<?= h((string)$editing['name']) ?>" required placeholder="e.g. Lab 100% Unattended"></div>
                <div><label><?= h(t('unattend.computer_name')) ?> <?= fwd_help('help.computer_name') ?></label><input type="text" name="computer_name" value="<?= h((string)$editing['computer_name']) ?>"></div>
            </div>
            <div class="grid">
                <div><label><?= h(t('unattend.language')) ?> <?= fwd_help('help.language') ?></label><input type="text" name="language" value="<?= h((string)$editing['language']) ?>"></div>
                <div><label><?= h(t('unattend.input_locale')) ?> <?= fwd_help('help.input_locale') ?></label><input type="text" name="input_locale" value="<?= h((string)$editing['input_locale']) ?>"></div>
                <div><label><?= h(t('unattend.timezone')) ?> <?= fwd_help('help.timezone') ?></label><input type="text" name="timezone" value="<?= h((string)$editing['timezone']) ?>"></div>
            </div>
        </div>

        <div class="tab-pane" id="t-acc">
            <label class="check"><input type="checkbox" name="create_local_admin" <?= !empty($editing['create_local_admin']) ? 'checked' : '' ?>> <?= h(t('unattend.create_admin')) ?></label>
            <div class="grid">
                <div><label><?= h(t('unattend.admin_user')) ?></label><input type="text" name="admin_user" value="<?= h((string)$editing['admin_user']) ?>"></div>
                <div><label><?= h(t('unattend.admin_pass')) ?></label><input type="password" name="admin_password" value="<?= h((string)$editing['admin_password']) ?>"></div>
                <div><label><?= h(t('unattend.admin_group')) ?> <?= fwd_help('help.admin_group') ?></label><input type="text" name="admin_group" value="<?= h((string)$editing['admin_group']) ?>"></div>
            </div>
            <div class="grid" style="margin-top:10px;">
                <div>
                    <label><?= h(t('unattend.autologon_mode')) ?> <?= fwd_help('help.autologon_mode') ?></label>
                    <select name="auto_logon_mode" id="autoLogonMode" onchange="toggleLogonMode()">
                        <option value="off" <?= $editing['auto_logon_mode'] === 'off' ? 'selected' : '' ?>><?= h(t('unattend.autologon_off')) ?></option>
                        <option value="count" <?= $editing['auto_logon_mode'] === 'count' ? 'selected' : '' ?>><?= h(t('unattend.autologon_cnt')) ?></option>
                        <option value="unlimited" <?= $editing['auto_logon_mode'] === 'unlimited' ? 'selected' : '' ?>><?= h(t('unattend.autologon_inf')) ?></option>
                    </select>
                </div>
                <div id="logonCountWrap">
                    <label><?= h(t('unattend.logon_count')) ?></label>
                    <input type="number" name="logon_count" min="1" max="99" value="<?= (int)$editing['logon_count'] ?>">
                </div>
            </div>
            <div id="logonWarn" class="flash warn" style="margin-top:12px;display:none;"><?= h(t('unattend.autologon_warn')) ?></div>
        </div>

        <div class="tab-pane" id="t-oobe">
            <div class="grid">
                <label class="check"><input type="checkbox" name="hide_eula" <?= !empty($editing['hide_eula']) ? 'checked' : '' ?>> <?= h(t('unattend.hide_eula')) ?> <?= fwd_help('help.hide_eula') ?></label>
                <label class="check"><input type="checkbox" name="hide_wireless" <?= !empty($editing['hide_wireless']) ? 'checked' : '' ?>> <?= h(t('unattend.hide_wireless')) ?> <?= fwd_help('help.hide_wireless') ?></label>
                <label class="check"><input type="checkbox" name="hide_online_account" <?= !empty($editing['hide_online_account']) ? 'checked' : '' ?>> <?= h(t('unattend.hide_online')) ?> <?= fwd_help('help.hide_online') ?></label>
                <label class="check"><input type="checkbox" name="hide_local_account" <?= !empty($editing['hide_local_account']) ? 'checked' : '' ?>> <?= h(t('unattend.hide_local')) ?> <?= fwd_help('help.hide_local') ?></label>
                <label class="check"><input type="checkbox" name="skip_oobe" <?= !empty($editing['skip_oobe']) ? 'checked' : '' ?>> <?= h(t('unattend.skip_oobe')) ?> <?= fwd_help('help.skip_oobe') ?></label>
            </div>
        </div>

        <div class="tab-pane" id="t-dom">
            <label class="check"><input type="checkbox" name="domain_join_enabled" <?= !empty($editing['domain_join_enabled']) ? 'checked' : '' ?>> <?= h(t('unattend.domain_enable')) ?> <?= fwd_help('help.domain_join') ?></label>
            <div class="grid">
                <div><label><?= h(t('unattend.domain_name')) ?></label><input type="text" name="domain_name" value="<?= h((string)$editing['domain_name']) ?>" placeholder="ad.example.org"></div>
                <div><label><?= h(t('unattend.domain_user')) ?></label><input type="text" name="domain_user" value="<?= h((string)$editing['domain_user']) ?>"></div>
                <div><label><?= h(t('unattend.domain_pass')) ?></label><input type="password" name="domain_password" value="<?= h((string)$editing['domain_password']) ?>"></div>
                <div><label><?= h(t('unattend.domain_ou')) ?></label><input type="text" name="domain_ou" value="<?= h((string)$editing['domain_ou']) ?>" placeholder="OU=Workstations,DC=example,DC=org"></div>
            </div>
        </div>

        <div class="tab-pane" id="t-scr">
            <label class="check"><input type="checkbox" name="run_bootstrap" <?= !empty($editing['run_bootstrap']) ? 'checked' : '' ?>> <?= h(t('unattend.run_bootstrap')) ?> <?= fwd_help('help.run_bootstrap') ?></label>

            <label style="margin-top:14px;">Delivery Mode for Linked Packages</label>
            <select name="delivery_mode">
                <option value="https" <?= ($editing['delivery_mode'] ?? 'https') === 'https' ? 'selected' : '' ?>>Dynamic (HTTPS) — always downloads latest files from server (no need to rebuild ISO)</option>
                <option value="offline" <?= ($editing['delivery_mode'] ?? 'https') === 'offline' ? 'selected' : '' ?>>Embedded (Offline) — copies package files directly inside the ISO</option>
            </select>

            <label style="margin-top:14px;">Linked Provisioning Packages</label>
            <?php if (empty($allPackages)): ?>
                <p class="muted">No packages found. Create them in <a href="provisioning.php?action=new">Provisioning Hub</a> first.</p>
            <?php else: foreach ($allPackages as $pkg):
                $checked = in_array((string)$pkg['id'], (array)($editing['linked_packages'] ?? []), true) ? 'checked' : '';
            ?>
                <label class="check">
                    <input type="checkbox" name="linked_packages[]" value="<?= h((string)$pkg['id']) ?>" <?= $checked ?>>
                    <strong><?= h((string)$pkg['name']) ?></strong>
                    <span class="badge"><?= h(fwd_package_type_label((string)$pkg['type'])) ?></span>
                </label>
            <?php endforeach; endif; ?>

            <label style="margin-top:14px;"><?= h(t('unattend.custom_cmds')) ?> <?= fwd_help('help.custom_cmds') ?></label>
            <textarea name="custom_commands"><?= h(implode("\n", (array)$editing['custom_commands'])) ?></textarea>
        </div>

        <div style="margin-top:18px;display:flex;gap:10px;border-top:1px solid var(--border);padding-top:14px;">
            <button class="btn" type="submit" name="action" value="save"><?= h(t('common.save')) ?></button>
            <button class="btn btn-sec" type="submit" name="action" value="preview"><?= h(t('common.preview')) ?></button>
            <a href="unattend.php" class="btn btn-ghost"><?= h(t('common.cancel')) ?></a>
        </div>
    </form>
</div>

<?php if ($previewXml !== ''): ?>
<div class="card">
    <h2><?= h(t('unattend.xml_preview')) ?></h2>
    <textarea style="min-height:260px;" readonly><?= h($previewXml) ?></textarea>
</div>
<?php endif; ?>

<script>
document.querySelectorAll('.tab-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
        document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById(btn.dataset.tab).classList.add('active');
    });
});
function toggleLogonMode() {
    const el = document.getElementById('autoLogonMode');
    if (!el) return;
    document.getElementById('logonCountWrap').style.display = (el.value === 'count') ? 'block' : 'none';
    document.getElementById('logonWarn').style.display = (el.value === 'unlimited') ? 'block' : 'none';
}
function applyPreset(type) {
    const f = document.getElementById('unattendForm');
    if (!f) return;
    if (type === 'auto') {
        f.hide_eula.checked = true; f.hide_wireless.checked = true;
        f.hide_online_account.checked = true; f.hide_local_account.checked = true;
        f.skip_oobe.checked = true; f.auto_logon_mode.value = 'count';
    } else {
        f.hide_eula.checked = true; f.hide_wireless.checked = false;
        f.hide_online_account.checked = true; f.hide_local_account.checked = false;
        f.skip_oobe.checked = false; f.auto_logon_mode.value = 'off';
    }
    toggleLogonMode();
}
toggleLogonMode();
</script>
<?php endif; ?>

<!-- Import XML Modal -->
<div class="modal-bg" id="importModal">
    <div class="modal">
        <h2><?= h(t('unattend.import_title')) ?></h2>
        <p class="muted"><?= h(t('unattend.import_desc')) ?></p>
        <form method="post" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
            <input type="hidden" name="action" value="import_xml">
            <label>Upload .xml file</label>
            <input type="file" name="xml_file" accept=".xml">
            <label>Or paste XML content</label>
            <textarea name="xml_text" placeholder="<?xml version=&quot;1.0&quot; encoding=&quot;utf-8&quot;?>..."></textarea>
            <div style="margin-top:14px;display:flex;gap:8px;justify-content:flex-end;">
                <button type="button" class="btn btn-ghost" onclick="document.getElementById('importModal').classList.remove('open')"><?= h(t('common.cancel')) ?></button>
                <button type="submit" class="btn"><?= h(t('unattend.import_apply')) ?></button>
            </div>
        </form>
    </div>
</div>
<?php fwd_render_footer(); ?>

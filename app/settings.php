<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/layout.php';
fwd_require_auth();

$flash = '';
$flashType = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && fwd_verify_csrf()) {
    $action = $_POST['action'] ?? 'save_settings';

    if ($action === 'save_settings') {
        $usersRaw = (string)($_POST['allowed_fog_users'] ?? '');
        $users = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $usersRaw))));
        $newSettings = [
            'fog_url'              => trim((string)($_POST['fog_url'] ?? '')),
            'fog_api_token'        => trim((string)($_POST['fog_api_token'] ?? '')),
            'fog_user_token'       => trim((string)($_POST['fog_user_token'] ?? '')),
            'fog_skip_tls_verify'  => !empty($_POST['fog_skip_tls_verify']),
            'allowed_fog_users'    => $users,
            'public_base_url'      => rtrim(trim((string)($_POST['public_base_url'] ?? '')), '/'),
            'iso_source_dir'       => trim((string)($_POST['iso_source_dir'] ?? '/images/isos')),
            'winpe_target_dir'     => trim((string)($_POST['winpe_target_dir'] ?? '/images/winpe')),
            'samba_images_dir'     => trim((string)($_POST['samba_images_dir'] ?? '/images/winimages')),
            'default_language'     => trim((string)($_POST['default_language'] ?? 'pt-BR')),
            'default_input_locale' => trim((string)($_POST['default_input_locale'] ?? '0416:00000416')),
            'default_timezone'     => trim((string)($_POST['default_timezone'] ?? 'E. South America Standard Time')),
        ];
        if (fwd_write_json(FWD_DATA . '/settings.json', $newSettings)) {
            $flash = 'Settings saved.';
        } else {
            $flash = 'Failed to write data/settings.json. Check directory permissions.';
            $flashType = 'err';
        }
    }

    if ($action === 'save_admin') {
        $newUser = trim((string)($_POST['admin_user'] ?? 'admin'));
        $newPass = (string)($_POST['admin_pass'] ?? '');
        if ($newPass !== '') {
            $auth = [
                'admin_user'      => $newUser !== '' ? $newUser : 'admin',
                'admin_pass_hash' => password_hash($newPass, PASSWORD_DEFAULT),
            ];
            if (fwd_write_json(FWD_DATA . '/auth.json', $auth)) {
                $flash = 'Fallback admin credentials updated.';
            } else {
                $flash = 'Failed to write data/auth.json.';
                $flashType = 'err';
            }
        }
    }
}

$s = fwd_settings();
$auth = fwd_auth_config();
fwd_render_header(t('set.title'), 'settings');
?>
<h1><?= h(t('set.title')) ?></h1>
<?php if ($flash): ?><div class="flash <?= h($flashType) ?>"><?= h($flash) ?></div><?php endif; ?>

<div class="card">
    <h2><?= h(t('set.fog_h2')) ?></h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
        <input type="hidden" name="action" value="save_settings">
        <div class="grid">
            <div><label>FOG Server URL <?= fwd_help('help.fog_url') ?></label><input type="text" name="fog_url" value="<?= h((string)$s['fog_url']) ?>" placeholder="https://fog.example.org/fog"></div>
            <div><label>Public Base URL <?= fwd_help('help.public_url') ?></label><input type="text" name="public_base_url" value="<?= h((string)$s['public_base_url']) ?>" placeholder="https://fog.example.org/fogwindeploy/public"></div>
        </div>
        <div class="grid">
            <div><label>FOG API Token <?= fwd_help('help.fog_api_token') ?></label><input type="text" name="fog_api_token" value="<?= h((string)$s['fog_api_token']) ?>"></div>
            <div><label>FOG User Token <?= fwd_help('help.fog_user_token') ?></label><input type="text" name="fog_user_token" value="<?= h((string)$s['fog_user_token']) ?>"></div>
        </div>
        <label class="check"><input type="checkbox" name="fog_skip_tls_verify" <?= !empty($s['fog_skip_tls_verify']) ? 'checked' : '' ?>> Ignore self-signed TLS certificates <?= fwd_help('help.skip_tls') ?></label>

        <label>Allowed FOG Usernames (1 per line) <?= fwd_help('help.allowed_users') ?></label>
        <textarea name="allowed_fog_users"><?= h(implode("\n", (array)$s['allowed_fog_users'])) ?></textarea>

        <div class="grid">
            <div><label>Local ISO Source Directory <?= fwd_help('help.iso_dir') ?></label><input type="text" name="iso_source_dir" value="<?= h((string)$s['iso_source_dir']) ?>"></div>
            <div><label>FOG WinPE Target Directory <?= fwd_help('help.winpe_dir') ?></label><input type="text" name="winpe_target_dir" value="<?= h((string)$s['winpe_target_dir']) ?>"></div>
            <div><label>Samba Windows Images Dir <?= fwd_help('help.samba_dir') ?></label><input type="text" name="samba_images_dir" value="<?= h((string)$s['samba_images_dir']) ?>"></div>
        </div>

        <div class="grid">
            <div><label><?= h(t('unattend.language')) ?> <?= fwd_help('help.language') ?></label><input type="text" name="default_language" value="<?= h((string)$s['default_language']) ?>"></div>
            <div><label><?= h(t('unattend.input_locale')) ?> <?= fwd_help('help.input_locale') ?></label><input type="text" name="default_input_locale" value="<?= h((string)$s['default_input_locale']) ?>"></div>
            <div><label><?= h(t('unattend.timezone')) ?> <?= fwd_help('help.timezone') ?></label><input type="text" name="default_timezone" value="<?= h((string)$s['default_timezone']) ?>"></div>
        </div>

        <div style="margin-top:16px;"><button class="btn" type="submit"><?= h(t('set.save_btn')) ?></button></div>
    </form>
</div>

<div class="card">
    <h2><?= h(t('set.admin_h2')) ?></h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
        <input type="hidden" name="action" value="save_admin">
        <div class="grid">
            <div><label>Admin Username</label><input type="text" name="admin_user" value="<?= h((string)($auth['admin_user'] ?? 'admin')) ?>"></div>
            <div><label>New Password</label><input type="password" name="admin_pass" required placeholder="Enter new strong password"></div>
        </div>
        <div style="margin-top:14px;"><button class="btn btn-sec" type="submit">Update Fallback Admin</button></div>
    </form>
</div>
<?php fwd_render_footer(); ?>

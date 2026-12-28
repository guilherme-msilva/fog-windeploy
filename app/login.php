<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/layout.php';

$error = '';
if (isset($_GET['sso'])) {
    if (fwd_attempt_sso((string)$_GET['sso'])) {
        header('Location: index.php');
        exit;
    }
    $error = 'SSO login failed or expired. Check sso.secret and allowed FOG users.';
}

if (fwd_is_logged_in()) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!fwd_verify_csrf()) {
        $error = 'Invalid session token. Please refresh and try again.';
    } else {
        $res = fwd_attempt_login((string)($_POST['username'] ?? ''), (string)($_POST['password'] ?? ''));
        if (!empty($res['ok'])) {
            header('Location: index.php');
            exit;
        }
        $error = (string)($res['error'] ?? 'Login failed.');
    }
}

fwd_render_header('Login');
?>
<div class="card" style="max-width:400px;margin:48px auto;">
    <h2>Sign in to FOGWinDeploy</h2>
    <?php if ($error !== ''): ?>
        <div class="flash err"><?= h($error) ?></div>
    <?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
        <label>Username (FOG or fallback admin)</label>
        <input type="text" name="username" required autofocus>
        <label>Password</label>
        <input type="password" name="password" required>
        <div style="margin-top:16px;">
            <button type="submit" class="btn">Sign in</button>
        </div>
    </form>
</div>
<?php fwd_render_footer(); ?>

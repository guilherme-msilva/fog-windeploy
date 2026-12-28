<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/layout.php';
fwd_require_auth();

$profileCount = count(glob(FWD_PROFILES . '/*.json') ?: []);
$isoOutCount  = count(glob(FWD_OUTPUT . '/*.iso') ?: []);
$jobFiles     = glob(FWD_JOBS . '/*.json') ?: [];
$provCount    = count(array_filter(scandir(FWD_PROV) ?: [], fn($f) => $f !== '.' && $f !== '..' && is_file(FWD_PROV . '/' . $f)));

fwd_render_header(t('dash.title'), 'dashboard');
?>
<h1><?= h(t('dash.title')) ?></h1>
<div class="grid">
    <div class="card"><div class="muted"><?= h(t('dash.profiles')) ?></div><div class="stat"><?= $profileCount ?></div></div>
    <div class="card"><div class="muted"><?= h(t('dash.prov_files')) ?></div><div class="stat"><?= $provCount ?></div></div>
    <div class="card"><div class="muted"><?= h(t('dash.isos')) ?></div><div class="stat"><?= $isoOutCount ?></div></div>
    <div class="card"><div class="muted"><?= h(t('dash.jobs')) ?></div><div class="stat"><?= count($jobFiles) ?></div></div>
</div>

<div class="card">
    <h2><?= h(t('dash.quickstart')) ?></h2>
    <ol>
        <li><a href="settings.php"><?= h(t('nav.settings')) ?></a></li>
        <li><a href="provisioning.php"><?= h(t('nav.provisioning')) ?></a></li>
        <li><a href="unattend.php"><?= h(t('nav.unattend')) ?></a></li>
        <li><a href="iso-builder.php"><?= h(t('nav.iso')) ?></a></li>
        <li><a href="pxe-manager.php"><?= h(t('nav.pxe')) ?></a></li>
    </ol>
</div>
<?php fwd_render_footer(); ?>

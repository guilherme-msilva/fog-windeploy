<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/layout.php';
fwd_require_auth();

$s = fwd_settings();
$flash = '';
$flashType = 'ok';

if (isset($_GET['download'])) {
    $file = basename((string)$_GET['download']);
    $full = FWD_OUTPUT . '/' . $file;
    if (str_ends_with(strtolower($file), '.iso') && is_file($full)) {
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $file . '"');
        header('Content-Length: ' . filesize($full));
        readfile($full);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && fwd_verify_csrf()) {
    $sourceIso = (string)($_POST['source_iso'] ?? '');
    $profileId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['profile_id'] ?? ''));
    $outName   = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string)($_POST['output_name'] ?? 'windows-custom.iso'));
    if (!str_ends_with(strtolower($outName), '.iso')) {
        $outName .= '.iso';
    }

    $profileXml = FWD_PROFILES . '/' . $profileId . '.xml';
    $outputPath = FWD_OUTPUT . '/' . $outName;

    if (!is_file($sourceIso)) {
        $flash = 'Source ISO file not found.';
        $flashType = 'err';
    } elseif (!is_file($profileXml)) {
        $flash = 'Selected unattend profile XML not found.';
        $flashType = 'err';
    } else {
        $jobId = date('Ymd-His') . '-' . bin2hex(random_bytes(3));
        $logFile = FWD_LOGS . "/build-{$jobId}.log";
        $jobFile = FWD_JOBS . "/{$jobId}.json";
        fwd_write_json($jobFile, [
            'id'         => $jobId,
            'type'       => 'build-iso',
            'status'     => 'running',
            'output'     => $outName,
            'profile'    => $profileId,
            'started_at' => date('c'),
            'log_file'   => $logFile,
        ]);

        $script = FWD_SCRIPTS . '/build-iso.sh';
        $publicBootstrap = FWD_ROOT . '/app/public/bootstrap.ps1';
        $publicUrl = rtrim((string)$s['public_base_url'], '/');
        $cmd = sprintf(
            'nohup bash %s %s %s %s %s %s %s > %s 2>&1 &',
            escapeshellarg($script),
            escapeshellarg($sourceIso),
            escapeshellarg($outputPath),
            escapeshellarg($profileXml),
            escapeshellarg($publicBootstrap),
            escapeshellarg($publicUrl),
            escapeshellarg($jobFile),
            escapeshellarg($logFile)
        );
        exec($cmd);
        $flash = "Build job '$jobId' started in background.";
    }
}

$localIsos = [];
foreach ([(string)$s['iso_source_dir'], FWD_UPLOADS] as $dir) {
    if (is_dir($dir)) {
        foreach (glob($dir . '/*.iso') ?: [] as $iso) {
            $localIsos[] = $iso;
        }
    }
}

$profiles = [];
foreach (glob(FWD_PROFILES . '/*.json') ?: [] as $f) {
    $d = fwd_read_json($f, []);
    if (!empty($d['id'])) {
        $profiles[] = $d;
    }
}

$outputs = glob(FWD_OUTPUT . '/*.iso') ?: [];
$jobs = array_reverse(glob(FWD_JOBS . '/*.json') ?: []);

fwd_render_header(t('iso.title'), 'iso');
?>
<h1><?= h(t('iso.title')) ?></h1>
<?php if ($flash): ?><div class="flash <?= h($flashType) ?>"><?= h($flash) ?></div><?php endif; ?>

<div class="card">
    <h2><?= h(t('iso.upload_h2')) ?> <?= fwd_help('help.iso_upload') ?></h2>
    <input type="file" id="isoFile" accept=".iso">
    <div style="margin-top:10px;">
        <button type="button" class="btn btn-sec" onclick="uploadIso()"><?= h(t('iso.upload_btn')) ?></button>
        <span id="uploadStatus" class="muted" style="margin-left:10px;"></span>
    </div>
    <p class="muted"><code><?= h((string)$s['iso_source_dir']) ?></code> <?= fwd_help('help.iso_dir') ?></p>
</div>

<div class="card">
    <h2><?= h(t('iso.build_h2')) ?></h2>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(fwd_csrf_token()) ?>">
        <div class="grid">
            <div>
                <label><?= h(t('iso.source')) ?> <?= fwd_help('help.iso_dir') ?></label>
                <select name="source_iso" required>
                    <option value="">-- <?= h(t('iso.source')) ?> --</option>
                    <?php foreach ($localIsos as $iso): ?>
                        <option value="<?= h($iso) ?>"><?= h(basename($iso)) ?> (<?= h(dirname($iso)) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label><?= h(t('iso.profile')) ?></label>
                <select name="profile_id" id="isoProfileSel" required onchange="showProfileSummary()">
                    <option value="">-- <?= h(t('iso.profile')) ?> --</option>
                    <?php foreach ($profiles as $p): ?>
                        <option value="<?= h((string)$p['id']) ?>"><?= h((string)$p['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label><?= h(t('iso.output')) ?> <?= fwd_help('help.iso_output') ?></label>
                <input type="text" name="output_name" value="Win11-Custom.iso" required>
            </div>
        </div>
        <div id="profileSummary" class="flash ok" style="margin-top:14px;display:none;"></div>
        <div style="margin-top:16px;"><button class="btn" type="submit"><?= h(t('iso.build_btn')) ?></button></div>
    </form>
</div>

<div class="card">
    <h2><?= h(t('iso.generated_h2')) ?></h2>
    <table>
        <thead><tr><th>Filename</th><th>Size</th><th><?= h(t('common.actions')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($outputs as $o): $bn = basename($o); ?>
            <tr>
                <td><?= h($bn) ?></td>
                <td><?= number_format(filesize($o) / 1048576, 1) ?> MB</td>
                <td><a class="btn" style="padding:4px 10px;font-size:.8rem;" href="?download=<?= urlencode($bn) ?>"><?= h(t('common.download')) ?></a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card">
    <h2><?= h(t('iso.jobs_h2')) ?></h2>
    <table>
        <thead><tr><th>Job ID</th><th>Output</th><th>Progress</th><th>Status</th><th>Started</th></tr></thead>
        <tbody>
        <?php foreach (array_slice($jobs, 0, 10) as $jf):
            $j = fwd_read_json($jf, []);
            $jid = (string)($j['id'] ?? '');
            $jst = (string)($j['status'] ?? '');
            $jpct = (int)($j['progress'] ?? ($jst === 'completed' ? 100 : 5));
            $jstep = (string)($j['step'] ?? $jst);
        ?>
            <tr data-job-id="<?= h($jid) ?>" data-job-status="<?= h($jst) ?>">
                <td><?= h($jid) ?></td>
                <td><?= h((string)($j['output'] ?? '')) ?></td>
                <td style="min-width:190px;">
                    <div style="background:#e2e8f0;border-radius:999px;height:10px;overflow:hidden;">
                        <div class="job-bar" style="width:<?= $jpct ?>%;height:100%;background:<?= $jst === 'completed' ? '#16a34a' : '#2563eb' ?>;transition:width .4s;"></div>
                    </div>
                    <div class="muted job-step" style="font-size:.76rem;margin-top:2px;"><?= $jpct ?>% — <?= h($jstep) ?></div>
                </td>
                <td><span class="badge <?= $jst === 'completed' ? 'ok' : '' ?> job-status"><?= h($jst) ?></span></td>
                <td><?= h((string)($j['started_at'] ?? '')) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<script>
const profileMeta = <?= json_encode(array_reduce($profiles, function($acc, $p) {
    $acc[$p['id']] = [
        'name'     => $p['name'] ?? $p['id'],
        'oobe'     => !empty($p['skip_oobe']) ? '100% Unattended' : 'Interactive OOBE',
        'delivery' => strtoupper((string)($p['delivery_mode'] ?? 'https')),
        'packages' => (array)($p['linked_packages'] ?? []),
    ];
    return $acc;
}, [])) ?>;
function showProfileSummary() {
    const id = document.getElementById('isoProfileSel').value;
    const box = document.getElementById('profileSummary');
    if (!id || !profileMeta[id]) { box.style.display = 'none'; return; }
    const m = profileMeta[id];
    const pkgs = m.packages.length ? m.packages.join(', ') : 'None';
    box.innerHTML = '<strong>' + m.name + '</strong> — OOBE: <code>' + m.oobe + '</code> | Delivery: <code>' + m.delivery + '</code> | Linked packages: <code>' + pkgs + '</code>';
    box.style.display = 'block';
}
async function uploadIso() {
    const input = document.getElementById('isoFile');
    const status = document.getElementById('uploadStatus');
    if (!input.files.length) { status.textContent = 'Select an ISO first.'; return; }
    const file = input.files[0];
    const chunkSize = 8 * 1024 * 1024; // 8 MB chunks
    const totalChunks = Math.ceil(file.size / chunkSize);
    for (let i = 0; i < totalChunks; i++) {
        const chunk = file.slice(i * chunkSize, (i + 1) * chunkSize);
        const fd = new FormData();
        fd.append('csrf_token', <?= json_encode(fwd_csrf_token()) ?>);
        fd.append('filename', file.name);
        fd.append('chunk_index', i);
        fd.append('total_chunks', totalChunks);
        fd.append('chunk', chunk);
        status.textContent = `Uploading ${Math.round(((i + 1) / totalChunks) * 100)}%...`;
        const res = await fetch('api/upload-chunk.php', { method: 'POST', body: fd });
        if (!res.ok) { status.textContent = 'Upload failed.'; return; }
    }
    status.textContent = 'Upload complete! Reloading...';
    setTimeout(() => location.reload(), 800);
}
function pollRunningJobs() {
    const rows = document.querySelectorAll('tr[data-job-status="running"]');
    if (!rows.length) return;
    rows.forEach(async row => {
        const id = row.dataset.jobId;
        try {
            const res = await fetch('api/job-status.php?id=' + encodeURIComponent(id));
            if (!res.ok) return;
            const j = await res.json();
            const pct = j.progress ?? (j.status === 'completed' ? 100 : 10);
            const bar = row.querySelector('.job-bar');
            const step = row.querySelector('.job-step');
            const badge = row.querySelector('.job-status');
            if (bar) {
                bar.style.width = pct + '%';
                if (j.status === 'completed') bar.style.background = '#16a34a';
            }
            if (step) step.textContent = pct + '% — ' + (j.step || j.status);
            if (badge) {
                badge.textContent = j.status;
                if (j.status === 'completed') badge.classList.add('ok');
            }
            if (j.status !== 'running') {
                row.dataset.jobStatus = j.status;
                if (j.status === 'completed') setTimeout(() => location.reload(), 1200);
            }
        } catch (e) {}
    });
}
setInterval(pollRunningJobs, 2500);
</script>
<?php fwd_render_footer(); ?>

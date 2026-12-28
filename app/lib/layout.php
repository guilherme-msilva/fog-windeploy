<?php
/**
 * FOGWinDeploy - Modern shared layout with i18n switcher & contextual help (?) popovers
 */

declare(strict_types=1);

require_once __DIR__ . '/i18n.php';

function fwd_help(string $key): string {
    $text = t($key);
    return '<button type="button" class="help-btn" data-help="' . h($text) . '" aria-label="Help">?</button>';
}

function fwd_render_header(string $title, string $active = 'dashboard'): void {
    $lang = fwd_current_lang();
    $nav = [
        'dashboard'    => ['href' => 'index.php',        'label' => t('nav.dashboard')],
        'unattend'     => ['href' => 'unattend.php',     'label' => t('nav.unattend')],
        'provisioning' => ['href' => 'provisioning.php', 'label' => t('nav.provisioning')],
        'iso'          => ['href' => 'iso-builder.php',  'label' => t('nav.iso')],
        'pxe'          => ['href' => 'pxe-manager.php',  'label' => t('nav.pxe')],
        'settings'     => ['href' => 'settings.php',     'label' => t('nav.settings')],
    ];
    ?>
<!DOCTYPE html>
<html lang="<?= h($lang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($title) ?> — FOGWinDeploy</title>
    <style>
        :root {
            --bg: #f1f5f9; --card: #ffffff; --text: #0f172a; --muted: #64748b;
            --border: #e2e8f0; --primary: #2563eb; --primary-d: #1d4ed8;
            --ok-bg: #dcfce7; --ok-tx: #166534; --err-bg: #fee2e2; --err-tx: #991b1b;
            --warn-bg: #fef3c7; --warn-tx: #92400e; --radius: 12px;
        }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: var(--bg); color: var(--text); line-height: 1.45; }
        header { background: linear-gradient(90deg, #0f172a, #1e293b); color: #fff; padding: 12px 24px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; box-shadow: 0 2px 6px rgba(15,23,42,.15); }
        header .brand { font-weight: 800; font-size: 1.15rem; letter-spacing: .2px; display: flex; align-items: center; gap: 8px; }
        nav { display: flex; gap: 4px; flex-wrap: wrap; }
        nav a { color: #cbd5e1; text-decoration: none; padding: 7px 12px; border-radius: 8px; font-size: .88rem; font-weight: 500; transition: .15s; }
        nav a:hover, nav a.active { background: rgba(255,255,255,.12); color: #fff; }
        .wrap { max-width: 1120px; margin: 24px auto; padding: 0 20px; }
        .card { background: var(--card); border: 1px solid var(--border); border-radius: var(--radius); padding: 22px 26px; margin-bottom: 20px; box-shadow: 0 1px 2px rgba(15,23,42,.04); }
        .page-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 16px; }
        h1 { margin: 0; font-size: 1.45rem; font-weight: 700; }
        h2 { margin: 0 0 14px; font-size: 1.05rem; font-weight: 700; border-bottom: 1px solid var(--border); padding-bottom: 8px; }
        label { display: flex; align-items: center; gap: 6px; font-weight: 600; font-size: .86rem; margin: 12px 0 4px; color: #334155; }
        input[type=text], input[type=password], input[type=number], select, textarea { width: 100%; padding: 9px 11px; border: 1px solid #cbd5e1; border-radius: 8px; font-family: inherit; font-size: .92rem; background: #fff; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37,99,235,.12); }
        textarea { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; min-height: 110px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; }
        .check { display: flex; align-items: center; gap: 8px; margin-top: 10px; font-weight: 500; cursor: pointer; }
        .btn { display: inline-flex; align-items: center; gap: 6px; background: var(--primary); color: #fff; border: none; padding: 9px 16px; border-radius: 8px; cursor: pointer; font-weight: 600; text-decoration: none; font-size: .88rem; transition: .15s; }
        .btn:hover { background: var(--primary-d); }
        .btn-sec { background: #64748b; }
        .btn-sec:hover { background: #475569; }
        .btn-ghost { background: #e2e8f0; color: #0f172a; }
        .btn-ghost:hover { background: #cbd5e1; }
        .btn-danger { background: #dc2626; }
        .btn-danger:hover { background: #b91c1c; }
        .flash { padding: 11px 15px; border-radius: 8px; margin-bottom: 16px; font-weight: 500; font-size: .92rem; }
        .flash.ok { background: var(--ok-bg); color: var(--ok-tx); }
        .flash.err { background: var(--err-bg); color: var(--err-tx); }
        .flash.warn { background: var(--warn-bg); color: var(--warn-tx); }
        table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid var(--border); }
        th { color: var(--muted); font-size: .78rem; text-transform: uppercase; letter-spacing: .04em; }
        .badge { display: inline-block; padding: 3px 8px; border-radius: 999px; font-size: .76rem; font-weight: 600; background: #e2e8f0; color: #334155; }
        .badge.ok { background: var(--ok-bg); color: var(--ok-tx); }
        .muted { color: var(--muted); font-size: .85rem; }
        .stat { font-size: 1.9rem; font-weight: 800; margin-top: 4px; color: #0f172a; }
        .user-box { display: flex; align-items: center; gap: 10px; font-size: .85rem; color: #cbd5e1; }
        .lang-sel { background: rgba(255,255,255,.1); color: #fff; border: 1px solid rgba(255,255,255,.2); border-radius: 6px; padding: 4px 8px; font-size: .8rem; cursor: pointer; }
        .lang-sel option { color: #0f172a; }
        /* Tabs */
        .tabs { display: flex; gap: 6px; flex-wrap: wrap; border-bottom: 1px solid var(--border); margin-bottom: 16px; padding-bottom: 8px; }
        .tab-btn { background: transparent; border: none; padding: 8px 14px; border-radius: 8px; font-weight: 600; font-size: .88rem; color: var(--muted); cursor: pointer; }
        .tab-btn.active { background: #dbeafe; color: #1d4ed8; }
        .tab-pane { display: none; }
        .tab-pane.active { display: block; }
        /* Contextual help (?) */
        .help-btn { display: inline-flex; align-items: center; justify-content: center; width: 17px; height: 17px; border-radius: 50%; border: 1px solid #94a3b8; background: #f8fafc; color: #475569; font-size: 11px; font-weight: 700; cursor: pointer; padding: 0; line-height: 1; }
        .help-btn:hover { background: var(--primary); color: #fff; border-color: var(--primary); }
        #fwd-popover { position: fixed; z-index: 9999; max-width: 300px; background: #0f172a; color: #f8fafc; padding: 10px 13px; border-radius: 8px; font-size: .82rem; line-height: 1.4; box-shadow: 0 10px 25px rgba(15,23,42,.25); display: none; }
        /* Modal */
        .modal-bg { position: fixed; inset: 0; background: rgba(15,23,42,.5); display: none; align-items: center; justify-content: center; z-index: 9000; padding: 16px; }
        .modal-bg.open { display: flex; }
        .modal { background: #fff; border-radius: 12px; max-width: 640px; width: 100%; padding: 22px 24px; box-shadow: 0 20px 40px rgba(0,0,0,.2); }
    </style>
</head>
<body>
<header>
    <div class="brand">FOGWinDeploy</div>
    <?php if (fwd_is_logged_in()): ?>
        <nav>
            <?php foreach ($nav as $key => $item): ?>
                <a href="<?= h($item['href']) ?>" class="<?= $active === $key ? 'active' : '' ?>"><?= h($item['label']) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <div class="user-box">
        <select class="lang-sel" onchange="location.href='set-lang.php?lang='+encodeURIComponent(this.value)+'&return='+encodeURIComponent(location.pathname.split('/').pop()||'index.php');">
            <?php foreach (fwd_available_languages() as $code => $label): ?>
                <option value="<?= h($code) ?>" <?= $lang === $code ? 'selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (fwd_is_logged_in()): ?>
            <span><?= h(fwd_current_user()) ?></span>
            <a href="logout.php" class="btn btn-sec" style="padding:5px 10px;font-size:.8rem;"><?= h(t('nav.logout')) ?></a>
        <?php endif; ?>
    </div>
</header>
<div id="fwd-popover" role="tooltip"></div>
<div class="wrap">
    <?php
}

function fwd_render_footer(): void {
    ?>
</div>
<script>
(function(){
    const pop = document.getElementById('fwd-popover');
    document.addEventListener('click', function(e){
        const btn = e.target.closest('.help-btn');
        if (!btn) { pop.style.display = 'none'; return; }
        e.preventDefault();
        pop.textContent = btn.getAttribute('data-help') || '';
        pop.style.display = 'block';
        const r = btn.getBoundingClientRect();
        const top = Math.min(window.innerHeight - pop.offsetHeight - 12, r.bottom + 8);
        const left = Math.min(window.innerWidth - pop.offsetWidth - 12, Math.max(12, r.left - 8));
        pop.style.top = top + 'px';
        pop.style.left = left + 'px';
    });
    document.addEventListener('keydown', function(e){ if (e.key === 'Escape') pop.style.display = 'none'; });
})();
</script>
</body>
</html>
    <?php
}

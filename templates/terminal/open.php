<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($machine['name']) ?> - SmartFill - ECU (Edge Control Unit)</title>
    <script src="<?= asset('/js/theme.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('/css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('/vendor/xterm/xterm.css') ?>">
    <link rel="stylesheet" href="<?= asset('/css/ops.css') ?>">
</head>
<body class="terminal-page" data-user="<?= (int)\Bastion\Auth::user()['id'] ?>">
<div class="term-topbar">
    <div class="term-info">
        <span class="term-dot" id="term-dot"></span>
        <strong><?= e($machine['name']) ?></strong>
        <span class="text-muted"><?= e($machine['ssh_user']) ?>@<?= e($machine['host']) ?>:<?= (int)$machine['port'] ?></span>
        <?php if (!empty($sudoMode)): ?>
        <span class="tag-sudo">sudo -s</span>
        <?php endif; ?>
        <span class="text-muted" title="会话内容将被录制用于审计">● 录制中</span>
        <span id="terminal-status" class="term-status">正在连接...</span>
    </div>
    <div class="term-actions">
        <button class="theme-toggle" type="button"></button>
        <?php if ($canTerminal ?? true): ?><button class="btn btn-sm" id="commands" title="常用命令 Alt+K">常用命令</button><?php endif; ?>
        <button id="btn-reconnect" class="btn btn-sm btn-primary" hidden>重新连接</button>
        <a href="/login" id="term-login" class="btn btn-sm btn-primary" hidden>重新登录</a>
        <button id="btn-fullscreen" class="btn btn-sm">全屏</button>
        <a class="btn btn-sm" href="/terminal">返回列表</a>
    </div>
</div>
<div id="terminal-container"></div><div id="term-stats">未连接 · UTF-8</div>

<script src="<?= asset('/vendor/xterm/xterm.js') ?>"></script>
<script src="<?= asset('/vendor/xterm/addon-fit.js') ?>"></script>
<script>
const MACHINE_ID = <?= (int)$machine['id'] ?>;
window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
const SUDO_MODE = <?= !empty($sudoMode) ? 'true' : 'false' ?>;
const SUDO_PASSWORD = <?= json_encode($sudoPassword ?? '') ?>;
const WS_URL = (location.port === '8080')
    ? 'ws://' + location.hostname + ':8081/terminal'
    : (location.protocol === 'https:' ? 'wss://' : 'ws://') + location.host + '/terminal-ws';
</script>
<script src="<?= asset('/js/terminal.js') ?>"></script>
<script src="<?= asset('/js/commands.js') ?>"></script>
</body>
</html>

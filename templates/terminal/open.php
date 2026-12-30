<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($machine['name']) ?> - SmartFill - ECU (Edge Control Unit)</title>
    <script src="<?= asset('/js/theme.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('/css/app.css') ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@xterm/xterm@5.5.0/css/xterm.min.css">
</head>
<body class="terminal-page">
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
        <button id="btn-reconnect" class="btn btn-sm btn-primary" hidden>重新连接</button>
        <a href="/login" id="term-login" class="btn btn-sm btn-primary" hidden>重新登录</a>
        <button id="btn-fullscreen" class="btn btn-sm">全屏</button>
        <a class="btn btn-sm" href="/terminal">返回列表</a>
    </div>
</div>
<div id="terminal-container"></div>

<script src="https://cdn.jsdelivr.net/npm/@xterm/xterm@5.5.0/lib/xterm.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@xterm/addon-fit@0.10.0/lib/addon-fit.min.js"></script>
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
</body>
</html>

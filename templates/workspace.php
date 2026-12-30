<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($machine['name']) ?> - 工作区</title>
    <script src="<?= asset('/js/theme.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('/css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('/vendor/xterm/xterm.css') ?>">
    <link rel="stylesheet" href="<?= asset('/css/ops.css') ?>">
</head>
<body class="workspace-page" data-user="<?= (int)\Bastion\Auth::user()['id'] ?>">
<?php if ($canTerminal && empty($_GET['pane'])): ?>
<div class="tab-strip">
    <div id="pane-tabs"></div>
    <button type="button" class="btn btn-sm" id="new-pane" title="新建标签 Alt+N">＋ 新建标签</button>
    <button type="button" class="btn btn-sm" id="dual-pane" title="左右分屏 Alt+S" disabled>左右分屏</button>
</div>
<?php endif; ?>
<div id="panes"><div class="terminal-pane" id="first-pane">
<div class="term-topbar">
    <div class="term-info">
        <span class="term-dot" id="term-dot"></span>
        <strong><?= e($machine['name']) ?></strong>
        <span class="text-muted"><?= e($machine['ssh_user']) ?>@<?= e($machine['host']) ?>:<?= (int)$machine['port'] ?></span>
        <?php if (!empty($sudoMode)): ?>
        <span class="tag-sudo">sudo root 模式</span>
        <?php endif; ?>
        <span class="text-muted" title="会话内容将被录制用于审计">● 录制中</span>
        <span id="terminal-status" class="term-status"></span>
    </div>
    <div class="term-actions">
        <button class="theme-toggle" type="button"></button>
        <div class="ws-switch">
            <?php if ($canFiles): ?><button class="btn btn-sm" data-view="files">文件</button><?php endif; ?>
            <?php if ($canFiles && $canTerminal): ?><button class="btn btn-sm" data-view="split">分屏</button><?php endif; ?>
            <?php if ($canTerminal): ?><button class="btn btn-sm" data-view="terminal">终端</button><?php endif; ?>
        </div>
        <?php if ($canTerminal ?? true): ?><button class="btn btn-sm" id="commands" title="常用命令 Alt+K">常用命令</button><?php endif; ?>
        <button id="btn-reconnect" class="btn btn-sm btn-primary" hidden>重新连接</button>
        <a href="/login" id="term-login" class="btn btn-sm btn-primary" hidden>重新登录</a>
        <button id="btn-fullscreen" class="btn btn-sm">全屏</button>
        <a class="btn btn-sm" href="<?= $initialView === 'files' ? '/sftp' : '/terminal' ?>">返回列表</a>
    </div>
</div>

<div class="ws-views">
<?php if ($canFiles): ?>
<div id="view-files"<?= $initialView === 'terminal' ? ' hidden' : '' ?>>
    <div class="exp-toolbar" id="toolbar">
        <button class="btn btn-sm" data-action="upload">上传</button>
        <button class="btn btn-sm" data-action="mkdir">新建文件夹</button>
        <button class="btn btn-sm" data-action="create">新建文件</button>
        <span class="exp-sep"></span>
        <button class="btn btn-sm" data-action="download" disabled>下载</button>
        <button class="btn btn-sm" data-action="rename" disabled>重命名</button>
        <button class="btn btn-sm btn-danger" data-action="delete" disabled>删除</button>
        <span class="exp-sep"></span>
        <button class="btn btn-sm" data-action="refresh">刷新</button>
        <input type="text" id="filter-input" class="filter-input" placeholder="筛选当前目录，回车递归搜索" title="输入即时筛选当前目录，回车递归搜索，Esc 清除">
    </div>

    <div class="exp-address">
        <span class="exp-addr-label">地址</span>
        <div class="exp-breadcrumb" id="breadcrumb"></div>
    </div>

    <div class="exp-body">
        <div class="exp-tree" id="tree"></div>
        <div class="exp-listwrap" id="listwrap">
            <table class="exp-table">
                <thead>
                    <tr><th class="col-name">名称</th><th class="col-size">大小</th><th class="col-time">修改时间</th></tr>
                </thead>
                <tbody id="filelist"></tbody>
            </table>
            <div class="exp-empty" id="empty-tip" style="display:none">此文件夹为空</div>
        </div>
    </div>

    <div class="exp-statusbar" id="statusbar">就绪</div>
</div>
<?php endif; ?>

<?php if ($canTerminal): ?>
<div id="view-terminal"<?= $initialView === 'files' ? ' hidden' : '' ?>>
    <div id="terminal-container"></div><div id="term-stats">未连接 · UTF-8</div>
</div>
<?php endif; ?>
</div>

<?php if ($canFiles): ?>
<input type="file" id="upload-input" multiple hidden>
<div class="ctx-menu" id="ctxmenu" hidden></div>
<?php endif; ?>

</div></div>
<script>
window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
const MACHINE_ID = <?= (int)$machine['id'] ?>;
const HOME_PATH = <?= json_encode(!empty($startPath) ? $startPath : '/home/' . $machine['ssh_user']) ?>;
const USER_PERMS = <?= json_encode(\Bastion\Perm::all()) ?>;
const EXP_ALLOW_CREATE = true;
const SUDO_MODE = <?= !empty($sudoMode) ? 'true' : 'false' ?>;
const SUDO_PASSWORD = <?= json_encode($sudoPassword ?? '') ?>;
const INITIAL_VIEW = <?= json_encode($initialView) ?>;
const WS_URL = (location.port === '8080')
    ? 'ws://' + location.hostname + ':8081/terminal'
    : (location.protocol === 'https:' ? 'wss://' : 'ws://') + location.host + '/terminal-ws';
</script>
<?php if ($canTerminal): ?>
<script src="<?= asset('/vendor/xterm/xterm.js') ?>"></script>
<script src="<?= asset('/vendor/xterm/addon-fit.js') ?>"></script>
<script src="<?= asset('/js/terminal.js') ?>"></script>
<script src="<?= asset('/js/commands.js') ?>"></script>
<?php endif; ?>
<?php if ($canFiles): ?>
<script src="<?= asset('/js/explorer.js') ?>"></script>
<?php endif; ?>
<script src="<?= asset('/js/workspace.js') ?>"></script>
<?php if ($canTerminal): ?><script src="<?= asset('/js/tabs.js') ?>"></script><?php endif; ?>
</body>
</html>

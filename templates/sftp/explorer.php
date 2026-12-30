<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($machine['name']) ?> - 文件管理</title>
    <script src="<?= asset('/js/theme.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('/css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('/css/ops.css') ?>">
</head>
<body class="explorer-page">
<div class="term-topbar">
    <div class="term-info">
        <svg class="topbar-icon" viewBox="0 0 16 16" width="14" height="14"><path fill="#f0b429" d="M1.5 2.5A1.5 1.5 0 0 1 3 1h3.2a1 1 0 0 1 .8.4L8.4 3H13a1.5 1.5 0 0 1 1.5 1.5v7A1.5 1.5 0 0 1 13 13H3a1.5 1.5 0 0 1-1.5-1.5v-9z"/></svg>
        <strong><?= e($machine['name']) ?></strong>
        <span class="text-muted"><?= e($machine['ssh_user']) ?>@<?= e($machine['host']) ?>:<?= (int)$machine['port'] ?></span>
        <?php if (!empty($sudoMode)): ?>
        <span class="tag-sudo">sudo root 模式</span>
        <?php endif; ?>
    </div>
    <div class="term-actions">
        <button class="theme-toggle" type="button"></button>
        <a class="btn btn-sm" href="/sftp">返回列表</a>
    </div>
</div>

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

<input type="file" id="upload-input" multiple hidden>
<div class="ctx-menu" id="ctxmenu" hidden></div>

<script>
window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
const MACHINE_ID = <?= (int)$machine['id'] ?>;
const HOME_PATH = <?= json_encode(!empty($startPath) ? $startPath : '/home/' . $machine['ssh_user']) ?>;
const USER_PERMS = <?= json_encode(\Bastion\Perm::all()) ?>;
const EXP_ALLOW_CREATE = true;
const SUDO_MODE = <?= !empty($sudoMode) ? 'true' : 'false' ?>;
</script>
<script src="<?= asset('/js/explorer.js') ?>"></script>
</body>
</html>

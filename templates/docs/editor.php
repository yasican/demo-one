<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e(basename($path)) ?> - 我的文件</title>
    <script src="<?= asset('/js/theme.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('/css/app.css') ?>">
    <link rel="stylesheet" href="<?= asset('/css/ops.css') ?>">
</head>
<body class="editor-page">
<div class="term-topbar">
    <div class="term-info">
        <span class="term-dot" id="term-dot"></span>
        <svg class="topbar-icon" viewBox="0 0 16 16" width="14" height="14"><path fill="#9fb3d1" d="M3 1.5A1.5 1.5 0 0 1 4.5 0h4L13 4.5v10A1.5 1.5 0 0 1 11.5 16h-7A1.5 1.5 0 0 1 3 14.5v-13z"/></svg>
        <strong id="file-name"><?= e(basename($path)) ?></strong>
        <span class="text-muted"><?= e($target['username']) ?> · <?= e($path) ?></span>
        <span id="editor-status" class="term-status"></span>
    </div>
    <div class="term-actions">
        <button class="theme-toggle" type="button"></button>
        <a class="btn btn-sm" href="/docs/download?<?= $target['username'] !== $currentUser['username'] ? 'user=' . urlencode($target['username']) . '&' : '' ?>path=<?= urlencode($path) ?>">下载</a>
        <button class="btn btn-sm" onclick="window.close()">关闭</button>
    </div>
</div>

<div class="exp-toolbar" id="editor-toolbar">
    <button class="btn btn-sm btn-primary" id="btn-save" disabled>保存 (Ctrl+S)</button>
    <button class="btn btn-sm" id="btn-reload">重新加载</button>
    <span class="exp-sep"></span>
    <button class="btn btn-sm" id="btn-edit">编辑</button>
</div>

<div id="editor-container"></div>
<div id="image-container" hidden>
    <img id="image-view" alt="<?= e(basename($path)) ?>">
</div>
<div id="excel-container" hidden></div>
<div class="exp-statusbar" id="statusbar">加载中...</div>

<script>
window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;
const EXP_API_BASE = '/docs/api';
const EXP_USER = <?= json_encode($target['username'] !== $currentUser['username'] ? $target['username'] : '') ?>;
const FILE_PATH = <?= json_encode($path) ?>;
const DOWNLOAD_URL = '/docs/download?<?= $target['username'] !== $currentUser['username'] ? 'user=' . urlencode($target['username']) . '&' : '' ?>path=<?= urlencode($path) ?>';
const MONACO_BASE = '/vendor/monaco/vs';
const XLSX_LIB = <?= json_encode(asset('/vendor/xlsx/xlsx.full.min.js')) ?>;
const CAN_WRITE = true;
const CAN_DOWNLOAD = true;
const SUDO_MODE = false;
</script>
<script src="<?= asset('/vendor/monaco/vs/loader.js') ?>"></script>
<script src="<?= asset('/js/editor.js') ?>"></script>
</body>
</html>

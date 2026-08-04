<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? 'SmartFill - ECU') ?> - SmartFill - ECU (Edge Control Unit)</title>
    <link rel="stylesheet" href="<?= asset('/css/app.css') ?>">
</head>
<body>
<?php $currentUser = \Bastion\Auth::user(); ?>
<?php if ($currentUser): ?>
<nav class="nav">
    <div class="nav-brand">SmartFill - ECU (Edge Control Unit)</div>
    <?php if (\Bastion\Perm::has('page.dashboard')): ?><a href="/">控制台</a><?php endif; ?>
    <?php if (\Bastion\Perm::has('page.terminal')): ?><a href="/terminal">Web 终端</a><?php endif; ?>
    <?php if (\Bastion\Perm::has('page.sftp')): ?><a href="/sftp">文件传输</a><?php endif; ?>
    <?php if (\Bastion\Perm::has('page.batch')): ?><a href="/batch">批量命令</a><?php endif; ?>
    <?php if (\Bastion\Perm::has('page.dbadmin')): ?><a href="/db">数据库</a><?php endif; ?>
    <?php if (\Bastion\Perm::has('page.services')): ?><a href="/services">服务</a><?php endif; ?>
    <?php if (\Bastion\Perm::has('page.docs')): ?><a href="/docs" target="_blank">我的文件</a><?php endif; ?>
    <?php if (\Bastion\Perm::has('page.quickdirs')): ?><a href="/quickdirs">快捷目录</a><?php endif; ?>
    <?php if ($currentUser['role'] === 'admin'): ?>
    <a href="/users">用户</a>
    <a href="/machines">机器</a>
    <a href="/grants">授权</a>
    <a href="/perms">权限</a>
    <?php endif; ?>
    <?php if (\Bastion\Perm::has('page.audit')): ?>
    <div class="nav-dropdown">
        <span>审计</span>
        <div class="nav-dropdown-menu">
            <a href="/audit/logins">登录日志</a>
            <a href="/audit/operations">操作日志</a>
            <a href="/audit/sessions">SSH 会话</a>
        </div>
    </div>
    <?php endif; ?>
    <div class="nav-right">
        <span><?= e($currentUser['username']) ?><?= $currentUser['role'] === 'admin' ? ' (管理员)' : '' ?></span>
        <a href="/logout">退出</a>
    </div>
</nav>
<?php endif; ?>

<main class="main">
    <?php foreach (flashes() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
    <?php require $content; ?>
</main>
<script>window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;</script>
<script src="<?= asset('/js/app.js') ?>"></script>
</body>
</html>

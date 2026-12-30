<?php
$currentUser = \Bastion\Auth::user();
$brand = '<div class="brand"><svg width="34" height="34" viewBox="0 0 36 36" fill="none" aria-hidden="true">
    <rect width="36" height="36" rx="10" fill="currentColor"/>
    <path d="M9 11l7 7-7 7m9-1h9" stroke="#062523" stroke-width="3" stroke-linejoin="round"/>
</svg>SmartFill <small>ECU</small></div>';
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title ?? 'SmartFill') ?> · SmartFill ECU</title>
    <script src="<?= asset('/js/theme.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset('/css/app.css') ?>">
    <?php if ($currentUser): ?>
    <link rel="stylesheet" href="<?= asset('/css/console.css') ?>">
    <script src="<?= asset('/js/console.js') ?>"></script>
    <?php endif; ?>
</head>
<body class="<?= $currentUser ? 'console' : 'sign-in' ?>">
<?php if ($currentUser):
    $currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    $sections = [
        '工作空间' => [
            ['/', '控制台', 'page.dashboard', 'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z'],
            ['/terminal', 'Web 终端', 'page.terminal', 'M2 4h20v16H2zM6 9l3 3-3 3m6 0h5'],
            ['/sftp', '文件传输', 'page.sftp', 'M3 8h17l-4-4m5 12H4l4 4'],
            ['/db', '数据库', 'page.dbadmin', 'M3 6a9 3 0 1 0 18 0 9 3 0 1 0-18 0v12a9 3 0 0 0 18 0V6M3 12a9 3 0 0 0 18 0'],
            ['/services', '服务目录', 'page.services', 'M12 2l10 5-10 5L2 7zM2 12l10 5 10-5M2 17l10 5 10-5'],
            ['/docs', '我的文件', 'page.docs', 'M2 5h8l2 3h10v12H2z'],
            ['/quickdirs', '快捷目录', 'page.quickdirs', 'M5 3h14v18l-7-5-7 5z'],
        ],
        '系统管理' => [
            ['/users', '用户管理', null, 'M8 12a4 4 0 1 0 0-8 4 4 0 1 0 0 8M1 21a7 6 0 0 1 14 0M16 4a4 4 0 0 1 0 8m1 3q5 1 5 6'],
            ['/machines', '机器管理', null, 'M2 3h20v7H2zM2 14h20v7H2zM6 6.5h2M6 17.5h2'],
            ['/grants', '资源授权', null, 'M14 15a7 7 0 1 0-5-5l-7 7v5h5v-3h3v-2zM16 7h1'],
            ['/perms', '角色权限', null, 'M12 2l9 4v6q-1 7-9 10-8-3-9-10V6zM8 12l3 3 5-6'],
        ],
        '审计中心' => [
            ['/audit/logins', '登录日志', 'page.audit', 'M13 3h8v18h-8M2 12h14m-5-5 5 5-5 5'],
            ['/audit/operations', '操作日志', 'page.audit', 'M5 2h10l5 5v15H5zM9 11h7m-7 5h7'],
            ['/audit/sessions', 'SSH 会话', 'page.audit', 'M2 12h5l3-8 4 16 3-8h5'],
        ],
    ];
?>
<header class="mobile-bar"><?= $brand ?><button class="theme-toggle" type="button"></button><button class="btn" aria-controls="navigation" aria-expanded="false" id="nav-open">菜单</button></header>
<aside class="side" id="navigation">
    <?= $brand ?>
    <nav aria-label="主菜单">
    <?php foreach ($sections as $heading => $links):
        $visible = array_filter($links, static fn($link) => $link[2] === null
            ? $currentUser['role'] === 'admin' : \Bastion\Perm::has($link[2]));
        if (!$visible) continue;
    ?>
        <h2><?= e($heading) ?></h2>
        <?php foreach ($visible as [$href, $label, , $icon]):
            $active = $currentPath === $href || str_starts_with($currentPath, $href . '/')
                || ($href === '/audit/sessions' && $currentPath === '/audit/commands');
            if ($active) $sectionTitle = $heading;
        ?>
        <a href="<?= e($href) ?>"<?= $active ? ' aria-current="page"' : '' ?><?= $href === '/docs' ? ' target="_blank"' : '' ?>>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="<?= e($icon) ?>"/></svg>
            <?= e($label) ?>
        </a>
        <?php endforeach; ?>
    <?php endforeach; ?>
    </nav>
    <button class="theme-toggle" type="button"></button>
    <footer><div><strong><?= e($currentUser['username']) ?></strong><small><?= $currentUser['role'] === 'admin' ? '管理员' : '用户' ?></small></div><a href="/logout">退出</a></footer>
</aside>
<script>
const menuButton = document.getElementById('nav-open');
function toggleMenu(open) {
    document.getElementById('navigation').classList.toggle('shown', open);
    menuButton.setAttribute('aria-expanded', String(open));
}
menuButton.onclick = () => toggleMenu(menuButton.getAttribute('aria-expanded') !== 'true');
document.addEventListener('keydown', event => { if (event.key === 'Escape') toggleMenu(false); });
</script>
<?php endif; ?>
<main class="main">
    <?php if ($currentUser): ?>
    <div class="view-bar">
        <div class="trail"><?= e($sectionTitle ?? '工作空间') ?><span>/</span><?= e($title ?? 'SmartFill') ?></div>
        <div class="view-options" role="group" aria-label="内容布局">
            <button type="button" data-mode="list"><svg viewBox="0 0 18 18"><path d="M2 3h14v12H2zM2 7h14M2 11h14M6 3v12"/></svg>紧凑列表</button>
            <button type="button" data-mode="grid"><svg viewBox="0 0 18 18"><path d="M2 2h5v5H2zM11 2h5v5h-5zM2 11h5v5H2zM11 11h5v5h-5z"/></svg>资源卡片</button>
            <button type="button" data-mode="focus"><svg viewBox="0 0 18 18"><path d="M2 3h14v12H2zM8 3v12M4 6h2M4 9h2"/></svg>分栏详情</button>
        </div>
    </div>
    <?php endif; ?>
    <?php foreach (flashes() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
    <?php require $content; ?>
</main>
<script>window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;</script>
<script src="<?= asset('/js/app.js') ?>"></script>
</body>
</html>

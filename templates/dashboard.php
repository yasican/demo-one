<div class="overview">
    <div><h1>控制台</h1><p class="text-muted">资源概览与访问动态</p></div>
    <?php if (\Bastion\Perm::has('page.terminal')): ?>
        <a class="btn btn-primary" href="/terminal">打开 Web 终端 ↗</a>
    <?php endif; ?>
</div>
<div class="card-grid">
    <?php
    $metrics = [
        'machines' => [$isAdmin ? '管理机器' : '可访问机器', 'M3 4h18v6H3zM3 14h18v6H3zM6 7h2M6 17h2'],
        'dbs' => ['数据库实例', 'M3 6a9 3 0 1 0 18 0 9 3 0 1 0-18 0v12a9 3 0 0 0 18 0V6M3 12a9 3 0 0 0 18 0'],
        'services' => ['服务', 'M12 2l10 5-10 5L2 7zM2 12l10 5 10-5M2 17l10 5 10-5'],
        'todayLogins' => ['今日登录', 'M13 3h8v18h-8M2 12h14m-5-5 5 5-5 5'],
        'todayFailed' => ['今日登录失败', 'M12 3L1 21h22zM12 10v4m0 3v.2'],
    ];
    if ($isAdmin) $metrics['users'] = ['用户', 'M12 12a5 5 0 1 0 0-10 5 5 0 1 0 0 10M3 22a9 7 0 0 1 18 0'];
    foreach ($metrics as $key => [$label, $icon]): ?>
    <div class="card" data-metric="<?= e($key) ?>">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="<?= e($icon) ?>"/></svg>
        <div class="card-num"><?= (int)$stats[$key] ?></div>
        <div class="card-label"><?= e($label) ?></div>
    </div>
    <?php endforeach; ?>
</div>

<?php if (isset($trend)) require __DIR__ . '/activity.php'; ?>
<div class="tab-bar" id="dash-tabs">
    <?php if ($isAdmin): ?>
    <button class="tab-btn active" data-tab="security">安全动态<span class="tab-count"><?= count($failedLogins) ?></span></button>
    <button class="tab-btn" data-tab="sessions">活跃会话<span class="tab-count"><?= count($sessions) ?></span></button>
    <button class="tab-btn" data-tab="operations">最近操作<span class="tab-count"><?= count($operations) ?></span></button>
    <?php else: ?>
    <button class="tab-btn active" data-tab="sessions">活跃会话<span class="tab-count"><?= count($sessions) ?></span></button>
    <button class="tab-btn" data-tab="operations">最近操作<span class="tab-count"><?= count($operations) ?></span></button>
    <?php endif; ?>
</div>

<?php if ($isAdmin): ?>
<div class="dash-tab-content" data-tab="security">
    <table class="table">
        <thead><tr><th>账号</th><th>来源 IP</th><th>原因</th><th>时间</th></tr></thead>
        <tbody>
        <?php foreach ($failedLogins as $l): ?>
            <tr>
                <td><?= e($l['username']) ?></td>
                <td><?= e($l['ip']) ?></td>
                <td><?= e($l['message']) ?></td>
                <td><?= e($l['created_at']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($failedLogins)): ?>
            <tr><td colspan="4" class="text-muted">近 24 小时无失败登录</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<div class="dash-tab-content" data-tab="sessions"<?= $isAdmin ? ' hidden' : '' ?>>
    <table class="table">
        <thead><tr><th>用户</th><th>机器</th><th>来源 IP</th><th>开始时间</th><th>状态</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($sessions as $s): ?>
            <tr>
                <td><?= e($s['username']) ?></td>
                <td><?= e($s['machine_name']) ?></td>
                <td><?= e($s['client_ip'] ?? '') ?></td>
                <td><?= e($s['started_at']) ?></td>
                <td><?= !empty($s['detached']) ? '等待重连' : '<span class="tag tag-green">在线</span>' ?></td>
                <td>
                    <?php if ($s['ended_at'] === null): ?>
                    <form method="post" action="/dashboard/sessions/close" class="inline" onsubmit="return confirm('确认断开该会话？')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                        <button class="btn btn-sm btn-danger">关闭</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($sessions)): ?>
            <tr><td colspan="6" class="text-muted">暂无活跃会话</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<div class="dash-tab-content" data-tab="operations" hidden>
    <table class="table">
        <thead><tr><th>用户</th><th>动作</th><th>对象</th><th>时间</th></tr></thead>
        <tbody>
        <?php foreach ($operations as $o): ?>
            <tr>
                <td><?= e($o['username'] ?? '') ?></td>
                <td><code><?= e($o['action']) ?></code></td>
                <td><?= e($o['target'] ?? '') ?></td>
                <td><?= e($o['created_at']) ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (empty($operations)): ?>
            <tr><td colspan="4" class="text-muted">暂无操作记录</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
document.getElementById('dash-tabs').addEventListener('click', function (e) {
    const btn = e.target.closest('.tab-btn');
    if (!btn) return;
    const name = btn.dataset.tab;
    this.querySelectorAll('.tab-btn').forEach(b => b.classList.toggle('active', b === btn));
    document.querySelectorAll('.dash-tab-content').forEach(c => {
        c.hidden = c.dataset.tab !== name;
    });
});
</script>

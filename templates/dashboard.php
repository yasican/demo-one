<h1>控制台</h1>
<div class="card-grid">
    <div class="card">
        <div class="card-num"><?= (int)$stats['machines'] ?></div>
        <div class="card-label"><?= $isAdmin ? '管理机器' : '可访问机器' ?></div>
    </div>
    <div class="card">
        <div class="card-num"><?= (int)$stats['dbs'] ?></div>
        <div class="card-label">数据库实例</div>
    </div>
    <div class="card">
        <div class="card-num"><?= (int)$stats['services'] ?></div>
        <div class="card-label">服务</div>
    </div>
    <div class="card">
        <div class="card-num"><?= (int)$stats['todayLogins'] ?></div>
        <div class="card-label">今日登录</div>
    </div>
    <div class="card">
        <div class="card-num"><?= (int)$stats['todayFailed'] ?></div>
        <div class="card-label">今日登录失败</div>
    </div>
    <?php if ($isAdmin): ?>
    <div class="card">
        <div class="card-num"><?= (int)$stats['users'] ?></div>
        <div class="card-label">用户</div>
    </div>
    <?php endif; ?>
</div>

<div class="tab-bar" id="dash-tabs">
    <?php if ($isAdmin): ?>
    <button class="tab-btn active" data-tab="security">安全动态<span class="tab-count"><?= count($failedLogins) ?></span></button>
    <button class="tab-btn" data-tab="sessions">最近会话<span class="tab-count"><?= count($sessions) ?></span></button>
    <button class="tab-btn" data-tab="operations">最近操作<span class="tab-count"><?= count($operations) ?></span></button>
    <?php else: ?>
    <button class="tab-btn active" data-tab="sessions">最近会话<span class="tab-count"><?= count($sessions) ?></span></button>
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
                <td><?= $s['ended_at'] === null ? '<span class="tag tag-green">在线</span>' : '<span class="text-muted">已结束</span>' ?></td>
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
            <tr><td colspan="6" class="text-muted">暂无会话记录</td></tr>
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

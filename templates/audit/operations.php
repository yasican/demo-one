<h1>操作日志</h1>
<table class="table">
    <thead><tr><th>ID</th><th>用户</th><th>动作</th><th>对象</th><th>详情</th><th>时间</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $l): ?>
        <tr>
            <td><?= (int)$l['id'] ?></td>
            <td><?= e($l['username'] ?? $l['user_id']) ?></td>
            <td><code><?= e($l['action']) ?></code></td>
            <td><?= e($l['target']) ?></td>
            <td><?= e($l['detail']) ?></td>
            <td><?= e($l['created_at']) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (empty($logs)): ?>
        <tr><td colspan="6" class="text-muted">暂无记录</td></tr>
    <?php endif; ?>
    </tbody>
</table>
<?php if (isset($page)) render_pagination($page); ?>

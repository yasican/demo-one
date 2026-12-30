<h1>登录日志</h1>
<table class="table">
    <thead><tr><th>ID</th><th>用户名</th><th>IP</th><th>结果</th><th>信息</th><th>时间</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $l): ?>
        <tr>
            <td><?= (int)$l['id'] ?></td>
            <td><?= e($l['username']) ?></td>
            <td><?= e($l['ip']) ?></td>
            <td><?= $l['success'] ? '<span class="tag tag-green">成功</span>' : '<span class="tag tag-red">失败</span>' ?></td>
            <td><?= e($l['message']) ?></td>
            <td><?= e($l['created_at']) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (empty($logs)): ?>
        <tr><td colspan="6" class="text-muted">暂无记录</td></tr>
    <?php endif; ?>
    </tbody>
</table>
<?php if (isset($page)) render_pagination($page); ?>

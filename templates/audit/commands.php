<div class="page-head">
    <h1>会话 #<?= (int)$sessionId ?> 命令记录</h1>
    <a class="btn" href="/audit/sessions">返回</a>
</div>
<table class="table">
    <thead><tr><th>ID</th><th>命令</th><th>时间</th></tr></thead>
    <tbody>
    <?php foreach ($commands as $c): ?>
        <tr>
            <td><?= (int)$c['id'] ?></td>
            <td><code><?= e($c['command']) ?></code></td>
            <td><?= e($c['executed_at']) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (empty($commands)): ?>
        <tr><td colspan="3" class="text-muted">该会话无命令记录</td></tr>
    <?php endif; ?>
    </tbody>
</table>
<?php if (isset($page)) render_pagination($page); ?>

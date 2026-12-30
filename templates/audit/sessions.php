<h1>SSH 会话</h1>
<table class="table">
    <thead><tr><th>ID</th><th>用户</th><th>机器</th><th>目标地址</th><th>客户端 IP</th><th>开始</th><th>结束</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($sessions as $s): ?>
        <tr>
            <td><?= (int)$s['id'] ?></td>
            <td><?= e($s['username']) ?></td>
            <td><?= e($s['machine_name']) ?></td>
            <td><?= e($s['host']) ?></td>
            <td><?= e($s['client_ip']) ?></td>
            <td><?= e($s['started_at']) ?></td>
            <td><?= $s['ended_at'] ? e($s['ended_at']) : (!empty($s['detached']) ? '等待重连' : '<span class="tag tag-green">进行中</span>') ?></td>
            <td>
                <a class="btn btn-sm" href="/audit/commands?session_id=<?= (int)$s['id'] ?>">命令记录</a>
                <?php if (is_file('/opt/recordings/' . (int)$s['id'] . '.cast')): ?>
                <a class="btn btn-sm btn-primary" href="/audit/replay?session_id=<?= (int)$s['id'] ?>" target="_blank">回放</a>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (empty($sessions)): ?>
        <tr><td colspan="8" class="text-muted">暂无会话</td></tr>
    <?php endif; ?>
    </tbody>
</table>
<?php if (isset($page)) render_pagination($page); ?>

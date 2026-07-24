<h1>批量命令</h1>
<?php if (\Bastion\Perm::has('action.batch.run')): ?>
<form method="post" action="/batch/run" class="form-card">
    <?= csrf_field() ?>
    <div class="form-group">
        <label>命令</label>
        <input type="text" name="command" placeholder="例如：uptime" required>
    </div>
    <div class="form-group">
        <label>目标机器（左侧选分组，表头可全选当前显示）</label>
        <?php
        $renderTable = function (array $list): void {
            ?>
            <table class="table">
                <thead><tr><th><input type="checkbox" class="check-visible" title="全选当前显示"></th><th>名称</th><th>地址</th><th>SSH 用户</th></tr></thead>
                <tbody>
                <?php foreach ($list as $m): ?>
                    <tr data-gid="<?= (int)($m['group_id'] ?? 0) ?>">
                        <td><input type="checkbox" name="machine_ids[]" value="<?= (int)$m['id'] ?>"></td>
                        <td><?= e($m['name']) ?></td>
                        <td><?= e($m['host']) ?>:<?= (int)$m['port'] ?></td>
                        <td><?= e($m['ssh_user']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php
            if (empty($list)) {
                echo '<p class="text-muted">暂无可访问的机器</p>';
            }
        };
        render_machine_browser($machines, $groups, $renderTable);
        ?>
    </div>
    <button type="submit" class="btn btn-primary" onclick="this.textContent='执行中...'">执行</button>
</form>
<?php else: ?>
<p class="text-muted">你没有批量执行权限，仅可查看历史任务。</p>
<?php endif; ?>

<h2>历史任务</h2>
<table class="table">
    <thead><tr><th>ID</th><th>命令</th><th>执行人</th><th>时间</th><th>操作</th></tr></thead>
    <tbody>
    <?php foreach ($tasks as $t): ?>
        <tr>
            <td><?= (int)$t['id'] ?></td>
            <td><code><?= e($t['command']) ?></code></td>
            <td><?= e($t['username']) ?></td>
            <td><?= e($t['created_at']) ?></td>
            <td><a class="btn btn-sm" href="/batch/view?id=<?= (int)$t['id'] ?>">查看结果</a></td>
        </tr>
    <?php endforeach; ?>
    <?php if (empty($tasks)): ?>
        <tr><td colspan="5" class="text-muted">暂无任务</td></tr>
    <?php endif; ?>
    </tbody>
</table>

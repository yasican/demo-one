<h1>授权管理</h1>
<form method="get" action="/grants" class="form-inline-bar">
    <label>选择用户：</label>
    <select name="user_id" onchange="this.form.submit()">
        <?php foreach ($users as $u): ?>
        <option value="<?= (int)$u['id'] ?>" <?= $u['id'] == $selectedUserId ? 'selected' : '' ?>>
            <?= e($u['username']) ?><?= $u['role'] === 'admin' ? '（管理员，默认全通）' : '' ?>
        </option>
        <?php endforeach; ?>
    </select>
</form>

<?php if ($selectedUserId): ?>
<form method="post" action="/grants" class="form-card">
    <?= csrf_field() ?>
    <input type="hidden" name="user_id" value="<?= (int)$selectedUserId ?>">
    <?php
    $renderTable = function (array $list) use ($granted): void {
        ?>
        <table class="table">
            <thead><tr><th><input type="checkbox" class="check-visible" title="全选当前显示"></th><th>名称</th><th>地址</th><th>SSH 用户</th><th>描述</th></tr></thead>
            <tbody>
            <?php foreach ($list as $m): ?>
                <tr data-gid="<?= (int)($m['group_id'] ?? 0) ?>">
                    <td><input type="checkbox" name="machine_ids[]" value="<?= (int)$m['id'] ?>"
                        <?= in_array((int)$m['id'], $granted, true) ? 'checked' : '' ?>></td>
                    <td><?= e($m['name']) ?></td>
                    <td><?= e($m['host']) ?>:<?= (int)$m['port'] ?></td>
                    <td><?= e($m['ssh_user']) ?></td>
                    <td><?= e($m['description']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php
        if (empty($list)) {
            echo '<p class="text-muted">暂无机器</p>';
        }
    };
    render_machine_browser($machines, $groups, $renderTable);
    ?>

    <?php if (!empty($dbInstances)): ?>
    <h2>数据库实例</h2>
    <table class="table">
        <thead><tr><th><input type="checkbox" onclick="document.querySelectorAll('.db-cb').forEach(c=>c.checked=this.checked)"></th><th>名称</th><th>类型</th><th>地址</th><th>库名</th><th>账号</th></tr></thead>
        <tbody>
        <?php foreach ($dbInstances as $i): ?>
            <tr>
                <td><input type="checkbox" class="db-cb" name="instance_ids[]" value="<?= (int)$i['id'] ?>"
                    <?= in_array((int)$i['id'], $grantedDb, true) ? 'checked' : '' ?>></td>
                <td><?= e($i['name']) ?></td>
                <td><?= $i['driver'] === 'pgsql' ? 'PostgreSQL' : 'MySQL' ?></td>
                <td><?= e($i['host']) ?>:<?= (int)$i['port'] ?></td>
                <td><?= e($i['db_name']) ?: '<span class="text-muted">进入后选择</span>' ?></td>
                <td><?= e($i['db_user']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

    <button type="submit" class="btn btn-primary">保存授权</button>
</form>
<?php endif; ?>

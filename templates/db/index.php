<div class="page-head">
    <h1>数据库</h1>
    <?php if ($isAdmin): ?>
    <a class="btn btn-primary" href="/db/instances/create">新建实例</a>
    <?php endif; ?>
</div>
<p class="text-muted">选择数据库实例打开管理界面。<?= $isAdmin ? '' : '仅显示已授权的实例。' ?></p>

<?php
$renderTable = function (array $list) use ($isAdmin): void {
    ?>
    <table class="table">
        <thead>
            <tr>
                <th>名称</th><th>类型</th><th>地址</th><th>库名</th><th>账号</th>
                <?php if ($isAdmin): ?><th>状态</th><?php endif; ?>
                <th>操作</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($list as $i): ?>
            <tr data-gid="<?= (int)($i['group_id'] ?? 0) ?>">
                <td><?= e($i['name']) ?></td>
                <td><?= $i['driver'] === 'pgsql' ? 'PostgreSQL' : 'MySQL' ?></td>
                <td><?= e($i['host']) ?>:<?= (int)$i['port'] ?></td>
                <td><?= e($i['db_name']) ?: '<span class="text-muted">进入后选择</span>' ?></td>
                <td><?= e($i['db_user']) ?></td>
                <?php if ($isAdmin): ?>
                <td><?= $i['status'] === 'active' ? '<span class="tag tag-green">正常</span>' : '<span class="tag tag-red">禁用</span>' ?></td>
                <?php endif; ?>
                <td>
                    <form method="post" action="/db/open" class="inline" target="_blank">
                        <?= csrf_field() ?>
                        <input type="hidden" name="instance_id" value="<?= (int)$i['id'] ?>">
                        <button class="btn btn-sm btn-primary">打开管理</button>
                    </form>
                    <?php if ($isAdmin): ?>
                    <button class="btn btn-sm" onclick="testInstance(<?= (int)$i['id'] ?>, this)">测试</button>
                    <a class="btn btn-sm" href="/db/instances/edit?id=<?= (int)$i['id'] ?>">编辑</a>
                    <form method="post" action="/db/instances/delete" class="inline" onsubmit="return confirm('确认删除该实例？')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
                        <button class="btn btn-sm btn-danger">删除</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    if (empty($list)) {
        echo '<p class="text-muted">暂无实例</p>';
    }
};

render_machine_browser($instances, $groups, $renderTable, null, '个', '全部实例', page: $resourcePage ?? null);
?>

<?php if ($isAdmin): ?>
<script>
function testInstance(id, btn) {
    btn.disabled = true;
    btn.textContent = '测试中...';
    fetch('/db/instances/test', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'id=' + id + '&csrf_token=' + encodeURIComponent(CSRF_TOKEN)
    }).then(r => r.json()).then(d => {
        alert(d.message);
        btn.disabled = false;
        btn.textContent = '测试';
    });
}
</script>
<?php endif; ?>

<div class="page-head">
    <h1>服务</h1>
    <?php if ($isAdmin): ?>
    <a class="btn btn-primary" href="/services/create">新建服务</a>
    <?php endif; ?>
</div>
<p class="text-muted">各服务器发布的 Web 服务地址，点击后新标签打开。</p>

<?php
$renderTable = function (array $list) use ($isAdmin): void {
    ?>
    <table class="table">
        <thead>
            <tr><th>名称</th><th>地址</th><th>描述</th><th>操作</th></tr>
        </thead>
        <tbody>
        <?php foreach ($list as $s): ?>
            <tr data-gid="<?= (int)($s['group_id'] ?? 0) ?>">
                <td><?= e($s['name']) ?></td>
                <td><a href="<?= e($s['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($s['url']) ?></a></td>
                <td><?= e($s['description'] ?? '') ?></td>
                <td>
                    <a class="btn btn-sm btn-primary" href="<?= e($s['url']) ?>" target="_blank" rel="noopener noreferrer">打开</a>
                    <?php if ($isAdmin): ?>
                    <a class="btn btn-sm" href="/services/edit?id=<?= (int)$s['id'] ?>">编辑</a>
                    <form method="post" action="/services/delete" class="inline" onsubmit="return confirm('确认删除该服务？')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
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
        echo '<p class="text-muted">暂无服务' . ($isAdmin ? '，点击右上角新建' : '') . '</p>';
    }
};

render_machine_browser($services, $groups, $renderTable, null, '个', '全部服务', page: $resourcePage ?? null);
?>

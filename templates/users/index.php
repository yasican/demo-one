<div class="page-head">
    <h1>用户管理</h1>
    <a class="btn btn-primary" href="/users/create">新建用户</a>
</div>
<table class="table">
    <thead>
        <tr><th>ID</th><th>用户名</th><th>角色</th><th>权限角色</th><th>状态</th><th>创建时间</th><th>操作</th></tr>
    </thead>
    <tbody>
    <?php foreach ($users as $u): ?>
        <tr>
            <td><?= (int)$u['id'] ?></td>
            <td><?= e($u['username']) ?></td>
            <td><?= $u['role'] === 'admin' ? '管理员' : '普通用户' ?></td>
            <td><?= $u['role'] === 'admin' ? '<span class="text-muted">不限</span>' : ($u['role_name'] ? e($u['role_name']) : '<span class="tag tag-red">无（全禁）</span>') ?></td>
            <td><?= $u['status'] === 'active' ? '<span class="tag tag-green">正常</span>' : '<span class="tag tag-red">禁用</span>' ?></td>
            <td><?= e($u['created_at']) ?></td>
            <td>
                <a class="btn btn-sm" href="/users/edit?id=<?= (int)$u['id'] ?>">编辑</a>
                <a class="btn btn-sm" href="/grants?user_id=<?= (int)$u['id'] ?>">授权</a>
                <?php if ($u['username'] !== 'admin'): ?>
                <form method="post" action="/users/delete" class="inline" onsubmit="return confirm('确认删除该用户？')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                    <button class="btn btn-sm btn-danger">删除</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php if (isset($page)) render_pagination($page); ?>

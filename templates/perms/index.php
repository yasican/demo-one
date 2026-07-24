<div class="page-head">
    <h1>权限管理</h1>
    <button class="btn btn-primary" onclick="newRole()">新建角色</button>
</div>
<p class="text-muted">角色是一组页面与按钮权限的模板。用户（普通用户）挂载角色后获得对应权限；管理员不受限制。</p>

<div class="perm-layout">
    <div class="perm-roles">
        <table class="table">
            <thead><tr><th>角色</th><th>用户数</th><th>说明</th></tr></thead>
            <tbody>
            <?php foreach ($roles as $r): ?>
                <tr class="<?= $role && (int)$role['id'] === (int)$r['id'] ? 'row-active' : '' ?>">
                    <td>
                        <a href="/perms?role_id=<?= (int)$r['id'] ?>"><?= e($r['name']) ?></a>
                        <?php if ((int)$r['builtin'] === 1): ?><span class="tag tag-green">内置</span><?php endif; ?>
                    </td>
                    <td><?= (int)$r['member_count'] ?></td>
                    <td class="text-muted"><?= e($r['description']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($role && !empty($members)): ?>
        <div class="perm-members">
            成员：<?= e(implode('、', array_column($members, 'username'))) ?>
        </div>
        <?php endif; ?>
    </div>

    <div class="perm-editor" id="role-form-wrap" <?= $role ? '' : 'style="display:none"' ?>>
        <form method="post" action="/perms/save" class="form-card">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $role ? (int)$role['id'] : 0 ?>">
            <div class="form-row">
                <div class="form-group">
                    <label>角色名</label>
                    <input type="text" name="name" value="<?= e($role['name'] ?? '') ?>" required>
                </div>
                <div class="form-group">
                    <label>说明</label>
                    <input type="text" name="description" value="<?= e($role['description'] ?? '') ?>">
                </div>
            </div>

            <?php foreach ($catalog as $groupName => $perms): ?>
            <div class="form-group">
                <label>
                    <?= e($groupName) ?>
                    <a href="javascript:void(0)" class="perm-toggle" data-group="<?= e($groupName) ?>">全选/全不选</a>
                </label>
                <div class="perm-grid">
                    <?php foreach ($perms as $code => $label): ?>
                    <label class="perm-item">
                        <input type="checkbox" name="perms[]" value="<?= e($code) ?>" data-group="<?= e($groupName) ?>"
                            <?= in_array($code, $granted, true) ? 'checked' : '' ?>>
                        <?= e($label) ?>
                        <code><?= e($code) ?></code>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <button type="submit" class="btn btn-primary">保存</button>
            <?php if ($role && (int)$role['builtin'] !== 1): ?>
            <button type="submit" form="role-delete-form" id="btn-role-delete" class="btn btn-danger"
                    onclick="return confirm('确认删除角色 <?= e($role['name']) ?>？')">删除角色</button>
            <?php endif; ?>
        </form>
        <?php if ($role && (int)$role['builtin'] !== 1): ?>
        <form id="role-delete-form" method="post" action="/perms/delete" style="display:none">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int)$role['id'] ?>">
        </form>
        <?php endif; ?>
    </div>
</div>

<script>
function newRole() {
    const wrap = document.getElementById('role-form-wrap');
    wrap.style.display = 'block';
    const form = wrap.querySelector('form.form-card');
    form.querySelector('input[name=id]').value = '0';
    form.querySelector('input[name=name]').value = '';
    form.querySelector('input[name=description]').value = '';
    form.querySelectorAll('input[type=checkbox]').forEach(b => b.checked = false);
    const delBtn = document.getElementById('btn-role-delete');
    if (delBtn) delBtn.style.display = 'none';
    form.querySelector('input[name=name]').focus();
    wrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

document.querySelectorAll('.perm-toggle').forEach(a => {
    a.addEventListener('click', () => {
        const g = a.dataset.group;
        const boxes = document.querySelectorAll('input[type=checkbox][data-group="' + g + '"]');
        const allChecked = [...boxes].every(b => b.checked);
        boxes.forEach(b => b.checked = !allChecked);
    });
});
</script>

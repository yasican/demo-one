<h1><?= $editUser ? '编辑用户' : '新建用户' ?></h1>
<form method="post" action="<?= $editUser ? '/users/edit' : '/users/create' ?>" class="form-card">
    <?= csrf_field() ?>
    <?php if ($editUser): ?>
    <input type="hidden" name="id" value="<?= (int)$editUser['id'] ?>">
    <?php endif; ?>
    <div class="form-group">
        <label>用户名</label>
        <input type="text" name="username" value="<?= e($editUser['username'] ?? '') ?>"
               <?= $editUser ? 'disabled' : 'required' ?>>
    </div>
    <div class="form-group">
        <label>密码<?= $editUser ? '（留空则不修改）' : '' ?></label>
        <input type="password" name="password" <?= $editUser ? '' : 'required' ?> minlength="6">
    </div>
    <div class="form-group">
        <label>角色</label>
        <select name="role" id="role-select" onchange="toggleRoleTemplate()">
            <option value="user" <?= ($editUser['role'] ?? '') === 'user' ? 'selected' : '' ?>>普通用户</option>
            <option value="admin" <?= ($editUser['role'] ?? '') === 'admin' ? 'selected' : '' ?>>管理员</option>
        </select>
    </div>
    <div class="form-group" id="role-template-group">
        <label>权限角色（普通用户必选，不选则无任何页面/按钮权限）</label>
        <select name="role_id">
            <option value="">（无角色 — 全禁）</option>
            <?php foreach ($roles as $r): ?>
            <option value="<?= (int)$r['id'] ?>" <?= (int)($editUser['role_id'] ?? 0) === (int)$r['id'] ? 'selected' : '' ?>>
                <?= e($r['name']) ?><?= $r['description'] ? ' — ' . e($r['description']) : '' ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php if ($editUser): ?>
    <div class="form-group">
        <label>状态</label>
        <select name="status">
            <option value="active" <?= $editUser['status'] === 'active' ? 'selected' : '' ?>>正常</option>
            <option value="disabled" <?= $editUser['status'] === 'disabled' ? 'selected' : '' ?>>禁用</option>
        </select>
    </div>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary">保存</button>
    <a class="btn" href="/users">返回</a>
</form>
<script>
function toggleRoleTemplate() {
    document.getElementById('role-template-group').style.display =
        document.getElementById('role-select').value === 'user' ? 'block' : 'none';
}
toggleRoleTemplate();
</script>

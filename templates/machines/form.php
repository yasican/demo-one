<h1><?= $machine ? '编辑机器' : '新建机器' ?></h1>
<form method="post" action="<?= $machine ? '/machines/edit' : '/machines/create' ?>" class="form-card">
    <?= csrf_field() ?>
    <?php if ($machine): ?>
    <input type="hidden" name="id" value="<?= (int)$machine['id'] ?>">
    <?php endif; ?>
    <div class="form-group">
        <label>名称</label>
        <input type="text" name="name" value="<?= e($machine['name'] ?? '') ?>" required>
    </div>
    <div class="form-group">
        <label>分组（不选归入「未分组」）</label>
        <select name="group_id">
            <option value="">（未分组）</option>
            <?php foreach (group_options($groups) as $opt): ?>
            <option value="<?= (int)$opt['id'] ?>"
                <?= (int)($machine['group_id'] ?? 0) === $opt['id'] ? 'selected' : '' ?>>
                <?= str_repeat('　', $opt['depth']) . ($opt['depth'] > 0 ? '└ ' : '') . e($opt['name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="form-row">
        <div class="form-group">
            <label>主机地址</label>
            <input type="text" name="host" value="<?= e($machine['host'] ?? '') ?>" required>
        </div>
        <div class="form-group">
            <label>端口</label>
            <input type="number" name="port" value="<?= (int)($machine['port'] ?? 22) ?>" required>
        </div>
    </div>
    <div class="form-group">
        <label>SSH 用户</label>
        <input type="text" name="ssh_user" value="<?= e($machine['ssh_user'] ?? '') ?>" required>
    </div>
    <div class="form-group">
        <label>认证方式</label>
        <select name="auth_type" id="auth_type" onchange="toggleCredHint()">
            <option value="password" <?= ($machine['auth_type'] ?? '') === 'password' ? 'selected' : '' ?>>密码</option>
            <option value="key" <?= ($machine['auth_type'] ?? '') === 'key' ? 'selected' : '' ?>>私钥</option>
        </select>
    </div>
    <div class="form-group">
        <label id="cred-label">密码<?= $machine ? '（留空则不修改）' : '' ?></label>
        <textarea name="credential" rows="<?= ($machine['auth_type'] ?? '') === 'key' ? 8 : 2 ?>"
                  <?= $machine ? '' : 'required' ?>></textarea>
    </div>
    <div class="form-group">
        <label>描述</label>
        <input type="text" name="description" value="<?= e($machine['description'] ?? '') ?>">
    </div>
    <?php if ($machine): ?>
    <div class="form-group">
        <label>状态</label>
        <select name="status">
            <option value="active" <?= $machine['status'] === 'active' ? 'selected' : '' ?>>正常</option>
            <option value="disabled" <?= $machine['status'] === 'disabled' ? 'selected' : '' ?>>禁用</option>
        </select>
    </div>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary">保存</button>
    <a class="btn" href="/machines">返回</a>
</form>
<script>
function toggleCredHint() {
    const t = document.getElementById('auth_type').value;
    document.getElementById('cred-label').textContent =
        t === 'key' ? '私钥内容（PEM 格式）<?= $machine ? '（留空则不修改）' : '' ?>' : '密码<?= $machine ? '（留空则不修改）' : '' ?>';
}
</script>

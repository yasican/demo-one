<h1><?= $inst ? '编辑数据库实例' : '新建数据库实例' ?></h1>
<form method="post" action="<?= $inst ? '/db/instances/edit' : '/db/instances/create' ?>" class="form-card">
    <?= csrf_field() ?>
    <?php if ($inst): ?>
    <input type="hidden" name="id" value="<?= (int)$inst['id'] ?>">
    <?php endif; ?>
    <div class="form-group">
        <label>名称</label>
        <input type="text" name="name" value="<?= e($inst['name'] ?? '') ?>" required>
    </div>
    <div class="form-row">
        <div class="form-group">
            <label>类型</label>
            <select name="driver" id="driver-select" onchange="defaultPort()">
                <option value="pgsql" <?= ($inst['driver'] ?? '') === 'pgsql' ? 'selected' : '' ?>>PostgreSQL</option>
                <option value="mysql" <?= ($inst['driver'] ?? '') === 'mysql' ? 'selected' : '' ?>>MySQL</option>
            </select>
        </div>
        <div class="form-group">
            <label>主机</label>
            <input type="text" name="host" value="<?= e($inst['host'] ?? '') ?>" required>
        </div>
        <div class="form-group">
            <label>端口</label>
            <input type="number" name="port" id="port-input" value="<?= (int)($inst['port'] ?? 5432) ?>" required>
        </div>
    </div>
    <div class="form-row">
        <div class="form-group">
            <label>库名（可选）</label>
            <input type="text" name="db_name" value="<?= e($inst['db_name'] ?? '') ?>" placeholder="留空则进入后选择数据库">
        </div>
        <div class="form-group">
            <label>账号</label>
            <input type="text" name="db_user" value="<?= e($inst['db_user'] ?? '') ?>" required>
        </div>
    </div>
    <div class="form-group">
        <label>密码<?= $inst ? '（留空则不修改）' : '' ?></label>
        <input type="password" name="credential" <?= $inst ? '' : 'required' ?>>
    </div>
    <div class="form-row">
        <div class="form-group">
            <label>资源组</label>
            <select name="group_id">
                <option value="">未分组</option>
                <?php foreach (group_options($groups) as $g): ?>
                <option value="<?= (int)$g['id'] ?>" <?= ($inst['group_id'] ?? null) == $g['id'] ? 'selected' : '' ?>>
                    <?= str_repeat('　', $g['depth']) ?><?= e($g['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>描述</label>
            <input type="text" name="description" value="<?= e($inst['description'] ?? '') ?>">
        </div>
    </div>
    <?php if ($inst): ?>
    <div class="form-group">
        <label>状态</label>
        <select name="status">
            <option value="active" <?= $inst['status'] === 'active' ? 'selected' : '' ?>>正常</option>
            <option value="disabled" <?= $inst['status'] === 'disabled' ? 'selected' : '' ?>>禁用</option>
        </select>
    </div>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary">保存</button>
    <a class="btn" href="/db">返回</a>
</form>
<script>
function defaultPort() {
    document.getElementById('port-input').value =
        document.getElementById('driver-select').value === 'pgsql' ? 5432 : 3306;
}
</script>

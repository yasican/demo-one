<h1><?= $svc ? '编辑服务' : '新建服务' ?></h1>
<form method="post" action="<?= $svc ? '/services/edit' : '/services/create' ?>" class="form-card">
    <?= csrf_field() ?>
    <?php if ($svc): ?>
    <input type="hidden" name="id" value="<?= (int)$svc['id'] ?>">
    <?php endif; ?>
    <div class="form-group">
        <label>名称</label>
        <input type="text" name="name" value="<?= e($svc['name'] ?? '') ?>" required>
    </div>
    <div class="form-group">
        <label>地址</label>
        <input type="text" name="url" value="<?= e($svc['url'] ?? '') ?>" placeholder="http://10.0.0.1:8080/path" required>
    </div>
    <div class="form-row">
        <div class="form-group">
            <label>资源组</label>
            <select name="group_id">
                <option value="">未分组</option>
                <?php foreach (group_options($groups) as $g): ?>
                <option value="<?= (int)$g['id'] ?>" <?= ($svc['group_id'] ?? null) == $g['id'] ? 'selected' : '' ?>>
                    <?= str_repeat('　', $g['depth']) ?><?= e($g['name']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label>描述</label>
            <input type="text" name="description" value="<?= e($svc['description'] ?? '') ?>">
        </div>
    </div>
    <button type="submit" class="btn btn-primary">保存</button>
    <a class="btn" href="/services">返回</a>
</form>

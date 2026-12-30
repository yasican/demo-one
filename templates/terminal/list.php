<h1>Web 终端</h1>
<p class="text-muted">选择一台机器打开交互式终端。所有会话与命令将被记录。</p>
<?php
$renderTable = function (array $list): void {
    ?>
    <table class="table host-table">
        <thead><tr><th>名称</th><th>地址</th><th>SSH 用户</th><th>描述</th><th>状态采样</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($list as $m): ?>
            <tr data-gid="<?= (int)($m['group_id'] ?? 0) ?>">
                <td><?php machine_marks($m); ?> <?= e($m['name']) ?></td>
                <td><?= e($m['host']) ?>:<?= (int)$m['port'] ?></td>
                <td><?= e($m['ssh_user']) ?></td>
                <td><?= e($m['description'] ?? '') ?></td>
                <td><?php machine_sample($m); ?></td>
                <td>
                    <?php if (\Bastion\Perm::has('action.terminal.open')): ?>
                    <a class="btn btn-sm btn-primary" href="/workspace?machine_id=<?= (int)$m['id'] ?>&view=terminal" target="_blank">打开终端</a>
                    <button class="btn btn-sm" onclick="openSudoTerminal(<?= (int)$m['id'] ?>, <?= e(json_encode($m['name'])) ?>)">sudo -s</button>
                    <?php else: ?>
                    <span class="text-muted">无权限</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    if (empty($list)) {
        echo '<p class="text-muted">暂无可访问的机器，请联系管理员授权</p>';
    }
};
render_machine_browser($machines, $groups, $renderTable, page: $resourcePage ?? null);
?>
<script src="<?= asset('/js/sudo-modal.js') ?>"></script>
<script>
async function openSudoTerminal(id, name) {
    const pwd = await askSudoPassword(name);
    if (pwd === null || pwd === '') return;
    openSudoPost('/workspace', id, pwd, { view: 'terminal' });
}
</script>

<h1>文件传输</h1>
<p class="text-muted">选择一台机器管理其文件。</p>
<?php
$renderTable = function (array $list): void {
    ?>
    <table class="table">
        <thead><tr><th>名称</th><th>地址</th><th>SSH 用户</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($list as $m): ?>
            <tr data-gid="<?= (int)($m['group_id'] ?? 0) ?>">
                <td><?= e($m['name']) ?></td>
                <td><?= e($m['host']) ?>:<?= (int)$m['port'] ?></td>
                <td><?= e($m['ssh_user']) ?></td>
                <td>
                    <a class="btn btn-sm btn-primary" href="/workspace?machine_id=<?= (int)$m['id'] ?>&view=files" target="_blank">浏览文件</a>
                    <button class="btn btn-sm" onclick="openSudoSftp(<?= (int)$m['id'] ?>, <?= e(json_encode($m['name'])) ?>)">sudo 管理</button>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    if (empty($list)) {
        echo '<p class="text-muted">暂无可访问的机器</p>';
    }
};
render_machine_browser($machines, $groups, $renderTable);
?>
<script src="/js/sudo-modal.js"></script>
<script>
async function openSudoSftp(id, name) {
    const pwd = await askSudoPassword(name);
    if (pwd === null || pwd === '') return;
    openSudoPost('/workspace', id, pwd, { view: 'files' });
}
</script>

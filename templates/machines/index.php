<div class="page-head">
    <h1>机器管理</h1>
    <div>
        <button class="btn" onclick="groupCreate(null)">＋新建分组</button>
        <a class="btn btn-primary" href="/machines/create">新建机器</a>
    </div>
</div>

<?php
$renderTable = function (array $list): void {
    ?>
    <table class="table">
        <thead>
            <tr><th>ID</th><th>名称</th><th>地址</th><th>SSH 用户</th><th>认证</th><th>状态</th><th>状态采样</th><th>操作</th></tr>
        </thead>
        <tbody>
        <?php foreach ($list as $m): ?>
            <tr data-gid="<?= (int)($m['group_id'] ?? 0) ?>">
                <td><?= (int)$m['id'] ?></td>
                <td><?php machine_marks($m); ?> <?= e($m['name']) ?></td>
                <td><?= e($m['host']) ?>:<?= (int)$m['port'] ?></td>
                <td><?= e($m['ssh_user']) ?></td>
                <td><?= $m['auth_type'] === 'key' ? '密钥' : '密码' ?></td>
                <td><?= $m['status'] === 'active' ? '<span class="tag tag-green">正常</span>' : '<span class="tag tag-red">禁用</span>' ?></td>
                <td><?php machine_sample($m); ?></td>
                <td>
                    <button class="btn btn-sm" onclick="testMachine(<?= (int)$m['id'] ?>, this)">测试</button>
                    <a class="btn btn-sm" href="/machines/edit?id=<?= (int)$m['id'] ?>">编辑</a>
                    <form method="post" action="/machines/delete" class="inline" onsubmit="return confirm('确认删除该机器？')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                        <button class="btn btn-sm btn-danger">删除</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    if (empty($list)) {
        echo '<p class="text-muted">暂无机器</p>';
    }
};

$navExtra = function ($node): void {
    echo '<span class="gnode-actions">'
        . '<a href="javascript:void(0)" title="新建子分组" onclick="groupCreate(' . (int)$node['id'] . ')">＋</a>'
        . '<a href="javascript:void(0)" title="重命名" onclick="groupRename(' . (int)$node['id'] . ', ' . e(json_encode($node['name'])) . ')">改</a>'
        . '<a href="javascript:void(0)" title="移动" onclick="groupMove(' . (int)$node['id'] . ')">移</a>'
        . '<a href="javascript:void(0)" title="删除" onclick="groupDelete(' . (int)$node['id'] . ', ' . e(json_encode($node['name'])) . ')">删</a>'
        . '</span>';
};

render_machine_browser($machines, $groups, $renderTable, $navExtra, page: $resourcePage ?? null);
?>

<script>
const GROUPS = <?= json_encode(group_options($groups)) ?>;

function groupPost(url, params) {
    const body = new URLSearchParams(params);
    body.set('csrf_token', CSRF_TOKEN);
    return fetch(url, { method: 'POST', body }).then(r => r.json()).then(d => {
        if (!d.ok) { alert(d.message); return false; }
        location.reload();
        return true;
    }).catch(() => { alert('网络错误'); return false; });
}

function groupCreate(parentId) {
    const name = prompt(parentId ? '子分组名称：' : '顶级分组名称：');
    if (!name || !name.trim()) return;
    groupPost('/groups/create', { name: name.trim(), parent_id: parentId || '' });
}

function groupRename(id, oldName) {
    const name = prompt('新的分组名称：', oldName);
    if (!name || !name.trim() || name.trim() === oldName) return;
    groupPost('/groups/rename', { id, name: name.trim() });
}

function groupMove(id) {
    const current = GROUPS.filter(g => g.id !== id);
    let text = '移动到哪个分组？输入序号：\n0. （顶级）\n';
    current.forEach((g, i) => { text += (i + 1) + '. ' + '　'.repeat(g.depth) + g.name + '\n'; });
    const input = prompt(text);
    if (input === null) return;
    const idx = parseInt(input, 10);
    if (idx === 0) {
        groupPost('/groups/move', { id, parent_id: '' });
        return;
    }
    if (idx >= 1 && idx <= current.length) {
        groupPost('/groups/move', { id, parent_id: current[idx - 1].id });
    } else {
        alert('序号无效');
    }
}

function groupDelete(id, name) {
    if (!confirm('确认删除分组「' + name + '」？\n（仅当组内无机器且无子分组时可删）')) return;
    groupPost('/groups/delete', { id });
}

function testMachine(id, btn) {
    btn.disabled = true;
    btn.textContent = '测试中...';
    fetch('/machines/test', {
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

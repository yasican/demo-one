<h1>文件传输</h1>
<p class="text-muted">选择一台机器管理其文件。</p>
<?php
$renderTable = function (array $list): void {
    ?>
    <table class="table host-table">
        <thead><tr><th>名称</th><th>地址</th><th>SSH 用户</th><th>操作</th></tr></thead>
        <tbody>
        <?php foreach ($list as $m): ?>
            <tr data-gid="<?= (int)($m['group_id'] ?? 0) ?>">
                <td><?php machine_marks($m); ?> <?= e($m['name']) ?></td>
                <td><?= e($m['host']) ?>:<?= (int)$m['port'] ?></td>
                <td><?= e($m['ssh_user']) ?></td>
                <td>
                    <a class="btn btn-sm btn-primary" href="/workspace?machine_id=<?= (int)$m['id'] ?>&view=files" target="_blank">浏览文件</a>
                    <button class="btn btn-sm" onclick="openSudoSftp(<?= (int)$m['id'] ?>, <?= e(json_encode($m['name'])) ?>)">sudo 管理</button>
                    <span class="qd-wrap">
                        <button class="btn btn-sm" title="快捷目录" onclick="toggleQdMenu(event, <?= (int)$m['id'] ?>)">▾</button>
                        <div class="qd-menu" id="qdmenu-<?= (int)$m['id'] ?>" hidden></div>
                    </span>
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
render_machine_browser($machines, $groups, $renderTable, page: $resourcePage ?? null);
?>
<script src="<?= asset('/js/sudo-modal.js') ?>"></script>
<script>
async function openSudoSftp(id, name) {
    const pwd = await askSudoPassword(name);
    if (pwd === null || pwd === '') return;
    openSudoPost('/workspace', id, pwd, { view: 'files' });
}

function qdEsc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

function positionQdMenu(menu, btn) {
    const r = btn.getBoundingClientRect();
    menu.style.visibility = 'hidden';
    menu.hidden = false;
    const mh = menu.offsetHeight;
    const mw = menu.offsetWidth;
    menu.style.visibility = '';
    let top = r.bottom + 4;
    if (top + mh > window.innerHeight - 8) {
        top = Math.max(8, r.top - mh - 4);
    }
    let left = Math.max(8, r.right - mw);
    menu.style.top = top + 'px';
    menu.style.left = left + 'px';
}

function closeQdMenus() {
    document.querySelectorAll('.qd-menu').forEach(m => m.hidden = true);
}

async function toggleQdMenu(e, mid) {
    e.stopPropagation();
    const btn = e.target.closest('button');
    const menu = document.getElementById('qdmenu-' + mid);
    const wasHidden = menu.hidden;
    closeQdMenus();
    if (!wasHidden) return;
    menu.innerHTML = '<div class="qd-menu-item text-muted">加载中…</div>';
    positionQdMenu(menu, btn);
    const d = await fetch('/quickdirs/api/list?machine_id=' + mid).then(r => r.json());
    if (menu.hidden) return;
    if (!d.ok || !d.dirs || !d.dirs.length) {
        menu.innerHTML = '<div class="qd-menu-item text-muted">未配置快捷目录</div>'
            + '<a class="qd-menu-item" href="/quickdirs" target="_blank">去配置 →</a>';
    } else {
        menu.innerHTML = d.dirs.map(x =>
            '<a class="qd-menu-item" target="_blank" title="' + qdEsc(x.path) + '" href="/workspace?machine_id=' + mid + '&view=files&path=' + encodeURIComponent(x.path) + '">'
            + qdEsc(x.name) + '</a>'
        ).join('');
    }
    positionQdMenu(menu, btn);
}

document.addEventListener('click', closeQdMenus);
document.addEventListener('scroll', closeQdMenus, true);
window.addEventListener('resize', closeQdMenus);
</script>

<style>
.qd-menu { position: fixed; background: var(--raised); border: 1px solid var(--edge); border-radius: 8px; min-width: 190px; max-width: 280px; max-height: 320px; overflow-y: auto; z-index: 3000; padding: 4px; box-shadow: 0 8px 24px rgba(0,0,0,.4); }
.qd-menu-item { display: block; padding: 7px 10px; border-radius: 6px; font-size: 13px; color: var(--secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
a.qd-menu-item:hover { background: var(--edge); text-decoration: none; color: var(--ink); }
</style>

<div class="page-head">
    <h1>快捷目录</h1>
</div>
<p class="text-muted">为每台机器配置常用目录，配置后在「文件传输」里可一键直达。快捷目录按当前用户独立保存。</p>

<?php
$renderTable = function (array $list): void {
    if (empty($list)) {
        echo '<p class="text-muted">暂无可访问的机器</p>';
        return;
    }
    echo '<table class="table"><thead><tr><th>名称</th><th>地址</th><th>SSH 用户</th><th>操作</th></tr></thead><tbody>';
    foreach ($list as $m) {
        echo '<tr data-gid="' . (int)($m['group_id'] ?? 0) . '" data-mid="' . (int)$m['id'] . '" data-mname="' . e($m['name']) . '" class="qd-machine">'
            . '<td>' . e($m['name']) . '</td>'
            . '<td>' . e($m['host']) . ':' . (int)$m['port'] . '</td>'
            . '<td>' . e($m['ssh_user']) . '</td>'
            . '<td><button class="btn btn-sm btn-primary qd-add" type="button">＋ 添加</button></td></tr>';
    }
    echo '</tbody></table>';
};
render_machine_browser($machines, $groups, $renderTable, page: $resourcePage ?? null);
?>

<div id="qd-panel" class="qd-panel" hidden>
    <h2 id="qd-title">快捷目录</h2>
    <table class="table" id="qd-table">
        <thead><tr><th>名称</th><th>路径</th><th>操作</th></tr></thead>
        <tbody id="qd-list"></tbody>
    </table>
    <p class="text-muted" id="qd-empty" hidden>该机器还没有快捷目录，点击右上角「添加目录」。</p>
</div>

<div class="qd-overlay" id="qd-modal" hidden>
    <div class="qd-dialog">
        <div class="qd-dialog-head">
            <strong>添加目录</strong>
            <span class="text-muted" id="qd-modal-machine"></span>
        </div>
        <div class="qd-browse">
            <div class="qd-crumb" id="qd-crumb"></div>
            <div class="qd-dirs" id="qd-dirs"></div>
        </div>
        <div class="qd-manual">
            <input type="text" id="qd-name" placeholder="显示名（默认取目录名）">
            <input type="text" id="qd-path" placeholder="路径，如 /opt/app">
        </div>
        <div class="qd-error" id="qd-error" hidden></div>
        <div class="sudo-actions">
            <button class="btn" id="qd-cancel">取消</button>
            <button class="btn btn-primary" id="qd-confirm">选择当前目录</button>
        </div>
    </div>
</div>

<style>
.qd-machine { cursor: pointer; }
.qd-machine.active { background: var(--selected); }
.qd-panel { margin-top: 20px; }
.qd-overlay { position: fixed; inset: 0; background: rgba(0,0,0,.55); display: flex; align-items: center; justify-content: center; z-index: 2000; }
.qd-dialog { background: var(--panel); border: 1px solid var(--edge); border-radius: 12px; padding: 20px 24px; width: 560px; max-height: 80vh; display: flex; flex-direction: column; }
.qd-dialog-head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
.qd-browse { border: 1px solid var(--edge); border-radius: 8px; background: var(--base); margin-bottom: 12px; }
.qd-crumb { padding: 8px 12px; border-bottom: 1px solid var(--line); font-size: 13px; color: var(--label); }
.qd-crumb span { cursor: pointer; color: var(--accent); }
.qd-dirs { max-height: 300px; overflow: auto; padding: 6px; }
.qd-dir-item { display: flex; align-items: center; gap: 8px; padding: 6px 10px; border-radius: 6px; cursor: pointer; font-size: 13px; color: var(--secondary); }
.qd-dir-item:hover { background: var(--raised); }
.qd-manual { display: flex; gap: 8px; margin-bottom: 4px; }
.qd-manual input { flex: 1; padding: 8px 12px; background: var(--base); border: 1px solid var(--edge); border-radius: 8px; color: var(--ink); font-size: 13px; font-family: inherit; }
.qd-error { color: var(--warning); font-size: 13px; padding: 6px 0; }
.qd-dirs .qd-status { padding: 20px; text-align: center; color: var(--muted); font-size: 13px; }
</style>

<script src="<?= asset('/js/sudo-modal.js') ?>"></script>
<script>
const QD = {
    machineId: 0,
    machineName: '',
    browsePath: '/',
    async post(url, params) {
        const body = new URLSearchParams(params);
        body.set('csrf_token', CSRF_TOKEN);
        const r = await fetch(url, { method: 'POST', body });
        return r.json();
    },
    async loadDirs() {
        if (!QD.machineId) return;
        const d = await fetch('/quickdirs/api/list?machine_id=' + QD.machineId).then(r => r.json());
        const list = document.getElementById('qd-list');
        document.getElementById('qd-title').textContent = QD.machineName + ' 的快捷目录';
        document.getElementById('qd-panel').hidden = false;
        document.getElementById('qd-empty').hidden = d.dirs && d.dirs.length > 0;
        list.innerHTML = (d.dirs || []).map(x =>
            '<tr><td>' + QD.esc(x.name) + '</td><td><code>' + QD.esc(x.path) + '</code></td>'
            + '<td><a class="btn btn-sm btn-primary" target="_blank" href="/workspace?machine_id=' + QD.machineId + '&view=files&path=' + encodeURIComponent(x.path) + '">进入</a> '
            + '<button class="btn btn-sm btn-danger" onclick="QD.del(' + x.id + ')">删除</button></td></tr>'
        ).join('');
    },
    esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; },
    async del(id) {
        if (!confirm('删除该快捷目录？')) return;
        await QD.post('/quickdirs/api/delete', { id });
        QD.loadDirs();
    },
    openModal() {
        if (!QD.machineId) return;
        QD.browsePath = '/';
        document.getElementById('qd-modal-machine').textContent = QD.machineName;
        document.getElementById('qd-name').value = '';
        document.getElementById('qd-path').value = '';
        QD.showError('');
        document.getElementById('qd-modal').hidden = false;
        QD.loadBrowse('/');
    },
    showError(msg) {
        const el = document.getElementById('qd-error');
        el.hidden = !msg;
        el.textContent = msg;
    },
    async loadBrowse(path) {
        QD.browsePath = path;
        document.getElementById('qd-path').value = path;
        document.getElementById('qd-crumb').innerHTML = '';
        document.getElementById('qd-dirs').innerHTML = '<div class="qd-status">加载中（远程连接可能需要几秒）…</div>';
        let d;
        try {
            const res = await fetch('/sftp/api/list?machine_id=' + QD.machineId + '&path=' + encodeURIComponent(path));
            d = await res.json();
        } catch (err) {
            document.getElementById('qd-dirs').innerHTML = '<div class="qd-status">请求失败，请重试</div>';
            return;
        }
        if (!d.ok) {
            document.getElementById('qd-dirs').innerHTML = '<div class="qd-status">无法读取目录: ' + QD.esc(d.message || '未知错误') + '</div>';
            document.getElementById('qd-crumb').innerHTML = '<span data-p="/">/</span>';
            return;
        }
        const crumb = document.getElementById('qd-crumb');
        const parts = (d.path || path).split('/').filter(Boolean);
        let acc = '', chtml = '<span data-p="/">/</span>';
        parts.forEach(p => { acc += '/' + p; chtml += ' › <span data-p="' + QD.esc(acc) + '">' + QD.esc(p) + '</span>'; });
        crumb.innerHTML = chtml;
        crumb.querySelectorAll('span').forEach(s => s.addEventListener('click', () => QD.loadBrowse(s.dataset.p)));
        const dirs = (d.items || []).filter(it => it.is_dir);
        document.getElementById('qd-dirs').innerHTML = dirs.length
            ? dirs.map(it => '<div class="qd-dir-item" data-p="' + QD.esc((d.path === '/' ? '' : d.path) + '/' + it.name) + '">📁 ' + QD.esc(it.name) + '</div>').join('')
            : '<div class="qd-status">（无子目录）</div>';
        document.getElementById('qd-dirs').querySelectorAll('.qd-dir-item[data-p]').forEach(el =>
            el.addEventListener('dblclick', () => QD.loadBrowse(el.dataset.p)));
    },
};

document.querySelectorAll('.qd-machine').forEach(tr => {
    tr.addEventListener('click', (e) => {
        document.querySelectorAll('.qd-machine').forEach(x => x.classList.remove('active'));
        tr.classList.add('active');
        QD.machineId = parseInt(tr.dataset.mid, 10);
        QD.machineName = tr.dataset.mname;
        QD.loadDirs();
        if (e.target.closest('.qd-add')) {
            e.stopPropagation();
            QD.openModal();
        }
    });
});
document.getElementById('qd-cancel').addEventListener('click', () => document.getElementById('qd-modal').hidden = true);
document.getElementById('qd-modal').addEventListener('click', (e) => { if (e.target.id === 'qd-modal') e.target.hidden = true; });
document.getElementById('qd-confirm').addEventListener('click', async () => {
    if (!QD.machineId) {
        QD.showError('请先在左侧选择一台机器');
        return;
    }
    const path = document.getElementById('qd-path').value.trim();
    const name = document.getElementById('qd-name').value.trim();
    if (!path) {
        QD.showError('请填写路径');
        return;
    }
    QD.showError('');
    const d = await QD.post('/quickdirs/api/create', { machine_id: QD.machineId, path, name });
    if (!d.ok) {
        QD.showError(d.message || '保存失败');
        return;
    }
    document.getElementById('qd-modal').hidden = true;
    QD.loadDirs();
});
</script>

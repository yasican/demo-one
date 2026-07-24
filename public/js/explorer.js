(function () {
    const MID = (typeof MACHINE_ID !== 'undefined') ? MACHINE_ID : 0;
    const API_BASE = (typeof EXP_API_BASE !== 'undefined') ? EXP_API_BASE : '/sftp/api';
    const EDITOR_PAGE = (typeof EXP_EDITOR !== 'undefined') ? EXP_EDITOR : '/sftp/editor';
    const DOWNLOAD_PAGE = (typeof EXP_DOWNLOAD !== 'undefined') ? EXP_DOWNLOAD : '/sftp/download';
    const EXTRA_USER = (typeof EXP_USER !== 'undefined') ? EXP_USER : '';

    function idParams() {
        const p = [];
        if (MID) p.push(['machine_id', MID]);
        if (EXTRA_USER) p.push(['user', EXTRA_USER]);
        return p;
    }
    function qs() {
        return idParams().map(pair => pair[0] + '=' + encodeURIComponent(pair[1])).join('&');
    }
    function withQs(url) {
        const q = qs();
        return q ? url + (url.includes('?') ? '&' : '?') + q : url;
    }
    function applyId(body) {
        idParams().forEach(pair => body.set(pair[0], pair[1]));
        if (window.CSRF_TOKEN) body.set('csrf_token', window.CSRF_TOKEN);
    }
    let currentPath = '/';
    let items = [];
    let selected = new Set();
    let lastClickedIndex = -1;
    let expandedTreeNodes = {};

    const listEl = document.getElementById('filelist');
    const breadcrumbEl = document.getElementById('breadcrumb');
    const statusbarEl = document.getElementById('statusbar');
    const treeEl = document.getElementById('tree');
    const ctxMenu = document.getElementById('ctxmenu');
    const uploadInput = document.getElementById('upload-input');
    const emptyTip = document.getElementById('empty-tip');
    const listwrap = document.getElementById('listwrap');

    function can(code) {
        return USER_PERMS.includes('*') || USER_PERMS.includes(code);
    }
    const ACTION_PERM = {
        upload: 'action.sftp.upload',
        mkdir: 'action.sftp.mkdir',
        download: 'action.sftp.download',
        rename: 'action.sftp.rename',
        delete: 'action.sftp.delete'
    };
    document.querySelectorAll('#toolbar button[data-action]').forEach(b => {
        const code = ACTION_PERM[b.dataset.action];
        if (code && !can(code)) b.remove();
    });

    const ICON_DIR = '<svg viewBox="0 0 16 16" width="16" height="16"><path fill="#f0b429" d="M1.5 2.5A1.5 1.5 0 0 1 3 1h3.2a1 1 0 0 1 .8.4L8.4 3H13a1.5 1.5 0 0 1 1.5 1.5v7A1.5 1.5 0 0 1 13 13H3a1.5 1.5 0 0 1-1.5-1.5v-9z"/></svg>';
    const ICON_FILE = '<svg viewBox="0 0 16 16" width="16" height="16"><path fill="#9fb3d1" d="M3 1.5A1.5 1.5 0 0 1 4.5 0h4L13 4.5v10A1.5 1.5 0 0 1 11.5 16h-7A1.5 1.5 0 0 1 3 14.5v-13z"/><path fill="#c8d6ec" d="M8.5 0 13 4.5H9.4a1 1 0 0 1-.9-.9V0z"/></svg>';

    function joinPath(dir, name) {
        return (dir === '/' ? '' : dir.replace(/\/+$/, '')) + '/' + name;
    }

    function fmtSize(n) {
        if (n < 1024) return n + ' B';
        if (n < 1048576) return (n / 1024).toFixed(1) + ' KB';
        if (n < 1073741824) return (n / 1048576).toFixed(1) + ' MB';
        return (n / 1073741824).toFixed(2) + ' GB';
    }

    function fmtTime(ts) {
        if (!ts) return '';
        const d = new Date(ts * 1000);
        const p = x => String(x).padStart(2, '0');
        return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes());
    }

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }

    async function api(url, body) {
        const opts = body ? { method: 'POST', body } : {};
        const res = await fetch(url, opts);
        return res.json();
    }

    function setStatus(text) {
        statusbarEl.textContent = text;
    }

    async function loadDir(path) {
        setStatus('加载中...');
        const d = await api(withQs(API_BASE + '/list') + '&path=' + encodeURIComponent(path));
        if (!d.ok) {
            setStatus('错误: ' + d.message);
            return false;
        }
        currentPath = d.path;
        items = d.items;
        selected.clear();
        lastClickedIndex = -1;
        renderList();
        renderBreadcrumb();
        renderToolbar();
        setStatus(items.length + ' 个项目');
        return true;
    }

    function renderBreadcrumb() {
        const parts = currentPath.split('/').filter(Boolean);
        let html = '<span class="crumb" data-path="/">/</span>';
        let acc = '';
        parts.forEach(p => {
            acc += '/' + p;
            html += '<span class="crumb-sep">›</span><span class="crumb" data-path="' + esc(acc) + '">' + esc(p) + '</span>';
        });
        breadcrumbEl.innerHTML = html;
        breadcrumbEl.querySelectorAll('.crumb').forEach(c => {
            c.addEventListener('click', () => loadDir(c.dataset.path));
        });
    }

    function renderList() {
        emptyTip.style.display = items.length === 0 ? 'block' : 'none';
        let html = '';
        items.forEach((it, i) => {
            const cls = selected.has(it.name) ? ' class="selected"' : '';
            html += '<tr' + cls + ' data-name="' + esc(it.name) + '" data-index="' + i + '" data-dir="' + (it.is_dir ? 1 : 0) + '">'
                + '<td class="col-name"><span class="file-icon">' + (it.is_dir ? ICON_DIR : ICON_FILE) + '</span><span class="file-name">' + esc(it.name) + '</span></td>'
                + '<td class="col-size">' + (it.is_dir ? '' : fmtSize(it.size)) + '</td>'
                + '<td class="col-time">' + fmtTime(it.mtime) + '</td>'
                + '</tr>';
        });
        listEl.innerHTML = html;
    }

    function updateSelection() {
        listEl.querySelectorAll('tr').forEach(tr => {
            tr.classList.toggle('selected', selected.has(tr.dataset.name));
        });
    }

    function renderToolbar() {
        const hasSel = selected.size > 0;
        const selItems = items.filter(it => selected.has(it.name));
        const hasFile = selItems.some(it => !it.is_dir);
        document.querySelector('[data-action="download"]').disabled = !hasFile;
        document.querySelector('[data-action="rename"]').disabled = selected.size !== 1;
        document.querySelector('[data-action="delete"]').disabled = !hasSel;
        const total = items.length;
        setStatus(total + ' 个项目' + (hasSel ? ' · 选中 ' + selected.size + ' 个' : ''));
    }

    listEl.addEventListener('click', (e) => {
        const tr = e.target.closest('tr');
        if (!tr) return;
        const name = tr.dataset.name;
        const index = parseInt(tr.dataset.index, 10);

        if (e.ctrlKey || e.metaKey) {
            selected.has(name) ? selected.delete(name) : selected.add(name);
        } else if (e.shiftKey && lastClickedIndex >= 0) {
            const [a, b] = [Math.min(lastClickedIndex, index), Math.max(lastClickedIndex, index)];
            selected.clear();
            for (let i = a; i <= b; i++) selected.add(items[i].name);
        } else {
            selected.clear();
            selected.add(name);
        }
        lastClickedIndex = index;
        updateSelection();
        renderToolbar();
    });

    function openEditor(name) {
        let url = withQs(EDITOR_PAGE) + '&path=' + encodeURIComponent(joinPath(currentPath, name));
        if (typeof SUDO_MODE !== 'undefined' && SUDO_MODE) url += '&sudo=1';
        window.open(url, '_blank');
    }

    listEl.addEventListener('dblclick', (e) => {
        const tr = e.target.closest('tr');
        if (!tr) return;
        const it = items[parseInt(tr.dataset.index, 10)];
        if (it.is_dir) {
            loadDir(joinPath(currentPath, it.name));
        } else {
            openEditor(it.name);
        }
    });

    listwrap.addEventListener('click', (e) => {
        if (e.target === listwrap || e.target === listEl || e.target.id === 'empty-tip') {
            selected.clear();
            updateSelection();
            renderToolbar();
        }
    });

    function downloadFiles(names) {
        names.forEach((name, i) => {
            setTimeout(() => {
                const a = document.createElement('a');
                a.href = withQs(DOWNLOAD_PAGE) + '&path=' + encodeURIComponent(joinPath(currentPath, name));
                a.download = name;
                document.body.appendChild(a);
                a.click();
                a.remove();
            }, i * 400);
        });
    }

    function selectedNames() {
        return items.filter(it => selected.has(it.name)).map(it => it.name);
    }

    function doDelete() {
        const names = selectedNames();
        if (!names.length) return;
        if (!confirm('确认删除 ' + names.length + ' 个项目？\n' + names.slice(0, 5).join('\n') + (names.length > 5 ? '\n...' : ''))) return;
        const body = new URLSearchParams();
        applyId(body);
        names.forEach(n => body.append('paths[]', joinPath(currentPath, n)));
        if (typeof SUDO_MODE !== 'undefined' && SUDO_MODE) body.set('sudo', '1');
        api(API_BASE + '/delete', body).then(d => {
            if (!d.ok) alert('删除失败: ' + d.message);
            loadDir(currentPath);
        });
    }

    function startRename(tr, it) {
        const nameSpan = tr.querySelector('.file-name');
        const input = document.createElement('input');
        input.type = 'text';
        input.value = it.name;
        input.className = 'rename-input';
        nameSpan.replaceWith(input);
        input.focus();
        const dot = it.name.lastIndexOf('.');
        input.setSelectionRange(0, (!it.is_dir && dot > 0) ? dot : it.name.length);

        let done = false;
        const finish = (submit) => {
            if (done) return;
            done = true;
            const newName = input.value.trim();
            if (submit && newName && newName !== it.name) {
                const body = new URLSearchParams();
                applyId(body);
                body.set('path', joinPath(currentPath, it.name));
                body.set('new_name', newName);
                if (typeof SUDO_MODE !== 'undefined' && SUDO_MODE) body.set('sudo', '1');
                api(API_BASE + '/rename', body).then(d => {
                    if (!d.ok) alert('重命名失败: ' + d.message);
                    loadDir(currentPath);
                });
            } else {
                renderList();
            }
        };
        input.addEventListener('keydown', ev => {
            if (ev.key === 'Enter') finish(true);
            if (ev.key === 'Escape') finish(false);
        });
        input.addEventListener('blur', () => finish(true));
        input.addEventListener('click', ev => ev.stopPropagation());
        input.addEventListener('dblclick', ev => ev.stopPropagation());
    }

    function doRename() {
        if (selected.size !== 1) return;
        const name = [...selected][0];
        const it = items.find(x => x.name === name);
        const tr = listEl.querySelector('tr[data-name="' + CSS.escape(name) + '"]');
        if (it && tr) startRename(tr, it);
    }

    function doMkdir() {
        const input = document.createElement('input');
        input.type = 'text';
        input.value = '新建文件夹';
        input.className = 'rename-input';
        const tr = document.createElement('tr');
        tr.innerHTML = '<td class="col-name"><span class="file-icon">' + ICON_DIR + '</span></td><td></td><td></td>';
        tr.querySelector('.file-icon').after(input);
        listEl.prepend(tr);
        input.focus();
        input.select();

        let done = false;
        const finish = (submit) => {
            if (done) return;
            done = true;
            const name = input.value.trim();
            if (submit && name) {
                const body = new URLSearchParams();
                applyId(body);
                body.set('path', currentPath);
                body.set('name', name);
                if (typeof SUDO_MODE !== 'undefined' && SUDO_MODE) body.set('sudo', '1');
                api(API_BASE + '/mkdir', body).then(d => {
                    if (!d.ok) alert('创建失败: ' + d.message);
                    loadDir(currentPath);
                });
            } else {
                tr.remove();
            }
        };
        input.addEventListener('keydown', ev => {
            if (ev.key === 'Enter') finish(true);
            if (ev.key === 'Escape') finish(false);
        });
        input.addEventListener('blur', () => finish(true));
    }

    function doUpload(files) {
        if (!files.length) return;
        const fd = new FormData();
        applyId(fd);
        fd.set('path', currentPath);
        if (typeof SUDO_MODE !== 'undefined' && SUDO_MODE) fd.set('sudo', '1');
        for (const f of files) fd.append('files[]', f);
        setStatus('上传中 (' + files.length + ' 个文件)...');
        const xhr = new XMLHttpRequest();
        xhr.open('POST', API_BASE + '/upload');
        xhr.upload.onprogress = (e) => {
            if (e.lengthComputable) {
                setStatus('上传中 ' + Math.round(e.loaded / e.total * 100) + '%');
            }
        };
        xhr.onload = () => {
            let d;
            try { d = JSON.parse(xhr.responseText); } catch (e) { d = { ok: false, message: xhr.responseText }; }
            if (!d.ok) alert('上传失败: ' + d.message);
            else if (d.errors && d.errors.length) alert('部分失败:\n' + d.errors.join('\n'));
            loadDir(currentPath);
        };
        xhr.onerror = () => { alert('上传失败: 网络错误'); loadDir(currentPath); };
        xhr.send(fd);
    }

    document.getElementById('toolbar').addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-action]');
        if (!btn || btn.disabled) return;
        switch (btn.dataset.action) {
            case 'upload': uploadInput.click(); break;
            case 'mkdir': doMkdir(); break;
            case 'download': downloadFiles(selectedNames().filter(n => !items.find(it => it.name === n).is_dir)); break;
            case 'rename': doRename(); break;
            case 'delete': doDelete(); break;
            case 'refresh': loadDir(currentPath); break;
        }
    });

    uploadInput.addEventListener('change', () => {
        doUpload(uploadInput.files);
        uploadInput.value = '';
    });

    function showCtxMenu(x, y, entries) {
        ctxMenu.innerHTML = '';
        entries.forEach(ent => {
            if (ent === '-') {
                const sep = document.createElement('div');
                sep.className = 'ctx-sep';
                ctxMenu.appendChild(sep);
                return;
            }
            const div = document.createElement('div');
            div.className = 'ctx-item' + (ent.disabled ? ' disabled' : '');
            div.textContent = ent.label;
            if (!ent.disabled) {
                div.addEventListener('click', () => { hideCtxMenu(); ent.fn(); });
            }
            ctxMenu.appendChild(div);
        });
        ctxMenu.hidden = false;
        const rect = ctxMenu.getBoundingClientRect();
        ctxMenu.style.left = Math.min(x, window.innerWidth - rect.width - 8) + 'px';
        ctxMenu.style.top = Math.min(y, window.innerHeight - rect.height - 8) + 'px';
    }

    function hideCtxMenu() {
        ctxMenu.hidden = true;
    }

    document.addEventListener('click', hideCtxMenu);
    document.addEventListener('contextmenu', (e) => {
        if (!e.target.closest('.exp-listwrap') && !e.target.closest('.ctx-menu')) hideCtxMenu();
    });
    window.addEventListener('blur', hideCtxMenu);

    listwrap.addEventListener('contextmenu', (e) => {
        e.preventDefault();
        const tr = e.target.closest('tr');
        if (tr) {
            const name = tr.dataset.name;
            if (!selected.has(name)) {
                selected.clear();
                selected.add(name);
                lastClickedIndex = parseInt(tr.dataset.index, 10);
                updateSelection();
                renderToolbar();
            }
            const it = items.find(x => x.name === name);
            const selFiles = selectedNames().filter(n => !items.find(x => x.name === n).is_dir);
            const entries = [];
            if (it.is_dir) {
                entries.push({ label: '打开', fn: () => loadDir(joinPath(currentPath, it.name)) });
            } else {
                entries.push({ label: '预览/编辑', disabled: selected.size !== 1, fn: () => openEditor(it.name) });
            }
            if (can('action.sftp.download')) {
                entries.push({ label: '下载', disabled: !selFiles.length, fn: () => downloadFiles(selFiles) });
            }
            entries.push('-');
            if (can('action.sftp.rename')) {
                entries.push({ label: '重命名', disabled: selected.size !== 1, fn: doRename });
            }
            if (can('action.sftp.delete')) {
                entries.push({ label: '删除', fn: doDelete });
            }
            showCtxMenu(e.clientX, e.clientY, entries);
        } else {
            const entries = [];
            if (can('action.sftp.mkdir')) entries.push({ label: '新建文件夹', fn: doMkdir });
            if (can('action.sftp.upload')) entries.push({ label: '上传文件', fn: () => uploadInput.click() });
            if (entries.length) entries.push('-');
            entries.push({ label: '刷新', fn: () => loadDir(currentPath) });
            showCtxMenu(e.clientX, e.clientY, entries);
        }
    });

    async function loadTreeDir(container, path, depth) {
        const d = await api(withQs(API_BASE + '/list') + '&path=' + encodeURIComponent(path));
        if (!d.ok) return;
        const dirs = d.items.filter(it => it.is_dir);
        dirs.forEach(it => {
            const full = joinPath(path, it.name);
            const node = document.createElement('div');
            node.className = 'tree-node';
            node.innerHTML = '<span class="tree-toggle" data-full="' + esc(full) + '">▸</span>'
                + '<span class="tree-icon">' + ICON_DIR + '</span>'
                + '<span class="tree-name" data-full="' + esc(full) + '" title="' + esc(full) + '">' + esc(it.name) + '</span>';
            node.style.paddingLeft = (depth * 14 + 6) + 'px';
            container.appendChild(node);
        });
    }

    treeEl.addEventListener('click', async (e) => {
        const toggle = e.target.closest('.tree-toggle');
        const nameEl = e.target.closest('.tree-name');
        if (toggle) {
            const full = toggle.dataset.full;
            const node = toggle.parentElement;
            if (toggle.classList.contains('open')) {
                toggle.classList.remove('open');
                toggle.textContent = '▸';
                let next = node.nextElementSibling;
                const depth = parseInt(node.dataset.depth || '0', 10);
                while (next && parseInt(next.dataset.depth || '0', 10) > depth) {
                    const toRemove = next;
                    next = next.nextElementSibling;
                    toRemove.remove();
                }
                delete expandedTreeNodes[full];
            } else {
                toggle.classList.add('open');
                toggle.textContent = '▾';
                const depth = parseInt(node.dataset.depth || '0', 10);
                const holder = document.createElement('div');
                let insertAfter = node;
                await loadTreeDir({
                    appendChild: (child) => {
                        child.dataset.depth = depth + 1;
                        insertAfter.after(child);
                        insertAfter = child;
                    }
                }, full, depth + 1);
                expandedTreeNodes[full] = true;
            }
        } else if (nameEl) {
            loadDir(nameEl.dataset.full);
        }
    });

    async function initTree() {
        treeEl.innerHTML = '';
        const root = document.createElement('div');
        root.className = 'tree-node';
        root.dataset.depth = '0';
        root.innerHTML = '<span class="tree-toggle open" data-full="/">▾</span>'
            + '<span class="tree-icon">' + ICON_DIR + '</span>'
            + '<span class="tree-name" data-full="/">根目录</span>';
        root.style.paddingLeft = '6px';
        treeEl.appendChild(root);
        let insertAfter = root;
        await loadTreeDir({
            appendChild: (child) => {
                child.dataset.depth = '1';
                insertAfter.after(child);
                insertAfter = child;
            }
        }, '/', 1);
    }

    document.addEventListener('keydown', (e) => {
        if (e.target.tagName === 'INPUT') return;
        if (window.FILES_VIEW_ACTIVE === false) return;
        if (e.target.classList && e.target.classList.contains('xterm-helper-textarea')) return;
        if (e.key === 'Delete' && selected.size && can('action.sftp.delete')) doDelete();
        if (e.key === 'F2' && selected.size === 1 && can('action.sftp.rename')) doRename();
        if (e.key === 'F5') { e.preventDefault(); loadDir(currentPath); }
        if (e.key === 'a' && (e.ctrlKey || e.metaKey) && document.activeElement === document.body) {
            e.preventDefault();
            items.forEach(it => selected.add(it.name));
            updateSelection();
            renderToolbar();
        }
    });

    initTree();
    loadDir((typeof HOME_PATH !== 'undefined' && HOME_PATH) || '/');
})();

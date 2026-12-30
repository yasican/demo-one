(function () {
    const MID = (typeof MACHINE_ID !== 'undefined') ? MACHINE_ID : 0;
    const API_BASE = (typeof EXP_API_BASE !== 'undefined') ? EXP_API_BASE : '/sftp/api';
    const EDITOR_PAGE = (typeof EXP_EDITOR !== 'undefined') ? EXP_EDITOR : '/sftp/editor';
    const DOWNLOAD_PAGE = (typeof EXP_DOWNLOAD !== 'undefined') ? EXP_DOWNLOAD : '/sftp/download';
    const EXTRA_USER = (typeof EXP_USER !== 'undefined') ? EXP_USER : '';
    const ALLOW_CREATE = (typeof EXP_ALLOW_CREATE !== 'undefined') && EXP_ALLOW_CREATE;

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
    let filterText = '';
    let searchMode = false;
    let searchResults = [];
    let searchQ = '';

    const listEl = document.getElementById('filelist');
    const breadcrumbEl = document.getElementById('breadcrumb');
    const statusbarEl = document.getElementById('statusbar');
    const treeEl = document.getElementById('tree');
    const ctxMenu = document.getElementById('ctxmenu');
    const uploadInput = document.getElementById('upload-input');
    const emptyTip = document.getElementById('empty-tip');
    const listwrap = document.getElementById('listwrap');
    const filterInput = document.getElementById('filter-input');

    function can(code) {
        return USER_PERMS.includes('*') || USER_PERMS.includes(code);
    }
    const ACTION_PERM = {
        upload: 'action.sftp.upload',
        mkdir: 'action.sftp.mkdir',
        create: 'action.sftp.create',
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
        return d.innerHTML.replaceAll('"','&quot;');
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
        searchMode = false;
        searchResults = [];
        filterText = '';
        if (filterInput) filterInput.value = '';
        const d = await api(withQs(API_BASE + '/list?path=' + encodeURIComponent(path)));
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

    function visibleItems() {
        if (!filterText) return items;
        const q = filterText.toLowerCase();
        return items.filter(it => it.name.toLowerCase().includes(q));
    }

    function renderList() {
        if (searchMode) {
            renderSearchResults();
            return;
        }
        const list = visibleItems();
        emptyTip.style.display = list.length === 0 ? 'block' : 'none';
        let html = '';
        list.forEach((it, i) => {
            const cls = selected.has(it.name) ? ' class="selected"' : '';
            html += '<tr' + cls + ' draggable="true" data-name="' + esc(it.name) + '" data-index="' + i + '" data-dir="' + (it.is_dir ? 1 : 0) + '">'
                + '<td class="col-name"><input class="file-select" type="checkbox" aria-label="选择 ' + esc(it.name) + '"' + (selected.has(it.name) ? ' checked' : '') + '><span class="file-icon">' + (it.is_dir ? ICON_DIR : ICON_FILE) + '</span><span class="file-name">' + esc(it.name) + '</span></td>'
                + '<td class="col-size">' + (it.is_dir ? '' : fmtSize(it.size)) + '</td>'
                + '<td class="col-time">' + fmtTime(it.mtime) + '</td>'
                + '</tr>';
        });
        listEl.innerHTML = html;
    }

    function renderSearchResults() {
        emptyTip.style.display = 'none';
        let html = '';
        searchResults.forEach((r) => {
            html += '<tr data-spath="' + esc(r.path) + '" data-dir="' + (r.is_dir ? 1 : 0) + '">'
                + '<td class="col-name"><span class="file-icon">' + (r.is_dir ? ICON_DIR : ICON_FILE) + '</span><span class="file-name">' + esc(r.path) + '</span></td>'
                + '<td class="col-size"></td><td class="col-time"></td>'
                + '</tr>';
        });
        if (!searchResults.length) {
            html = '<tr><td class="text-muted" style="padding:20px">没有匹配「' + esc(searchQ) + '」的结果</td></tr>';
        }
        listEl.innerHTML = html;
    }

    async function doSearch(content = false) {
        const q = filterInput.value.trim();
        if (!q) {
            clearSearch();
            return;
        }
        setStatus('搜索中...');
        let url = withQs(API_BASE + '/search?path=' + encodeURIComponent(currentPath) + '&q=' + encodeURIComponent(q));
        if (typeof SUDO_MODE !== 'undefined' && SUDO_MODE) url += '&sudo=1';
        const d = content ? await fileTool('content',{q}) : await api(url);
        if (!d.ok) {
            setStatus('搜索失败: ' + d.message);
            return;
        }
        searchMode = true;
        searchQ = q;
        searchResults = d.results;
        selected.clear();
        renderList();
        renderToolbar();
        setStatus('搜索「' + q + '」：' + d.results.length + ' 个结果' + (d.results.length >= 100 ? '（已达上限）' : '') + (d.partial ? '，部分目录未扫描' : '') + '，Esc 返回');
    }

    function clearSearch() {
        searchMode = false;
        searchResults = [];
        searchQ = '';
        if (filterInput) filterInput.value = '';
        filterText = '';
        renderList();
        renderToolbar();
        setStatus(visibleItems().length + ' 个项目');
    }

    function updateSelection() {
        listEl.querySelectorAll('tr').forEach(tr => {
            const check = tr.querySelector('.file-select');
            if (check) check.checked = selected.has(tr.dataset.name);
            tr.classList.toggle('selected', selected.has(tr.dataset.name));
        });
    }

    function renderToolbar() {
        const hasSel = selected.size > 0;
        const selItems = items.filter(it => selected.has(it.name));
        const hasFile = selItems.some(it => !it.is_dir);
        if (document.querySelector('[data-action="download"]')) document.querySelector('[data-action="download"]').disabled = !hasFile;
        if (document.querySelector('[data-action="rename"]')) document.querySelector('[data-action="rename"]').disabled = selected.size !== 1;
        if (document.querySelector('[data-action="delete"]')) document.querySelector('[data-action="delete"]').disabled = !hasSel;
        renderToolState();
        const total = items.length;
        setStatus(total + ' 个项目' + (hasSel ? ' · 选中 ' + selected.size + ' 个' : ''));
    }

    function openItem(tr) {
        if (tr.dataset.spath !== undefined) {
            const p = tr.dataset.spath;
            if (tr.dataset.dir === '1') {
                loadDir(joinPath(currentPath, p));
            } else {
                openEditor(p);
            }
            return;
        }
        const it = items[parseInt(tr.dataset.index, 10)];
        if (!it) return;
        if (it.is_dir) {
            loadDir(joinPath(currentPath, it.name));
        } else {
            openEditor(it.name);
        }
    }

    listEl.addEventListener('click', (e) => {
        const tr = e.target.closest('tr');
        if (!tr) return;
        const checkbox = e.target.matches('.file-select');
        if (e.ctrlKey || e.metaKey || e.shiftKey || checkbox) {
            if (tr.dataset.spath !== undefined) return;
            const name = tr.dataset.name;
            const index = parseInt(tr.dataset.index, 10);
            if (e.ctrlKey || e.metaKey || (checkbox && (!e.shiftKey || lastClickedIndex < 0))) {
                selected.has(name) ? selected.delete(name) : selected.add(name);
            } else if (e.shiftKey && lastClickedIndex >= 0) {
                const [a, b] = [Math.min(lastClickedIndex, index), Math.max(lastClickedIndex, index)];
                selected.clear();
                const visible = visibleItems();
                for (let i = a; i <= b && i < visible.length; i++) selected.add(visible[i].name);
            }
            lastClickedIndex = index;
            updateSelection();
            renderToolbar();
            return;
        }
        openItem(tr);
    });

    function openEditor(name) {
        let url = withQs(EDITOR_PAGE + '?path=' + encodeURIComponent(joinPath(currentPath, name)));
        if (typeof SUDO_MODE !== 'undefined' && SUDO_MODE) url += '&sudo=1';
        window.open(url, '_blank');
    }

    listwrap.addEventListener('click', (e) => {
        if (e.target === listwrap || e.target === listEl || e.target.id === 'empty-tip') {
            selected.clear();
            updateSelection();
            renderToolbar();
        }
    });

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
                    refreshTree();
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
                    refreshTree();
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

    function doCreateFile() {
        const input = document.createElement('input');
        input.type = 'text';
        input.value = '新建文件.txt';
        input.className = 'rename-input';
        const tr = document.createElement('tr');
        tr.innerHTML = '<td class="col-name"><span class="file-icon">' + ICON_FILE + '</span></td><td></td><td></td>';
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
                api(API_BASE + '/create', body).then(d => {
                    if (!d.ok) alert('创建失败: ' + d.message);
                    loadDir(currentPath);
                    refreshTree();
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

    const tools = {};
    const meter = document.createElement('progress');
    meter.max = 100;
    meter.hidden = true;
    statusbarEl.before(meter);
    const folder = document.createElement('input');
    folder.type = 'file';
    folder.webkitdirectory = true;
    folder.multiple = true;
    folder.onchange = () => {
        doUpload(folder.files);
        folder.value = '';
    };
    const log = document.createElement('dialog');
    log.className = 'ops-dialog log-tail';
    log.innerHTML = '<button class="btn btn-sm">关闭</button> <label><input type="checkbox" checked> 自动滚动</label><pre></pre>';
    document.body.append(log);
    log.querySelector('button').onclick = () => log.close();
    let tailGeneration = 0;
    log.onclose = () => { tailGeneration++; };

    async function fileTool(op, fields = {}) {
        const body = new URLSearchParams({path:currentPath,op,...fields});
        applyId(body);
        if (op === 'pack' || op === 'extract') selectedNames().forEach(n => body.append('names[]',n));
        const result = await api(API_BASE+'/tools',body);
        if (!result.ok) throw Error(result.message);
        return result;
    }

    async function follow() {
        const file = joinPath(currentPath,selectedNames()[0]);
        const generation = ++tailGeneration;
        const pre = log.querySelector('pre');
        pre.textContent = '读取日志末尾 64 KB…';
        log.showModal();
        let initial = '1';
        while (log.open && generation === tailGeneration) {
            if (!document.hidden) {
                const res = await fileTool('tail',{path:file,initial});
                if (!log.open || generation !== tailGeneration) return;
                initial = '';
                const scroll = pre.scrollTop;
                pre.textContent = new TextDecoder().decode(Uint8Array.from(atob(res.content),ch=>ch.charCodeAt(0)));
                pre.scrollTop = log.querySelector('input').checked ? pre.scrollHeight : scroll;
            }
            await new Promise(resolve=>setTimeout(resolve,3000));
        }
    }

    for (const [action,label] of Object.entries({folder:'上传文件夹',pack:'压缩',extract:'解压',tail:'查看日志',content:'搜内容'})) {
        const button = document.createElement('button');
        button.className = 'btn btn-sm';
        tools[action] = button;
        button.textContent = label;
        if (action === 'content') button.title = '使用搜索框关键词，搜索 5 层内不超过 2 MB 的文本文件';
        if (['pack','extract'].includes(action) && (!can('action.sftp.download') || !can('action.sftp.upload'))) continue;
        if (['folder','extract'].includes(action) && !can('action.sftp.mkdir')) continue;
        if (action==='folder' && !can('action.sftp.upload')) continue;
        filterInput.before(button);
        button.onclick = async () => {
            try {
                if (action === 'folder') return folder.click();
                if (action === 'content') {
                    if (!filterInput.value.trim()) { filterInput.focus(); setStatus('先输入关键词再点击搜内容'); return; }
                    return await doSearch(true);
                }
                if (action === 'tail') return await follow();
                if (!confirm(label+'选中项到当前目录？最多 1000 项，合计 100 MB。')) return;
                button.disabled = true;
                const result = await fileTool(action);
                await loadDir(currentPath);
                setStatus('已生成 '+result.name);
            } catch (err) {
                if (log.open) log.close();
                setStatus('操作失败：'+err.message);
            } finally { renderToolState(); }
        };
    }

    function renderToolState() {
        const file = items.find(it => selected.has(it.name) && !it.is_dir);
        tools.pack.disabled = !selected.size;
        tools.extract.disabled = selected.size !== 1 || !file || !/\.zip$/i.test(file.name);
        tools.tail.disabled = selected.size !== 1 || !file;
    }

    async function downloadFiles(names) {
        const base = currentPath;
        for (const name of names) {
            let output;
            const url = withQs(DOWNLOAD_PAGE + '?path=' + encodeURIComponent(joinPath(base, name)));
            try {
                const large = items.find(it=>it.name===name)?.size > 64*1024*1024;
                if (large && (!window.showSaveFilePicker || names.length>1)) {
                    const a = document.createElement('a');
                    a.href=url; a.download=name; a.click();
                    setStatus('大文件下载进度请查看浏览器下载列表');
                    continue;
                }
                if (large) output = await (await window.showSaveFilePicker({suggestedName:name})).createWritable();
                const res = await fetch(url);
                if (!res.ok || res.redirected || !res.headers.has('Content-Disposition')) throw Error('下载失败或登录已失效');
                const reader = res.body.getReader();
                const total = Number(res.headers.get('Content-Length'));
                const parts = [];
                let received = 0;
                meter.hidden = false;
                while (true) {
                    const {value,done} = await reader.read();
                    if (done) break;
                    if (output) await output.write(value);
                    else parts.push(value);
                    received += value.byteLength;
                    meter.value = total ? 100*received/total : 0;
                    setStatus('下载 '+name+' · '+fmtSize(received)+' / '+fmtSize(total));
                }
                if (total && received!==total) throw Error('下载不完整');
                if (output) await output.close();
                else {
                    const a = document.createElement('a');
                    a.href = URL.createObjectURL(new Blob(parts));
                    a.download = name;
                    a.click();
                    setTimeout(()=>URL.revokeObjectURL(a.href),30000);
                }
                setStatus('下载完成 '+name);
            } catch (e) {
                if (output) await output.abort().catch(()=>{});
                setStatus('下载未完成：'+e.message);
                break;
            } finally { meter.hidden = true; }
        }
    }

    async function doUpload(files) {
        const queue = Array.from(files);
        if (!queue.length) return;
        const base = currentPath;
        const total = queue.reduce((n,f)=>n+f.size,0);
        const dirs = new Set();
        let done = 0;
        meter.hidden = false;
        meter.value = 0;
        try {
            for (const file of queue) {
                const parts = (file.webkitRelativePath || file.name).split('/');
                parts.pop();
                let path = base;
                for (const name of parts) {
                    if (!name || name==='.' || name==='..') throw Error('无效目录');
                    const next = joinPath(path,name);
                    if (!dirs.has(next)) {
                        const body = new URLSearchParams({path,name});
                        applyId(body);
                        if (SUDO_MODE) body.set('sudo','1');
                        const result = await api(API_BASE+'/mkdir',body);
                        if (!result.ok) throw Error(result.message);
                        dirs.add(next);
                    }
                    path = next;
                }
                const fd = new FormData();
                applyId(fd);
                fd.set('path',path);
                if (SUDO_MODE) fd.set('sudo','1');
                fd.append('files[]',file,file.name);
                await new Promise((resolve,reject)=>{
                    const xhr = new XMLHttpRequest();
                    xhr.open('POST',API_BASE+'/upload');
                    xhr.responseType = 'json';
                    xhr.upload.onprogress = e=>{
                        if (!e.lengthComputable) return;
                        meter.value = total ? 100*(done+file.size*e.loaded/e.total)/total : 100;
                        setStatus('上传 '+file.name+' · '+Math.round(meter.value)+'%');
                    };
                    xhr.onload = ()=>{
                        const d = xhr.response;
                        if (d?.ok && !d.errors?.length) resolve();
                        else reject(Error(d?.errors?.join('，') || d?.message || '上传失败'));
                    };
                    xhr.onerror = ()=>reject(Error('网络错误'));
                    xhr.send(fd);
                });
                done += file.size;
            }
            if (currentPath === base) await loadDir(base);
            refreshTree();
            setStatus('上传完成，共 '+queue.length+' 个文件');
        } catch (error) {
            alert('上传中止：'+error.message);
            if (currentPath === base) loadDir(base);
        } finally { meter.hidden = true; }
    }
    document.getElementById('toolbar').addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-action]');
        if (!btn || btn.disabled) return;
        switch (btn.dataset.action) {
            case 'upload': uploadInput.click(); break;
            case 'mkdir': doMkdir(); break;
            case 'create': doCreateFile(); break;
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
            if (ALLOW_CREATE && can('action.sftp.create')) entries.push({ label: '新建文件', fn: doCreateFile });
            if (can('action.sftp.mkdir')) entries.push({ label: '新建文件夹', fn: doMkdir });
            if (can('action.sftp.upload')) entries.push({ label: '上传文件', fn: () => uploadInput.click() });
            if (entries.length) entries.push('-');
            entries.push({ label: '刷新', fn: () => loadDir(currentPath) });
            showCtxMenu(e.clientX, e.clientY, entries);
        }
    });

    async function loadTreeDir(container, path, depth) {
        const d = await api(withQs(API_BASE + '/list?path=' + encodeURIComponent(path)));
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

    function collapseNode(toggle) {
        const node = toggle.parentElement;
        const full = toggle.dataset.full;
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
    }

    async function expandNode(toggle) {
        const node = toggle.parentElement;
        const full = toggle.dataset.full;
        toggle.classList.add('open');
        toggle.textContent = '▾';
        const depth = parseInt(node.dataset.depth || '0', 10);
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

    async function refreshTree() {
        const expanded = Object.keys(expandedTreeNodes)
            .filter(p => p !== '/')
            .sort((a, b) => a.split('/').length - b.split('/').length);
        await initTree();
        for (const full of expanded) {
            const toggle = treeEl.querySelector('.tree-toggle[data-full="' + CSS.escape(full) + '"]');
            if (toggle && !toggle.classList.contains('open')) {
                await expandNode(toggle);
            }
        }
    }

    treeEl.addEventListener('click', async (e) => {
        const toggle = e.target.closest('.tree-toggle');
        if (toggle) {
            if (toggle.classList.contains('open')) {
                collapseNode(toggle);
            } else {
                await expandNode(toggle);
            }
        } else {
            const node = e.target.closest('.tree-node');
            if (node) {
                const nameEl = node.querySelector('.tree-name');
                if (nameEl) loadDir(nameEl.dataset.full);
            }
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
        if (e.key === 'Delete' && selected.size && !searchMode && can('action.sftp.delete')) doDelete();
        if (e.key === 'F2' && selected.size === 1 && !searchMode && can('action.sftp.rename')) doRename();
        if (e.key === 'F5') { e.preventDefault(); loadDir(currentPath); }
        if (e.key === 'a' && (e.ctrlKey || e.metaKey) && document.activeElement === document.body) {
            e.preventDefault();
            items.forEach(it => selected.add(it.name));
            updateSelection();
            renderToolbar();
        }
    });

    if (filterInput) {
        filterInput.addEventListener('input', () => {
            lastClickedIndex = -1;
            selected.clear();
            renderToolbar();
            if (searchMode) return;
            filterText = filterInput.value;
            renderList();
            setStatus(visibleItems().length + ' / ' + items.length + ' 个项目');
        });
        filterInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                doSearch();
            }
            if (e.key === 'Escape') {
                clearSearch();
                filterInput.blur();
            }
        });
    }

    // ===== 拖拽移动 =====
    let dragNames = null;

    function clearDropHints() {
        document.querySelectorAll('.drop-hint').forEach(el => el.classList.remove('drop-hint'));
    }

    function dropTargetInfo(e) {
        const tr = e.target.closest('tr[data-dir="1"]');
        if (tr && listEl.contains(tr) && tr.dataset.name) {
            return { el: tr, path: joinPath(currentPath, tr.dataset.name) };
        }
        const nameEl = e.target.closest('.tree-name');
        if (nameEl && treeEl.contains(nameEl)) {
            return { el: nameEl.closest('.tree-node'), path: nameEl.dataset.full };
        }
        return null;
    }

    async function doMove(names, targetPath) {
        const body = new URLSearchParams();
        applyId(body);
        names.forEach(n => body.append('paths[]', joinPath(currentPath, n)));
        body.set('target', targetPath);
        if (typeof SUDO_MODE !== 'undefined' && SUDO_MODE) body.set('sudo', '1');
        setStatus('移动中...');
        const d = await api(API_BASE + '/move', body);
        if (!d.ok) {
            alert('移动失败: ' + d.message);
        } else if (d.errors && d.errors.length) {
            alert('部分失败:\n' + d.errors.join('\n'));
        }
        await loadDir(currentPath);
        refreshTree();
    }

    listEl.addEventListener('dragstart', (e) => {
        const tr = e.target.closest('tr');
        if (!tr || tr.dataset.spath !== undefined || !tr.dataset.name) return;
        if (!can(ACTION_PERM.rename)) return;
        const name = tr.dataset.name;
        if (selected.has(name)) {
            dragNames = [...selected];
        } else {
            dragNames = [name];
            selected.clear();
            selected.add(name);
            updateSelection();
            renderToolbar();
        }
        e.dataTransfer.setData('text/plain', dragNames.join('\n'));
        e.dataTransfer.effectAllowed = 'move';
    });

    listEl.addEventListener('dragend', () => {
        dragNames = null;
        clearDropHints();
    });

    document.addEventListener('dragover', (e) => {
        if (!dragNames) return;
        const t = dropTargetInfo(e);
        clearDropHints();
        if (t) {
            e.preventDefault();
            t.el.classList.add('drop-hint');
        }
    });

    document.addEventListener('drop', async (e) => {
        if (!dragNames) return;
        const t = dropTargetInfo(e);
        clearDropHints();
        if (!t) return;
        e.preventDefault();
        const names = dragNames.filter(n => joinPath(currentPath, n) !== t.path);
        dragNames = null;
        if (!names.length) return;
        if (t.path === currentPath) return;
        await doMove(names, t.path);
    });

    initTree();
    loadDir((typeof HOME_PATH !== 'undefined' && HOME_PATH) || '/');
})();

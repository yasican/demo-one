(function () {
    const MID = (typeof MACHINE_ID !== 'undefined') ? MACHINE_ID : 0;
    const PATH = FILE_PATH;
    const API_BASE = (typeof EXP_API_BASE !== 'undefined') ? EXP_API_BASE : '/sftp/api';
    const EXTRA_USER = (typeof EXP_USER !== 'undefined') ? EXP_USER : '';

    function idPairs() {
        const p = [];
        if (MID) p.push(['machine_id', MID]);
        if (EXTRA_USER) p.push(['user', EXTRA_USER]);
        return p;
    }
    function idQs() {
        return idPairs().map(pair => pair[0] + '=' + encodeURIComponent(pair[1])).join('&');
    }
    const IMAGE_EXTS = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'bmp', 'ico'];

    const statusbarEl = document.getElementById('statusbar');
    const statusEl = document.getElementById('editor-status');
    const dotEl = document.getElementById('term-dot');
    const saveBtn = document.getElementById('btn-save');
    const reloadBtn = document.getElementById('btn-reload');
    const editBtn = document.getElementById('btn-edit');
    const containerEl = document.getElementById('editor-container');
    const imageContainerEl = document.getElementById('image-container');
    const imageViewEl = document.getElementById('image-view');

    let editor = null;
    let textareaFallback = null;
    let revision = '';
    let fileMtime = 0;
    let fileSize = 0;
    let modified = false;
    let editMode = false;
    let saving = false;

    const ext = PATH.split('.').pop().toLowerCase();

    if (!CAN_WRITE) {
        editBtn.remove();
        saveBtn.remove();
    }
    if (!CAN_DOWNLOAD) {
        document.querySelectorAll('.term-actions a').forEach(a => {
            if (a.textContent.trim() === '下载') a.remove();
        });
    }

    function setStatus(text, cls) {
        statusEl.textContent = text;
        dotEl.className = 'term-dot' + (cls ? ' ' + cls : '');
    }

    function updateStatusbar() {
        let text = '';
        if (imageMode()) {
            text = '图片预览 · ' + PATH;
        } else {
            const content = getValue();
            const lines = content === '' ? 0 : content.split('\n').length;
            text = lines + ' 行 · ' + fileSize + ' 字节 · UTF-8 · ' + (editMode ? '编辑模式' : '只读预览');
            if (modified) text += ' · ● 未保存';
        }
        statusbarEl.textContent = text;
    }

    function imageMode() {
        return IMAGE_EXTS.includes(ext);
    }

    function excelMode() {
        return ['xlsx', 'xls'].includes(ext);
    }

    function loadXlsxLib() {
        return new Promise((resolve) => {
            if (window.XLSX) {
                resolve(true);
                return;
            }
            const s = document.createElement('script');
            s.src = XLSX_LIB;
            s.onload = () => resolve(true);
            s.onerror = () => resolve(false);
            document.head.appendChild(s);
        });
    }

    function renderExcel(wb) {
        const wrap = document.getElementById('excel-container');
        wrap.hidden = false;
        const tabs = wb.SheetNames.map((n, i) =>
            '<button class="btn btn-sm' + (i === 0 ? ' active' : '') + '" data-sheet="' + i + '">' + escHtml(n) + '</button>'
        ).join('');
        wrap.innerHTML = '<div class="xlsx-tabs">' + tabs + '</div><div class="xlsx-sheet"></div>';
        const sheetEl = wrap.querySelector('.xlsx-sheet');
        const show = (i) => {
            const ws = wb.Sheets[wb.SheetNames[i]];
            sheetEl.innerHTML = window.XLSX.utils.sheet_to_html(ws);
            wrap.querySelectorAll('.xlsx-tabs .btn').forEach((b, j) => b.classList.toggle('active', j === i));
            const range = window.XLSX.utils.decode_range(ws['!ref'] || 'A1');
            statusbarEl.textContent = 'Excel 预览 · ' + wb.SheetNames[i] + ' · ' + (range.e.r + 1) + ' 行 · 只读';
        };
        wrap.querySelectorAll('.xlsx-tabs .btn').forEach(b =>
            b.addEventListener('click', () => show(parseInt(b.dataset.sheet, 10))));
        show(0);
    }

    function escHtml(s) {
        const d = document.createElement('div');
        d.textContent = s;
        return d.innerHTML;
    }

    function b64decode(b64) {
        const bin = atob(b64);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        return new TextDecoder('utf-8').decode(bytes);
    }

    function b64encode(str) {
        const bytes = new TextEncoder().encode(str);
        let bin = '';
        bytes.forEach(b => bin += String.fromCharCode(b));
        return btoa(bin);
    }

    function getValue() {
        if (editor) return editor.getValue();
        if (textareaFallback) return textareaFallback.value;
        return '';
    }

    function detectLanguage(filename) {
        if (typeof monaco === 'undefined') return 'plaintext';
        const e = filename.split('.').pop().toLowerCase();
        for (const lang of monaco.languages.getLanguages()) {
            if (lang.extensions && lang.extensions.includes('.' + e)) return lang.id;
        }
        return 'plaintext';
    }

    function markModified() {
        if (!editMode) return;
        if (!modified) {
            modified = true;
            updateStatusbar();
        }
    }

    function initMonaco(content) {
        return new Promise((resolve) => {
            if (typeof require === 'undefined') {
                resolve(false);
                return;
            }
            let settled = false;
            const timer = setTimeout(() => { if (!settled) { settled = true; resolve(false); } }, 15000);
            require.config({ paths: { vs: MONACO_BASE } });
            window.MonacoEnvironment = {
                getWorkerUrl: function () {
                    return MONACO_BASE + '/base/worker/workerMain.js';
                }
            };
            require(['vs/editor/editor.main'], function () {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                editor = monaco.editor.create(containerEl, {
                    value: content,
                    language: detectLanguage(PATH),
                    theme: document.documentElement.dataset.theme === 'light' ? 'vs' : 'vs-dark',
                    readOnly: true,
                    automaticLayout: true,
                    fontSize: 14,
                    minimap: { enabled: true },
                    scrollBeyondLastLine: false,
                    renderWhitespace: 'none'
                });
                window.addEventListener('themechange', () => {
                    monaco.editor.setTheme(document.documentElement.dataset.theme === 'light' ? 'vs' : 'vs-dark');
                });
                editor.onDidChangeModelContent(markModified);
                editor.addCommand(monaco.KeyMod.CtrlCmd | monaco.KeyCode.KeyS, function () { doSave(); });
                resolve(true);
            }, function () {
                if (!settled) { settled = true; clearTimeout(timer); resolve(false); }
            });
        });
    }

    function initTextarea(content) {
        textareaFallback = document.createElement('textarea');
        textareaFallback.className = 'editor-fallback';
        textareaFallback.value = content;
        textareaFallback.readOnly = true;
        textareaFallback.spellcheck = false;
        containerEl.innerHTML = '';
        containerEl.appendChild(textareaFallback);
        textareaFallback.addEventListener('input', markModified);
        setStatus('编辑器组件加载失败，已降级为纯文本模式', 'error');
    }

    async function loadFile() {
        setStatus('加载中...');
        saveBtn.disabled = true;
        const res = await fetch(API_BASE + '/read?' + idQs() + '&path=' + encodeURIComponent(PATH));
        const d = await res.json();
        if (!d.ok) {
            setStatus('加载失败: ' + d.message, 'error');
            statusbarEl.textContent = d.message + '（可点击右上角下载查看）';
            editBtn.disabled = true;
            return;
        }
        revision = d.revision;
        fileMtime = d.mtime;
        fileSize = d.size;
        modified = false;
        editMode = false;
        const content = b64decode(d.content);

        if (editor) {
            editor.setValue(content);
            editor.updateOptions({ readOnly: true });
        } else if (textareaFallback) {
            textareaFallback.value = content;
            textareaFallback.readOnly = true;
        } else {
            const ok = await initMonaco(content);
            if (!ok) initTextarea(content);
        }
        editMode = false;
        editBtn.textContent = '编辑';
        editBtn.disabled = false;
        setStatus('已加载', 'connected');
        updateStatusbar();
    }

    async function doSave(force) {
        if (!editMode || saving) return;
        saving = true;
        reloadBtn.disabled = true;
        setStatus('保存中...');
        const body = new URLSearchParams();
        idPairs().forEach(pair => body.set(pair[0], pair[1]));
        if (window.CSRF_TOKEN) body.set('csrf_token', window.CSRF_TOKEN);
        body.set('path', PATH);
        body.set('revision',revision || '');
        body.set('mtime', String(fileMtime));
        const snapshot = getValue();
        body.set('content', b64encode(snapshot));
        if (force) body.set('force', '1');
        if (typeof SUDO_MODE !== 'undefined' && SUDO_MODE) body.set('sudo', '1');
        try {
            const res = await fetch(API_BASE + '/write', { method: 'POST', body });
            const d = await res.json();
            if (res.status === 409 && d.conflict && !force) {
                saving = false;
                reloadBtn.disabled = false;
                if (confirm('该文件在远程已被其他人修改。\n强制覆盖保存吗？')) {
                    return doSave(true);
                }
                setStatus('保存已取消', 'error');
                return;
            }
            if (!d.ok) {
                setStatus('保存失败: ' + d.message, 'error');
                saving = false;
                reloadBtn.disabled = false;
                return;
            }
            revision = d.revision;
            fileMtime = d.mtime;
            fileSize = d.size;
            modified = getValue() !== snapshot;
            setStatus(modified ? '仍有未保存的修改' : '已保存 ' + new Date().toLocaleTimeString(), 'connected');
            updateStatusbar();
        } catch (e) {
            setStatus('保存失败: 网络错误', 'error');
        }
        saving = false;
        reloadBtn.disabled = false;
    }

    if (CAN_WRITE) {
        const historyButton = document.createElement('button');
        historyButton.className = 'btn btn-sm';
        historyButton.textContent = '历史版本';
        reloadBtn.after(historyButton);
        const history = document.createElement('dialog');
        history.className = 'ops-dialog';
        document.body.append(history);
        async function versions(id = 0) {
            const body = new URLSearchParams(idPairs());
            body.set('path',PATH);
            body.set('csrf_token',window.CSRF_TOKEN);
            body.set('op','versions');
            body.set('version',id);
            const result = await (await fetch(API_BASE+'/tools',{method:'POST',body})).json();
            if (!result.ok) throw Error(result.message);
            return result;
        }
        historyButton.onclick = async () => {
            if (saving || (!editor && !textareaFallback)) return;
            try {
                const data = await versions();
                history.innerHTML = '<strong>保存前的备份</strong><p>保留最近 10 份。载入后需要手动保存。</p><div></div><button class="btn">关闭</button>';
                history.querySelector('button').onclick = () => history.close();
                if (!data.versions.length) history.querySelector('div').textContent = '暂无历史版本';
                for (const v of data.versions) {
                    const load = document.createElement('button');
                    load.className = 'command';
                    load.textContent = v.saved_at.slice(0,19)+'  ·  载入 #'+v.id;
                    load.onclick = async () => {
                        if (modified && !confirm('替换当前未保存的内容？')) return;
                        load.disabled = true;
                        try {
                            const old = b64decode((await versions(v.id)).content);
                            if (!history.open) return;
                            if (!editMode) editBtn.click();
                            if (editor) editor.setValue(old);
                            else textareaFallback.value = old;
                            markModified();
                            history.close();
                            setStatus('已载入历史版本，尚未保存');
                        } catch (err) { alert(err.message); }
                        finally { load.disabled = false; }
                    };
                    history.querySelector('div').append(load);
                }
                history.showModal();
            } catch (err) { alert(err.message); }
        };
    }

    saveBtn.addEventListener('click', () => doSave(false));
    reloadBtn.addEventListener('click', () => {
        if (saving) return;
        if (modified && !confirm('有未保存的修改，重新加载将丢失，继续吗？')) return;
        loadFile();
    });
    editBtn.addEventListener('click', () => {
        editMode = !editMode;
        if (editor) editor.updateOptions({ readOnly: !editMode });
        if (textareaFallback) textareaFallback.readOnly = !editMode;
        editBtn.textContent = editMode ? '只读' : '编辑';
        saveBtn.disabled = !editMode;
        updateStatusbar();
    });

    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key === 's') {
            e.preventDefault();
            doSave(false);
        }
    });

    window.addEventListener('beforeunload', (e) => {
        if (modified) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    if (imageMode()) {
        document.getElementById('editor-toolbar').style.display = 'none';
        containerEl.style.display = 'none';
        imageContainerEl.hidden = false;
        imageViewEl.src = DOWNLOAD_URL;
        imageViewEl.onload = () => {
            setStatus('已加载', 'connected');
            statusbarEl.textContent = '图片预览 · ' + imageViewEl.naturalWidth + ' × ' + imageViewEl.naturalHeight;
        };
        imageViewEl.onerror = () => {
            setStatus('图片加载失败', 'error');
            statusbarEl.textContent = '无法加载图片，可尝试下载查看';
        };
        setStatus('加载中...');
    } else if (excelMode()) {
        (async () => {
            document.getElementById('editor-toolbar').style.display = 'none';
            containerEl.style.display = 'none';
            setStatus('加载中...');
            const ok = await loadXlsxLib();
            if (!ok) {
                setStatus('Excel 组件加载失败', 'error');
                statusbarEl.textContent = 'Excel 组件加载失败，可点击右上角下载查看';
                return;
            }
            try {
                const res = await fetch(DOWNLOAD_URL);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const buf = await res.arrayBuffer();
                const wb = window.XLSX.read(buf, { type: 'array' });
                renderExcel(wb);
                setStatus('已加载', 'connected');
            } catch (err) {
                setStatus('Excel 解析失败', 'error');
                statusbarEl.textContent = 'Excel 解析失败，可点击右上角下载查看';
            }
        })();
    } else {
        loadFile();
    }
})();

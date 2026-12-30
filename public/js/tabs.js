(() => {
    const strip = document.getElementById('pane-tabs');
    document.addEventListener('keydown', e => {
        if (!e.altKey || !['KeyN','KeyS','ArrowRight','ArrowLeft'].includes(e.code)) return;
        e.preventDefault();
        if (strip) shortcut(e.code);
        else if (window.parent !== window) window.parent.postMessage({shortcut:e.code}, location.origin);
    });
    if (!strip) return;
    const panes = document.getElementById('panes');
    const split = document.getElementById('dual-pane');
    const tabs = [];
    let active, other;
    function paint() {
        tabs.forEach(t => {
            t.pane.hidden = t !== active && t !== other;
            t.button.setAttribute('aria-pressed',String(t === active));
            t.button.classList.toggle('secondary', t === other);
        });
        split.disabled = tabs.length < 2;
        split.textContent = other ? '退出左右分屏' : '左右分屏';
        active.button.scrollIntoView({block:'nearest',inline:'nearest'});
        if (active.pane.id === 'first-pane') window.fitTerminal?.();
    }
    function choose(t) {
        if (t === other) other = active;
        active = t;
        paint();
    }
    function remove(t) {
        if (!confirm('关闭此标签并结束终端会话？')) return;
        if (t.pane.tagName === 'IFRAME') {
            try { t.pane.contentWindow.closeTerminal?.(); } catch {}
            t.pane.remove();
        } else {
            window.closeTerminal?.();
            t.pane.hidden = true;
        }
        t.button.parentElement.remove();
        tabs.splice(tabs.indexOf(t),1);
        if (!tabs.length) { location.replace('/terminal'); return; }
        other = null;
        choose(t === active ? tabs[0] : active);
    }
    function add(pane, name) {
        const group = document.createElement('div');
        const button = document.createElement('button');
        const close = document.createElement('button');
        button.textContent = name;
        close.textContent = '×';
        close.title = '关闭 '+name;
        const t = {button,pane};
        button.onclick = () => choose(t);
        close.onclick = () => remove(t);
        group.append(button,close);
        strip.append(group);
        tabs.push(t);
        choose(t);
    }
    add(document.getElementById('first-pane'),document.querySelector('.term-info strong').textContent);
    split.onclick = () => {
        other = other ? null : tabs.find(t => t !== active);
        paint();
    };
    const dialog = document.createElement('dialog');
    dialog.className = 'ops-dialog';
    dialog.innerHTML = '<input type="search" placeholder="搜索有权限的机器"><div></div><button class="btn">取消</button>';
    const field = dialog.querySelector('input');
    const list = dialog.querySelector('div');
    document.body.append(dialog);
    dialog.querySelector('button').onclick = () => dialog.close();
    let sequence = 0;
    async function search() {
        const n = ++sequence;
        list.textContent = '加载中…';
        try {
            const res = await fetch('/resources/api/search?q='+encodeURIComponent(field.value));
            const data = await res.json();
            if (sequence !== n) return;
            if (!data.terminal) { list.textContent = '没有终端权限'; return; }
            list.replaceChildren();
            for (const m of data.machines) {
                const b = document.createElement('button');
                b.className = 'command';
                b.textContent = m.name+' · '+m.ssh_user+'@'+m.host;
                b.onclick = () => {
                    const frame = document.createElement('iframe');
                    frame.className = 'terminal-pane';
                    frame.title = m.name;
                    frame.src = '/workspace?view=terminal&pane=1&machine_id='+m.id;
                    panes.append(frame);
                    dialog.close();
                    add(frame,m.name);
                };
                list.append(b);
            }
            if (!list.children.length) list.textContent = '没有匹配的机器';
        } catch { list.textContent = '无法获取机器，请检查登录状态'; }
    }
    let timeout;
    field.oninput = () => { clearTimeout(timeout); timeout=setTimeout(search,200); };
    const open = document.getElementById('new-pane');
    open.onclick = () => { dialog.showModal(); field.select(); search(); };
    function shortcut(code) {
        if (code === 'KeyN') open.click();
        if (code === 'KeyS') split.click();
        if (code === 'ArrowLeft' || code === 'ArrowRight') choose(tabs[(tabs.indexOf(active)+(code==='ArrowLeft'?-1:1)+tabs.length)%tabs.length]);
    }
    window.addEventListener('message', e=>{
        if (e.origin===location.origin && tabs.some(t=>t.pane.contentWindow===e.source)) shortcut(e.data?.shortcut);
    });
})();

(() => {
    const post = async (action, data) => {
        const response = await fetch('/resources/api/' + action, {
            method:'POST', body:new URLSearchParams({...data, csrf_token:window.CSRF_TOKEN})
        });
        if (response.redirected) throw Error('登录已过期');
        const result = await response.json();
        if (!result.ok) throw Error(result.message || '操作失败');
        return result;
    };
    document.addEventListener('click', async event => {
        const button = event.target.closest('[data-mark],[data-sample]');
        if (!button) return;
        event.stopPropagation();
        button.disabled = true;
        const previous = button.textContent;
        try {
            if (button.dataset.mark) {
                await post('toggle',{id:button.dataset.mid,field:button.dataset.mark});
                location.reload();
                return;
            }
            button.textContent = '采集中…';
            const {metrics:m} = await post('sample',{id:button.dataset.sample});
            button.textContent = m.state === 'ok' ? 'CPU '+m.cpu+'% · 内存 '+m.memory+'% · 根盘 '+m.disk+'%' :
                m.state === 'unsupported' ? '系统不支持' : '连接失败';
            button.nextElementSibling.textContent = new Date().toLocaleString();
        } catch (error) {
            button.textContent = previous;
            alert(error.message);
        } finally { button.disabled = false; }
    });
    const dialog = document.createElement('dialog');
    dialog.className = 'ops-dialog';
    dialog.innerHTML = '<input type="search" placeholder="搜索页面、机器名称、地址或账号" aria-label="全局搜索"><div></div><button class="btn btn-sm">关闭</button>';
    document.body.append(dialog);
    const input = dialog.querySelector('input');
    const list = dialog.querySelector('div');
    const navigation = [...document.querySelectorAll('.side nav a')];
    const pages = navigation.map(a=>[a.innerText.trim(),a.href,a.target]);
    const canSearch = navigation.some(a=>['/sftp','/terminal'].includes(a.pathname));
    let sequence = 0;
    function link(text,url,target) {
        const a = document.createElement('a');
        a.textContent = text;
        a.href = url;
        a.target = target;
        a.onclick = () => dialog.close();
        list.append(a);
    }
    async function search() {
        const n = ++sequence;
        const q = input.value.trim().toLowerCase();
        list.replaceChildren();
        for (const page of pages) if (page[0].toLowerCase().includes(q)) link(...page);
        if (!canSearch) return;
        try {
            const response = await fetch('/resources/api/search?q='+encodeURIComponent(q));
            const result = await response.json();
            if (n !== sequence) return;
            for (const machine of result.machines) {
                for (const view of ['terminal','files']) {
                    if (result[view]) link((view==='terminal'?'终端':'文件')+' · '+machine.name+'   '+machine.host,
                        '/workspace?machine_id='+machine.id+'&view='+view,'_blank');
                }
            }
            if (!list.children.length) list.textContent = '没有匹配的资源';
        } catch { if (n === sequence) list.append('无法加载资源'); }
    }
    function open() { dialog.showModal(); input.select(); search(); }
    let timer;
    input.oninput = () => { clearTimeout(timer); timer=setTimeout(search,180); };
    dialog.querySelector('button').onclick = () => dialog.close();
    document.querySelector('.open-search').onclick = open;
    document.addEventListener('keydown', e=>{
        if ((e.ctrlKey||e.metaKey) && e.key.toLowerCase()==='k') {
            e.preventDefault();
            open();
        }
    });
})();

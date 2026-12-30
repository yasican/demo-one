(() => {
    const button = document.getElementById('commands');
    const key = 'ecu.snippets.'+document.body.dataset.user;
    const defaults = ['docker ps','docker compose logs --tail=100','journalctl -n 100 --no-pager','df -h','du -sh .','systemctl --failed','free -h'];
    const dialog = document.createElement('dialog');
    dialog.className='ops-dialog';
    dialog.innerHTML='<strong>常用命令</strong><p>点击填入当前终端，按回车执行。</p><div></div><input placeholder="自定义单行命令，请勿保存密码"><button class="btn btn-primary">保存到本机</button> <button class="btn">关闭</button>';
    document.body.append(dialog);
    const list = dialog.querySelector('div');
    const input = dialog.querySelector('input');
    let custom = [];
    function save(next) {
        try { localStorage.setItem(key,JSON.stringify(next)); custom=next; render(); }
        catch { alert('无法保存到当前浏览器'); }
    }
    function render() {
        list.replaceChildren();
        [...custom,...defaults].forEach((cmd,i)=>{
            const row = document.createElement('div');
            row.className='snippet';
            const b = document.createElement('button');
            b.className='command';
            b.textContent=cmd;
            b.onclick=()=>{
                if (!window.fillCommand(cmd)) return alert('请先连接终端');
                dialog.close();
            };
            row.append(b);
            if (i<custom.length) {
                const del=document.createElement('button');
                del.className='btn btn-sm';
                del.textContent='删除';
                del.onclick=()=>save(custom.filter((_,n)=>n!==i));
                row.append(del);
            }
            list.append(row);
        });
    }
    dialog.querySelector('.btn-primary').onclick=()=>{
        const cmd=input.value.trim();
        if (!cmd || /[\x00-\x1f\x7f]/.test(cmd)) return;
        save([cmd,...custom.filter(s=>s!==cmd)]);
        input.value='';
    };
    dialog.querySelector('button:last-child').onclick=()=>dialog.close();
    button.onclick=()=>{
        if (document.getElementById('view-terminal')?.hidden) document.querySelector('[data-view=terminal]').click();
        try { custom = JSON.parse(localStorage.getItem(key)||'[]'); } catch {}
        render();
        dialog.showModal();
    };
    document.addEventListener('keydown',e=>{ if (e.altKey && e.code==='KeyK') { e.preventDefault(); button.click(); } });
})();

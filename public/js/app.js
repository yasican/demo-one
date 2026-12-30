function applyMachFilter(wrap) {
    const searchEl = wrap.querySelector('.mach-search');
    const q = (searchEl ? searchEl.value : '').trim().toLowerCase();
    const active = wrap.querySelector('.mach-nav-item.active');
    const gids = active ? active.dataset.gids : 'all';
    const gidSet = gids === 'all' ? null : new Set(gids.split(','));
    let visible = 0;
    wrap.querySelectorAll('tr[data-gid]').forEach(tr => {
        const groupOk = gidSet === null || gidSet.has(tr.dataset.gid);
        const textOk = q === '' || tr.textContent.toLowerCase().includes(q);
        const show = groupOk && textOk;
        tr.style.display = show ? '' : 'none';
        if (show) visible++;
    });
    const title = wrap.querySelector('.mach-current');
    if (title) {
        const unit = title.dataset.unit || '台';
        const name = active ? active.dataset.title : '';
        title.textContent = name + '（' + visible + ' ' + unit + '）';
    }
    wrap.querySelector('.no-match').hidden = visible > 0 || !wrap.querySelector('tr[data-gid]');
    wrap.dispatchEvent(new Event('resourcesfiltered'));
}

document.addEventListener('click', function (e) {
    const toggle = e.target.closest('.nav-toggle');
    if (toggle) {
        const branch = toggle.closest('.nav-branch');
        if (branch) branch.classList.toggle('collapsed');
        return;
    }
    const item = e.target.closest('.mach-nav-item');
    if (!item) return;
    if (e.target.closest('a, button')) return;
    const wrap = item.closest('.mach-layout');
    if (!wrap) return;
    wrap.querySelectorAll('.mach-nav-item').forEach(i => i.classList.remove('active'));
    item.classList.add('active');
    applyMachFilter(wrap);
});

document.addEventListener('input', function (e) {
    if (!e.target.classList || !e.target.classList.contains('mach-search')) return;
    const wrap = e.target.closest('.mach-layout');
    if (wrap) applyMachFilter(wrap);
});

document.addEventListener('change', function (e) {
    const cb = e.target.closest('.check-visible');
    if (!cb) return;
    const table = cb.closest('table');
    table.querySelectorAll('tbody tr').forEach(tr => {
        if (tr.style.display !== 'none') {
            const c = tr.querySelector('input[type="checkbox"]');
            if (c) c.checked = cb.checked;
        }
    });
});

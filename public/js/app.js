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
    const gids = item.dataset.gids;
    const gidSet = gids === 'all' ? null : new Set(gids.split(','));
    wrap.querySelectorAll('tr[data-gid]').forEach(tr => {
        tr.style.display = (gidSet === null || gidSet.has(tr.dataset.gid)) ? '' : 'none';
    });
    const title = wrap.querySelector('.mach-current');
    if (title) {
        const visible = [...wrap.querySelectorAll('tr[data-gid]')].filter(tr => tr.style.display !== 'none').length;
        const unit = title.dataset.unit || '台';
        title.textContent = item.dataset.title + '（' + visible + ' ' + unit + '）';
    }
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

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
        tr.toggleAttribute('data-filtered', !show);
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

function resourceBrowser(wrap) {
    const tree = wrap.querySelector('.mach-nav');
    const picker = wrap.querySelector('.group-picker');
    const groups = new Map();
    function expand(open) {
        picker.setAttribute('aria-expanded', String(open));
        tree.classList.toggle('open', open);
    }
    for (const item of tree.querySelectorAll('.mach-nav-item')) {
        groups.set(item.dataset.gids.split(',')[0], item.dataset.title);
        item.tabIndex = 0;
        item.setAttribute('role', 'button');
        item.addEventListener('keydown', event => {
            if (event.target !== item || !['Enter', ' '].includes(event.key)) return;
            event.preventDefault();
            item.click();
        });
    }
    picker.addEventListener('click', () => expand(!tree.classList.contains('open')));
    document.addEventListener('click', event => {
        if (!tree.contains(event.target) && !picker.contains(event.target)) expand(false);
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && tree.classList.contains('open')) {
            expand(false);
            picker.focus();
        }
    });
    wrap.addEventListener('resourcesfiltered', () => expand(false));

    const table = wrap.querySelector('table');
    if (!table || table.querySelector('.check-visible')) return;
    const header = table.tHead.rows[0];
    const col = Array.from(header.cells).findIndex(cell => cell.textContent.trim() === '名称');
    if (col < 0) return;
    const groupHeader = document.createElement('th');
    groupHeader.textContent = '分组';
    header.cells[col].after(groupHeader);
    for (const row of table.tBodies[0].rows) {
        row.insertCell(col + 1).textContent = groups.get(row.dataset.gid) || '未分组';
    }
}

// Pagination only changes visibility, so checked grants on other pages still submit.
function paginateTable(table) {
    const rows = Array.from(table.tBodies[0]?.rows || []);
    if (!rows.length || rows[0].querySelector('[colspan]')) return;

    const scroll = document.createElement('div');
    scroll.className = 'table-scroll';
    table.before(scroll);
    scroll.append(table);

    const storageKey = 'smartfill.rowsPerPage';
    const sizes = [10, 20, 50, 100];
    let size = sizes[0];
    try {
        const saved = Number(localStorage.getItem(storageKey));
        if (sizes.includes(saved)) size = saved;
    } catch {}
    let page = 1;
    let matches = rows;
    let current = [];
    const pager = document.createElement('nav');
    pager.className = 'pagination';
    pager.setAttribute('aria-label', '表格分页');
    pager.innerHTML = '<span aria-live="polite"></span><select aria-label="每页条数"></select><div class="pages"></div>';
    const summary = pager.querySelector('span');
    const select = pager.querySelector('select');
    const pages = pager.querySelector('.pages');
    for (const n of sizes) select.add(new Option(n + ' 条 / 页', n));
    select.value = String(size);
    scroll.after(pager);

    const all = table.querySelector('.check-visible');
    function updateSelection() {
        if (!all) return;
        const count = current.filter(row => row.querySelector('input[type=checkbox]').checked).length;
        all.disabled = !current.length;
        all.checked = count > 0 && count === current.length;
        all.indeterminate = count > 0 && count < current.length;
    }
    if (all) {
        table.addEventListener('change', event => {
            if (event.target === all) {
                for (const row of current) row.querySelector('input[type=checkbox]').checked = all.checked;
            }
            updateSelection();
        });
    }

    function render() {
        const total = Math.max(1, Math.ceil(matches.length / size));
        page = Math.min(page, total);
        const start = (page - 1) * size;
        current.forEach(row => row.hidden = true);
        current = matches.slice(start, start + size);
        current.forEach(row => row.hidden = false);
        updateSelection();
        pager.hidden = rows.length <= sizes[0];
        summary.textContent = current.length
            ? (start + 1) + '–' + (start + current.length) + ' / 共 ' + matches.length + ' 条'
            : '共 0 条';
        pages.replaceChildren();
        function addPage(text, number, disabled = false) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = text;
            button.disabled = disabled;
            if (number === page) button.setAttribute('aria-current', 'page');
            button.addEventListener('click', () => {
                page = number;
                render();
                if (scroll.getBoundingClientRect().top < 0) scroll.scrollIntoView({block: 'start'});
                pages.querySelector('[aria-current]').focus({preventScroll: true});
            });
            pages.append(button);
        }
        addPage('上一页', page - 1, page === 1);
        let last = 0;
        for (let i = 1; i <= total; i++) {
            if (total > 7 && i !== 1 && i !== total && Math.abs(i - page) > 1) continue;
            if (i > last + 1) pages.append('…');
            addPage(String(i), i);
            last = i;
        }
        addPage('下一页', page + 1, page === total);
    }
    select.addEventListener('change', () => {
        size = Number(select.value);
        try { localStorage.setItem(storageKey, String(size)); } catch {}
        page = 1;
        render();
        if (scroll.getBoundingClientRect().top < 0) scroll.scrollIntoView({block: 'start'});
    });
    table.closest('.mach-layout')?.addEventListener('resourcesfiltered', () => {
        matches = rows.filter(row => !row.hasAttribute('data-filtered'));
        page = 1;
        render();
    });
    rows.forEach(row => row.hidden = true);
    const active = rows.findIndex(row => row.classList.contains('row-active'));
    if (active >= 0) page = Math.floor(active / size) + 1;
    render();
}

document.querySelectorAll('.mach-layout').forEach(resourceBrowser);
document.querySelectorAll('.console .table:not(#qd-table)').forEach(paginateTable);

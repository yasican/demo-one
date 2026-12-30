(() => {
    const root = document.documentElement;
    const key = 'smartfill.console.layout';
    const modes = ['list', 'grid', 'focus'];
    let mode = 'list';
    try {
        const saved = localStorage.getItem(key);
        if (modes.includes(saved)) mode = saved;
    } catch {}
    root.dataset.layout = mode;

    function create(tag, cls, text) {
        const el = document.createElement(tag);
        el.className = cls;
        if (text) el.textContent = text;
        return el;
    }

    function resourceBrowser(wrap) {
        const tree = wrap.querySelector('.mach-nav');
        const picker = wrap.querySelector('.group-picker');
        const content = wrap.querySelector('.mach-content');
        const table = content.querySelector('table');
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
        if (!table || table.querySelector('.check-visible')) return;

        prepareRows(wrap, content, table, groups);
    }

    function recordBrowser(table) {
        if (!table.tHead || !table.tBodies[0]?.rows.length || table.querySelector('td[colspan]')) return;
        const wrap = create('div', 'record-browser');
        const content = create('div', 'mach-content');
        table.before(wrap);
        wrap.append(content);
        content.append(table);
        prepareRows(wrap, content, table);
    }

    function prepareRows(wrap, content, table, groups) {
        const rows = Array.from(table.tBodies[0].rows);
        if (!rows.length) return;
        // Keep the original cells and controls, including form tokens and permission checks.
        const headers = Array.from(table.tHead.rows[0].cells, th => th.textContent.trim());
        const nameCol = groups ? headers.indexOf('名称') : Number(table.dataset.recordTitle);
        const addressCol = groups ? headers.indexOf('地址') : Number(table.dataset.recordSubtitle);
        const actionCol = headers.indexOf('操作');
        if (nameCol < 0 || addressCol < 0) return;
        wrap.classList.add('resource-browser');
        const index = create('div', 'resource-index');
        index.setAttribute('aria-label', '选择资源');
        content.before(index);
        let selected = rows[0];

        function select(row) {
            selected = row;
            for (const [i, entry] of rows.entries()) {
                entry.classList.toggle('chosen', entry === row);
                index.children[i].setAttribute('aria-pressed', String(entry === row));
            }
        }

        rows.forEach((row, i) => {
            const name = row.cells[nameCol];
            const address = row.cells[addressCol];
            const group = groups ? (groups.get(row.dataset.gid) || '未分组') : '#' + row.cells[0].textContent.trim();
            const button = create('button', 'resource-choice');
            button.type = 'button';
            button.append(create('span', 'choice-id', String(i + 1).padStart(2, '0')),
                create('strong', '', name.textContent), create('small', '', address.textContent));
            button.addEventListener('click', () => select(row));
            index.append(button);
            Array.from(row.cells).forEach((cell, col) => {
                cell.dataset.label = headers[col];
                if (col !== nameCol && col !== actionCol && !cell.childElementCount && !cell.textContent.trim()) cell.textContent = '—';
            });
            name.classList.add('resource-name');
            name.prepend(create('span', 'resource-symbol'));
            name.append(create('small', 'resource-group', group));
            if (groups) address.classList.add('resource-address');
            else row.cells[0].classList.add('record-id');
            if (actionCol >= 0) row.cells[actionCol].classList.add('resource-actions');
            row.dataset.tint = String(Array.from(group).reduce((n, ch) => n + ch.codePointAt(0), 0) % 5);
        });

        select(selected);
        if (!groups) return;
        wrap.addEventListener('resourcesfiltered', () => {
            rows.forEach((row, i) => { index.children[i].hidden = row.style.display === 'none'; });
            if (!selected || selected.style.display === 'none') {
                select(rows.find(row => row.style.display !== 'none'));
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        const options = document.querySelectorAll('.view-options button');
        function change(next) {
            root.dataset.layout = next;
            options.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.mode === next)));
        }
        options.forEach(button => button.addEventListener('click', () => {
            change(button.dataset.mode);
            try { localStorage.setItem(key, button.dataset.mode); } catch {}
        }));
        change(mode);
        document.querySelectorAll('.mach-layout').forEach(resourceBrowser);
        document.querySelectorAll('table[data-record-title]').forEach(recordBrowser);
    });
})();

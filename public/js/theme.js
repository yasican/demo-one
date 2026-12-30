(() => {
    const key = 'smartfill.theme';
    const root = document.documentElement;
    function preference() {
        try { return localStorage.getItem(key) === 'light' ? 'light' : 'dark'; }
        catch { return root.dataset.theme || 'dark'; }
    }

    // Apply the preference before CSS loads, including in newly opened workspaces.
    root.dataset.theme = preference();

    function apply(theme) {
        const changed = root.dataset.theme !== theme;
        root.dataset.theme = theme;
        const label = theme === 'light' ? '切换到深色模式' : '切换到浅色模式';
        for (const button of document.querySelectorAll('.theme-toggle')) {
            button.title = label;
            button.setAttribute('aria-label', label);
            button.querySelector('span').textContent = theme === 'light' ? '深色模式' : '浅色模式';
        }
        if (changed) window.dispatchEvent(new Event('themechange'));
    }

    document.addEventListener('DOMContentLoaded', () => {
        for (const button of document.querySelectorAll('.theme-toggle')) {
            button.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true">'
                + '<path class="sun" d="M17 12a5 5 0 1 1-10 0 5 5 0 1 1 10 0M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/>'
                + '<path class="moon" d="M21 13A9 9 0 1 1 11 3a7 7 0 0 0 10 10Z"/></svg><span></span>';
            button.addEventListener('click', () => {
                const next = root.dataset.theme === 'light' ? 'dark' : 'light';
                apply(next);
                try { localStorage.setItem(key, next); }
                catch { /* Private browsing may only allow a page-local preference. */ }
            });
        }
        apply(preference());
        window.addEventListener('storage', event => {
            if (event.key === key || event.key === null) apply(preference());
        });
        window.addEventListener('pageshow', event => {
            if (event.persisted) apply(preference());
        });
    });
})();

(function () {
    const filesView = document.getElementById('view-files');
    const termView = document.getElementById('view-terminal');
    const btns = document.querySelectorAll('.ws-switch [data-view]');

    function setMode(mode) {
        if (!filesView) mode = 'terminal';
        if (!termView) mode = 'files';
        if (mode === 'split' && (!filesView || !termView)) {
            mode = filesView ? 'files' : 'terminal';
        }
        const showFiles = mode === 'files' || mode === 'split';
        const showTerm = mode === 'terminal' || mode === 'split';
        if (termView) {
            termView.classList.remove('ws-offscreen');
            termView.hidden = !showTerm;
        }
        if (filesView) {
            filesView.hidden = !showFiles;
        }
        btns.forEach(b => b.classList.toggle('active', b.dataset.view === mode));
        window.FILES_VIEW_ACTIVE = showFiles;
        if (showTerm) {
            if (window.terminalEnsure) {
                window.terminalEnsure();
            } else if (window.fitTerminal) {
                setTimeout(() => window.fitTerminal(), 30);
            }
        }
    }

    btns.forEach(b => b.addEventListener('click', () => setMode(b.dataset.view)));

    setMode(typeof INITIAL_VIEW !== 'undefined' ? INITIAL_VIEW : 'files');
})();

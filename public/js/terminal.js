(function () {
    const statusEl = document.getElementById('terminal-status');
    const dotEl = document.getElementById('term-dot');
    const fsBtn = document.getElementById('btn-fullscreen');
    const containerEl = document.getElementById('terminal-container');
    const inWorkspace = !!document.getElementById('view-terminal');

    let term = null;
    let fit = null;
    let ws = null;
    let authed = false;

    function setStatus(text, cls) {
        statusEl.textContent = text;
        dotEl.className = 'term-dot' + (cls ? ' ' + cls : '');
    }

    function sendResize() {
        if (ws && ws.readyState === WebSocket.OPEN && authed && term) {
            ws.send(JSON.stringify({ type: 'resize', cols: term.cols, rows: term.rows }));
        }
    }

    function refit() {
        if (!fit) return;
        try { fit.fit(); } catch (e) {}
        sendResize();
    }

    window.fitTerminal = refit;

    function initTerm() {
        if (term) return;
        term = new Terminal({
            cursorBlink: true,
            fontSize: 14,
            fontFamily: 'Menlo, Consolas, "Courier New", monospace',
            lineHeight: 1.2,
            theme: { background: '#000000' }
        });
        fit = new FitAddon.FitAddon();
        term.loadAddon(fit);
        term.open(containerEl);
        try { fit.fit(); } catch (e) {}
        term.onData((data) => {
            if (ws && ws.readyState === WebSocket.OPEN) {
                const bytes = new TextEncoder().encode(data);
                let bin = '';
                bytes.forEach(b => bin += String.fromCharCode(b));
                ws.send(JSON.stringify({ type: 'input', data: btoa(bin) }));
            }
        });
    }

    function connect() {
        if (ws) return;
        setStatus('已建立通道，正在登录目标机...');
        ws = new WebSocket(WS_URL);

        ws.onopen = () => {
            ws.send(JSON.stringify({
                token: WS_TOKEN,
                machine_id: MACHINE_ID,
                cols: term.cols,
                rows: term.rows,
                sudo: (typeof SUDO_MODE !== 'undefined' && SUDO_MODE) ? 1 : 0,
                sudo_password: (typeof SUDO_PASSWORD !== 'undefined') ? SUDO_PASSWORD : ''
            }));
        };

        ws.onmessage = (ev) => {
            let msg;
            try {
                msg = JSON.parse(ev.data);
            } catch (e) {
                return;
            }
            if (msg.type === 'ready') {
                authed = true;
                setStatus('已连接', 'connected');
                sendResize();
            } else if (msg.type === 'data') {
                term.write(Uint8Array.from(atob(msg.data), c => c.charCodeAt(0)));
            } else if (msg.type === 'error') {
                setStatus('错误: ' + msg.message, 'error');
                term.writeln('\r\n\x1b[31m[连接失败] ' + msg.message + '\x1b[0m');
            }
        };

        ws.onclose = () => {
            authed = false;
            setStatus('连接已关闭', 'error');
            term.writeln('\r\n\x1b[33m[会话已结束]\x1b[0m');
        };

        ws.onerror = () => {
            setStatus('WebSocket 连接失败', 'error');
        };
    }

    window.terminalEnsure = function () {
        initTerm();
        connect();
        requestAnimationFrame(refit);
    };

    if (!inWorkspace || (typeof INITIAL_VIEW !== 'undefined' && INITIAL_VIEW !== 'files')) {
        window.terminalEnsure();
    } else {
        setStatus('未连接');
    }

    window.addEventListener('resize', () => {
        const v = document.getElementById('view-terminal');
        if (v && v.hidden) return;
        refit();
    });

    fsBtn.addEventListener('click', () => {
        if (document.fullscreenElement) {
            document.exitFullscreen();
        } else {
            document.documentElement.requestFullscreen();
        }
    });

    document.addEventListener('fullscreenchange', () => {
        fsBtn.textContent = document.fullscreenElement ? '退出全屏' : '全屏';
        setTimeout(refit, 100);
    });

    window.addEventListener('load', () => setTimeout(refit, 100));
})();

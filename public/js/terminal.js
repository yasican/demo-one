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
    let started = false;
    let resumeKey = '';
    let retryTimer;
    let retryUntil = 0;
    let delay = 1000;
    let leaving = false;

    function retryDetached() {
        if (!resumeKey || leaving || !login.hidden) return false;
        if (!retryUntil) retryUntil = Date.now() + 300000;
        if (Date.now() + delay >= retryUntil) return false;
        setStatus('连接中断，正在恢复原会话…', 'error');
        retryTimer = setTimeout(() => {
            if (leaving) return;
            if (Date.now() < retryUntil) return connect();
            reconnect.hidden = false;
            setStatus('恢复超时，请重新连接', 'error');
        }, delay);
        delay = Math.min(10000, delay * 2);
        return true;
    }

    window.addEventListener('beforeunload', () => {
        leaving = true;
        clearTimeout(retryTimer);
        if (ws) ws.close();
    });
    const reconnect = document.getElementById('btn-reconnect');
    const login = document.getElementById('term-login');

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

    // Only real terminal activity should keep the browser session alive.
    let lastActivity = Date.now();
    function touchSession() {
        if (Date.now() - lastActivity < 300000) return;
        lastActivity = Date.now();
        const socket = ws;
        fetch('/terminal/api/token', {
            method: 'POST',
            body: new URLSearchParams({ csrf_token: window.CSRF_TOKEN, activity: '1' })
        }).then(response => {
            if (ws !== socket || !authed) return;
            if (response.status === 401 || response.redirected) {
                login.hidden = false;
                socket.close();
            }
        }).catch(() => { /* A transient HTTP error need not interrupt SSH. */ });
    }

    const stats = document.getElementById('term-stats');
    let connectedAt = 0;
    let pingSent = 0;
    let latency = '—';
    window.closeTerminal = () => {
        leaving = true;
        clearTimeout(retryTimer);
        if (authed && ws?.readyState === WebSocket.OPEN) ws.send(JSON.stringify({type:'quit'}));
        ws?.close();
    };
    window.fillCommand = command => {
        if (!authed || !term || /[\x00-\x1f\x7f]/.test(command)) return false;
        term.paste(command);
        term.focus();
        return true;
    };
    if (typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(() => {
            if (containerEl.clientWidth) requestAnimationFrame(refit);
        }).observe(containerEl);
        setInterval(() => {
            if (!authed || !ws || ws.readyState !== WebSocket.OPEN) return;
            const elapsed = Math.floor((Date.now()-connectedAt)/1000);
            const duration = [Math.floor(elapsed/3600),Math.floor(elapsed/60)%60,elapsed%60].map(v=>String(v).padStart(2,'0')).join(':');
            stats.textContent = '连接时长 '+duration+'　·　WebSocket '+latency+'　·　'+term.cols+' × '+term.rows+'　·　UTF-8';
            if (performance.now()-pingSent>5000 || !pingSent) {
                pingSent = performance.now();
                ws.send(JSON.stringify({type:'ping'}));
            }
        },1000);
    }

    function terminalTheme() {
        if (document.documentElement.dataset.theme === 'light') {
            return {
                background: '#ffffff', foreground: '#192d3b', cursor: '#007363',
                cursorAccent: '#ffffff', selectionBackground: '#c5e8ef',
                black: '#1e293b', red: '#ae233a', green: '#087147', yellow: '#945500',
                blue: '#215ab1', magenta: '#8641a4', cyan: '#006e7c', white: '#566674',
                brightBlack: '#657382', brightRed: '#cb2537', brightGreen: '#008149',
                brightYellow: '#ad5b00', brightBlue: '#155ed1', brightMagenta: '#9734bd',
                brightCyan: '#007987', brightWhite: '#35485a'
            };
        }
        return { background: '#080e14', foreground: '#dde9f3', cursor: '#60e4c2', selectionBackground: '#264c59' };
    }

    window.addEventListener('themechange', () => {
        if (term) term.options.theme = terminalTheme();
    });

    function initTerm() {
        if (term) return;
        term = new Terminal({
            cursorBlink: true,
            fontSize: 14,
            fontFamily: 'Menlo, Consolas, "Courier New", monospace',
            lineHeight: 1.2,
            theme: terminalTheme()
        });
        fit = new FitAddon.FitAddon();
        term.loadAddon(fit);
        term.open(containerEl);
        try { fit.fit(); } catch (e) {}
        term.onData((data) => {
            if (authed && ws && ws.readyState === WebSocket.OPEN) {
                touchSession();
                const bytes = new TextEncoder().encode(data);
                let bin = '';
                bytes.forEach(b => bin += String.fromCharCode(b));
                ws.send(JSON.stringify({ type: 'input', data: btoa(bin) }));
            }
        });
    }

    function connect(retried = false) {
        if (ws) return;
        started = true;
        reconnect.hidden = true;
        login.hidden = true;
        setStatus('正在连接…');
        let fatal = false;
        let failed = false;
        let expired = false;
        function fail(message) {
            if (resumeKey && !fatal && login.hidden) return;
            failed = true;
            setStatus(message, 'error');
            term.writeln('\r\n\x1b[31m[连接失败] ' + message + '\x1b[0m');
        }

        try {
            ws = new WebSocket(WS_URL);
        } catch {
            fail('无法建立 WebSocket 连接');
            reconnect.hidden = false;
            return;
        }
        const socket = ws;
        const request = new AbortController();
        const timeout = setTimeout(() => {
            fail('终端连接超时');
            socket.close();
        }, 45000);

        socket.onopen = async () => {
            setStatus('正在验证登录…');
            try {
                const response = await fetch('/terminal/api/token', {
                    method: 'POST',
                    body: new URLSearchParams({ csrf_token: window.CSRF_TOKEN }),
                    signal: request.signal
                });
                if (socket.readyState !== WebSocket.OPEN) return;
                if (response.status === 401 || response.redirected) {
                    login.hidden = false;
                    fail('登录已失效，请重新登录');
                    socket.close();
                    return;
                }
                const result = await response.json();
                if (socket.readyState !== WebSocket.OPEN) return;
                if (!response.ok || !result.token) {
                    fatal = response.status < 500;
                    fail(result.message || '登录验证失败');
                    socket.close();
                    return;
                }
                setStatus('正在登录目标机…');
                socket.send(JSON.stringify({
                    token: result.token, machine_id: MACHINE_ID,
                    cols: term.cols, rows: term.rows,
                    resume: resumeKey, sudo: SUDO_MODE ? 1 : 0,
                    sudo_password: resumeKey ? '' : SUDO_PASSWORD
                }));
            } catch {
                if (socket.readyState !== WebSocket.OPEN) return;
                fail('无法获取终端凭证');
                socket.close();
            }
        };

        socket.onmessage = (ev) => {
            let msg;
            try { msg = JSON.parse(ev.data); } catch { return; }
            if (msg.type === 'ready') {
                clearTimeout(timeout);
                if (!resumeKey) connectedAt = Date.now();
                authed = true;
                resumeKey = msg.resume || '';
                retryUntil = 0;
                delay = 1000;
                setStatus('已连接', 'connected');
                sendResize();
                term.focus();
            } else if (msg.type === 'pong') {
                latency = Math.round(performance.now()-pingSent)+' ms';
            } else if (msg.type === 'data') {
                term.write(Uint8Array.from(atob(msg.data), c => c.charCodeAt(0)));
            } else if (msg.type === 'error') {
                expired = !authed && !retried && msg.message === 'Token expired';
                fatal = !expired && msg.code !== 'resume_pending';
                if (fatal) fail(msg.message);
                socket.close();
            }
        };

        socket.onclose = () => {
            clearTimeout(timeout);
            request.abort();
            ws = null;
            stats.textContent = '未连接 · UTF-8';
            latency = '—';
            pingSent = 0;
            authed = false;
            if (leaving) return;
            if (expired) return connect(true);
            if (!fatal && retryDetached()) return;
            if (!login.hidden) {
                setStatus('登录已失效，请重新登录', 'error');
            } else if (!failed) {
                setStatus('连接已关闭', 'error');
                term.writeln('\r\n\x1b[33m[会话已结束]\x1b[0m');
            }
            reconnect.hidden = !login.hidden;
        };

        socket.onerror = () => {
            if (!failed) fail('WebSocket 连接失败');
        };
    }

    reconnect.addEventListener('click', () => {
        if (document.getElementById('view-terminal')?.hidden) {
            document.querySelector('[data-view="terminal"]').click();
        }
        clearTimeout(retryTimer);
        resumeKey = '';
        retryUntil = 0;
        delay = 1000;
        term.reset();
        connect();
    });

    window.terminalEnsure = function () {
        initTerm();
        if (!started) connect();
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

const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const vm = require('node:vm');

function workspace(status = 200) {
    const elements = {};
    const sockets = [];
    const requests = [];
    const element = id => elements[id] ??= {
        hidden: true,
        addEventListener(event, callback) { this[event] = callback; }
    };
    class Socket {
        static OPEN = 1;
        readyState = 1;
        sent = [];
        constructor() { sockets.push(this); }
        send(data) { this.sent.push(JSON.parse(data)); }
        close() { this.readyState = 3; this.onclose(); }
        receive(msg) { this.onmessage({ data: JSON.stringify(msg) }); }
    }
    let terminal;
    const window = { CSRF_TOKEN: 'csrf', addEventListener(event, callback) { this[event] = callback; } };
    const timers = new Map();
    const context = {
        window, document: { documentElement: { dataset: { theme: 'dark' } }, getElementById: element, addEventListener() {} },
        INITIAL_VIEW: 'files', MACHINE_ID: 1, WS_URL: 'ws://test',
        SUDO_MODE: false, SUDO_PASSWORD: '', WebSocket: Socket,
        AbortController, URLSearchParams,
        setTimeout(fn, ms) { timers.set(fn, ms); return fn; },
        clearTimeout(fn) { timers.delete(fn); },
        requestAnimationFrame() {},
        Terminal: class {
            constructor(options) { terminal = this; this.options = options; }
            paste(value) { this.pasted = value; }
            loadAddon() {} open() {} onData() {} writeln() {} reset() {} focus() {}
        },
        FitAddon: { FitAddon: class { fit() {} } },
        async fetch(path, options) {
            assert.equal(path, '/terminal/api/token');
            assert.equal(options.body.get('csrf_token'), 'csrf');
            requests.push(options);
            return { status, ok: status === 200, json: async () => ({ token: 'ticket-' + requests.length }) };
        }
    };
    vm.runInNewContext(readFileSync(__dirname + '/../public/js/terminal.js', 'utf8'), context);
    element('view-terminal').hidden = false;
    return {
        window, get terminal() { return terminal; },
        timers, sockets, requests, element, open: window.terminalEnsure,
        changeTheme(theme) {
            context.document.documentElement.dataset.theme = theme;
            window.themechange();
            return terminal.options.theme;
        }
    };
}

test('file view waits, duplicate switches reuse connection, manual reconnect renews token', async () => {
    const w = workspace();
    assert.equal(w.sockets.length, 0);
    w.open();
    w.open();
    assert.equal(w.sockets.length, 1);
    assert.equal(w.requests.length, 0);
    const first = w.sockets[0];
    await first.onopen();
    assert.equal(first.sent[0].token, 'ticket-1');
    first.receive({ type: 'ready' });
    first.close();
    w.open();
    assert.equal(w.sockets.length, 1);
    w.element('btn-reconnect').click();
    await w.sockets[1].onopen();
    assert.equal(w.sockets[1].sent[0].token, 'ticket-2');
    w.sockets[1].close();
});

test('expired handshake retries once only', async () => {
    const w = workspace();
    w.open();
    for (let i = 0; i < 2; i++) {
        await w.sockets[i].onopen();
        w.sockets[i].receive({ type: 'error', message: 'Token expired' });
    }
    assert.equal(w.sockets.length, 2);
    assert.equal(w.requests.length, 2);
    assert.equal(w.element('btn-reconnect').hidden, false);
});

test('expired browser session prompts login without sending SSH data', async () => {
    const w = workspace(401);
    w.open();
    await w.sockets[0].onopen();
    assert.equal(w.element('term-login').hidden, false);
    assert.equal(w.element('btn-reconnect').hidden, true);
    assert.equal(w.sockets[0].sent.length, 0);
});

test('changing themes keeps the authenticated terminal connected', async () => {
    const w = workspace();
    w.open();
    const socket = w.sockets[0];
    await socket.onopen();
    socket.receive({ type: 'ready' });
    assert.equal(w.changeTheme('light').background, '#ffffff');
    assert.equal(w.changeTheme('dark').background, '#080e14');
    assert.equal(socket.readyState, 1);
    assert.equal(w.sockets.length, 1);
    assert.equal(w.requests.length, 1);
    socket.close();
});

test('network loss resumes the same SSH session with a fresh token; forced close stops retries', async () => {
    const w = workspace();
    w.open();
    const first = w.sockets[0];
    await first.onopen();
    first.receive({ type: 'ready', resume: 'session-1' });
    first.close();
    const [[retry, delay]] = w.timers;
    assert.equal(delay, 1000);
    w.timers.delete(retry);
    retry();
    const second = w.sockets[1];
    await second.onopen();
    assert.equal(second.sent[0].token, 'ticket-2');
    assert.equal(second.sent[0].resume, 'session-1');
    second.receive({ type: 'ready', resume: 'session-1' });
    second.receive({ type: 'error', message: '会话已被管理员关闭' });
    assert.equal(w.timers.size, 0);
    assert.equal(w.element('btn-reconnect').hidden, false);
});

test('snippets paste one line only and closing a tab ends the session without resuming', async () => {
    const w = workspace();
    w.open();
    const socket = w.sockets[0];
    await socket.onopen();
    assert.equal(w.window.fillCommand('df -h'), false);
    socket.receive({type:'ready', resume:'resume-key'});
    assert.equal(w.window.fillCommand('df -h\n'), false);
    assert.equal(w.window.fillCommand('df -h'), true);
    assert.equal(w.terminal.pasted, 'df -h');
    w.window.closeTerminal();
    assert.equal(socket.sent.at(-1).type, 'quit');
    assert.equal(socket.readyState, 3);
    assert.equal(w.timers.size, 0);
});

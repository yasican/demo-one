window.askSudoPassword = function (title) {
    return new Promise(function (resolve) {
        const overlay = document.createElement('div');
        overlay.className = 'sudo-overlay';
        overlay.innerHTML =
            '<div class="sudo-dialog">' +
            '<h3>以 root 身份进入</h3>' +
            '<p class="sudo-desc">「' + (title || '') + '」将以 sudo -s 提权操作，请输入 sudo 密码（通常与 SSH 登录密码相同）</p>' +
            '<input type="password" class="sudo-input" placeholder="sudo 密码" autocomplete="off">' +
            '<div class="sudo-actions">' +
            '<button class="btn" data-x="cancel">取消</button>' +
            '<button class="btn btn-primary" data-x="ok">确定</button>' +
            '</div></div>';
        document.body.appendChild(overlay);
        const input = overlay.querySelector('.sudo-input');
        input.focus();

        function done(val) {
            overlay.remove();
            resolve(val);
        }

        overlay.querySelector('[data-x="cancel"]').addEventListener('click', () => done(null));
        overlay.querySelector('[data-x="ok"]').addEventListener('click', () => done(input.value));
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') done(input.value);
            if (e.key === 'Escape') done(null);
        });
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay) done(null);
        });
    });
};

window.openSudoPost = function (url, machineId, password, extra) {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = url;
    form.target = '_blank';
    const fields = [['machine_id', machineId], ['sudo_password', password]];
    if (window.CSRF_TOKEN) fields.push(['csrf_token', window.CSRF_TOKEN]);
    if (extra) {
        for (const k in extra) fields.push([k, extra[k]]);
    }
    fields.forEach(function (pair) {
        const i = document.createElement('input');
        i.type = 'hidden';
        i.name = pair[0];
        i.value = pair[1];
        form.appendChild(i);
    });
    document.body.appendChild(form);
    form.submit();
    form.remove();
};

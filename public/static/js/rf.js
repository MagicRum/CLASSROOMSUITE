/* 功能模块通用交互：POST 提交、提示、表单拦截 */
(function () {
    window.rfPost = function (url, data) {
        var fd;
        if (data instanceof FormData) {
            fd = data;
        } else {
            fd = new FormData();
            Object.keys(data || {}).forEach(function (k) {
                var v = data[k];
                if (Array.isArray(v)) {
                    v.forEach(function (x) { fd.append(k + '[]', x); });
                } else {
                    fd.append(k, v);
                }
            });
        }
        return fetch(url, {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json(); });
    };

    window.rfMsg = function (msg, ok) {
        var el = document.getElementById('rf-toast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'rf-toast';
            el.className = 'rf-toast';
            document.body.appendChild(el);
        }
        el.style.borderColor = ok === false ? 'rgba(239,68,68,.6)' : 'rgba(168,85,247,.55)';
        el.textContent = msg;
        el.classList.add('show');
        clearTimeout(window.__rfToastTimer);
        window.__rfToastTimer = setTimeout(function () { el.classList.remove('show'); }, 2600);
    };

    window.rfSubmit = function (form, url, reload) {
        var btn = form.querySelector('button[type="submit"]');
        if (btn) { btn.disabled = true; }
        return rfPost(url, new FormData(form)).then(function (res) {
            if (btn) { btn.disabled = false; }
            rfMsg(res.msg, res.code === 1);
            if (res.code === 1) {
                if (res.url) {
                    setTimeout(function () { location.href = res.url; }, 500);
                } else if (reload !== false) {
                    setTimeout(function () { location.reload(); }, 650);
                }
            }
            return res;
        }).catch(function () {
            if (btn) { btn.disabled = false; }
            rfMsg('网络异常，请稍后重试', false);
        });
    };

    window.rfConfirmPost = function (url, data, msg) {
        if (!confirm(msg || '确认执行该操作？')) { return; }
        rfPost(url, data).then(function (res) {
            rfMsg(res.msg, res.code === 1);
            if (res.code === 1) { setTimeout(function () { location.reload(); }, 600); }
        });
    };
})();

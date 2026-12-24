(() => {
    const dialog = document.getElementById('launch-chat');
    const thread = dialog.querySelector('.lc-thread');
    const form = dialog.querySelector('form');
    const input = form.elements.body;
    const error = dialog.querySelector('[role=alert]');
    const refresh = dialog.querySelector('[data-refresh]');
    const loadMore = dialog.querySelector('[data-load-more]');
    const close = dialog.querySelector('[data-close]');
    const send = form.querySelector('[type=submit]');
    let active;
    let sending = false;
    let request;
    let comments = [];
    let hasMore = false;

    function showError(message) {
        error.textContent = message;
        error.hidden = !message;
    }

    function render(list) {
        thread.textContent = list.length ? '' : '暂无留言，可在下方同步进度。';
        for (const comment of list) {
            const entry = document.createElement('article');
            if (comment.role === '助理') entry.className = 'lc-assistant';
            const by = document.createElement('small');
            by.textContent = comment.role + ' · ' + comment.name + '　' + comment.time;
            const body = document.createElement('div');
            body.textContent = comment.body;
            entry.append(by, body);
            thread.append(entry);
        }
        thread.scrollTop = thread.scrollHeight;
        loadMore.hidden = !hasMore;
        active.querySelector('b').textContent = list.length;
        const last = list[list.length - 1];
        active.querySelector('span').textContent = last ? last.name + '：' + last.body.slice(0, 45) : '';
    }

    async function sync(post, older = false) {
        const button = active;
        const controller = new AbortController();
        request = controller;
        const timer = setTimeout(() => controller.abort(), 20000);
        sending = post;
        refresh.disabled = send.disabled = loadMore.disabled = true;
        close.disabled = input.readOnly = post;
        send.textContent = post ? '发送中…' : '发送留言';
        showError('');
        try {
            const url = new URL(button.dataset.discussion, window.location.origin);
            if (older && comments.length) url.searchParams.set('before_id', comments[0].id);
            const response = await fetch(url, {
                signal: controller.signal,
                method: post ? 'POST' : 'GET',
                body: post ? new FormData(form) : undefined,
                headers: { Accept: 'application/json' },
                redirect: 'error'
            });
            if (request !== controller) return;
            if (!response.ok) {
                const data = await response.json().catch(() => ({}));
                if (request !== controller) return;
                showError(data.errors?.body?.[0] || (response.status === 403 ? '没有权限查看此需求。' : '请求失败，请刷新页面后重试。'));
                return;
            }
            const data = await response.json();
            if (request !== controller) return;
            const incoming = data.comments || [];
            comments = older ? incoming.concat(comments) : incoming;
            hasMore = !!data.has_more;
            render(comments);
            if (post) input.value = '';
        } catch {
            if (request === controller) showError(post ? '未确认发送结果，请先刷新留言再重试。' : '读取失败，请点击刷新重试。');
        } finally {
            clearTimeout(timer);
            if (request === controller) {
                request = null;
                if (error.textContent && thread.textContent === '正在读取留言…') thread.textContent = '';
                sending = refresh.disabled = send.disabled = loadMore.disabled = close.disabled = input.readOnly = false;
                send.textContent = '发送留言';
            }
        }
    }

    document.addEventListener('click', event => {
        const button = event.target.closest('[data-discussion]');
        if (!button) return;
        active = button;
        comments = [];
        hasMore = false;
        dialog.querySelector('.lc-subject').textContent = button.dataset.subject;
        input.value = '';
        thread.textContent = '正在读取留言…';
        dialog.showModal();
        sync(false);
    });
    refresh.onclick = () => sync(false);
    loadMore.onclick = () => sync(false, true);
    close.onclick = () => dialog.close();
    dialog.oncancel = event => { if (sending) event.preventDefault(); };
    dialog.onclose = () => {
        if (dialog.open) return;
        request?.abort();
        request = active = null;
    };
    form.onsubmit = event => {
        event.preventDefault();
        if (send.disabled) return;
        if (!input.value.trim()) return showError('请填写进度留言。');
        sync(true);
    };
})();

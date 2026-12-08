const idr = new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
});

async function request(url, options) {
    const response = await fetch(url, { headers: { Accept: 'application/json' }, ...options });
    const result = await response.json();
    if (!response.ok) throw new Error(result.message || 'Chat tidak dapat dihubungi.');
    return result;
}

function newMessageId() {
    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, (value) => value.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}

function element(tag, className, content = '') {
    const node = document.createElement(tag);
    node.className = className;
    node.textContent = content;
    return node;
}

function productCard(product, placeholder) {
    const card = element('a', 'flex min-w-0 items-center gap-3 rounded-xl border border-current/15 p-2');
    card.href = '/products/' + encodeURIComponent(product.id);
    const photo = element('img', 'h-14 w-14 shrink-0 rounded-lg object-cover');
    photo.alt = '';
    photo.loading = 'lazy';
    photo.src = /^(https?:)?\/\//i.test(product.image_url) ? product.image_url : placeholder;
    photo.addEventListener('error', () => { photo.src = placeholder; }, { once: true });
    const label = element('span', 'min-w-0');
    label.append(element('strong', 'block break-words', product.name),
        element('span', 'block text-xs opacity-75', product.sku + ' · ' + idr.format(product.price)));
    card.append(photo, label);
    return card;
}

function setupChat(root) {
    const state = JSON.parse(root.querySelector('[data-chat-state]').textContent);
    const log = root.querySelector('[data-chat-log]');
    const empty = log.querySelector('[data-chat-empty]');
    const form = root.querySelector('[data-chat-form]');
    const input = form.querySelector('[data-chat-input]');
    const send = form.querySelector('[type=submit]');
    const error = root.querySelector('[data-chat-error]');
    const close = root.querySelector('[data-close-chat]');
    const statusLabel = root.querySelector('[data-chat-status]');
    const csrf = form.querySelector('[name=_token]').value;
    const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf };
    let draft = form.querySelector('[data-chat-draft]');
    let cursor = 0;
    let lastAttempt;
    let busy = false;
    let polling = false;

    function updateComposer() {
        form.hidden = state.archive || (state.admin && state.status !== 'active');
        if (close) close.hidden = state.status !== 'active';
        statusLabel.textContent = state.status === 'closed' ? 'Percakapan selesai' : 'Live chat';
    }

    function showError(message) {
        error.textContent = message;
        error.hidden = !message;
    }

    function append(message) {
        if (log.querySelector('[data-message-id="' + Number(message.id) + '"]')) return;
        empty.hidden = true;

        const ownSide = message.is_admin === state.admin;
        const row = element('article', 'max-w-[92%] sm:max-w-[75%] ' + (ownSide ? 'self-end' : 'self-start'));
        row.dataset.messageId = message.id;
        const bubble = element('div', 'space-y-2 rounded-2xl px-3 py-2 text-sm ' +
            (ownSide ? 'rounded-br-sm bg-amber-300 text-slate-950' : 'rounded-bl-sm'));
        if (!ownSide) bubble.dataset.incoming = '';
        if (message.promo_title) bubble.append(element('strong', 'block', 'Promo · ' + message.promo_title));
        if (message.product) bubble.append(productCard(message.product, root.dataset.placeholder));
        if (message.message) bubble.append(element('p', 'whitespace-pre-wrap break-words', message.message));
        row.append(bubble, element('p', 'mt-1 px-1 text-xs opacity-60 ' + (ownSide ? 'text-right' : ''),
            (state.admin && message.is_admin && message.sender_name ? message.sender_name + ' · ' : '') + message.created_at));
        const next = Array.from(log.querySelectorAll('[data-message-id]'))
            .find((node) => Number(node.dataset.messageId) > Number(message.id));
        log.insertBefore(row, next || null);
    }

    const scrollToEnd = () => { log.scrollTop = log.scrollHeight; };
    function switchThread(id) {
        if (state.id === id) return;
        state.id = id;
        cursor = 0;
        for (const row of log.querySelectorAll('[data-message-id]')) row.remove();
        empty.hidden = false;
    }

    for (const message of state.messages) {
        append(message);
        cursor = Number(message.id);
    }
    scrollToEnd();

    async function poll() {
        if (document.hidden || polling || busy || state.archive || (state.admin && !state.id)) return;
        const startingId = state.id;
        const trackCurrent = !state.admin && !state.archive && (!state.id || state.status === 'closed');
        const url = new URL(trackCurrent ? root.dataset.currentUrl :
            root.dataset.messagesUrl.replace('CHAT_ID', state.id));
        url.searchParams.set('last_message_id', cursor);
        if (trackCurrent && state.id) url.searchParams.set('known_chat_id', state.id);

        polling = true;
        try {
            const result = await request(url);
            if (busy || startingId !== state.id) return;
            const nearEnd = log.scrollHeight - log.scrollTop - log.clientHeight < 72;
            switchThread(result.chat_id);
            state.status = result.status;
            updateComposer();
            for (const message of result.messages) {
                append(message);
                cursor = Math.max(cursor, Number(message.id));
            }
            if (nearEnd && result.messages.length) scrollToEnd();
        } catch {
            // Keep the history and draft visible during a connection interruption.
        } finally {
            polling = false;
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || (!input.value.trim() && !draft)) return;
        const payload = { message: input.value.trim() };
        if (state.status === 'active') payload.chat_id = state.id;
        if (draft) payload.product_id = Number(draft.dataset.chatDraft);
        const signature = JSON.stringify([payload.message, payload.product_id]);
        if (!lastAttempt || lastAttempt.signature !== signature) {
            lastAttempt = { signature, id: newMessageId() };
        }

        busy = true;
        send.disabled = input.readOnly = true;
        showError('');
        try {
            const result = await request(root.dataset.sendUrl, {
                method: 'POST', headers, body: JSON.stringify({ ...payload, client_id: lastAttempt.id }),
            });
            switchThread(result.chat_id);
            state.status = 'active';
            append(result.message);
            updateComposer();
            input.value = '';
            lastAttempt = null;
            if (draft) {
                draft.remove();
                draft = null;
                input.placeholder = 'Tulis pesan…';
                const url = new URL(location.href);
                url.searchParams.delete('product_id');
                history.replaceState(history.state, '', url);
            }
            scrollToEnd();
        } catch (problem) {
            showError(problem.message);
        } finally {
            busy = false;
            send.disabled = input.readOnly = false;
            input.focus();
            poll();
        }
    });

    close?.addEventListener('click', async () => {
        if (busy || !confirm('Akhiri percakapan ini?')) return;
        busy = true;
        close.disabled = true;
        try {
            await request(root.dataset.closeUrl.replace('CHAT_ID', state.id), { method: 'POST', headers });
            location.reload();
        } catch (problem) {
            showError(problem.message);
            busy = false;
            close.disabled = false;
        }
    });

    setInterval(poll, 3000);
    document.addEventListener('visibilitychange', poll);
}

function setupDirectory(list) {
    let loading = false;
    async function refresh() {
        if (loading || document.hidden) return;
        loading = true;
        try {
            const { chats } = await request(list.dataset.listUrl);
            if (list.contains(document.activeElement)) return;
            const rows = chats.map((chat) => {
                const selected = String(chat.id) === list.dataset.selected;
                const link = element('a', 'block border-b border-white/10 p-3 text-sm hover:bg-white/5 ' +
                    (selected ? 'bg-amber-500/10 text-amber-300' : 'text-slate-200'));
                const path = new URL(list.dataset.threadUrl);
                path.searchParams.set('chat_id', chat.id);
                link.href = path;
                if (selected) link.setAttribute('aria-current', 'page');
                link.append(element('strong', 'block truncate', chat.user_name));
                if (chat.last_message) link.append(element('span', 'block truncate text-xs opacity-70', chat.last_message));
                if (chat.unread_count) link.append(element('span', 'text-xs font-semibold text-amber-400', chat.unread_count + ' belum dibaca'));
                return link;
            });
            list.replaceChildren(...(rows.length ? rows : [element('p', 'p-4 text-sm text-slate-400', 'Belum ada percakapan di daftar ini.')]));
        } catch {
            // Keep the last successful directory while retrying.
        } finally {
            loading = false;
        }
    }
    refresh();
    setInterval(refresh, 3000);
}

document.querySelectorAll('[data-live-chat]').forEach(setupChat);
document.querySelectorAll('[data-chat-directory]').forEach(setupDirectory);

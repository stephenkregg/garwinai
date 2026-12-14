document.addEventListener('submit', (event) => {
    const message = event.target instanceof HTMLFormElement ? event.target.dataset.confirm : null;
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

// Admin Console: poll for new activity every few seconds and add it to the live log.
(() => {
    const feed = document.querySelector('[data-console-feed]');
    if (!feed) {
        return;
    }
    const status = document.querySelector('[data-console-status]');
    const pauseButton = document.querySelector('[data-console-pause]');
    const filters = document.querySelector('[data-console-filters]');
    let since = feed.dataset.consoleSince || '';
    let paused = false;
    const hidden = new Set();

    const applyFilters = () => {
        feed.querySelectorAll('.term-line[data-type]').forEach((line) => {
            line.classList.toggle('is-hidden', hidden.has(line.dataset.type));
        });
    };
    const scrollToEnd = () => { feed.scrollTop = feed.scrollHeight; };

    filters?.addEventListener('change', (event) => {
        const box = event.target;
        if (box instanceof HTMLInputElement) {
            box.checked ? hidden.delete(box.value) : hidden.add(box.value);
            applyFilters();
        }
    });
    pauseButton?.addEventListener('click', () => {
        paused = !paused;
        pauseButton.textContent = paused ? 'Resume' : 'Pause';
        if (status) status.textContent = paused ? 'Paused' : 'Live';
    });

    const addEvent = (item) => {
        const line = document.createElement('div');
        line.className = 'term-line';
        line.dataset.type = item.type;
        const time = document.createElement('span');
        time.className = 'term-time';
        time.textContent = item.time;
        const tag = document.createElement('span');
        tag.className = 'term-tag console-type-' + item.type;
        tag.textContent = item.type.toUpperCase();
        line.append(time, ' ', tag, ' ', document.createTextNode(item.text));
        if (hidden.has(item.type)) line.classList.add('is-hidden');
        feed.append(line);
    };

    const poll = async () => {
        if (!paused) {
            try {
                const response = await fetch('/admin/console/feed?since=' + encodeURIComponent(since), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (response.ok) {
                    const data = await response.json();
                    const atBottom = feed.scrollHeight - feed.scrollTop - feed.clientHeight < 40;
                    (data.events || []).forEach(addEvent);
                    since = data.now || since;
                    if (atBottom) scrollToEnd();
                    if (status) status.textContent = 'Live · last checked ' + new Date().toLocaleTimeString();
                } else if (status) {
                    status.textContent = 'Connection problem, retrying…';
                }
            } catch (error) {
                if (status) status.textContent = 'Connection problem, retrying…';
            }
        }
        window.setTimeout(poll, 4000);
    };

    scrollToEnd();
    window.setTimeout(poll, 4000);
})();

// Admin Terminal: keep the newest output in view.
document.querySelectorAll('.admin-term').forEach((term) => {
    if (!term.hasAttribute('data-console-feed')) term.scrollTop = term.scrollHeight;
});

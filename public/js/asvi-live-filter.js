/*
 * Live filters for list pages: <form data-live-filter> plus elements marked
 * data-live-region="name". Typing waits ~300 ms, other fields apply at once. The page is
 * fetched as HTML and the regions are swapped in place; the address bar keeps the query
 * string, so links, paging and Back still work. Without JavaScript the form submits normally.
 */
(() => {
    const form = document.querySelector('form[data-live-filter]');
    if (!form || !window.fetch || !window.DOMParser) return;

    let typingTimer = null;
    let controller = null;

    const buildUrl = () => {
        const params = new URLSearchParams();
        for (const [key, raw] of new FormData(form)) {
            const value = String(raw).trim();
            if (value !== '') params.set(key, value);
        }
        const qs = params.toString();
        return form.action + (qs ? '?' + qs : '');
    };

    const syncFormFrom = (url) => {
        const params = new URL(url, window.location.origin).searchParams;
        Array.from(form.elements).forEach((el) => {
            if (!el.name) return;
            if (el.type === 'checkbox') el.checked = params.get(el.name) === el.value;
            else if (el.tagName !== 'BUTTON') el.value = params.get(el.name) || '';
        });
    };

    const load = async (url, historyMode = 'push') => {
        if (controller) controller.abort();
        controller = new AbortController();
        document.body.classList.add('catalog-loading');
        try {
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin',
                signal: controller.signal,
            });
            if (!response.ok || new URL(response.url).pathname !== new URL(form.action).pathname) {
                window.location.href = url;
                return;
            }
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            document.querySelectorAll('[data-live-region]').forEach((el) => {
                const fresh = doc.querySelector('[data-live-region="' + el.dataset.liveRegion + '"]');
                if (fresh) el.replaceWith(document.importNode(fresh, true));
            });
            if (historyMode === 'push') history.pushState({ live: true }, '', url);
            if (historyMode === 'replace') history.replaceState({ live: true }, '', url);
        } catch (error) {
            if (error.name !== 'AbortError') window.location.href = url;
        } finally {
            document.body.classList.remove('catalog-loading');
        }
    };

    form.addEventListener('input', (event) => {
        if (!event.target.matches('input[type="search"], input[type="text"]')) return;
        clearTimeout(typingTimer);
        typingTimer = setTimeout(() => load(buildUrl(), 'replace'), 300);
    });

    form.addEventListener('change', (event) => {
        if (event.target.matches('input[type="search"], input[type="text"]')) return;
        clearTimeout(typingTimer);
        load(buildUrl());
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        clearTimeout(typingTimer);
        load(buildUrl());
    });

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('[data-live-region] a[href]');
        if (!link) return;
        if (link.matches('[data-live-clear]')) {
            event.preventDefault();
            syncFormFrom(link.href);
            load(buildUrl());
        } else if (link.closest('.pagination')) {
            event.preventDefault();
            load(link.href).then(() => form.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        }
    });

    window.addEventListener('popstate', () => {
        syncFormFrom(window.location.href);
        load(window.location.href, 'none');
    });
})();

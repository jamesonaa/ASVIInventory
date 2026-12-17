/*
 * ASVI notification bell and per-module counts: refreshes them every 15 s while the tab is visible (the same
 * pace as the live refresh), at once when you come back to the tab, and when stock changes in
 * another tab. Read-only: it only fetches /notifications.
 */
(function () {
    'use strict';
    const INTERVAL = 15000;
    // One bell in the desktop sidebar and one in the phone top bar: both are kept the same.
    const bells = Array.from(document.querySelectorAll('[data-asvi-bell]'));
    if (!bells.length) return;
    const url = bells[0].dataset.url;
    let busy = false, stopped = false;

    function paint(bell, total) {
        const badge = bell.querySelector('[data-bell-badge]');
        badge.hidden = total === 0;
        badge.textContent = total > 99 ? '99+' : String(total);
        bell.querySelector('[data-bell-button]').setAttribute('aria-label', 'Notifications' + (total ? ': ' + total : ''));
    }

    // The count next to each module (sidebar, Home, warehouse buttons).
    function paintModules(badges) {
        document.querySelectorAll('[data-module-badge]').forEach(function (el) {
            const b = badges[el.dataset.moduleBadge];
            el.hidden = !b;
            if (!b) { el.textContent = ''; el.removeAttribute('title'); el.removeAttribute('aria-label'); return; }
            el.textContent = b.count > 99 ? '99+' : String(b.count);
            el.title = b.reason;
            el.setAttribute('aria-label', b.reason);
            el.classList.toggle('asvi-mod-badge--danger', b.tone === 'danger');
            el.classList.toggle('asvi-mod-badge--info', b.tone !== 'danger');
        });
    }

    async function refresh() {
        if (busy || stopped || document.visibilityState !== 'visible') return;
        busy = true;
        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, credentials: 'same-origin', cache: 'no-store' });
            if (res.redirected || res.status === 401 || res.status === 403 || res.status === 419) { stopped = true; return; }
            if (!res.ok) return;
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            const fresh = doc.querySelector('[data-bell-content]');
            if (!fresh) return;
            const data = doc.querySelector('[data-module-badges]');
            if (data) { try { paintModules(JSON.parse(data.textContent || '{}')); } catch (e) { /* keep the old counts */ } }
            bells.forEach(function (bell) {
                const menu = bell.querySelector('[data-bell-menu]');
                const current = menu.querySelector('[data-bell-content]');
                // Keep the list still while someone is reading it; only the badge changes then.
                if (!menu.classList.contains('show') && current && current.outerHTML !== fresh.outerHTML) current.replaceWith(fresh.cloneNode(true));
                paint(bell, parseInt(fresh.dataset.bellTotal, 10) || 0);
            });
        } catch (e) {
            /* offline for a moment: try again next time */
        } finally {
            busy = false;
        }
    }

    setInterval(refresh, INTERVAL);
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') refresh(); });
    bells.forEach(function (bell) { bell.addEventListener('hidden.bs.dropdown', refresh); });
    try {
        if ('BroadcastChannel' in window) {
            new BroadcastChannel('asvi-stock').addEventListener('message', function (m) { if (m.data && m.data.type === 'stock-changed') setTimeout(refresh, 300); });
        }
    } catch (e) { /* no cross-tab updates here */ }
    window.AsviBell = { refresh: refresh };
})();

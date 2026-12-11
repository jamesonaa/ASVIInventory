/*
 * ASVI live refresh: parts of a page marked data-live-refresh="name" update by themselves, no page reload.
 *  - every 15 s while the tab is visible (and straight away when you come back to the tab),
 *  - at once when stock changes in another tab of this browser (a receipt or dispatch was saved).
 * After each refresh the event "asvi:live-refreshed" fires on document with { detail: { doc } }.
 */
(function () {
    'use strict';
    const INTERVAL = 15000;
    let channel = null;
    try { channel = 'BroadcastChannel' in window ? new BroadcastChannel('asvi-stock') : null; } catch (e) { channel = null; }

    // The page shown after a receipt or dispatch tells other open tabs that stock changed.
    if (document.querySelector('meta[name="asvi-stock-changed"]') && channel) {
        channel.postMessage({ type: 'stock-changed', at: Date.now() });
    }

    const regions = () => document.querySelectorAll('[data-live-refresh]');
    if (!regions().length) return;

    let busy = false, timer = null, stopped = false;

    function userIsBusy() {
        if (document.querySelector('.modal.show')) return true;
        const a = document.activeElement;
        return !!(a && a.closest('[data-live-refresh]') && /^(INPUT|SELECT|TEXTAREA)$/.test(a.tagName));
    }

    async function refresh(force) {
        if (busy || stopped || document.visibilityState !== 'visible' || (!force && userIsBusy())) return;
        busy = true;
        try {
            const res = await fetch(window.location.href, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
                credentials: 'same-origin', cache: 'no-store',
            });
            if (res.redirected && /\/login(\?|$)/.test(res.url)) { stopped = true; return; } // signed out
            if (!res.ok) return;
            const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            regions().forEach(function (el) {
                const fresh = doc.querySelector('[data-live-refresh="' + el.getAttribute('data-live-refresh') + '"]');
                if (fresh && fresh.innerHTML !== el.innerHTML) el.innerHTML = fresh.innerHTML;
            });
            const stamp = document.querySelector('[data-live-stamp]');
            if (stamp) stamp.textContent = 'Updated ' + new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' });
            document.dispatchEvent(new CustomEvent('asvi:live-refreshed', { detail: { doc: doc } }));
        } catch (e) {
            /* offline for a moment: try again next time */
        } finally {
            busy = false;
        }
    }

    function schedule() { clearInterval(timer); timer = setInterval(function () { refresh(false); }, INTERVAL); }
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') refresh(false); });
    if (channel) channel.onmessage = function (m) { if (m.data && m.data.type === 'stock-changed') setTimeout(function () { refresh(true); }, 300); };
    schedule();
    window.AsviLiveRefresh = { now: function () { return refresh(true); } };
})();

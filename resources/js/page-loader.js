// Page-change loader: a thin gold bar at the top of the screen.
// Fast pages show nothing; the bar appears only if the next page takes longer than 0.3s.
// Downloads, new tabs, same-page links and JS-handled clicks/forms are skipped.

const BAR_DELAY = 300;
const SAFETY_STOP = 45000; // in case a click started a download the browser didn't navigate for

let timers = [];
let running = false;
let disabledButton = null;

function start(button) {
    const bar = document.getElementById('asviLoadbar');
    if (running || !bar) {
        return;
    }
    running = true;

    // Stop double-clicks on the button that sent the form.
    if (button && !button.disabled) {
        button.disabled = true;
        disabledButton = button;
    }

    timers.push(setTimeout(() => bar.classList.add('is-active'), BAR_DELAY));
    timers.push(setTimeout(stop, SAFETY_STOP));
}

function stop() {
    timers.forEach(clearTimeout);
    timers = [];
    running = false;

    const bar = document.getElementById('asviLoadbar');
    if (bar) {
        bar.classList.remove('is-active');
    }
    if (disabledButton) {
        disabledButton.disabled = false;
        disabledButton = null;
    }
}

function isDownloadUrl(url) {
    return /\/(export|download)(\/|$)|\/qr\/download|\.(csv|xlsx?|pdf|svg|png|jpe?g|zip)$/i.test(url.pathname);
}

function skipLink(a, event) {
    if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return true;
    if (a.closest('[data-no-loader]')) return true;
    if (a.hasAttribute('download')) return true;
    if (a.hasAttribute('data-bs-toggle') || a.hasAttribute('data-bs-dismiss')) return true;

    const target = a.getAttribute('target');
    if (target && target !== '_self') return true;

    const raw = a.getAttribute('href') || '';
    if (raw === '' || raw.startsWith('#') || /^(javascript|mailto|tel|blob|data):/i.test(raw)) return true;

    const url = new URL(a.href, window.location.href);
    if (url.origin !== window.location.origin) return true;
    if (isDownloadUrl(url)) return true;

    // Same page, only the #hash changes.
    if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) return true;

    return false;
}

document.addEventListener('click', (event) => {
    const a = event.target instanceof Element ? event.target.closest('a[href]') : null;
    if (!a || skipLink(a, event)) {
        return;
    }
    // Wait one tick so we can see whether another script cancelled the click.
    setTimeout(() => {
        if (!event.defaultPrevented) {
            start(null);
        }
    }, 0);
});

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }
    // Runs after the browser has already collected the form data, so disabling the button is safe.
    setTimeout(() => {
        if (event.defaultPrevented || form.closest('[data-no-loader]')) return;

        const target = form.getAttribute('target');
        if (target && target !== '_self') return;

        const action = new URL(form.action || window.location.href, window.location.href);
        if (isDownloadUrl(action)) return;

        start(event.submitter || null);
    }, 0);
});

// Back/forward cache: the page comes back exactly as it was left, so reset the bar.
window.addEventListener('pageshow', stop);

/*
 * ASVI unsaved-changes guard.
 *
 * Forms marked data-unsaved-guard keep everything in the page until the final Save: nothing is
 * written to the database before that. When someone has typed or scanned into such a form and
 * then clicks a link that leaves the page, an in-page "Leave without saving?" box asks first.
 * Reloading, closing the tab or the browser Back button fall back to the browser's own prompt.
 *
 *   AsviUnsaved.markDirty(form)   tell the guard a script changed the form (e.g. a QR scan)
 *   AsviUnsaved.markClean(form)   the form is back to how it was loaded
 *   AsviUnsaved.isDirty()         is any guarded form holding unsaved input?
 */
(function (window, document) {
    'use strict';

    const dirty = new Set();
    let leaving = false;   // set while a form is being submitted or the user chose "Leave"
    let pendingHref = null;

    function forms() { return Array.from(document.querySelectorAll('form[data-unsaved-guard]')); }
    function isDirty() { return !leaving && Array.from(dirty).some(function (f) { return document.body.contains(f); }); }
    function markDirty(form) { if (form && form.hasAttribute('data-unsaved-guard')) dirty.add(form); }
    function markClean(form) { dirty.delete(form); }

    function watch(form) {
        if (form.dataset.unsavedReady) return;
        form.dataset.unsavedReady = '1';
        const onEdit = function (e) {
            // Boxes inside a form that are only filters (search the list) do not count as unsaved input.
            if (e.target && e.target.closest && e.target.closest('[data-unsaved-ignore]')) return;
            markDirty(form);
        };
        form.addEventListener('input', onEdit);
        form.addEventListener('change', onEdit);
        form.addEventListener('submit', function (e) {
            // Another script may still stop the submit (validation): only stop guarding once it really goes.
            setTimeout(function () { if (!e.defaultPrevented) { leaving = true; markClean(form); } }, 0);
        });
        // A page shown again after a failed save already holds unsaved input.
        if (form.hasAttribute('data-unsaved-start-dirty')) markDirty(form);
    }

    function leavesPage(a, e) {
        if (!a || !a.getAttribute) return false;
        const href = a.getAttribute('href');
        if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) return false;
        if (a.target && a.target !== '_self') return false;
        if (a.hasAttribute('download') || a.hasAttribute('data-bs-toggle') || a.hasAttribute('data-unsaved-skip')) return false;
        if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey || e.button !== 0) return false;   // opens a new tab
        return true;
    }

    function modal() { return document.getElementById('asviUnsavedModal'); }

    function ask(href) {
        const el = modal();
        if (!el || !window.bootstrap) {
            // No modal on this page: let the browser's own prompt decide.
            window.location.href = href;
            return;
        }
        pendingHref = href;
        window.bootstrap.Modal.getOrCreateInstance(el).show();
    }

    document.addEventListener('click', function (e) {
        const a = e.target.closest ? e.target.closest('a[href]') : null;
        if (!a || !isDirty() || !leavesPage(a, e)) return;
        if (a.closest('form[data-unsaved-guard]') && a.hasAttribute('data-unsaved-safe')) return;
        e.preventDefault();
        e.stopPropagation();
        ask(a.href);
    }, true);

    // Sign out has its own box that already warns unsaved changes are lost: do not ask twice.
    document.addEventListener('click', function (e) {
        if (e.target.closest && e.target.closest('[data-asvi-logout-confirm]')) leaving = true;
    }, true);

    window.addEventListener('beforeunload', function (e) {
        if (!isDirty()) return undefined;
        e.preventDefault();
        e.returnValue = '';
        return '';
    });

    // Coming back with the browser's Back button (page cache) starts clean again.
    window.addEventListener('pageshow', function (e) { if (e.persisted) { leaving = false; } });

    function init() {
        forms().forEach(watch);
        const el = modal();
        if (!el) return;
        el.querySelector('[data-unsaved-leave]').addEventListener('click', function () {
            if (!pendingHref) return;
            leaving = true;
            window.location.href = pendingHref;
        });
        el.addEventListener('hidden.bs.modal', function () { if (!leaving) pendingHref = null; });
        el.addEventListener('shown.bs.modal', function () { el.querySelector('[data-unsaved-stay]').focus(); });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();

    window.AsviUnsaved = { markDirty: markDirty, markClean: markClean, isDirty: isDirty, watch: watch };
})(window, document);

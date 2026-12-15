{{-- Operations Calendar behaviour (modal views, filters, event details). Used on the dashboard and the Calendar page. --}}
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    // ----- Operations Calendar (full-calendar modal) -----
    const calRoot = document.getElementById('opsCalendarModal');
    const calDataEl = document.getElementById('opsCalData');
    if (calRoot && calDataEl) {
        const calData = JSON.parse(calDataEl.textContent);
        const sideList = calRoot.querySelector('[data-ocal-side="list"]');
        const sideDetail = calRoot.querySelector('[data-ocal-side="detail"]');
        const setText = (key, value) => { calRoot.querySelector(`[data-ocal-d="${key}"]`).textContent = value || '—'; };

        const showDetail = (id) => {
            const ev = calData.events[id];
            if (!ev) return;
            const badge = calRoot.querySelector('[data-ocal-d="badge"]');
            badge.className = `ocal-badge ocal-badge--${ev.k}`;
            badge.textContent = calData.labels[ev.k] || ev.type;
            setText('title', ev.title);
            setText('nameLabel', ev.nameLabel);
            setText('name', ev.name);
            setText('type', ev.type);
            setText('status', ev.status);
            setText('dates', ev.dates);
            setText('meta', ev.meta);
            setText('by', ev.by);
            calRoot.querySelectorAll('[data-ocal-row="by"]').forEach((el) => { el.hidden = !ev.by; });
            const link = calRoot.querySelector('[data-ocal-d="link"]');
            link.hidden = !ev.url;
            link.href = ev.url || '#';
            calRoot.querySelectorAll('.ocal-ev.is-selected, .ocal-up.is-selected, .ocal-list-row.is-selected').forEach((el) => el.classList.remove('is-selected'));
            calRoot.querySelectorAll(`[data-ocal-ev="${id}"]`).forEach((el) => el.classList.add('is-selected'));
            sideList.hidden = true;
            sideDetail.hidden = false;
            sideDetail.querySelector('[data-ocal-back]').focus({ preventScroll: true });
            if (window.matchMedia('(max-width: 991.98px)').matches) {
                sideDetail.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        };
        const showList = () => {
            sideDetail.hidden = true;
            sideList.hidden = false;
            calRoot.querySelectorAll('.is-selected').forEach((el) => el.classList.remove('is-selected'));
        };

        calRoot.addEventListener('click', (event) => {
            const evBtn = event.target.closest('[data-ocal-ev]');
            if (evBtn) { showDetail(evBtn.dataset.ocalEv); return; }
            if (event.target.closest('[data-ocal-back]')) { showList(); return; }

            const more = event.target.closest('[data-ocal-more]');
            if (more) { more.closest('.ocal-grid-cell').classList.add('is-expanded'); return; }

            const viewBtn = event.target.closest('[data-ocal-view]');
            if (viewBtn) {
                const view = viewBtn.dataset.ocalView;
                calRoot.querySelectorAll('[data-ocal-view]').forEach((b) => {
                    const on = b === viewBtn;
                    b.classList.toggle('is-active', on);
                    b.setAttribute('aria-selected', on ? 'true' : 'false');
                });
                calRoot.querySelectorAll('[data-ocal-pane]').forEach((pane) => { pane.hidden = pane.dataset.ocalPane !== view; });
                return;
            }

            const filter = event.target.closest('[data-ocal-filter]');
            if (filter) {
                const on = filter.getAttribute('aria-pressed') !== 'true';
                filter.setAttribute('aria-pressed', on ? 'true' : 'false');
                calRoot.classList.toggle(`ocal-hide-${filter.dataset.ocalFilter}`, !on);
            }
        });

        calRoot.addEventListener('hidden.bs.modal', showList);

        // Pollo announces the month when the calendar opens (the bubble also shows on hover).
        const polloWrap = calRoot.querySelector('.ocal-pollo-wrap');
        let polloTimer = null;
        if (polloWrap) {
            calRoot.addEventListener('shown.bs.modal', () => {
                clearTimeout(polloTimer);
                setTimeout(() => polloWrap.classList.add('is-talking'), 450);
                polloTimer = setTimeout(() => polloWrap.classList.remove('is-talking'), 4200);
            });
            calRoot.addEventListener('hidden.bs.modal', () => {
                clearTimeout(polloTimer);
                polloWrap.classList.remove('is-talking');
            });
        }

        // The compact calendar opens the modal with Enter/Space too.
        const mini = document.querySelector('.ocal-mini');
        if (mini) {
            mini.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    window.bootstrap.Modal.getOrCreateInstance(calRoot).show();
                }
            });
        }

        // Prev / Today / Next inside the modal reload the page; open the modal again afterwards.
        if (new URLSearchParams(window.location.search).has('calendar') && window.bootstrap) {
            window.bootstrap.Modal.getOrCreateInstance(calRoot).show();
        }
    }
});
</script>
@endpush

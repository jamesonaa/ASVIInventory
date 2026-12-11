import './bootstrap';
import './page-loader';
import * as bootstrap from 'bootstrap';
import Chart from 'chart.js/auto';

window.bootstrap = bootstrap;
window.Chart = Chart;

document.addEventListener('DOMContentLoaded', () => {
    const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
    tooltipTriggerList.forEach((el) => new bootstrap.Tooltip(el));

    // Shared modal behaviors: autofocus first field on open, disable submit while posting, auto-open on validation errors.
    document.querySelectorAll('.modal').forEach((modalEl) => {
        modalEl.addEventListener('shown.bs.modal', () => {
            const firstField = modalEl.querySelector(
                'input:not([type="hidden"]):not([readonly]):not([disabled]), select:not([disabled]), textarea:not([readonly]):not([disabled])'
            );
            if (firstField) {
                firstField.focus();
            }
        });

        const form = modalEl.querySelector('form.asvi-modal-form');
        if (form) {
            form.addEventListener('submit', () => {
                const submitBtn = form.querySelector('.asvi-modal-submit');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.dataset.originalText = submitBtn.textContent;
                    submitBtn.textContent = 'Saving...';
                }
            });
        }

        if (modalEl.dataset.asviAutoOpen === 'true') {
            new bootstrap.Modal(modalEl).show();
        }
    });
});

{{--
    Sign-out confirmation. The Sign Out forms in the account menu are marked data-asvi-logout;
    the script below stops their submit, asks first, then submits that same form unchanged.
--}}
@auth
    <div class="modal fade asvi-bye-modal" id="asviLogoutModal" tabindex="-1" aria-labelledby="asviLogoutTitle" aria-describedby="asviLogoutText" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="asvi-bye-pollo" aria-hidden="true">
                    <img src="{{ asset('images/pollo/pollo-bye.webp') }}" alt="" width="300" height="356" decoding="async">
                    <div class="asvi-bye-bubble">Leaving already?<br>See you soon!</div>
                </div>

                <div class="asvi-bye-body">
                    <span class="asvi-bye-icon" aria-hidden="true"><i class="bi bi-box-arrow-right"></i></span>
                    <h2 class="asvi-bye-title" id="asviLogoutTitle">Sign out of ASVI Inventory?</h2>
                    <p class="asvi-bye-text" id="asviLogoutText">Are you sure you want to sign out? Any changes you haven't saved will be lost.</p>

                    <div class="asvi-bye-actions">
                        <button type="button" class="btn asvi-bye-cancel" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn asvi-bye-confirm" data-asvi-logout-confirm>
                            <i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Yes, Sign Out
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {   // after app.js has set window.bootstrap
            var modalEl = document.getElementById('asviLogoutModal');
            if (!modalEl || !window.bootstrap) return;
            var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
            var pendingForm = null;

            document.addEventListener('submit', function (e) {
                var form = e.target.closest ? e.target.closest('[data-asvi-logout]') : null;
                if (!form) return;
                e.preventDefault();
                pendingForm = form;
                modal.show();
            });

            modalEl.querySelector('[data-asvi-logout-confirm]').addEventListener('click', function () {
                if (!pendingForm) return;
                this.disabled = true;
                pendingForm.submit();   // the original form: same action, method and token
            });

            modalEl.addEventListener('shown.bs.modal', function () {
                modalEl.querySelector('.asvi-bye-cancel').focus();
            });
        });
    </script>
    @endpush
@endauth

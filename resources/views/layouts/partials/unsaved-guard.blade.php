{{--
    "Leave without saving?" box for forms marked data-unsaved-guard (see public/js/asvi-unsaved-guard.js).
    Nothing in those forms is saved until their final Save button, so leaving drops what was entered.
--}}
@auth
    <div class="modal fade" id="asviUnsavedModal" tabindex="-1" aria-labelledby="asviUnsavedTitle" aria-describedby="asviUnsavedText" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body p-4 text-center">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3" style="width: 56px; height: 56px; background: #FFF4D6; color: #8a5a00; font-size: 1.6rem;" aria-hidden="true">
                        <i class="bi bi-exclamation-triangle"></i>
                    </span>
                    <h2 class="h5 fw-bold mb-2" id="asviUnsavedTitle">Leave without saving?</h2>
                    <p class="text-muted mb-4" id="asviUnsavedText">You have entered details that are not saved yet. If you leave now, nothing is kept.</p>
                    <div class="d-flex flex-column flex-sm-row gap-2 justify-content-center">
                        <button type="button" class="btn btn-asvi-primary px-4" data-bs-dismiss="modal" data-unsaved-stay>Stay and finish</button>
                        <button type="button" class="btn btn-outline-danger px-4" data-unsaved-leave>Leave without saving</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endauth

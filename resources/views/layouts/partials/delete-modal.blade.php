<div class="modal fade" id="asviDeleteModal" tabindex="-1" aria-labelledby="asviDeleteModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="asviDeleteModalLabel">
                    <i class="bi bi-exclamation-triangle text-danger me-2"></i>Confirm Deletion
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2">
                    Are you sure you want to delete <strong id="asviDeleteItemName">this record</strong>?
                </p>
                <p class="small text-muted mb-0" id="asviDeleteWarning">
                    This action cannot be undone from the UI.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" id="asviDeleteForm" action="">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-trash me-1"></i>Delete
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const deleteModal = document.getElementById('asviDeleteModal');
    if (!deleteModal) return;

    deleteModal.addEventListener('show.bs.modal', (event) => {
        const trigger = event.relatedTarget;
        if (!trigger) return;

        const action = trigger.getAttribute('data-delete-action') || '';
        const name = trigger.getAttribute('data-delete-name') || 'this record';
        const warning = trigger.getAttribute('data-delete-warning') || 'This action cannot be undone from the UI.';

        document.getElementById('asviDeleteForm').setAttribute('action', action);
        document.getElementById('asviDeleteItemName').textContent = name;
        document.getElementById('asviDeleteWarning').textContent = warning;
    });
});
</script>
@endpush

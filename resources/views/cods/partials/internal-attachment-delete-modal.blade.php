{{-- Shared confirmation modal for deleting one internal HSE file.
     Shown only inside the @can('viewInternalAttachments') section of cods/show.
     Delete buttons carry data-delete-url / data-confirm-body; the form action
     and the body text are set from the clicked row's button before showing.
     Cancel / close / Esc / backdrop dismiss the modal and submit nothing. --}}
<div class="modal fade" id="internalAttachmentDeleteModal" tabindex="-1"
    aria-labelledby="internalAttachmentDeleteModalTitle"
    aria-describedby="internalAttachmentDeleteModalBody" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="internalAttachmentDeleteModalTitle">
                    {{ __('cod.internal_files.confirm_title') }}
                </h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal"
                    aria-label="{{ __('ui.common.close') }}"></button>
            </div>
            <form method="POST" action="#" data-internal-attachment-delete-form>
                @csrf
                @method('DELETE')
                <div class="modal-body">
                    <p class="mb-0" id="internalAttachmentDeleteModalBody"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-hse-outline" data-bs-dismiss="modal">
                        {{ __('ui.common.cancel') }}
                    </button>
                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-trash" aria-hidden="true"></i> {{ __('cod.internal_files.confirm_submit') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        (function () {
            var modalElement = document.getElementById('internalAttachmentDeleteModal');
            if (!modalElement || !window.bootstrap) { return; }

            var modal = new window.bootstrap.Modal(modalElement);
            var form = modalElement.querySelector('[data-internal-attachment-delete-form]');
            var body = document.getElementById('internalAttachmentDeleteModalBody');
            var trigger = null;

            document.querySelectorAll('[data-internal-attachment-delete-open]').forEach(function (button) {
                button.addEventListener('click', function () {
                    trigger = button;
                    form.action = button.dataset.deleteUrl || '#';
                    body.textContent = button.dataset.confirmBody || '';
                    modal.show();
                });
            });

            modalElement.addEventListener('hidden.bs.modal', function () {
                if (trigger && document.contains(trigger)) {
                    trigger.focus();
                }
                trigger = null;
            });
        })();
    </script>
@endpush

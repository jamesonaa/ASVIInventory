@props([
    'id',
    'title',
    'hint' => null,
    'action',
    'method' => 'POST',
    'size' => 'lg',
    'scrollable' => false,
    'submitLabel' => 'Save',
    'submitId' => null,
    'autoOpen' => false,
    'formId' => null,
    'enctype' => null,
    'footerNote' => null,
])

@php
    $sizeClass = match ($size) {
        'xl' => 'modal-xl',
        'md' => '',
        default => 'modal-lg',
    };
    $httpMethod = strtoupper($method);
    $actualMethod = in_array($httpMethod, ['GET', 'POST'], true) ? $httpMethod : 'POST';
@endphp

<div class="modal fade"
     id="{{ $id }}"
     tabindex="-1"
     aria-labelledby="{{ $id }}Label"
     aria-hidden="true"
     @if($autoOpen) data-asvi-auto-open="true" @endif>
    <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down {{ $sizeClass }} {{ $scrollable ? 'modal-dialog-scrollable' : '' }}">
        <div class="modal-content overflow-hidden">
            <form method="{{ $actualMethod }}"
                  action="{{ $action }}"
                  @if($formId) id="{{ $formId }}" @endif
                  @if($enctype) enctype="{{ $enctype }}" @endif
                  class="asvi-modal-form d-flex flex-column"
                  style="max-height: inherit;"
                  novalidate>
                @if($actualMethod !== 'GET')
                    @csrf
                @endif
                @if(! in_array($httpMethod, ['GET', 'POST'], true))
                    @method($httpMethod)
                @endif

                <div class="modal-header bg-white border-bottom px-4 py-3">
                    <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 w-100 pe-2">
                        <h5 class="modal-title fw-bold mb-0" id="{{ $id }}Label" style="color: var(--asvi-navy); font-size: 1rem;">
                            {{ $title }}
                        </h5>
                        @if($hint)
                            <span class="small text-muted">{{ $hint }}</span>
                        @endif
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body px-4 py-3" style="overflow-y: auto;">
                    {{ $slot }}
                </div>

                <div class="modal-footer bg-white border-top px-4 py-2 d-flex justify-content-between align-items-center gap-2">
                    <div class="small text-muted me-auto">
                        @if($footerNote)
                            {{ $footerNote }}
                        @endif
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit"
                                @if($submitId) id="{{ $submitId }}" @endif
                                class="btn btn-sm btn-asvi-primary px-3 asvi-modal-submit">
                            {{ $submitLabel }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

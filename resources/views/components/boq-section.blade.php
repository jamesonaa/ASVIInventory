@props(['title', 'info' => null])
{{-- One BOQ section with its own scroll area, so a long section does not push the others away. --}}
@include('job-orders._section-styles')
<section {{ $attributes->merge(['class' => 'boq-section']) }} aria-label="{{ $title }}">
    <div class="boq-head"><span class="boq-title">{{ $title }}</span><span class="small text-muted">{{ $info }}</span></div>
    <div class="boq-scroll" tabindex="0">{{ $slot }}</div>
</section>

{{--
    Drag-and-drop file upload box, the same one used for the instruction letter on the new-case page.

    @include('records.partials.dropzone', [
        'name' => 'document',               // input name (use 'documents[]' with 'multiple' => true)
        'id' => 'dx_doc',                   // unique input id
        'label' => 'Document upload',       // heading above the box
        'hint' => 'PDF, Word, JPEG or PNG · 25 MB maximum',
        'accept' => '.pdf,.doc,.docx,.jpg,.jpeg,.png',
        'drop' => 'Drop the document here', // optional: big text in the box
        'badge' => 'PRIVATE SOURCE FILE',   // optional
        'multiple' => false, 'required' => false,
        'form' => null,                     // optional: id of the form the input belongs to
    ])
--}}
@php($dzMultiple = $multiple ?? false)
@php($dzEmpty = $empty ?? ($dzMultiple ? 'No files selected.' : 'No file selected.'))
@php($dzCompact = $compact ?? false)
<section class="upload-section {{ $dzCompact ? 'is-compact field' : '' }} {{ $wrapClass ?? '' }}" data-dropzone-wrap>
    @if($dzCompact)
    {{-- Compact: a field-style label and a box the height of a normal field, so it lines up with dropdowns beside it. --}}
    <label class="label" for="{{ $id }}">{{ $label }}</label>
    @else
    <div class="upload-heading">
        <div>
            <strong>{{ $label }}</strong>
            @if(!empty($hint))<small>{{ $hint }}</small>@endif
        </div>
        @if(!empty($badge))<span class="source-private">{{ $badge }}</span>@endif
    </div>
    @endif
    <div class="dropzone" data-dropzone role="button" tabindex="0" aria-label="{{ ($dzCompact ? $label.': ' : '').($drop ?? 'Choose or drop a file') }}" aria-describedby="{{ $id }}_list">
        <input id="{{ $id }}" name="{{ $name }}" type="file" accept="{{ $accept }}" class="dropzone-input" data-dropzone-input
            data-empty="{{ $dzEmpty }}"
            @if(!empty($form)) form="{{ $form }}" @endif
            @if($dzMultiple) multiple @endif
            @if(!empty($required)) required @endif>
        @if($dzCompact)
        <span class="upload-mark" aria-hidden="true"><svg viewBox="0 0 20 20"><path d="M10 13V4M6 8l4-4 4 4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M4 13v2.5A1.5 1.5 0 0 0 5.5 17h9a1.5 1.5 0 0 0 1.5-1.5V13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span>
        <span class="dropzone-text"><strong>{{ $drop ?? 'Drop the file here' }}</strong> <span class="dropzone-browse">or browse</span></span>
        @if(!empty($hint))<small class="dropzone-hint">{{ $hint }}</small>@endif
        @else
        <span class="upload-mark" aria-hidden="true">↑</span>
        <span>
            <strong>{{ $drop ?? ($dzMultiple ? 'Drop files here' : 'Drop the file here') }}</strong>
            <small>or click to choose {{ $dzMultiple ? 'files' : 'a file' }} from your device.</small>
        </span>
        @endif
    </div>
    <div id="{{ $id }}_list" class="file-list" data-dropzone-list aria-live="polite">{{ $dzEmpty }}</div>
</section>

@once
<script>
(() => {
    const listFor = (input) => input.closest('[data-dropzone-wrap]')?.querySelector('[data-dropzone-list]');
    const show = (input) => {
        const list = listFor(input);
        if (!list) return;
        const files = [...(input.files || [])];
        list.textContent = files.length
            ? files.map((f) => `${f.name} · ${(f.size / 1024 / 1024).toFixed(2)} MB`).join(' · ')
            : input.dataset.empty;
        list.classList.toggle('has-files', files.length > 0);
    };
    const inputOf = (zone) => zone.querySelector('[data-dropzone-input]');

    document.addEventListener('click', (e) => {
        const zone = e.target.closest('[data-dropzone]');
        if (zone && e.target !== inputOf(zone)) inputOf(zone).click();
    });
    document.addEventListener('keydown', (e) => {
        const zone = e.target.closest?.('[data-dropzone]');
        if (zone && (e.key === 'Enter' || e.key === ' ')) {
            e.preventDefault();
            inputOf(zone).click();
        }
    });
    document.addEventListener('change', (e) => {
        if (e.target.matches?.('[data-dropzone-input]')) show(e.target);
    });
    document.addEventListener('dragover', (e) => {
        const zone = e.target.closest?.('[data-dropzone]');
        if (zone) { e.preventDefault(); zone.classList.add('dragging'); }
    });
    document.addEventListener('dragleave', (e) => {
        const zone = e.target.closest?.('[data-dropzone]');
        if (zone && !zone.contains(e.relatedTarget)) zone.classList.remove('dragging');
    });
    document.addEventListener('drop', (e) => {
        const zone = e.target.closest?.('[data-dropzone]');
        if (!zone) return;
        e.preventDefault();
        zone.classList.remove('dragging');
        const input = inputOf(zone);
        const dt = new DataTransfer();
        [...e.dataTransfer.files].slice(0, input.multiple ? undefined : 1).forEach((f) => dt.items.add(f));
        input.files = dt.files;
        show(input);
    });
    // Clearing a form (e.g. reopening a pop-up) also clears the file names shown.
    document.addEventListener('reset', (e) => {
        setTimeout(() => e.target.querySelectorAll?.('[data-dropzone-input]').forEach(show));
    }, true);
})();
</script>
@endonce

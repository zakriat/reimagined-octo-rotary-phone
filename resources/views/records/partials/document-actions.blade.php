{{-- View / Download / Delete icon buttons for an uploaded case document. Delete posts through #documentDeleteForm. --}}
<div class="case-row-actions doc-actions">
    @php($previewKind = \App\Http\Controllers\CrmController::previewKind($doc->name))
    <a class="case-icon-action" href="/documents/{{ $doc->id }}/view" target="_blank" rel="noopener" aria-label="View {{ $doc->name }}" title="View"
        @if($previewKind) data-doc-view="{{ $doc->name }}"@if($previewKind === 'converted') data-doc-converted @endif data-doc-download="/documents/{{ $doc->id }}" @endif>
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.3-6 9.5-6 9.5 6 9.5 6-3.3 6-9.5 6-9.5-6-9.5-6Z" fill="#e9f2f5" stroke="#456b97" stroke-width="1.8"/><circle cx="12" cy="12" r="3.2" fill="#CE524E" stroke="#253246" stroke-width="1.4"/></svg>
    </a>
    <a class="case-icon-action download" href="/documents/{{ $doc->id }}" download aria-label="Download {{ $doc->name }}" title="Download">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 15v3.5A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5V15" fill="#e8f5ee" stroke="#456b97" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/><path d="M12 4v10.5M7.8 10.5 12 14.7l4.2-4.2" fill="none" stroke="#65a483" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </a>
    @if($canDelete ?? auth()->user()->canDelete('cases'))
    <button type="submit" class="case-icon-action delete" form="documentDeleteForm" formaction="/documents/{{ $doc->id }}"
        data-confirm="Delete “{{ $doc->name }}”? The file is removed from this case and can't be recovered."
        data-confirm-title="Delete document" data-confirm-ok="Delete" aria-label="Delete {{ $doc->name }}" title="Delete">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.5 7.5h11l-.9 12a1.5 1.5 0 0 1-1.5 1.4H8.9a1.5 1.5 0 0 1-1.5-1.4z" fill="#fde7e5" stroke="#253246" stroke-width="1.5" stroke-linejoin="round"/><path d="M4.5 7.5h15M9.5 7.5V5.2c0-.7.5-1.2 1.2-1.2h2.6c.7 0 1.2.5 1.2 1.2v2.3" fill="none" stroke="#253246" stroke-width="1.5" stroke-linecap="round"/><path d="M10.3 11v6M13.7 11v6" stroke="#CE524E" stroke-width="1.7" stroke-linecap="round"/></svg>
    </button>
    @endif
</div>

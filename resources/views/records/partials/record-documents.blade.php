{{-- Documents of a Rehab/RX or Diagnostic record: upload with a type, then view (pop-up, Word shown as PDF), download, change type or delete. --}}
<section class="record-documents">
    <div class="headrow">
        <h2>Uploaded Documents</h2><span class="tag">{{ $documents->count() }} {{ $documents->count() === 1 ? 'file' : 'files' }}</span>
    </div>
    @unless($readOnly ?? false)
    <form data-warn-draft="Document not uploaded" method="post" enctype="multipart/form-data" action="/cases/{{ $record->id }}/documents" style="margin-bottom:14px;">
        @csrf
        @include('records.partials.dropzone', ['name' => 'document', 'id' => 'recordDocUpload', 'label' => 'Upload a document', 'hint' => 'PDF, Word, JPEG or PNG · 10 MB maximum', 'accept' => '.pdf,.doc,.docx,.jpg,.jpeg,.png', 'drop' => 'Drop the document here', 'required' => true])
        <div class="fieldgrid doc-type-grid">
            @include('records.partials.select-other', ['name' => 'document_type', 'id' => 'recordDocType', 'label' => 'Document type',
                'options' => config('crm_lists.case_document_types'), 'value' => '', 'placeholder' => 'Select document type...',
                'otherName' => 'document_type_other', 'otherValue' => '', 'otherLabel' => 'Please specify document type', 'otherNoun' => 'document type'])
        </div>
        <div style="display:flex; justify-content:flex-end; margin-top:4px;">
            <button type="submit" class="btn primary">Upload</button>
        </div>
    </form>
    @endunless
    {{-- Used by every document's Delete icon (buttons point here with form= / formaction=). --}}
    <form id="documentDeleteForm" method="post" action="" hidden data-keep-enabled>
        @csrf
        @method('DELETE')
    </form>
    @forelse($documents as $doc)
        <div class="document-row">
            <span class="document-symbol" aria-hidden="true">▤</span>
            <div class="document-copy">
                @php($docType = \App\Models\CrmRecord::documentType($doc))
                <strong>{{ $doc->name }}</strong><small>{{ \Carbon\Carbon::parse($doc->created_at)->format('d M Y H:i') . ($docType ? ' · '.$docType : '') }}</small>
                <details class="doc-type-edit">
                    <summary>{{ $docType ? 'Change type' : 'Set type' }}</summary>
                    <form method="post" action="/documents/{{ $doc->id }}" class="fieldgrid doc-type-grid">
                        @csrf
                        @method('PATCH')
                        @include('records.partials.select-other', ['name' => 'document_type', 'id' => 'docType'.$doc->id, 'label' => 'Document type',
                            'options' => config('crm_lists.case_document_types'), 'value' => $doc->category ?? '', 'placeholder' => 'Select document type...',
                            'otherName' => 'document_type_other', 'otherValue' => $doc->category_other ?? '', 'otherLabel' => 'Please specify document type', 'otherNoun' => 'document type'])
                        <div class="doc-type-save"><button type="submit" class="btn primary">Save type</button></div>
                    </form>
                </details>
            </div>
            @include('records.partials.document-actions', ['doc' => $doc])
        </div>
    @empty
        <p style="color:#687787;font-size:12px;">No documents uploaded yet.</p>
    @endforelse
</section>

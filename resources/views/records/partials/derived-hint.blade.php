{{--
    A value the case doesn't have yet but could take from elsewhere (its report, its invoice, the date it was made).
    It is only offered: the field stays empty, so saving the case doesn't store it, until "Use" puts it in the field.
    @param string $for    id of the field
    @param mixed  $value  value to put in the field ('' or null: nothing shown)
    @param string $shown  how to show it ("16 Nov 2026", "£120.00")
    @param string $from   where it comes from ("the report", "the invoice")
--}}
@if(filled($value))
    <small class="derived-hint">From {{ $from }}: <b>{{ $shown ?? $value }}</b>
        <button type="button" class="derived-use" data-derived-fill="{{ $for }}" data-derived-value="{{ $value }}">Use</button></small>
@endif

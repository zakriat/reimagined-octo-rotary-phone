{{-- Page title for the directory add/edit forms, e.g. "CREATE MEDICAL EXPERT". --}}
<div class="section-kicker">MASTER DIRECTORIES</div>
<div class="titlebar">
    <div>
        <h1 class="title">{{ strtoupper(($record->exists ? 'Edit ' : 'Create ').$noun) }}</h1>
        <div class="subtitle">{{ $record->exists ? $record->title : 'Add a new '.strtolower($noun).' to the directory.' }}</div>
    </div>
    <a class="btn" href="{{ $back }}">← Back to {{ $backLabel }}</a>
</div>

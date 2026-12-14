{{-- Instructing party (Clients directory) for a client portal login. Needs $firms, $id, $value. --}}
<select id="{{ $id }}" name="contact_id" data-searchable>
    <option value="">Choose the firm…</option>
    @foreach($firms as $firm)
        <option value="{{ $firm->id }}" @selected((int) $value === $firm->id)>{{ $firm->title }}</option>
    @endforeach
</select>

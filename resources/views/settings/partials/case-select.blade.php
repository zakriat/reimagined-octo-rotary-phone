{{-- Case for a client (injured person) portal login. Needs $cases, $id, $value, $fill. --}}
<select id="{{ $id }}" name="case_id" data-searchable @if($fill) data-case-fill @endif>
    <option value="">Choose the case…</option>
    @foreach($cases as $c)
        <option value="{{ $c->id }}" @selected((int) $value === $c->id) data-name="{{ $c->data['client_name'] ?? $c->title }}" data-email="{{ $c->data['client_email'] ?? '' }}">{{ $c->reference ?? '#'.$c->id }} · {{ $c->data['client_name'] ?? $c->title }}</option>
    @endforeach
</select>

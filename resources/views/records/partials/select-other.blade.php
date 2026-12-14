{{--
    A dropdown whose "Other" option shows a "Please specify" box (saved in its own field).
    Outputs two grid cells: the dropdown, and the box (hidden until "Other" is chosen).

    @include('records.partials.select-other', [
        'name' => 'diagnostic_type', 'id' => 'dx_diag_type', 'label' => 'List of Diagnostics',
        'options' => config('crm.diagnostics.options'), 'value' => $record->data['diagnostic_type'] ?? '',
        'placeholder' => 'Select Diagnostic', 'otherName' => 'diagnostic_type_other',
        'otherValue' => $record->data['diagnostic_type_other'] ?? '', 'otherLabel' => 'Please specify diagnostic',
        'form' => null,   // optional: id of the form the fields belong to
    ])
--}}
@php($soValue = old($name, $value ?? ''))
@php($soOtherId = $id.'_other_wrap')
@php($soForm = !empty($form) ? 'form='.$form : '')
<div class="field">
    <label class="label" for="{{ $id }}">{{ $label }}@if(!empty($required)) <em>*</em>@endif</label>
    <select id="{{ $id }}" name="{{ $name }}" {!! $soForm !!} data-other-toggle="#{{ $soOtherId }}" @if(!empty($required)) required @endif @if(!empty($searchable)) data-searchable @endif @if($errors->has($name)) aria-invalid="true" @endif>
        <option value="">{{ $placeholder ?? 'Select' }}</option>
        @foreach($options as $opt)
            <option value="{{ $opt }}" @selected($soValue === $opt)>{{ $opt }}</option>
        @endforeach
        {{-- A value saved before this list changed is kept, so saving doesn't clear it. --}}
        @if($soValue !== '' && $soValue !== null && ! in_array($soValue, $options, true))
            <option value="{{ $soValue }}" selected>{{ $soValue }} (previously recorded)</option>
        @endif
    </select>
</div>
<div class="field" id="{{ $soOtherId }}" @if($soValue !== 'Other') hidden @endif>
    <label class="label" for="{{ $id }}_other">{{ $otherLabel ?? 'Please specify' }}</label>
    <input id="{{ $id }}_other" name="{{ $otherName }}" type="text" maxlength="255" {!! $soForm !!}
        value="{{ old($otherName, $otherValue ?? '') }}" placeholder="Type the {{ strtolower($otherNoun ?? 'value') }}">
</div>

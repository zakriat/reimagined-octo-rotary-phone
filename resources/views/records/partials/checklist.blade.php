{{-- Scrollable list of checkboxes saved as an array. The empty hidden value lets "none ticked" save as empty. --}}
<input type="hidden" name="{{ $name }}" value="">
<div class="checklist" role="group">
    @foreach($options as $opt)
        <label class="checklist-item">
            <input type="checkbox" name="{{ $name }}[]" value="{{ $opt }}" @checked(in_array($opt, $selected, true))>
            <span>{{ $opt }}</span>
        </label>
    @endforeach
</div>

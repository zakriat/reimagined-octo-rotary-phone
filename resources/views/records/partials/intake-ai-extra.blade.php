{{--
    New Instructions: more client and file-handler details. Hidden until the AI finds any of them
    (or staff open it), so the form stays short when typing a case in by hand.
    Staff can untick "Save these details" to leave the whole section out of the new case.
--}}
@php($extraSave = old('save_extra_details', '1') !== '0')
<details class="ai-extra" data-ai-extra @if(! $extraSave || collect(\App\Services\Intake\IntakeFields::EXTRA)->contains(fn ($k) => filled(old($k)))) open @endif>
    <summary>More client and instruction details</summary>
    <div class="ai-extra-head">
        <p class="ai-extra-notice" data-ai-extra-notice hidden>
            <strong>Additional findings from the uploaded documents</strong>
            <span>The details below were identified by AI. Please verify each entry against the source document before saving.</span>
        </p>
        <label class="ai-extra-save">
            <input type="hidden" name="save_extra_details" value="0">
            <input type="checkbox" name="save_extra_details" value="1" data-ai-extra-save @checked($extraSave)>
            <span>Save these details with the case <small>Untick to leave everything in this section out of the case.</small></span>
        </label>
    </div>
    <div class="intake-grid" data-ai-extra-fields @if(! $extraSave) data-skipped @endif>
        <label>
            Client title
            <select name="client_title" data-no-search>
                <option value="">Select title</option>
                @foreach(\App\Services\Intake\IntakeFields::TITLES as $t)
                    <option value="{{ $t }}" @selected(old('client_title') === $t)>{{ $t }}</option>
                @endforeach
            </select>
        </label>
        <label>
            Date of birth
            <input name="date_of_birth" type="date" value="{{ old('date_of_birth') }}">
        </label>
        <label class="intake-wide">
            Client address
            <textarea name="address" rows="2" placeholder="House number and street">{{ old('address') }}</textarea>
        </label>
        <label>
            Town / city
            <input name="city" value="{{ old('city') }}">
        </label>
        <label>
            County
            <input name="county" value="{{ old('county') }}">
        </label>
        <label>
            Postcode
            <input name="postcode" value="{{ old('postcode') }}" autocomplete="off">
        </label>
        <label>
            Landline
            <input name="landline" type="tel" value="{{ old('landline') }}">
        </label>
        <label>
            Occupation
            <input name="client_profession" value="{{ old('client_profession') }}">
        </label>
        <label>
            Accident / incident type
            <input name="accident_type" value="{{ old('accident_type') }}" placeholder="e.g. Road traffic accident">
        </label>
        <label>
            Report type
            <select name="report_type" data-other-toggle="#instructionReportTypeOther" data-searchable>
                <option value="">Select report type</option>
                @foreach(config('crm_lists.report_types') as $opt)
                    <option value="{{ $opt }}" @selected(old('report_type') === $opt)>{{ $opt }}</option>
                @endforeach
            </select>
        </label>
        <label id="instructionReportTypeOther" @if(old('report_type') !== 'Other') hidden @endif>
            Please specify report type
            <input name="report_type_other" maxlength="255" value="{{ old('report_type_other') }}" placeholder="Enter custom report type">
        </label>
        <label>
            File handler at the IP
            <input name="file_handler" value="{{ old('file_handler') }}">
        </label>
        <label>
            File handler email
            <input name="file_handler_email" type="email" value="{{ old('file_handler_email') }}">
        </label>
        <label>
            Instructions received
            <input name="instructions_received" type="date" value="{{ old('instructions_received') }}">
        </label>
        <label class="intake-wide">
            Case history
            <textarea name="notes" rows="5" placeholder="Medical background, injuries, symptoms and treatment to date">{{ old('notes') }}</textarea>
        </label>
    </div>
</details>
<script>
    // "Save these details" unticked: the section's fields are greyed out and not sent with the form.
    (() => {
        const box = document.querySelector('[data-ai-extra-save]');
        const grid = document.querySelector('[data-ai-extra-fields]');
        if (!box || !grid) return;
        const sync = () => {
            grid.toggleAttribute('data-skipped', !box.checked);
            grid.querySelectorAll('input, select, textarea, button').forEach((el) => { el.disabled = !box.checked; });
        };
        box.addEventListener('change', sync);
        sync();
    })();
</script>

{{--
    New Instructions: more client and file-handler details. Hidden until the AI finds any of them
    (or staff open it), so the form stays short when typing a case in by hand.
--}}
<details class="ai-extra" data-ai-extra @if(collect(['client_title','date_of_birth','landline','address','city','county','postcode','client_profession','accident_type','file_handler','file_handler_email','instructions_received'])->contains(fn ($k) => filled(old($k)))) open @endif>
    <summary>More client and instruction details</summary>
    <div class="intake-grid">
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
    </div>
</details>

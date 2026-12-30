{{-- Add / edit a Medical Expert (contacts with type Expert), laid out like the old system's Create Medical Expert page. --}}
@php($v = fn (string $key, $default = '') => old($key, $record->data[$key] ?? $default))
@php($err = fn (string $key) => $errors->first($key) ?: $errors->first($key.'.*'))
@php($titles = config('crm_lists.expert_titles'))
@php($curTitle = $v('salutation'))
@php($checks = (array) $v('compliance_checks', []))
@php($docsByCheck = collect($record->data['compliance_documents'] ?? [])->map(fn ($d, $i) => $d + ['index' => $i])->keyBy(fn ($d) => $d['check'] ?? '_none_'.$d['index']))

@include('records.partials.directory-form-title', ['noun' => 'Medical Expert', 'back' => '/records/contacts?type=Expert', 'backLabel' => 'Medical Experts'])
<div class="route-page">
    <form class="route-card company-form expert-form" method="post" enctype="multipart/form-data"
        action="/records/contacts{{ $record->exists ? '/'.$record->id : '' }}" novalidate>
        @csrf
        @if($record->exists)
            @method('PUT')
        @endif
        @include('records.partials.opened-at')
        <input type="hidden" name="type" value="Expert">
        <input type="hidden" name="_expert_form" value="1">

        <section class="form-section">
            <h3 class="form-section-title">Professional Identity</h3>
            <div class="fieldgrid">
                <div class="field">
                    <label class="label" for="me_title">Title (optional)</label>
                    <select id="me_title" name="salutation">
                        <option value="">No title</option>
                        @foreach($titles as $t)
                            <option value="{{ $t }}" @selected($curTitle === $t)>{{ $t }}</option>
                        @endforeach
                        @if($curTitle !== '' && ! in_array($curTitle, $titles, true))
                            <option value="{{ $curTitle }}" selected>{{ $curTitle }} (previously recorded)</option>
                        @endif
                    </select>
                </div>
                <div class="field">
                    <label class="label" for="me_name">Full Name <em>*</em></label>
                    <input id="me_name" name="name" required maxlength="255" value="{{ $v('name', $record->title) }}" placeholder="e.g. Sarah Ahmed" @if($err('name')) aria-invalid="true" @endif>
                    @if($err('name'))<small class="field-error">{{ $err('name') }}</small>@endif
                </div>
                <div class="field">
                    <label class="label" for="me_gmc">GMC number</label>
                    <input id="me_gmc" name="gmc_number" maxlength="255" value="{{ $v('gmc_number') }}" placeholder="GMC number">
                </div>
                @include('records.partials.select-other', ['name' => 'speciality', 'id' => 'me_speciality', 'label' => 'Specialisation',
                    'options' => config('crm_lists.specialisations'), 'value' => $record->data['speciality'] ?? '', 'placeholder' => 'Select an option',
                    'otherName' => 'speciality_other', 'otherValue' => $record->data['speciality_other'] ?? '', 'otherLabel' => 'Please specify specialisation',
                    'otherNoun' => 'specialisation', 'required' => true, 'searchable' => true])
                <div class="field">
                    <label class="label" for="me_quals">Qualifications</label>
                    <input id="me_quals" name="qualifications" maxlength="1000" value="{{ $v('qualifications') }}" placeholder="e.g. MBChB, MRCGP, FRCS">
                </div>
            </div>
            @if($err('speciality'))<small class="field-error">{{ $err('speciality') }}</small>@endif
        </section>

        <section class="form-section">
            <h3 class="form-section-title">Practice &amp; Contacts</h3>
            <div class="fieldgrid">
                <div class="field">
                    <label class="label" for="me_practice">Practice Name</label>
                    <input id="me_practice" name="practice_name" maxlength="255" value="{{ $v('practice_name') }}" placeholder="Practice or clinic name">
                </div>
                <div class="field">
                    <label class="label" for="me_email">Email</label>
                    <input id="me_email" name="email" type="email" maxlength="254" value="{{ $v('email') }}" placeholder="name@example.com" @if($err('email')) aria-invalid="true" @endif>
                    @if($err('email'))<small class="field-error">{{ $err('email') }}</small>@endif
                </div>
                <div class="field">
                    <label class="label" for="me_phone">Phone</label>
                    <input id="me_phone" name="phone" type="tel" maxlength="255" value="{{ $v('phone') }}" placeholder="Phone">
                </div>
                <div class="field">
                    <label class="label" for="me_mobile">Mobile</label>
                    <input id="me_mobile" name="mobile" type="tel" maxlength="255" value="{{ $v('mobile') }}" placeholder="Mobile">
                </div>
                <div class="field">
                    <label class="label" for="me_sec_email">Secretary's Email</label>
                    <input id="me_sec_email" name="secretary_email" type="email" maxlength="254" value="{{ $v('secretary_email') }}" placeholder="Secretary's Email" @if($err('secretary_email')) aria-invalid="true" @endif>
                    @if($err('secretary_email'))<small class="field-error">{{ $err('secretary_email') }}</small>@endif
                </div>
                <div class="field">
                    <label class="label" for="me_sec_phone">Secretary's Phone</label>
                    <input id="me_sec_phone" name="secretary_phone" type="tel" maxlength="255" value="{{ $v('secretary_phone') }}" placeholder="Secretary's Phone">
                </div>
                <div class="field">
                    <label class="label" for="me_sec_mobile">Secretary's Mobile</label>
                    <input id="me_sec_mobile" name="secretary_mobile" type="tel" maxlength="255" value="{{ $v('secretary_mobile') }}" placeholder="Secretary's Mobile">
                </div>
                <div class="field" style="grid-column: 1 / -1;">
                    <label class="label" for="me_address">Address</label>
                    <textarea id="me_address" name="address" rows="2" placeholder="Practice address">{{ $v('address') }}</textarea>
                </div>
                <div class="field" style="grid-column: 1 / -1;">
                    <label class="label" for="me_areas">Areas Of Expertise</label>
                    <textarea id="me_areas" name="areas_of_expertise" rows="8" placeholder="Areas of expertise and clinical interests">{{ $v('areas_of_expertise') }}</textarea>
                </div>
            </div>
        </section>

        <section class="form-section">
            <h3 class="form-section-title">Fee Rates &amp; Compliance</h3>
            <div class="fieldgrid">
                @foreach(['standard_rate' => 'Standard Report Fee', 'urgent_rate' => 'Urgent Rate', 'court_rate' => 'Court Fee'] as $key => $label)
                    <div class="field">
                        <label class="label" for="me_{{ $key }}">{{ $label }}</label>
                        <div class="money-input"><span aria-hidden="true">£</span>
                            <input id="me_{{ $key }}" name="{{ $key }}" type="number" min="0" step="0.01" value="{{ $v($key) }}" placeholder="e.g. 10000" @if($err($key)) aria-invalid="true" @endif>
                        </div>
                        @if($err($key))<small class="field-error">{{ $err($key) }}</small>@endif
                    </div>
                @endforeach
            </div>

            <div class="field">
                <span class="label">Compliance Checks</span>
                <input type="hidden" name="compliance_checks" value="">
                <div class="compliance-checks" role="group" aria-label="Compliance checks">
                    @foreach(config('crm_lists.compliance_checks') as $check)
                        <label class="compliance-check">
                            <input type="checkbox" name="compliance_checks[]" value="{{ $check }}" @checked(in_array($check, $checks, true)) data-compliance-check="{{ $check }}">
                            <span>{{ $check }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="compliance-uploads">
                <p class="compliance-uploads-hint">Upload a document for each ticked check · PDF, Word, JPEG or PNG · 10 MB maximum</p>
                @foreach(config('crm_lists.compliance_checks') as $i => $check)
                    @php($existing = $docsByCheck->get($check))
                    <div class="compliance-upload" data-compliance-upload="{{ $check }}" @unless(in_array($check, $checks, true)) hidden @endunless>
                        @include('records.partials.dropzone', ['name' => 'compliance_files['.$check.']', 'id' => 'me_doc_'.$i, 'label' => $check,
                            'accept' => '.pdf,.doc,.docx,.jpg,.jpeg,.png', 'compact' => true, 'empty' => $existing ? '' : null,
                            'drop' => $existing ? 'Drop a file to replace it' : 'Drop the file here'])
                        @if($existing && $record->exists)
                            <a class="compliance-current" href="/contacts/{{ $record->id }}/documents/{{ $existing['index'] }}">Current file: {{ $existing['name'] ?? 'document' }} ↓</a>
                        @endif
                    </div>
                @endforeach
            </div>
            @if($err('compliance_files'))<small class="field-error">{{ $err('compliance_files') }}</small>@endif

            <div class="field company-status">
                <span class="label">Status</span>
                <input type="hidden" name="active" value="No">
                <label class="switch-row">
                    <input type="checkbox" name="active" value="Yes" @checked($v('active', 'Yes') !== 'No') data-status-toggle>
                    <span class="switch" aria-hidden="true"></span>
                    <span data-status-label>{{ $v('active', 'Yes') !== 'No' ? 'Active' : 'Inactive' }}</span>
                </label>
            </div>

            <div class="field">
                <label class="label" for="me_notes">Notes</label>
                <textarea id="me_notes" name="notes" rows="3" placeholder="Notes">{{ $v('notes') }}</textarea>
            </div>
        </section>

        <div class="company-form-foot">
            <a class="btn" href="/records/contacts?type=Expert">✕ Cancel</a>
            <div class="form-foot-actions">
                @unless($record->exists)
                    <button type="submit" class="btn" name="after" value="another">Create &amp; create another</button>
                @endunless
                <button type="submit" class="btn primary">{{ $record->exists ? 'Save Medical Expert' : 'Create Medical Expert' }}</button>
            </div>
        </div>
    </form>
</div>

<script>
(() => {
    const form = document.querySelector('.expert-form');
    if (!form) return;
    // Ticking a compliance check shows its upload box.
    form.querySelectorAll('[data-compliance-check]').forEach((box) => {
        const upload = form.querySelector(`[data-compliance-upload="${CSS.escape(box.dataset.complianceCheck)}"]`);
        box.addEventListener('change', () => { if (upload) upload.hidden = !box.checked; });
    });
    const toggle = form.querySelector('[data-status-toggle]');
    const label = form.querySelector('[data-status-label]');
    toggle?.addEventListener('change', () => { label.textContent = toggle.checked ? 'Active' : 'Inactive'; });
    form.addEventListener('submit', (e) => {
        const missing = [...form.querySelectorAll('[required]')].find((el) => !el.value.trim() || !el.checkValidity());
        if (!missing) return;
        e.preventDefault();
        missing.setAttribute('aria-invalid', 'true');
        missing.reportValidity();
        missing.focus();
    });
    form.addEventListener('input', (e) => { if (e.target.value?.trim()) e.target.removeAttribute('aria-invalid'); });
    form.addEventListener('change', (e) => { if (e.target.value?.trim()) e.target.removeAttribute('aria-invalid'); });
})();
</script>

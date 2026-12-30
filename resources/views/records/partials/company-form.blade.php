{{-- Add / edit form for Diagnostic Companies and Rehab Companies (contacts with a company type). --}}
@php($companyType = old('type', $record->data['type'] ?? request('type')))
@php($isRehab = $companyType === 'Rehab Company')
@php($v = fn (string $key, $default = '') => old($key, $record->data[$key] ?? $default))
@php($listUrl = '/records/contacts?type='.urlencode($companyType))
@php($tabs = $isRehab
    ? ['basic' => 'Basic Information', 'financial' => 'Financial Details', 'documents' => 'Document Types', 'treatments' => 'Treatment Types']
    : ['basic' => 'Basic Information', 'services' => 'Services & Specializations'])
@php($tabFields = [
    'basic' => ['name', 'contact_person', 'email', 'phone', 'address', 'postcode', 'active'],
    'financial' => ['billing_address', 'payment_terms', 'payment_terms_other', 'payment_method', 'payment_method_other', 'invoice_contact'],
    'documents' => ['document_types', 'document_preferences', 'communication_preferences'],
    'treatments' => ['treatment_types', 'specializations', 'service_areas'],
    'services' => ['specializations'],
])
@php($tabHasError = fn (string $tab) => collect($tabFields[$tab] ?? [])->contains(fn ($f) => $errors->has($f) || $errors->has($f.'.*')))
@php($startTab = collect(array_keys($tabs))->first(fn ($t) => $tabHasError($t)) ?? 'basic')
@php($fieldOptions = fn (string $key) => explode(',', substr($def['fields'][$key], 7)))
@php($err = fn (string $key) => $errors->first($key) ?: $errors->first($key.'.*'))

@include('records.partials.directory-form-title', ['noun' => $companyType, 'back' => $listUrl, 'backLabel' => $isRehab ? 'Rehab Companies' : 'Diagnostic Companies'])
<div class="route-page">
    <form class="route-card company-form" method="post" action="/records/contacts{{ $record->exists ? '/'.$record->id : '' }}" novalidate>
        @csrf
        @if($record->exists)
            @method('PUT')
        @endif
        @include('records.partials.opened-at')
        <input type="hidden" name="type" value="{{ $companyType }}">

        <div class="company-form-head">
            <h2>{{ $isRehab ? 'Rehab Company Details' : 'Diagnostic Company Details' }}</h2>
            <p>{{ $record->exists ? 'Update the details below' : 'Fill in the details below to create a new '.($isRehab ? 'rehab company' : 'diagnostic company') }}.</p>
        </div>

        <div class="tabs company-tabs" role="tablist" aria-label="{{ $companyType }} sections">
            @foreach($tabs as $key => $label)
                <button type="button" @class(['tab', 'on' => $key === $startTab, 'has-error' => $tabHasError($key)]) role="tab"
                    aria-selected="{{ $key === $startTab ? 'true' : 'false' }}" data-company-tab="{{ $key }}">
                    @if($tabHasError($key))<span class="tab-error" aria-label="has errors">!</span>@endif{{ $label }}
                </button>
            @endforeach
        </div>

        {{-- Basic Information --}}
        <div class="company-pane" data-company-pane="basic" @if($startTab !== 'basic') hidden @endif>
            <div class="fieldgrid two-col">
                <div class="field">
                    <label class="label" for="co_name">{{ $isRehab ? 'Company Name' : 'Company Name' }} <em>*</em></label>
                    <input id="co_name" name="name" required maxlength="255" value="{{ $v('name', $record->title) }}" placeholder="Enter company name" @error('name') aria-invalid="true" @enderror>
                    @if($err('name'))<small class="field-error">{{ $err('name') }}</small>@endif
                </div>
                <div class="field">
                    <label class="label" for="co_contact">Contact Person <em>*</em></label>
                    <input id="co_contact" name="contact_person" required maxlength="255" value="{{ $v('contact_person') }}" placeholder="Enter contact person name" @error('contact_person') aria-invalid="true" @enderror>
                    @if($err('contact_person'))<small class="field-error">{{ $err('contact_person') }}</small>@endif
                </div>
                <div class="field">
                    <label class="label" for="co_email">Email Address <em>*</em></label>
                    <input id="co_email" name="email" type="email" required maxlength="254" value="{{ $v('email') }}" placeholder="Enter email address" @error('email') aria-invalid="true" @enderror>
                    @if($err('email'))<small class="field-error">{{ $err('email') }}</small>@endif
                </div>
                <div class="field">
                    <label class="label" for="co_phone">Phone Number <em>*</em></label>
                    <input id="co_phone" name="phone" type="tel" required maxlength="255" value="{{ $v('phone') }}" placeholder="Enter phone number" @error('phone') aria-invalid="true" @enderror>
                    @if($err('phone'))<small class="field-error">{{ $err('phone') }}</small>@endif
                </div>
            </div>
            <div class="fieldgrid company-address-row">
                <div class="field span-2">
                    <label class="label" for="co_address">Address <em>*</em></label>
                    <textarea id="co_address" name="address" rows="3" required placeholder="Enter full address" @error('address') aria-invalid="true" @enderror>{{ $v('address') }}</textarea>
                    @if($err('address'))<small class="field-error">{{ $err('address') }}</small>@endif
                </div>
                <div class="field">
                    <label class="label" for="co_postcode">Postcode <em>*</em></label>
                    <input id="co_postcode" name="postcode" required maxlength="255" value="{{ $v('postcode') }}" placeholder="Enter postcode" @error('postcode') aria-invalid="true" @enderror>
                    @if($err('postcode'))<small class="field-error">{{ $err('postcode') }}</small>@endif
                </div>
            </div>
            <div class="field company-status">
                <span class="label">Status <em>*</em></span>
                <input type="hidden" name="active" value="No">
                <label class="switch-row">
                    <input type="checkbox" name="active" value="Yes" @checked($v('active', 'Yes') !== 'No') data-status-toggle>
                    <span class="switch" aria-hidden="true"></span>
                    <span data-status-label>{{ $v('active', 'Yes') !== 'No' ? 'Active' : 'Inactive' }}</span>
                </label>
                <small>Turn off to mark the {{ $isRehab ? 'rehab' : 'diagnostic' }} company as inactive.</small>
            </div>
        </div>

        @if($isRehab)
            {{-- Financial Details --}}
            <div class="company-pane" data-company-pane="financial" @if($startTab !== 'financial') hidden @endif>
                <div class="fieldgrid two-col">
                    <div class="field span-2">
                        <label class="label" for="co_billing">Billing Address</label>
                        <textarea id="co_billing" name="billing_address" rows="3" placeholder="Enter billing address (if different from main address)">{{ $v('billing_address') }}</textarea>
                        <small>Leave blank to use the main address for billing.</small>
                    </div>
                    @include('records.partials.select-other', ['name' => 'payment_terms', 'id' => 'co_terms', 'label' => 'Payment Terms',
                        'options' => $fieldOptions('payment_terms'), 'value' => $record->data['payment_terms'] ?? '', 'placeholder' => 'Select Payment Terms',
                        'otherName' => 'payment_terms_other', 'otherValue' => $record->data['payment_terms_other'] ?? '', 'otherLabel' => 'Please specify payment terms', 'otherNoun' => 'payment terms'])
                    @include('records.partials.select-other', ['name' => 'payment_method', 'id' => 'co_method', 'label' => 'Preferred Payment Method',
                        'options' => $fieldOptions('payment_method'), 'value' => $record->data['payment_method'] ?? '', 'placeholder' => 'Select Payment Method',
                        'otherName' => 'payment_method_other', 'otherValue' => $record->data['payment_method_other'] ?? '', 'otherLabel' => 'Please specify payment method', 'otherNoun' => 'payment method'])
                    <div class="field span-2">
                        <label class="label" for="co_invoice_contact">Invoice Contact</label>
                        <input id="co_invoice_contact" name="invoice_contact" maxlength="255" value="{{ $v('invoice_contact') }}" placeholder="Enter invoice contact person (if different from main contact)">
                        <small>Leave blank to use the main contact person for invoicing.</small>
                    </div>
                </div>
            </div>

            {{-- Document Types --}}
            <div class="company-pane" data-company-pane="documents" @if($startTab !== 'documents') hidden @endif>
                <div class="fieldgrid two-col">
                    <div class="field">
                        <span class="label">Required Document Types</span>
                        @include('records.partials.checklist', ['name' => 'document_types', 'options' => config('crm_lists.document_types'), 'selected' => (array) $v('document_types', [])])
                    </div>
                    <div class="field">
                        <label class="label" for="co_doc_prefs">Document Preferences</label>
                        <textarea id="co_doc_prefs" name="document_preferences" rows="8" placeholder="Enter specific document format preferences, delivery methods, or special requirements">{{ $v('document_preferences') }}</textarea>
                        <small>Any particular document formats, delivery preferences, or special handling requirements.</small>
                    </div>
                    <div class="field span-2">
                        <label class="label" for="co_comm_prefs">Communication Preferences</label>
                        <textarea id="co_comm_prefs" name="communication_preferences" rows="3" placeholder="Enter preferred communication methods and protocols">{{ $v('communication_preferences') }}</textarea>
                        <small>Preferred communication channels, frequency, and any special protocols.</small>
                    </div>
                </div>
            </div>

            {{-- Treatment Types --}}
            <div class="company-pane" data-company-pane="treatments" @if($startTab !== 'treatments') hidden @endif>
                <div class="fieldgrid two-col">
                    <div class="field">
                        <span class="label">Supported Treatment Types</span>
                        @include('records.partials.checklist', ['name' => 'treatment_types', 'options' => config('crm_lists.treatment_types'), 'selected' => (array) $v('treatment_types', [])])
                    </div>
                    <div class="company-stack">
                        <div class="field">
                            <label class="label" for="co_specs">Specializations</label>
                            <textarea id="co_specs" name="specializations" rows="5" placeholder="Enter specific areas of specialization or expertise">{{ $v('specializations') }}</textarea>
                            <small>Any specific areas of expertise, specializations, or particular focus areas.</small>
                        </div>
                        <div class="field">
                            <label class="label" for="co_areas">Service Areas</label>
                            <textarea id="co_areas" name="service_areas" rows="4" placeholder="Enter geographical service areas or coverage regions">{{ $v('service_areas') }}</textarea>
                            <small>Geographical areas covered, travel limitations, or regional preferences.</small>
                        </div>
                    </div>
                </div>
            </div>
        @else
            {{-- Services & Specializations --}}
            <div class="company-pane" data-company-pane="services" @if($startTab !== 'services') hidden @endif>
                <div class="field">
                    <label class="label" for="co_specs">Specializations</label>
                    <textarea id="co_specs" name="specializations" rows="5" placeholder="Enter specific areas of diagnostic specialization or expertise">{{ $v('specializations') }}</textarea>
                    <small>Any specific areas of expertise, diagnostic specializations, or particular focus areas.</small>
                </div>
            </div>
        @endif

        <div class="company-form-foot">
            <a class="btn" href="{{ $listUrl }}">✕ Cancel</a>
            <button type="submit" class="btn primary">Save {{ $isRehab ? 'Rehab Company' : 'Diagnostic Company' }}</button>
        </div>
    </form>
</div>

<script>
(() => {
    const form = document.querySelector('.company-form');
    if (!form) return;
    const show = (key) => {
        form.querySelectorAll('[data-company-tab]').forEach((b) => {
            const on = b.dataset.companyTab === key;
            b.classList.toggle('on', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        form.querySelectorAll('[data-company-pane]').forEach((p) => { p.hidden = p.dataset.companyPane !== key; });
    };
    form.querySelectorAll('[data-company-tab]').forEach((b) => b.addEventListener('click', () => show(b.dataset.companyTab)));
    // Status switch label
    const toggle = form.querySelector('[data-status-toggle]');
    const label = form.querySelector('[data-status-label]');
    toggle?.addEventListener('change', () => { label.textContent = toggle.checked ? 'Active' : 'Inactive'; });
    // Required fields sit on the first tab: if one is empty, open that tab and point to it before submitting.
    form.addEventListener('submit', (e) => {
        const missing = [...form.querySelectorAll('[required]')].find((el) => !el.value.trim() || (el.type === 'email' && !el.checkValidity()));
        if (!missing) return;
        e.preventDefault();
        show(missing.closest('[data-company-pane]').dataset.companyPane);
        missing.setAttribute('aria-invalid', 'true');
        missing.reportValidity();
        missing.focus();
    });
    form.addEventListener('input', (e) => { if (e.target.value.trim()) e.target.removeAttribute('aria-invalid'); });
})();
</script>

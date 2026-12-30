{{-- Add / edit an Instructing Party (contacts with type Solicitor). --}}
@php($v = fn (string $key, $default = '') => old($key, $record->data[$key] ?? $default))
@php($err = fn (string $key) => $errors->first($key))

@include('records.partials.directory-form-title', ['noun' => 'Instructing Party', 'back' => '/records/contacts?type=Solicitor', 'backLabel' => 'Instructing Parties'])
<div class="route-page">
    <form class="route-card company-form ip-form" method="post" action="/records/contacts{{ $record->exists ? '/'.$record->id : '' }}" novalidate>
        @csrf
        @if($record->exists)
            @method('PUT')
        @endif
        @include('records.partials.opened-at')
        <input type="hidden" name="type" value="Solicitor">

        <div class="company-form-head">
            <h2>Instructing Party Details</h2>
            <p>{{ $record->exists ? 'Update the details below.' : 'Fill in the details below to add a new instructing party.' }}</p>
        </div>

        <div class="fieldgrid">
            <div class="field">
                <label class="label" for="ip_name">Name <em>*</em></label>
                <input id="ip_name" name="name" required maxlength="255" value="{{ $v('name', $record->title) }}" placeholder="Firm or agency name" @if($err('name')) aria-invalid="true" @endif>
                @if($err('name'))<small class="field-error">{{ $err('name') }}</small>@endif
            </div>
            <div class="field">
                <label class="label" for="ip_contact">Contact Person</label>
                <input id="ip_contact" name="contact_person" maxlength="255" value="{{ $v('contact_person') }}" placeholder="Contact person name">
            </div>
            <div class="field">
                <label class="label" for="ip_sra">SRA ID</label>
                <input id="ip_sra" name="sra_id" maxlength="255" value="{{ $v('sra_id') }}" placeholder="SRA number">
            </div>
            <div class="field">
                <label class="label" for="ip_email">Email</label>
                <input id="ip_email" name="email" type="email" maxlength="254" value="{{ $v('email') }}" placeholder="name@example.com" @if($err('email')) aria-invalid="true" @endif>
                @if($err('email'))<small class="field-error">{{ $err('email') }}</small>@endif
            </div>
            <div class="field">
                <label class="label" for="ip_phone">Phone</label>
                <input id="ip_phone" name="phone" type="tel" maxlength="255" value="{{ $v('phone') }}" placeholder="Phone">
            </div>
            <div class="field" style="grid-column: 1 / -1;">
                <label class="label" for="ip_address">Address</label>
                <textarea id="ip_address" name="address" rows="3" placeholder="Full address">{{ $v('address') }}</textarea>
            </div>
        </div>

        <div class="field company-status">
            <span class="label">Status</span>
            <input type="hidden" name="active" value="No">
            <label class="switch-row">
                <input type="checkbox" name="active" value="Yes" @checked($v('active', 'Yes') !== 'No') data-status-toggle>
                <span class="switch" aria-hidden="true"></span>
                <span data-status-label>{{ $v('active', 'Yes') !== 'No' ? 'Active' : 'Inactive' }}</span>
            </label>
        </div>

        <div class="company-form-foot">
            <a class="btn" href="/records/contacts?type=Solicitor">✕ Cancel</a>
            <button type="submit" class="btn primary">Save Instructing Party</button>
        </div>
    </form>
</div>

<script>
(() => {
    const form = document.querySelector('.ip-form');
    if (!form) return;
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
})();
</script>

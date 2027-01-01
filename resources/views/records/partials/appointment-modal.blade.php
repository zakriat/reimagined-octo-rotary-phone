{{--
    Reschedule / Re-examination pop-up for a case (Expert Assignment tab).
    Opened by [data-appointment-open="reschedule|re-examination"] buttons, or by choosing
    "Reschedule" / "Re-examination" in the Appointment Status list. Fields start from the case's current appointment.
--}}
@php($apptErrors = $errors->getBag('appointment'))
@php($apptKindOld = old('_appointment_kind'))
<dialog class="directory-dialog appointment-dialog" id="appointmentModal" aria-labelledby="appointmentModalTitle"
    @if($apptErrors->any()) data-reopen="{{ $apptKindOld }}" @endif>
    <form class="directory-entry-form" method="post" data-appointment-form data-warn-draft="Appointment not booked" @if($apptErrors->any()) data-refused @endif
        data-action-base="/cases/{{ $record->id }}/appointments/">
        @csrf
        <input type="hidden" name="_appointment_kind" value="{{ $apptKindOld }}" data-appointment-kind>
        <div class="directory-form-head">
            <div>
                <span class="section-kicker" data-appointment-kicker>Appointment</span>
                <h3 id="appointmentModalTitle" data-appointment-title>Reschedule appointment</h3>
                <p class="appointment-modal-help" data-appointment-help></p>
            </div>
            <button type="button" class="directory-close" data-close-appointment aria-label="Close">×</button>
        </div>

        @if($apptErrors->any())
            <div class="directory-form-error" role="alert">
                @foreach($apptErrors->all() as $error)<div>{{ $error }}</div>@endforeach
            </div>
        @endif

        <div class="directory-form-section">
            <h4>Medical expert &amp; time</h4>
            <div class="directory-form-grid">
                <label class="directory-form-wide">Medical Expert
                    <select name="appt[expert]" data-appt-field="expert">
                        <option value="">Select Expert</option>
                        @foreach($experts as $ex)
                            <option value="{{ $ex->title }}" @selected(old('appt.expert') === $ex->title)>{{ $ex->title }}</option>
                        @endforeach
                        @php($caseExpert = $record->data['expert'] ?? '')
                        @if($caseExpert !== '' && ! \App\Services\Intake\DirectoryMatcher::expertNamed($experts, $caseExpert))
                            <option value="{{ $caseExpert }}">{{ $caseExpert }}{{ in_array(strtolower($caseExpert), \App\Support\CaseLetter::NO_EXPERT, true) ? '' : ' (not in directory)' }}</option>
                        @endif
                    </select>
                </label>
                <label><span data-appointment-date-label>New Appointment Date</span> <em>*</em>
                    <input type="date" name="appt[appointment_date]" required value="{{ old('appt.appointment_date') }}">
                </label>
                <label>Appointment Time <em>*</em>
                    <select name="appt[appointment_time]" required>
                        <option value="">Select time</option>
                        @foreach(['08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '12:00', '12:30', '13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '17:30', '18:00', '18:30', '19:00'] as $slot)
                            <option value="{{ $slot }}" @selected(old('appt.appointment_time') === $slot)>{{ $slot }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Duration
                    <select name="appt[appointment_duration]" data-appt-field="appointment_duration">
                        @foreach(['0.5 hour', '1 hour', '1.5 hours', '2 hours', '3 hours'] as $dur)
                            <option value="{{ $dur }}" @selected(old('appt.appointment_duration', '0.5 hour') === $dur)>{{ $dur }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
        </div>

        <div class="directory-form-section">
            <h4>Venue</h4>
            <div class="directory-form-grid">
                <label>Venue Type
                    <select name="appt[venue_type]" data-appt-field="venue_type">
                        <option value="">Select Venue Type</option>
                        @foreach(['Expert Clinic', 'Hospital', 'Client Home', 'Neutral Venue', 'Video Call'] as $vt)
                            <option value="{{ $vt }}" @selected(old('appt.venue_type') === $vt)>{{ $vt }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Venue Name<input name="appt[venue_name]" data-appt-field="venue_name" value="{{ old('appt.venue_name') }}" maxlength="255"></label>
                <label>Venue Phone<input name="appt[venue_phone]" data-appt-field="venue_phone" value="{{ old('appt.venue_phone') }}" maxlength="100"></label>
                <label class="directory-form-wide">Venue Address<textarea name="appt[venue_address]" rows="2" data-appt-field="venue_address">{{ old('appt.venue_address') }}</textarea></label>
                <label class="directory-form-wide">Special Instructions<textarea name="appt[expert_special_instructions]" rows="2" data-appt-field="expert_special_instructions" placeholder="Any special instructions or directions…">{{ old('appt.expert_special_instructions') }}</textarea></label>
            </div>
        </div>

        <div class="directory-form-section">
            <div class="directory-form-grid">
                <label class="directory-form-wide"><span data-appointment-reason-label>Reason for Reschedule</span> <em>*</em>
                    <textarea name="appt[reason]" rows="3" required maxlength="2000" data-appointment-reason>{{ old('appt.reason') }}</textarea>
                </label>
            </div>
        </div>

        <div class="directory-form-actions">
            <button class="btn primary" type="submit" data-appointment-submit>Save reschedule</button>
            <button class="btn" type="button" data-close-appointment>Cancel</button>
        </div>
    </form>
</dialog>

<script>
(() => {
    const modal = document.getElementById('appointmentModal');
    if (!modal || modal.dataset.bound) return;
    modal.dataset.bound = '1';
    const form = modal.querySelector('[data-appointment-form]');
    const statusSelect = document.getElementById('exp_appt_status');
    let statusBefore = statusSelect ? statusSelect.value : '';
    const TEXT = {
        'reschedule': {
            kicker: 'Reschedule', title: 'Reschedule appointment',
            help: 'The current appointment is kept in the history as “Rescheduled”, and this becomes the new appointment.',
            date: 'New Appointment Date', reason: 'Reason for Reschedule', placeholder: 'e.g. Claimant asked for another date because of work or childcare…', submit: 'Save reschedule',
        },
        're-examination': {
            kicker: 'Re-examination', title: 'Schedule re-examination',
            help: 'Books a follow-up examination. The first appointment stays in the history unchanged.',
            date: 'Re-examination Date', reason: 'Clinical Justification / Instructions', placeholder: 'e.g. Follow-up review of symptoms and prognosis…', submit: 'Save re-examination',
        },
    };

    // Start from the current appointment shown on the Expert Assignment tab (including unsaved edits).
    const fromCase = {
        expert: '#exp_name', appointment_duration: '#exp_appt_duration', venue_type: '#exp_venue_type', venue_name: '#exp_venue_name',
        venue_phone: '#exp_venue_phone', venue_address: '#exp_venue_address', expert_special_instructions: '#exp_special_instructions',
    };
    const open = (kind, prefill = true) => {
        const t = TEXT[kind];
        if (!t) return;
        form.action = form.dataset.actionBase + kind;
        modal.querySelector('[data-appointment-kind]').value = kind;
        modal.querySelector('[data-appointment-kicker]').textContent = t.kicker;
        modal.querySelector('[data-appointment-title]').textContent = t.title;
        modal.querySelector('[data-appointment-help]').textContent = t.help;
        modal.querySelector('[data-appointment-date-label]').textContent = t.date;
        modal.querySelector('[data-appointment-reason-label]').textContent = t.reason;
        modal.querySelector('[data-appointment-reason]').placeholder = t.placeholder;
        modal.querySelector('[data-appointment-submit]').textContent = t.submit;
        if (prefill) {
            form.querySelector('[name="appt[appointment_date]"]').value = '';
            form.querySelector('[name="appt[appointment_time]"]').value = '';
            form.querySelector('[name="appt[reason]"]').value = '';
            Object.entries(fromCase).forEach(([field, sel]) => {
                const src = document.querySelector(sel);
                const dst = form.querySelector(`[data-appt-field="${field}"]`);
                if (!src || !dst) return;
                // No duration on the case yet: keep the pop-up's own default (0.5 hour).
                if (dst.tagName === 'SELECT' && !src.value) { dst.value = [...dst.options].find((o) => o.defaultSelected)?.value ?? dst.value; return; }
                if (dst.tagName === 'SELECT' && src.value && ![...dst.options].some((o) => o.value === src.value)) dst.add(new Option(src.value, src.value));
                dst.value = src.value;
            });
        }
        form.dispatchEvent(new Event('unsaved:start', { bubbles: true }));
        modal.showModal();
        form.querySelector('[name="appt[appointment_date]"]').focus();
    };
    const close = () => {
        modal.close();
        if (statusSelect) statusSelect.value = statusBefore; // choosing Reschedule / Re-examination is an action, not a saved status
    };

    document.querySelectorAll('[data-appointment-open]').forEach((btn) => btn.addEventListener('click', () => open(btn.dataset.appointmentOpen)));
    modal.querySelectorAll('[data-close-appointment]').forEach((b) => b.addEventListener('click', close));
    modal.addEventListener('cancel', (e) => { e.preventDefault(); close(); });
    modal.addEventListener('click', (e) => { if (e.target === modal) close(); });

    if (statusSelect) {
        statusSelect.addEventListener('focus', () => { statusBefore = statusSelect.value; });
        statusSelect.addEventListener('change', () => {
            const kind = { 'Reschedule': 'reschedule', 'Re-examination': 're-examination' }[statusSelect.value];
            if (!kind) { statusBefore = statusSelect.value; return; }
            statusSelect.value = statusBefore; // an action, not a change to the case
            open(kind);
        });
    }

    // After a failed save, reopen with what was typed and the error messages.
    if (modal.dataset.reopen) {
        document.querySelector('[data-overview-tab="expert"]')?.click();
        open(modal.dataset.reopen, false);
    }
})();
</script>

{{--
    "Add Instructing Party" / "Add Medical Expert" pop-up, matching the static design (directoryFormMarkup).
    Open it with a button: data-open-directory-form="ip|expert" data-directory-target="#idOfSelectOrInput".
    The new entry is saved to Master directories and selected in the target field.
--}}
<dialog class="directory-dialog" id="directoryFormModal" aria-labelledby="directoryFormTitle">
    <form class="directory-entry-form" data-directory-form="ip" hidden>
        <input type="hidden" name="type" value="Solicitor">
        <div class="directory-form-head">
            <div><span class="section-kicker">MASTER DIRECTORIES</span><h3 id="directoryFormTitle">Add Instructing Party</h3></div>
            <button type="button" class="directory-close" data-close-directory-form aria-label="Close">×</button>
        </div>
        <div class="directory-form-grid">
            <label>Firm / Agency Name <em>*</em><input name="name" required maxlength="255"></label>
            <label>Primary Contact Person<input name="contact_person" maxlength="255"></label>
            <label>Email<input name="email" type="email" maxlength="254"></label>
            <label>Phone<input name="phone" type="tel" maxlength="255"></label>
            <label>Default / SLA Reference Number<input name="reference_number" maxlength="255"></label>
            <label class="directory-toggle-field"><input name="active" type="checkbox" value="1" checked> Is active</label>
            <label class="directory-form-wide">Address<textarea name="address" rows="3" maxlength="2000"></textarea></label>
        </div>
        <div class="directory-form-error" data-directory-error hidden></div>
        <div class="directory-form-actions">
            <button class="btn primary" type="submit">Save IP</button>
            <button class="btn" type="button" data-close-directory-form>Cancel</button>
        </div>
    </form>

    <form class="directory-entry-form" data-directory-form="expert" enctype="multipart/form-data" hidden>
        <input type="hidden" name="type" value="Expert">
        <div class="directory-form-head">
            <div><span class="section-kicker">MASTER DIRECTORIES</span><h3>Add Medical Expert</h3></div>
            <button type="button" class="directory-close" data-close-directory-form aria-label="Close">×</button>
        </div>
        <div class="directory-form-section">
            <h4>Professional Identity</h4>
            <div class="directory-form-grid">
                <label>Title (optional)<select name="salutation"><option value="">No title</option>@foreach(config('crm_lists.expert_titles') as $t)<option>{{ $t }}</option>@endforeach</select></label>
                <label>Full Name <em>*</em><input name="name" required maxlength="255"></label>
                <label>GMC Number<input name="gmc_number" placeholder="e.g. 1234567" maxlength="255"></label>
                <label>Specialization<select name="speciality"><option value="">Select an option</option>@foreach(collect(config('crm_lists.specialisations'))->reject(fn ($sp) => $sp === 'Other') as $sp)<option>{{ $sp }}</option>@endforeach</select></label>
                <label>Qualifications / Degrees<input name="qualifications" placeholder="e.g. MBChB, MRCGP, FRCS" maxlength="1000"></label>
                <label class="directory-toggle-field"><input name="active" type="checkbox" value="1" checked> Active in Expert Directory</label>
            </div>
        </div>
        <div class="directory-form-section">
            <h4>Practice &amp; Contacts</h4>
            <div class="directory-form-grid">
                <label>Practice / Clinic Name<input name="practice_name" maxlength="255"></label>
                <label>Email<input name="email" type="email" maxlength="254"></label>
                <label>Phone<input name="phone" type="tel" maxlength="255"></label>
                <label>Mobile<input name="mobile" type="tel" maxlength="255"></label>
                <label>Secretary Email<input name="secretary_email" type="email" maxlength="254"></label>
                <label>Secretary Phone<input name="secretary_phone" type="tel" maxlength="255"></label>
                <label class="directory-form-wide">Address<textarea name="address" rows="2" maxlength="2000"></textarea></label>
                <label class="directory-form-wide">Areas of Expertise &amp; Clinical Interests<textarea name="areas_of_expertise" rows="3"></textarea></label>
            </div>
        </div>
        <div class="directory-form-section">
            <h4>Fee Rates &amp; Compliance</h4>
            <div class="directory-form-grid">
                <label>Standard Report Fee (£)<input name="standard_rate" type="number" min="0" step="0.01"></label>
                <label>Urgent / Expedited Fee (£)<input name="urgent_rate" type="number" min="0" step="0.01"></label>
                <label>Court Attendance Rate (£)<input name="court_rate" type="number" min="0" step="0.01"></label>
                @include('records.partials.dropzone', ['name' => 'documents[]', 'id' => 'meComplianceDocs', 'label' => 'Compliance Documents (ICO, Indemnity, GMC, CV)', 'hint' => 'PDF, Word, JPEG or PNG · up to 10 files, 10 MB each', 'accept' => '.pdf,.doc,.docx,.jpg,.jpeg,.png', 'drop' => 'Drop compliance documents here', 'multiple' => true])
                <label class="directory-form-wide">Internal Notes<textarea name="notes" rows="3"></textarea></label>
            </div>
        </div>
        <div class="directory-form-error" data-directory-error hidden></div>
        <div class="directory-form-actions">
            <button class="btn primary" type="submit">Save Medical Expert</button>
            <button class="btn" type="button" data-close-directory-form>Cancel</button>
        </div>
    </form>
</dialog>

<script>
(() => {
    const modal = document.getElementById('directoryFormModal');
    if (!modal || modal.dataset.bound) return;
    modal.dataset.bound = '1';
    let target = null;

    const close = () => modal.close();
    modal.querySelectorAll('[data-close-directory-form]').forEach((b) => b.addEventListener('click', close));
    modal.addEventListener('click', (e) => { if (e.target === modal) close(); });

    document.querySelectorAll('[data-open-directory-form]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const kind = btn.dataset.openDirectoryForm;
            target = btn.dataset.directoryTarget ? document.querySelector(btn.dataset.directoryTarget) : null;
            modal.querySelectorAll('[data-directory-form]').forEach((f) => {
                f.hidden = f.dataset.directoryForm !== kind;
                if (!f.hidden) {
                    f.reset();
                    f.querySelector('[data-directory-error]').hidden = true;
                }
            });
            modal.showModal();
            modal.querySelector(`[data-directory-form="${kind}"] [name="name"]`)?.focus();
        });
    });

    const selectInTarget = (entry) => {
        if (!target) return;
        if (target.tagName === 'SELECT') {
            const opt = new Option(entry.name, entry.name, true, true);
            if (entry.email) opt.dataset.email = entry.email;
            if (entry.phone) opt.dataset.phone = entry.phone;
            if (entry.address) opt.dataset.address = entry.address;
            if (entry.speciality) opt.dataset.speciality = entry.speciality;
            if (entry.gmc_number) opt.dataset.gmc = entry.gmc_number;
            if (entry.standard_rate) opt.dataset.standardRate = entry.standard_rate;
            if (entry.urgent_rate) opt.dataset.urgentRate = entry.urgent_rate;
            if (!entry.phone && entry.mobile) opt.dataset.phone = entry.mobile;
            target.add(opt);
            target.value = entry.name;
        } else {
            target.value = entry.name;
            const suggestions = target.list || target._suggestList;
            if (suggestions) suggestions.appendChild(new Option(entry.name));
        }
        target.dispatchEvent(new Event('change', { bubbles: true }));
    };

    modal.querySelectorAll('[data-directory-form]').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const errEl = form.querySelector('[data-directory-error]');
            const submit = form.querySelector('[type="submit"]');
            errEl.hidden = true;
            submit.disabled = true;
            const fd = new FormData(form);
            if (!form.querySelector('[name="active"]').checked) fd.set('active', '0');
            try {
                const res = await fetch('/contacts/quick', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': @json(csrf_token()), 'Accept': 'application/json' },
                    body: fd,
                });
                const body = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const first = body.errors ? Object.values(body.errors)[0][0] : null;
                    errEl.textContent = body.message && first && body.message !== first ? `${body.message}` : (first || body.message || 'Could not save. Please check the required fields.');
                    errEl.hidden = false;
                    return;
                }
                selectInTarget(body);
                close();
            } catch {
                errEl.textContent = 'Network error: the entry was not saved.';
                errEl.hidden = false;
            } finally {
                submit.disabled = false;
            }
        });
    });
})();
</script>

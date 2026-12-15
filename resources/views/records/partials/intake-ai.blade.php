{{--
    New Instructions: reads the dropped email or document with AI and fills in the form.
    Works with the instruction dropzone (#instructionFile). Posts the file to /intake/read;
    nothing is saved until staff press "Create case reference".
--}}
<input type="hidden" name="intake_token" value="" data-intake-token>
<input type="hidden" name="intake_ai" value="" data-intake-ai>

<div class="ai-outlook-note" data-outlook-note hidden role="alert">
    <strong>This browser can’t receive emails dragged straight from Outlook.</strong>
    <span>Open this page in <b>Safari</b> and drag the email again, or drag the email to your desktop first and drop that file here.</span>
</div>

<section class="ai-intake" data-ai-intake hidden aria-live="polite">
    <div class="ai-intake-head">
        <span class="ai-intake-icon" aria-hidden="true">
            <svg viewBox="0 0 20 20"><path d="M10 2.5l1.6 4.2 4.4.3-3.4 2.8 1.1 4.3L10 11.7 6.3 14.1l1.1-4.3L4 7l4.4-.3L10 2.5z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
        </span>
        <div class="ai-intake-title">
            <strong data-ai-title>Reading the document…</strong>
            <small data-ai-subtitle></small>
        </div>
        <button type="button" class="btn ai-intake-again" data-ai-again hidden>Read again</button>
    </div>
    <div class="ai-intake-progress" data-ai-progress><span></span></div>
    <div class="ai-intake-body" data-ai-body></div>
</section>

@once
<script>
(() => {
    const input = document.getElementById('instructionFile');
    const panel = document.querySelector('[data-ai-intake]');
    if (!input || !panel) return;
    const form = input.form;
    const zone = input.closest('[data-dropzone]');
    const note = document.querySelector('[data-outlook-note]');
    const $ = (sel) => panel.querySelector(sel);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const token = document.querySelector('meta[name="csrf-token"]')?.content || form.querySelector('[name="_token"]')?.value;
    // Details used only to match or add the instructing party; the case doesn't store them.
    const ipOnly = ['ip_sra_number', 'ip_email', 'ip_phone', 'ip_address'];
    const confidenceText = { high: 'Clearly stated', medium: 'Worked out from the text', low: 'Unsure — please check' };
    let lastFile = null;
    let busy = null;

    const show = (title, subtitle = '') => {
        panel.hidden = false;
        $('[data-ai-title]').textContent = title;
        $('[data-ai-subtitle]').textContent = subtitle;
    };

    // ── Drops from Outlook that carry no file (Chrome, Edge) ─────────────────────────────
    document.addEventListener('drop', (e) => {
        if (!zone || !zone.contains(e.target)) return;
        const types = [...(e.dataTransfer?.types || [])];
        const gotFile = e.dataTransfer?.files?.length > 0;
        if (note) note.hidden = gotFile || !types.length;
        if (gotFile) setTimeout(() => input.files[0] && read(input.files[0]));
    });
    input.addEventListener('change', () => {
        if (note) note.hidden = true;
        if (input.files[0]) read(input.files[0]);
    });
    $('[data-ai-again]').addEventListener('click', () => lastFile && read(lastFile));

    // ── Reading ────────────────────────────────────────────────────────────────────────
    async function read(file) {
        if (busy) busy.abort('replaced');
        lastFile = file;
        const ctl = new AbortController();
        busy = ctl;
        const timer = setTimeout(() => ctl.abort('timeout'), 240000);
        clearAi();
        panel.classList.remove('is-error', 'is-done');
        panel.classList.add('is-busy');
        $('[data-ai-again]').hidden = true;
        $('[data-ai-body]').innerHTML = '';
        show(`Reading “${file.name}”…`, 'Opening the file and any attachments, then asking the AI. This can take up to a minute.');

        const body = new FormData();
        body.append('document', file);
        try {
            const res = await fetch('/intake/read', {
                method: 'POST', body, signal: ctl.signal, credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const json = await res.json().catch(() => null);
            if (!res.ok) {
                const msg = res.status === 419 ? 'Your session has expired. Reload the page and try again.'
                    : res.status === 413 ? 'The file is larger than the server accepts.'
                    : res.status === 429 ? 'Too many files read in a minute. Wait a moment and try again.'
                    : json?.errors?.document?.[0] || json?.message || 'The file could not be read.';
                throw new Error(msg);
            }
            if (busy === ctl) apply(json);
        } catch (err) {
            if (ctl.signal.reason === 'replaced') return; // a newer drop took over
            panel.classList.add('is-error');
            show('The document could not be read', ctl.signal.reason === 'timeout'
                ? 'The server took too long. Try again, or drop the instruction letter on its own.' : err.message);
            $('[data-ai-again]').hidden = false;
        } finally {
            clearTimeout(timer);
            if (busy === ctl) {
                panel.classList.remove('is-busy');
                busy = null;
            }
        }
    }

    // ── Filling the form ───────────────────────────────────────────────────────────────
    function clearAi() {
        form.querySelectorAll('[data-ai-value]').forEach((el) => {
            if (el.value === el.dataset.aiValue) el.value = '';
            unmark(el);
        });
        form.querySelector('[data-intake-token]').value = '';
        form.querySelector('[data-intake-ai]').value = '';
    }

    function unmark(el) {
        el.classList.remove('ai-filled', 'ai-high', 'ai-medium', 'ai-low');
        delete el.dataset.aiValue;
        el.closest('label')?.querySelector('.ai-badge')?.remove();
    }

    function setValue(el, value) {
        if (el.tagName === 'SELECT') {
            const opt = [...el.options].find((o) => o.value && o.value.toLowerCase() === String(value).toLowerCase());
            if (!opt) return false;
            el.value = opt.value;
        } else {
            el.value = value;
        }
        el.dispatchEvent(new Event('change', { bubbles: true }));
        return true;
    }

    function mark(el, f) {
        el.classList.add('ai-filled', 'ai-' + f.confidence);
        el.dataset.aiValue = el.value;
        const label = el.closest('label');
        if (!label) return;
        const badge = document.createElement('span');
        badge.className = 'ai-badge ai-' + f.confidence;
        badge.textContent = f.confidence === 'low' ? 'AI · check' : 'AI';
        badge.title = `${confidenceText[f.confidence] || ''}${f.source ? ` · “${f.source}”` : ''}${f.from ? ` — ${f.from}` : ''}`;
        const first = label.querySelector('input, select, textarea, .directory-picker, .ss-wrap');
        label.insertBefore(badge, first?.closest('label > *') || first);
        el.addEventListener('input', () => unmark(el), { once: true });
    }

    function apply(r) {
        const fields = { ...(r.fields || {}) };
        const m = r.matches || {};
        if (m.instructing_party?.status === 'matched') fields.instructing_party = { ...(fields.instructing_party || { confidence: 'high', source: null, from: null }), value: m.instructing_party.name };
        if (m.expert?.status === 'matched') fields.expert = { ...(fields.expert || { confidence: 'high' }), value: m.expert.name };

        let filled = 0;
        const conflicts = [];
        let extraFilled = false;
        for (const [key, f] of Object.entries(fields)) {
            if (ipOnly.includes(key) || !f?.value) continue;
            const el = form.elements[key];
            if (!el || el.type === 'hidden') continue;
            if (el.value && el.value.trim().toLowerCase() !== String(f.value).toLowerCase()) {
                conflicts.push([key, el, f]);
                continue;
            }
            if (!el.value && !setValue(el, f.value)) continue;
            mark(el, f);
            filled++;
            if (el.closest('[data-ai-extra]')) extraFilled = true;
        }
        if (extraFilled) {
            form.querySelector('[data-ai-extra]')?.setAttribute('open', '');
            form.querySelector('[data-ai-extra-notice]')?.removeAttribute('hidden');
        }
        if (r.token) form.querySelector('[data-intake-token]').value = r.token;
        form.querySelector('[data-intake-ai]').value = r.ai ? '1' : '';

        panel.classList.add(r.error ? 'is-error' : 'is-done');
        $('[data-ai-again]').hidden = false;
        if (r.ai) {
            show(filled ? `${filled} field${filled === 1 ? '' : 's'} filled in by AI` : 'The AI found nothing to fill in',
                'Check every field marked AI before creating the case. Hover a tag to see where the value came from.');
        } else {
            show(filled ? `${filled} field${filled === 1 ? '' : 's'} filled in from the email` : 'File read', r.error || '');
        }

        const html = [];
        if (r.ai && r.error === null && r.is_instruction === false) {
            html.push('<p class="ai-flag warn">This doesn’t look like an instruction for a report. Check it’s the right document.</p>');
        }
        if (r.ai === false && r.error && filled) html.push(`<p class="ai-flag warn">${esc(r.error)}</p>`);
        if (r.ai && r.error) html.push(`<p class="ai-flag bad">${esc(r.error)}</p>`);

        if (r.email) {
            html.push(`<dl class="ai-email"><dt>From</dt><dd>${esc(r.email.from)}</dd><dt>Subject</dt><dd>${esc(r.email.subject || '(no subject)')}</dd>${r.email.date ? `<dt>Sent</dt><dd>${esc(r.email.date)}</dd>` : ''}</dl>`);
        }
        html.push(matchLine('Instructing party', m.instructing_party, 'ip', r.fields));
        html.push(matchLine('Medical expert', m.expert, 'expert', r.fields));

        for (const [key, el, f] of conflicts) {
            const label = el.closest('label')?.childNodes[0]?.textContent.trim() || key;
            html.push(`<div class="ai-conflict" data-conflict="${esc(key)}"><span><b>${esc(label)}</b>: you entered “${esc(el.value)}”, the document says “${esc(f.value)}”.</span><button type="button" class="btn" data-use-ai="${esc(key)}">Use document value</button></div>`);
        }

        const files = r.files || [];
        if (files.length) {
            html.push('<ul class="ai-files">' + files.map((f) => `<li class="${f.depth ? 'is-child' : ''}"><span class="ai-file-name">${esc(f.name)}</span> <small>${esc(f.label)}${f.pages ? ` · ${f.pages} page${f.pages === 1 ? '' : 's'}` : ''}${f.depth ? ' · attachment, saved with the case' : ''}</small>${(f.warnings || []).map((w) => `<small class="ai-file-warn">${esc(w)}</small>`).join('')}</li>`).join('') + '</ul>');
        }
        const notes = [...(r.warnings || []), ...(r.notes || [])];
        if (notes.length) html.push('<ul class="ai-notes">' + notes.map((n) => `<li>${esc(n)}</li>`).join('') + '</ul>');
        $('[data-ai-body]').innerHTML = html.join('');

        $('[data-ai-body]').querySelectorAll('[data-use-ai]').forEach((btn) => btn.addEventListener('click', () => {
            const item = conflicts.find(([k]) => k === btn.dataset.useAi);
            if (item && setValue(item[1], item[2].value)) {
                mark(item[1], item[2]);
                btn.closest('.ai-conflict').remove();
            }
        }));
        $('[data-ai-body]').querySelectorAll('[data-ai-add]').forEach((btn) => btn.addEventListener('click', () => openAdd(btn.dataset.aiAdd, r.fields || {})));
    }

    function matchLine(title, match, kind, fields) {
        if (!match) return '';
        if (match.status === 'matched') {
            const renamed = match.ai_name && match.ai_name.toLowerCase() !== match.name.toLowerCase() ? ` (the document says “${esc(match.ai_name)}”)` : '';
            return `<p class="ai-match ok"><b>${title}:</b> matched to <b>${esc(match.name)}</b> in your directory by ${esc(match.how)}${renamed}.</p>`;
        }
        if (match.status === 'new') {
            const extra = kind === 'ip' ? [fields.ip_sra_number?.value && `SRA ${fields.ip_sra_number.value}`, fields.ip_phone?.value, fields.ip_email?.value].filter(Boolean).map(esc).join(' · ') : '';
            return `<p class="ai-match new"><b>${title}:</b> “${esc(match.name)}” isn’t in your directory yet.${extra ? ` <small>${extra}</small>` : ''} <button type="button" class="btn" data-ai-add="${kind}">＋ Add ${kind === 'ip' ? 'IP' : 'ME'}</button></p>`;
        }
        return '';
    }

    // Opens the existing "Add IP / Add ME" pop-up with the details from the letterhead filled in.
    function openAdd(kind, fields) {
        const btn = form.querySelector(`[data-open-directory-form="${kind}"]`);
        if (!btn) return;
        btn.click();
        const f = document.querySelector(`[data-directory-form="${kind}"]`);
        if (!f) return;
        const put = (name, value) => { const el = f.querySelector(`[name="${name}"]`); if (el && value && !el.value) el.value = value; };
        if (kind === 'ip') {
            put('name', fields.instructing_party?.value);
            put('email', fields.ip_email?.value || fields.file_handler_email?.value);
            put('phone', fields.ip_phone?.value);
            put('address', fields.ip_address?.value);
            put('contact_person', fields.file_handler?.value);
        } else {
            put('name', String(fields.expert?.value || '').replace(/^(dr|mr|mrs|ms|miss|prof(essor)?)\.?\s+/i, ''));
        }
    }
})();
</script>
@endonce

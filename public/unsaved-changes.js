/*
 * Leaving a page with changes that aren't saved yet asks first, and lists what was changed.
 * form[data-warn-unsaved]: the record's own form, compared field by field with how it was when the page opened
 *   (data-refused: it came back from a refused save, so nothing typed is saved).
 * form[data-warn-draft="Case note not added"]: a small form beside it that is saved on its own.
 * Loaded before the send-once script in layout.blade.php, so a form held back here isn't locked.
 */
(() => {
    const forms = [...document.querySelectorAll('form[data-warn-unsaved], form[data-warn-draft]')];
    if (!forms.length || document.querySelector('[data-read-only]')) return;
    const FLAT = 3; // up to this many changed fields are listed one by one, more are grouped by tab

    const day = (v) => (/^\d{4}-\d{2}-\d{2}$/.test(v) ? new Date(`${v}T00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : v);
    const read = (form) => {
        const out = new Map();
        const seen = {};
        [...form.elements].forEach((el) => {
            if (!el.name || el.name.startsWith('_') || el.readOnly || ['submit', 'button', 'reset', 'image', 'password'].includes(el.type)) return;
            if (el.type === 'radio') {
                if (el.checked || !out.has(el.name)) out.set(el.name, { el, value: el.checked ? el.value : '', text: el.checked ? el.value : '' });
                return;
            }
            const key = `${el.name}#${seen[el.name] = (seen[el.name] || 0) + 1}`;
            let value = el.value;
            let text = day(value);
            if (el.type === 'hidden') text = value.toUpperCase(); // the ML / IP cards
            if (el.type === 'checkbox') { value = String(el.checked); text = el.checked ? 'Yes' : 'No'; }
            if (el.type === 'file') { value = [...el.files].map((f) => f.name + f.size).join(); text = [...el.files].map((f) => f.name).join(', '); }
            if (el.tagName === 'SELECT') {
                value = [...el.selectedOptions].map((o) => o.value).join();
                text = value ? [...el.selectedOptions].map((o) => o.textContent.trim()).join(', ') : '';
            }
            out.set(key, { el, value, text });
        });
        return out;
    };

    const start = new Map();
    // What the page itself fills in while opening isn't a change: compare with the first click or key press.
    const remember = () => forms.forEach((form) => start.has(form) || start.set(form, read(form)));
    ['pointerdown', 'keydown'].forEach((type) => document.addEventListener(type, remember, { capture: true, once: true }));
    // A pop-up that fills its own fields when it opens starts from those.
    document.addEventListener('unsaved:start', (e) => start.set(e.target, read(e.target)));

    // A cancelled note or a closed pop-up was given up.
    const inUse = (form) => !form.hidden && (form.closest('dialog')?.open ?? true);
    const changes = (form) => {
        const before = start.get(form);
        if (!before || form.dataset.sending || !inUse(form)) return [];
        return [...read(form)].filter(([key, now]) => (before.get(key)?.value ?? '') !== now.value)
            .map(([key, now]) => ({ el: now.el, from: before.get(key)?.text ?? '', to: now.text }));
    };
    const refused = (form) => 'refused' in form.dataset && !form.dataset.sending && inUse(form);
    const unsaved = (except) => forms.filter((form) => form !== except && (refused(form) || changes(form).length));

    const labelOf = (el) => {
        if (el.dataset.label) return el.dataset.label;
        const byButton = el.closest('.search-select')?.querySelector('.search-select-trigger')?.getAttribute('aria-labelledby')?.split(' ')[0];
        const label = el.labels?.[0] || (byButton && document.getElementById(byButton)) || el.closest('label');
        const own = label && [...label.childNodes].filter((n) => n.nodeType === Node.TEXT_NODE).map((n) => n.data).join(' ').replace(/[\s*]+/g, ' ').trim();
        const name = el.name.replace(/\W+/g, ' ').replace(/_/g, ' ').trim();
        return own || el.getAttribute('aria-label') || name.charAt(0).toUpperCase() + name.slice(1);
    };
    const tabOf = (el) => {
        const pane = el.closest('[data-overview-pane]')?.dataset.overviewPane;
        return (pane && document.querySelector(`[data-overview-tab="${pane}"]`)?.textContent.trim())
            || el.closest('form')?.querySelector('h2, h3')?.textContent.trim() || 'This form';
    };
    // Long values are cut; when two of them start the same, from just before the first difference.
    const short = (text, other = '') => {
        const [t, o] = [text, other].map((v) => v.replace(/\s+/g, ' ').trim());
        if (t === '') return 'empty';
        let same = 0;
        while (same < t.length && t[same] === o[same]) same += 1;
        const from = Math.max(t.length, o.length) > 45 && same > 20 ? same - 15 : 0;
        const part = t.slice(from, from + 45);
        return (from ? '…' : '') + part + (from + 45 < t.length ? '…' : '');
    };

    const goTo = (el) => {
        document.getElementById('confirmDialog').close();
        const pane = el.closest('[data-overview-pane]');
        if (pane?.hidden) document.querySelector(`[data-overview-tab="${pane.dataset.overviewPane}"]`)?.click();
        for (let box = el.closest('details'); box; box = box.parentElement.closest('details')) box.open = true;
        const shown = el.closest('.search-select')?.querySelector('.search-select-trigger') || el.closest('[data-dropzone]')
            || (el.type === 'hidden' ? el.parentElement : el);
        shown.scrollIntoView({ block: 'center' });
        shown.focus({ preventScroll: true });
        shown.classList.add('is-changed-field');
        setTimeout(() => shown.classList.remove('is-changed-field'), 2500);
    };

    const row = ({ el, from, to }, title) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'unsaved-row';
        const name = document.createElement('strong');
        name.textContent = title;
        const values = document.createElement('span');
        values.textContent = from === null ? short(to) : `${short(from, to)} → ${short(to, from)}`;
        button.append(name, values);
        button.addEventListener('click', () => goTo(el));
        return button;
    };
    const summary = (dirty) => {
        const box = document.createElement('div');
        box.className = 'unsaved-list';
        const fields = dirty.filter((form) => 'warnUnsaved' in form.dataset).flatMap(changes);
        if (fields.length <= FLAT) {
            fields.forEach((f) => box.append(row(f, f.el.closest('[data-overview-pane]') ? `${tabOf(f.el)}: ${labelOf(f.el)}` : labelOf(f.el))));
        } else {
            Map.groupBy ??= (list, by) => list.reduce((m, x) => m.set(by(x), [...(m.get(by(x)) || []), x]), new Map());
            Map.groupBy(fields, (f) => tabOf(f.el)).forEach((list, tab) => {
                const group = document.createElement('details');
                group.name = 'unsaved'; // opening one tab closes the other
                const head = document.createElement('summary');
                head.textContent = `${tab}: ${list.length} change${list.length === 1 ? '' : 's'}`;
                const rows = document.createElement('div');
                rows.append(...list.map((f) => row(f, labelOf(f.el))));
                group.append(head, rows);
                box.append(group);
            });
        }
        dirty.filter((form) => 'warnDraft' in form.dataset).forEach((form) => {
            const [first] = changes(form);
            if (first) box.append(row({ ...first, from: null }, form.dataset.warnDraft));
        });
        return { box, count: fields.length };
    };

    let leaving = false; // the person chose to go on without saving
    const ask = (dirty, stays, go) => {
        const { box, count } = summary(dirty);
        const what = dirty.some(refused) ? 'Your last save didn’t go through, so what you typed isn’t saved.'
            : (count ? `You changed ${count} field${count === 1 ? '' : 's'} on this page and haven’t saved.` : 'Something on this page isn’t saved yet.');
        window.confirmBox({
            icon: 'warning', title: 'Unsaved changes', extra: box, cancel: 'Stay on this page',
            ok: stays ? 'Continue without saving it' : 'Leave without saving',
            text: `${what} ${stays ? 'If you continue, the page reloads and you will lose this.' : 'If you leave now, you will lose this.'}`,
        }, () => { leaving = true; go(); setTimeout(() => { leaving = false; }, 1000); });
    };

    // On window, after the page's own handlers, so links that stay on this page (tabs, the document viewer) are left alone.
    window.addEventListener('click', (e) => {
        const link = e.target.closest?.('a[href]');
        if (!link || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        if (link.hasAttribute('download') || (link.target && link.target !== '_self') || !/^https?:$/.test(link.protocol)) return;
        if (link.hash && link.href.split('#')[0] === location.href.split('#')[0]) return;
        const dirty = leaving ? [] : unsaved();
        if (!dirty.length) return;
        e.preventDefault();
        ask(dirty, false, () => { location.href = link.href; });
    });
    // Sending one form reloads the page, so anything unsaved in the others would go.
    document.addEventListener('submit', (e) => {
        if (e.defaultPrevented || leaving || e.target.target === '_blank') return;
        const dirty = unsaved(e.target);
        if (!dirty.length) return;
        e.preventDefault();
        ask(dirty, !!e.target.closest('main'), () => e.target.requestSubmit(e.submitter));
    });
    // Closing the tab, reloading, Back and a typed address: browsers only allow their own box here.
    window.addEventListener('beforeunload', (e) => {
        if (!leaving && !forms.some((form) => form.dataset.sending) && unsaved().length) e.preventDefault();
    });
})();

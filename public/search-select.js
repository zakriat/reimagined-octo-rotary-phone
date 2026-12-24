/*
 * Searchable dropdowns.
 * Upgrades long <select>s (more than 12 options, or any marked data-searchable) into a button + panel
 * with a "Start typing to search…" box. The real <select> stays in the form, so saving, "required",
 * change listeners and the "Other → Please specify" boxes all keep working. Opt out with data-no-search.
 */
(() => {
    const MIN_OPTIONS = 12;
    let uid = 0;

    const esc = (s) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

    function enhance(select) {
        if (select.dataset.searchEnhanced || select.multiple || select.size > 1) return;
        select.dataset.searchEnhanced = '1';
        const id = `ss${++uid}`;

        const wrap = document.createElement('div');
        wrap.className = 'search-select';
        select.parentNode.insertBefore(wrap, select);
        wrap.appendChild(select);
        select.classList.add('search-select-native');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');

        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.id = `${id}-btn`;
        trigger.className = 'search-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        trigger.setAttribute('aria-controls', `${id}-list`);
        const label = select.id ? document.querySelector(`label[for="${CSS.escape(select.id)}"]`) : select.closest('label');
        if (label) {
            // <label for="…"> clicks would open the hidden native list too; send them to this button.
            if (label.htmlFor === select.id) label.htmlFor = trigger.id;
            if (!label.id) label.id = `${id}-label`;
            trigger.setAttribute('aria-labelledby', `${label.id} ${id}-value`);
        }
        trigger.innerHTML = `<span class="search-select-value" id="${id}-value"></span>`;
        // Before the select, so a wrapping <label> forwards its clicks to this button, not the hidden native list.
        wrap.insertBefore(trigger, select);

        const panel = document.createElement('div');
        panel.className = 'search-select-panel';
        panel.hidden = true;
        panel.innerHTML = `
            <div class="search-select-search">
                <svg viewBox="0 0 20 20" aria-hidden="true"><circle cx="8.5" cy="8.5" r="5.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="m13 13 4 4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                <input type="search" autocomplete="off" spellcheck="false" placeholder="${esc(select.dataset.searchHint || 'Start typing to search…')}"
                    role="combobox" aria-autocomplete="list" aria-expanded="true" aria-controls="${id}-list" aria-label="Search options">
            </div>
            <ul class="search-select-list" id="${id}-list" role="listbox"></ul>
            <div class="search-select-empty" hidden>No matches. Try a different word.</div>`;
        wrap.appendChild(panel);

        const search = panel.querySelector('input');
        // The page picker on a short list: same look, no search box. The box stays focusable so the keyboard still works.
        if (select.closest('.pager') && select.options.length <= MIN_OPTIONS) {
            search.parentElement.classList.add('visually-hidden');
            search.inputMode = 'none'; // no on-screen keyboard on phones
        }
        const list = panel.querySelector('ul');
        const empty = panel.querySelector('.search-select-empty');
        let items = [];
        let active = -1;

        const current = () => select.options[select.selectedIndex];
        const refreshLabel = () => {
            const opt = current();
            const text = opt ? opt.textContent.trim() : '';
            const isPlaceholder = !opt || opt.value === '';
            trigger.querySelector('.search-select-value').textContent = text || 'Select an option';
            trigger.classList.toggle('is-placeholder', isPlaceholder);
            trigger.disabled = select.disabled;
            trigger.title = isPlaceholder ? '' : text;
        };

        const render = (query = '') => {
            const q = norm(query.trim());
            list.innerHTML = '';
            items = [];
            [...select.options].forEach((opt, index) => {
                if (opt.hidden) return;
                const text = opt.textContent.trim();
                const isPlaceholder = opt.value === '';
                if (q && (isPlaceholder || !norm(text).includes(q))) return;
                const li = document.createElement('li');
                li.id = `${id}-opt-${index}`;
                li.role = 'option';
                li.className = 'search-select-option' + (isPlaceholder ? ' is-placeholder' : '');
                li.dataset.index = index;
                li.setAttribute('aria-selected', index === select.selectedIndex ? 'true' : 'false');
                if (opt.disabled) li.setAttribute('aria-disabled', 'true');
                if (q) {
                    const at = norm(text).indexOf(q);
                    li.innerHTML = `${esc(text.slice(0, at))}<mark>${esc(text.slice(at, at + q.length))}</mark>${esc(text.slice(at + q.length))}`;
                } else {
                    li.textContent = text;
                }
                list.appendChild(li);
                items.push(li);
            });
            empty.hidden = items.length > 0;
            const selectedPos = items.findIndex((li) => Number(li.dataset.index) === select.selectedIndex);
            setActive(q ? 0 : Math.max(selectedPos, 0));
        };

        const setActive = (pos) => {
            items.forEach((li) => li.classList.remove('is-active'));
            active = items.length ? Math.max(0, Math.min(pos, items.length - 1)) : -1;
            const li = items[active];
            if (li) {
                li.classList.add('is-active');
                search.setAttribute('aria-activedescendant', li.id);
                li.scrollIntoView({ block: 'nearest' });
            } else {
                search.removeAttribute('aria-activedescendant');
            }
        };

        const scroller = select.closest('.case-documents-list');
        const place = () => {
            // Open upwards when there is not enough room below.
            const rect = trigger.getBoundingClientRect();
            const below = window.innerHeight - rect.bottom;
            // Inside a scrolling list always open downwards: the list can scroll to it (see open()).
            wrap.classList.toggle('opens-up', !scroller && below < 320 && rect.top > below);
        };

        const open = () => {
            if (!panel.hidden || select.disabled) return;
            document.querySelectorAll('.search-select.is-open').forEach((w) => w !== wrap && w._close?.(false));
            search.value = '';
            render();
            place();
            panel.hidden = false;
            wrap.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            setActive(active); // scroll to the chosen option, only possible once the panel is visible
            search.focus();
            if (scroller) panel.scrollIntoView({ block: 'nearest' });
        };

        const close = (focusTrigger = true) => {
            if (panel.hidden) return;
            panel.hidden = true;
            wrap.classList.remove('is-open', 'opens-up');
            trigger.setAttribute('aria-expanded', 'false');
            if (focusTrigger) trigger.focus();
        };
        wrap._close = close;

        const choose = (li) => {
            if (!li || li.getAttribute('aria-disabled') === 'true') return;
            const index = Number(li.dataset.index);
            const changed = index !== select.selectedIndex;
            select.selectedIndex = index;
            refreshLabel();
            close();
            if (changed) {
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        };

        trigger.addEventListener('click', () => (panel.hidden ? open() : close()));
        trigger.addEventListener('keydown', (e) => {
            if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) { e.preventDefault(); open(); }
            else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) { open(); search.value = e.key; render(e.key); e.preventDefault(); }
        });
        search.addEventListener('input', () => render(search.value));
        search.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown') { e.preventDefault(); setActive(active + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
            else if (e.key === 'Home') { e.preventDefault(); setActive(0); }
            else if (e.key === 'End') { e.preventDefault(); setActive(items.length - 1); }
            else if (e.key === 'Enter') { e.preventDefault(); choose(items[active]); }
            else if (e.key === 'Escape') { e.preventDefault(); close(); }
            else if (e.key === 'Tab') { close(false); }
        });
        list.addEventListener('mousedown', (e) => e.preventDefault());
        // preventDefault stops a wrapping <label> re-clicking its control (which reopened a list).
        panel.addEventListener('click', (e) => { if (e.target !== search) e.preventDefault(); });
        list.addEventListener('click', (e) => choose(e.target.closest('li')));
        list.addEventListener('mousemove', (e) => {
            const li = e.target.closest('li');
            if (li && !li.classList.contains('is-active')) setActive(items.indexOf(li));
        });

        // Keep the button in step with the real select, however its value changes.
        select.addEventListener('change', refreshLabel);
        select.addEventListener('focus', () => trigger.focus());
        // Any click still reaching the hidden select opens this list rather than the browser's own.
        select.addEventListener('click', (e) => { e.preventDefault(); open(); });
        select.addEventListener('invalid', () => trigger.classList.add('is-invalid'));
        select.addEventListener('change', () => trigger.classList.remove('is-invalid'));
        new MutationObserver(refreshLabel).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'aria-invalid'] });
        const proto = HTMLSelectElement.prototype;
        ['value', 'selectedIndex'].forEach((prop) => {
            const desc = Object.getOwnPropertyDescriptor(proto, prop);
            Object.defineProperty(select, prop, {
                configurable: true,
                get() { return desc.get.call(this); },
                set(v) { desc.set.call(this, v); refreshLabel(); },
            });
        });
        select.form?.addEventListener('reset', () => setTimeout(refreshLabel));

        refreshLabel();
    }

    /*
     * Typed fields with suggestions (<input list="…">, e.g. Instructing Party). The browser's own
     * suggestion box is replaced by a styled list; typing a name that isn't listed is still allowed.
     */
    const MAX_SUGGESTIONS = 150;

    function suggest(input) {
        const datalist = input.list;
        if (!datalist || input.dataset.suggestEnhanced) return;
        input.dataset.suggestEnhanced = '1';
        input._suggestList = datalist;
        input.removeAttribute('list');
        const id = `ss${++uid}`;

        const wrap = document.createElement('div');
        wrap.className = 'search-select search-suggest';
        input.parentNode.insertBefore(wrap, input);
        wrap.appendChild(input);
        input.classList.add('search-suggest-input');
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', `${id}-list`);

        const panel = document.createElement('div');
        panel.className = 'search-select-panel';
        panel.hidden = true;
        panel.innerHTML = `<ul class="search-select-list" id="${id}-list" role="listbox"></ul>
            <div class="search-select-empty" hidden></div>`;
        wrap.appendChild(panel);
        const list = panel.querySelector('ul');
        const note = panel.querySelector('.search-select-empty');
        let items = [];
        let active = -1;

        const setActive = (i) => {
            items[active]?.classList.remove('is-active');
            active = i;
            const li = items[active];
            if (li) { li.classList.add('is-active'); li.scrollIntoView({ block: 'nearest' }); input.setAttribute('aria-activedescendant', li.id); }
            else input.removeAttribute('aria-activedescendant');
        };

        const render = () => {
            const q = norm(input.value.trim());
            const seen = new Set();
            const values = [...datalist.options].map((o) => o.value).filter((v) => v && !seen.has(v) && seen.add(v));
            const matches = q ? values.filter((v) => norm(v).includes(q)) : values;
            // Names starting with what was typed come first.
            if (q) matches.sort((a, b) => (norm(b).startsWith(q) - norm(a).startsWith(q)));
            list.innerHTML = '';
            items = matches.slice(0, MAX_SUGGESTIONS).map((value, i) => {
                const li = document.createElement('li');
                li.className = 'search-select-option';
                li.id = `${id}-o${i}`;
                li.setAttribute('role', 'option');
                li.dataset.value = value;
                const at = q ? norm(value).indexOf(q) : -1;
                li.innerHTML = at >= 0
                    ? `${esc(value.slice(0, at))}<mark>${esc(value.slice(at, at + q.length))}</mark>${esc(value.slice(at + q.length))}`
                    : esc(value);
                if (value === input.value) li.setAttribute('aria-selected', 'true');
                list.appendChild(li);
                return li;
            });
            active = -1;
            input.removeAttribute('aria-activedescendant');
            list.hidden = !items.length;
            note.hidden = items.length > 0 && matches.length <= MAX_SUGGESTIONS;
            note.textContent = !matches.length
                ? (values.length ? `No match for "${input.value.trim()}". It will be saved as typed.` : 'No saved entries yet.')
                : `Showing ${MAX_SUGGESTIONS} of ${matches.length}. Keep typing to narrow it down.`;
        };

        const open = () => {
            if (input.disabled || input.readOnly) return;
            render();
            panel.hidden = false;
            wrap.classList.add('is-open');
            input.setAttribute('aria-expanded', 'true');
            const r = wrap.getBoundingClientRect();
            wrap.classList.toggle('opens-up', window.innerHeight - r.bottom < 260 && r.top > window.innerHeight - r.bottom);
        };
        const close = () => {
            panel.hidden = true;
            wrap.classList.remove('is-open', 'opens-up');
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        };
        wrap._close = close;

        const choose = (li) => {
            input.value = li.dataset.value;
            close();
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        };

        input.addEventListener('focus', open);
        input.addEventListener('click', () => { if (panel.hidden) open(); });
        input.addEventListener('input', (e) => { if (e.isTrusted) { if (panel.hidden) open(); else render(); } });
        input.addEventListener('blur', () => setTimeout(() => { if (document.activeElement !== input) close(); }, 120));
        input.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (panel.hidden) { open(); return; }
                if (!items.length) return;
                const next = e.key === 'ArrowDown' ? active + 1 : active - 1;
                setActive((next + items.length) % items.length);
            } else if (e.key === 'Enter' && !panel.hidden && active >= 0) {
                e.preventDefault();
                choose(items[active]);
            } else if (e.key === 'Escape' && !panel.hidden) {
                e.preventDefault();
                close();
            } else if (e.key === 'Tab') {
                close();
            }
        });
        // Keep focus in the field while clicking the list.
        panel.addEventListener('mousedown', (e) => e.preventDefault());
        panel.addEventListener('click', (e) => e.preventDefault());
        list.addEventListener('click', (e) => { const li = e.target.closest('li'); if (li) choose(li); });
        list.addEventListener('mousemove', (e) => { const li = e.target.closest('li'); if (li && items.indexOf(li) !== active) setActive(items.indexOf(li)); });
    }

    const shouldEnhance = (s) => !s.dataset.noSearch && !s.closest('[data-no-search]')
        && (s.hasAttribute('data-searchable') || s.options.length > MIN_OPTIONS);

    const scan = (root = document) => {
        root.querySelectorAll('select').forEach((s) => shouldEnhance(s) && enhance(s));
        root.querySelectorAll('input[list]').forEach((i) => !i.dataset.noSearch && suggest(i));
    };

    document.addEventListener('click', (e) => {
        document.querySelectorAll('.search-select.is-open').forEach((w) => { if (!w.contains(e.target)) w._close(false); });
    });
    window.addEventListener('resize', () => document.querySelectorAll('.search-select.is-open').forEach((w) => w._close(false)));

    window.SearchSelect = { scan, enhance, suggest };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => scan());
    else scan();
})();

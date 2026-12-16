/*
 * Themed date picker.
 * The browser's own calendar can't be styled, so every <input type="date"> opens this panel instead.
 * The real date input stays in the form and keeps its value (YYYY-MM-DD), "required", min/max,
 * typing a date by hand and any change listeners. Opt out with data-native-picker.
 */
(() => {
    const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    const DAYS = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];
    const pad = (n) => String(n).padStart(2, '0');
    const iso = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
    const parse = (s) => {
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || '');
        return m ? new Date(+m[1], +m[2] - 1, +m[3]) : null;
    };
    const todayDate = () => { const t = new Date(); return new Date(t.getFullYear(), t.getMonth(), t.getDate()); };
    const addDays = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n);
    const addMonths = (d, n) => {
        const t = new Date(d.getFullYear(), d.getMonth() + n, 1);
        return new Date(t.getFullYear(), t.getMonth(), Math.min(d.getDate(), new Date(t.getFullYear(), t.getMonth() + 1, 0).getDate()));
    };
    const chevron = (dir) => `<svg viewBox="0 0 20 20" aria-hidden="true"><path d="${dir === 'prev' ? 'M12.5 4.5 7 10l5.5 5.5' : 'M7.5 4.5 13 10l-5.5 5.5'}" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"/></svg>`;

    const panel = document.createElement('div');
    panel.className = 'date-picker';
    panel.hidden = true;
    panel.setAttribute('role', 'dialog');
    panel.setAttribute('aria-label', 'Choose date');
    panel.innerHTML = `
        <div class="date-picker-head">
            <button type="button" class="date-picker-nav" data-step="-1" aria-label="Previous month">${chevron('prev')}</button>
            <button type="button" class="date-picker-title" aria-live="polite"></button>
            <button type="button" class="date-picker-nav" data-step="1" aria-label="Next month">${chevron('next')}</button>
        </div>
        <div class="date-picker-body"></div>
        <div class="date-picker-foot">
            <button type="button" class="date-picker-link" data-action="clear">Clear</button>
            <button type="button" class="date-picker-link is-primary" data-action="today">Today</button>
        </div>`;
    const title = panel.querySelector('.date-picker-title');
    const body = panel.querySelector('.date-picker-body');
    const prevBtn = panel.querySelector('[data-step="-1"]');
    const nextBtn = panel.querySelector('[data-step="1"]');
    const todayBtn = panel.querySelector('[data-action="today"]');
    const clearBtn = panel.querySelector('[data-action="clear"]');

    let input = null;     // the date input the panel belongs to
    let view = null;      // first day of the month on show
    let focusDay = null;  // day the keyboard cursor is on
    let mode = 'days';    // 'days' | 'months' | 'years'

    const limits = () => ({ min: parse(input.min), max: parse(input.max) });
    const allowed = (d) => {
        const { min, max } = limits();
        return !(min && d < min) && !(max && d > max);
    };
    const monthAllowed = (y, m) => {
        const { min, max } = limits();
        return !(min && new Date(y, m + 1, 0) < min) && !(max && new Date(y, m, 1) > max);
    };

    const yearAllowed = (y) => {
        const { min, max } = limits();
        return !(min && new Date(y, 11, 31) < min) && !(max && new Date(y, 0, 1) > max);
    };

    function render() {
        const y = view.getFullYear();
        const m = view.getMonth();
        panel.classList.toggle('is-months', mode !== 'days');
        if (mode === 'years') {
            const first = Math.floor(y / 12) * 12;
            title.textContent = `${first} – ${first + 11}`;
            title.setAttribute('aria-label', `${first} to ${first + 11}, back to the calendar`);
            prevBtn.setAttribute('aria-label', 'Previous 12 years');
            nextBtn.setAttribute('aria-label', 'Next 12 years');
            const selected = parse(input.value);
            body.innerHTML = `<div class="date-picker-months">${Array.from({ length: 12 }, (_, i) => first + i).map((year) => {
                const cls = ['date-picker-month'];
                if (selected && selected.getFullYear() === year) cls.push('is-selected');
                if (year === y) cls.push('is-focus');
                return `<button type="button" class="${cls.join(' ')}" data-year="${year}"${yearAllowed(year) ? '' : ' disabled'}>${year}</button>`;
            }).join('')}</div>`;
            prevBtn.disabled = !yearAllowed(first - 1) && !!limits().min;
            nextBtn.disabled = !yearAllowed(first + 12) && !!limits().max;
            return;
        }
        if (mode === 'months') {
            title.textContent = String(y);
            title.setAttribute('aria-label', `${y}, choose a year`);
            prevBtn.setAttribute('aria-label', 'Previous year');
            nextBtn.setAttribute('aria-label', 'Next year');
            const selected = parse(input.value);
            body.innerHTML = `<div class="date-picker-months">${MONTHS.map((name, i) => {
                const cls = ['date-picker-month'];
                if (selected && selected.getFullYear() === y && selected.getMonth() === i) cls.push('is-selected');
                if (i === m) cls.push('is-focus');
                return `<button type="button" class="${cls.join(' ')}" data-month="${i}"${monthAllowed(y, i) ? '' : ' disabled'}>${name.slice(0, 3)}</button>`;
            }).join('')}</div>`;
            prevBtn.disabled = !monthAllowed(y - 1, 11) && !!limits().min;
            nextBtn.disabled = !monthAllowed(y + 1, 0) && !!limits().max;
            return;
        }

        title.textContent = `${MONTHS[m]} ${y}`;
        title.setAttribute('aria-label', `${MONTHS[m]} ${y}, choose month and year`);
        prevBtn.setAttribute('aria-label', 'Previous month');
        nextBtn.setAttribute('aria-label', 'Next month');
        const today = iso(new Date());
        const selected = input.value;
        const start = addDays(view, -((view.getDay() + 6) % 7)); // weeks start on Monday
        let html = `<div class="date-picker-grid" role="grid">${DAYS.map((d) => `<span class="date-picker-dow" aria-hidden="true">${d}</span>`).join('')}`;
        for (let i = 0; i < 42; i++) {
            const d = addDays(start, i);
            const key = iso(d);
            const cls = ['date-picker-day'];
            if (d.getMonth() !== m) cls.push('is-outside');
            if (key === today) cls.push('is-today');
            if (key === selected) cls.push('is-selected');
            if (focusDay && key === iso(focusDay)) cls.push('is-focus');
            const label = d.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
            html += `<button type="button" class="${cls.join(' ')}" data-date="${key}" tabindex="-1" aria-label="${label}"`
                + `${key === selected ? ' aria-pressed="true"' : ''}${allowed(d) ? '' : ' disabled'}>${d.getDate()}</button>`;
        }
        body.innerHTML = html + '</div>';
        const { min, max } = limits();
        prevBtn.disabled = !!min && new Date(y, m, 0) < min;
        nextBtn.disabled = !!max && new Date(y, m + 1, 1) > max;
        todayBtn.disabled = !allowed(todayDate());
    }

    function place() {
        const r = input.getBoundingClientRect();
        const h = panel.offsetHeight;
        const w = panel.offsetWidth;
        const below = window.innerHeight - r.bottom;
        const top = below < h + 12 && r.top > below ? r.top - h - 6 : r.bottom + 6;
        const left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8));
        panel.style.top = `${Math.round(Math.max(8, Math.min(top, window.innerHeight - h - 8)))}px`;
        panel.style.left = `${Math.round(left)}px`;
    }

    function open(el, { focusGrid = false } = {}) {
        if (el.disabled || el.readOnly) return;
        if (input && input !== el) close(false);
        input = el;
        const value = parse(el.value);
        const start = value || (() => {
            const { min, max } = limits();
            const t = todayDate();
            return max && t > max ? max : min && t < min ? min : t;
        })();
        view = new Date(start.getFullYear(), start.getMonth(), 1);
        focusDay = focusGrid ? start : null;
        mode = 'days';
        // Inside a modal <dialog> the panel must live in the dialog to sit above it.
        (el.closest('dialog') || document.body).appendChild(panel);
        panel.hidden = false;
        render();
        place();
        el.classList.add('date-picker-open');
        el.setAttribute('aria-expanded', 'true');
        if (focusGrid) panel.querySelector('.is-focus')?.focus();
    }

    function close(returnFocus = true) {
        if (!input) return;
        const el = input;
        panel.hidden = true;
        el.classList.remove('date-picker-open');
        el.setAttribute('aria-expanded', 'false');
        input = null;
        if (returnFocus && panel.contains(document.activeElement)) el.focus();
    }

    function commit(value) {
        const el = input;
        const changed = el.value !== value;
        el.value = value;
        close();
        el.focus();
        if (changed) {
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function moveFocus(d) {
        if (!allowed(d)) return;
        focusDay = d;
        if (d.getMonth() !== view.getMonth() || d.getFullYear() !== view.getFullYear()) view = new Date(d.getFullYear(), d.getMonth(), 1);
        render();
        panel.querySelector('.is-focus')?.focus();
    }

    // Panel clicks
    panel.addEventListener('mousedown', (e) => { if (!e.target.closest('button')) e.preventDefault(); });
    panel.addEventListener('click', (e) => {
        const btn = e.target.closest('button');
        if (!btn || btn.disabled || !input) return;
        if (btn.dataset.date) commit(btn.dataset.date);
        else if (btn.dataset.month) { view = new Date(view.getFullYear(), +btn.dataset.month, 1); mode = 'days'; render(); place(); }
        else if (btn.dataset.year) { view = new Date(+btn.dataset.year, view.getMonth(), 1); mode = 'months'; render(); place(); }
        else if (btn.dataset.step) {
            const step = +btn.dataset.step;
            view = mode === 'years' ? new Date(view.getFullYear() + step * 12, view.getMonth(), 1)
                : mode === 'months' ? new Date(view.getFullYear() + step, view.getMonth(), 1) : addMonths(view, step);
            render(); place();
        } else if (btn === title) { mode = { days: 'months', months: 'years', years: 'days' }[mode]; render(); place(); }
        else if (btn.dataset.action === 'today') commit(iso(new Date()));
        else if (btn.dataset.action === 'clear') commit('');
    });
    panel.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { e.preventDefault(); close(); return; }
        if (e.key === 'Tab') {
            // Keep Tab inside the panel while it is open.
            const items = [...panel.querySelectorAll('button:not([disabled])')].filter((b) => !b.classList.contains('date-picker-day') || b.classList.contains('is-focus') || b.classList.contains('is-selected'));
            const i = items.indexOf(document.activeElement);
            const next = items[(i + (e.shiftKey ? -1 : 1) + items.length) % items.length];
            if (next) { e.preventDefault(); next.focus(); }
            return;
        }
        const day = e.target.closest('.date-picker-day');
        if (!day) return;
        const d = parse(day.dataset.date);
        const moves = {
            ArrowLeft: () => addDays(d, -1), ArrowRight: () => addDays(d, 1),
            ArrowUp: () => addDays(d, -7), ArrowDown: () => addDays(d, 7),
            PageUp: () => addMonths(d, e.shiftKey ? -12 : -1), PageDown: () => addMonths(d, e.shiftKey ? 12 : 1),
            Home: () => addDays(d, -((d.getDay() + 6) % 7)), End: () => addDays(d, 6 - ((d.getDay() + 6) % 7)),
        };
        if (moves[e.key]) { e.preventDefault(); moveFocus(moves[e.key]()); }
    });

    const isDate = (el) => el instanceof HTMLInputElement && el.type === 'date' && !el.hasAttribute('data-native-picker') && !el.closest('[data-native-picker]');

    // Clicking a date field opens the panel; typing in it still works because focus stays in the field.
    document.addEventListener('click', (e) => {
        const el = e.target;
        if (isDate(el)) {
            e.preventDefault(); // stops the browser's own calendar (Firefox, Safari)
            if (input === el) close(false); else open(el);
            return;
        }
        if (input && !panel.contains(el)) close(false);
    }, true); // capture: runs before Firefox's own calendar button sees the click
    document.addEventListener('keydown', (e) => {
        const el = e.target;
        if (!isDate(el)) return;
        if ((e.altKey && e.key === 'ArrowDown') || e.key === 'F4' || (e.key === ' ' && input !== el)) {
            e.preventDefault();
            open(el, { focusGrid: true });
        } else if (e.key === 'Escape' && input === el) {
            e.preventDefault();
            close();
        } else if (e.key === 'Tab' && input === el) {
            close(false);
        }
    }, true);
    // Typing a date by hand moves the open calendar to it.
    document.addEventListener('input', (e) => {
        if (input && e.target === input && e.isTrusted) {
            const d = parse(input.value);
            if (d) view = new Date(d.getFullYear(), d.getMonth(), 1);
            render();
        }
    });
    window.addEventListener('resize', () => input && place());
    window.addEventListener('scroll', () => input && place(), true);
    document.addEventListener('close', (e) => { if (input && e.target.contains?.(input)) close(false); }, true);

    // Announce the popup on every date field, now and later.
    const mark = (root) => root.querySelectorAll?.('input[type="date"]').forEach((el) => {
        if (isDate(el) && !el.hasAttribute('aria-haspopup')) { el.setAttribute('aria-haspopup', 'dialog'); el.setAttribute('aria-expanded', 'false'); }
    });
    const start = () => {
        mark(document);
        new MutationObserver((list) => list.forEach((m) => m.addedNodes.forEach((n) => n.nodeType === 1 && (isDate(n) ? mark(n.parentNode) : mark(n))))).observe(document.body, { childList: true, subtree: true });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();

    window.DatePicker = { open, close };
})();

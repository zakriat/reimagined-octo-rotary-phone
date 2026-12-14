/*
 * Toast messages.
 * Server flash messages arrive as <template data-toast="success|error|warning|info"> inside
 * [data-toast-region] (layout.blade.php). Scripts can call window.toast('Saved.', 'success').
 * Success, info and warning close themselves; errors stay until closed. Hover or focus pauses the timer.
 */
(() => {
    const TITLES = { success: 'Done', error: 'Something went wrong', warning: 'Please check', info: 'Note' };
    const DURATION = { success: 5000, info: 6000, warning: 8000, error: 0 };
    const ICONS = {
        success: '<path d="M5 10.5 8.5 14 15 7" />',
        error: '<path d="M10 6v5" /><path d="M10 14h.01" />',
        warning: '<path d="M10 6v5" /><path d="M10 14h.01" />',
        info: '<path d="M10 9v5" /><path d="M10 6h.01" />',
    };
    const MAX = 4;

    let region;
    const getRegion = () => {
        if (region && document.body.contains(region)) return region;
        region = document.querySelector('[data-toast-region]');
        if (!region) {
            region = document.createElement('div');
            region.className = 'toast-region';
            region.setAttribute('aria-live', 'polite');
            document.body.appendChild(region);
        }
        return region;
    };

    function dismiss(el) {
        if (!el || el.dataset.leaving) return;
        el.dataset.leaving = '1';
        clearTimeout(el._timer);
        el.classList.add('is-leaving');
        const done = () => el.remove();
        el.addEventListener('animationend', done, { once: true });
        setTimeout(done, 400); // in case animations are off
    }

    function toast(message, type = 'success', options = {}) {
        if (!message) return null;
        if (!TITLES[type]) type = 'info';
        const box = getRegion();

        const el = document.createElement('div');
        el.className = `toast toast-${type}`;
        el.setAttribute('role', type === 'error' ? 'alert' : 'status');
        el.innerHTML = `
            <span class="toast-icon" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${ICONS[type]}</svg></span>
            <div class="toast-body"><strong class="toast-title"></strong><p class="toast-text"></p></div>
            <button type="button" class="toast-close" aria-label="Close message">×</button>`;
        el.querySelector('.toast-title').textContent = options.title || TITLES[type];
        el.querySelector('.toast-text').textContent = message;
        el.querySelector('.toast-close').addEventListener('click', () => dismiss(el));

        const ms = options.duration ?? DURATION[type];
        let remaining = ms, started;
        const start = () => {
            if (!ms || el.dataset.leaving) return;
            started = Date.now();
            el._timer = setTimeout(() => dismiss(el), remaining);
        };
        const pause = () => {
            if (!ms || !started) return;
            clearTimeout(el._timer);
            remaining = Math.max(1200, remaining - (Date.now() - started));
            started = null;
        };
        el.addEventListener('mouseenter', pause);
        el.addEventListener('mouseleave', start);
        el.addEventListener('focusin', pause);
        el.addEventListener('focusout', (e) => { if (!el.contains(e.relatedTarget)) start(); });

        box.appendChild(el);
        const live = box.querySelectorAll('.toast:not(.is-leaving)');
        if (live.length > MAX) dismiss(live[0]);
        start();
        return el;
    }

    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape' || !region) return;
        const focused = document.activeElement?.closest?.('.toast');
        if (focused) dismiss(focused);
    });

    function showFlash() {
        getRegion().querySelectorAll('template[data-toast]').forEach((t) => {
            toast(t.content.textContent.trim(), t.dataset.toast);
            t.remove();
        });
    }

    window.toast = toast;
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', showFlash);
    else showFlash();
})();

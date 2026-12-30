(() => {
  const spacing = 8;
  const holdDelay = 500;
  const touchDismissDelay = 2000;
  const touchSlop = 10;
  let active;
  let dismissTimer;

  function dismiss() {
    window.clearTimeout(dismissTimer);
    if (!active) return;
    active.tip.hidden = true;
    active = null;
  }

  function positionTip() {
    if (!active) return;
    const { trigger, tip } = active;
    const button = trigger.getBoundingClientRect();
    const viewport = document.documentElement;
    if (button.bottom <= 0 || button.top >= viewport.clientHeight) {
      dismiss();
      return;
    }

    const width = tip.offsetWidth;
    const height = tip.offsetHeight;
    const left = Math.max(spacing, Math.min(
      button.left + (button.width - width) / 2,
      viewport.clientWidth - width - spacing
    ));
    const above = button.top - height - spacing;
    const below = button.bottom + spacing;
    const top = above >= spacing ? above : below;
    tip.style.left = `${left}px`;
    tip.style.top = `${Math.min(top, viewport.clientHeight - height - spacing)}px`;
  }

  const descriptions = [
    ['accessibility-toggle-btn', 'Accessibility', 'Adjust text size, contrast and motion settings.'],
    ['lang-toggle-btn', 'Languages', 'Choose a language for the website.'],
    ['whatsapp-toggle-btn', 'WhatsApp', 'Message the ML Doctors team on WhatsApp.'],
    ['mld-cue-launch', 'MLD Cue', 'Ask about our services, reports and how to instruct an expert.'],
    ['back-to-top-btn', 'Return to the top of the page'],
  ];

  descriptions.forEach(([id, label, description]) => {
    const trigger = document.getElementById(id);
    if (!trigger) return;

    trigger.setAttribute('data-utility-tooltip-trigger', '');
    const tip = document.createElement('div');
    const title = document.createElement('strong');
    title.textContent = label;
    tip.id = `${id}-tooltip`;
    tip.className = 'mld-utility-tooltip';
    tip.setAttribute('role', 'tooltip');
    tip.hidden = true;
    tip.append(title);
    if (description) tip.append(` ${description}`);
    document.body.append(tip);

    const describedBy = trigger.getAttribute('aria-describedby');
    trigger.setAttribute('aria-describedby', [describedBy, tip.id].filter(Boolean).join(' '));

    let press;
    let holdTimer;
    let suppressTap = false;

    function show(touch = false) {
      if (trigger.getAttribute('aria-expanded') === 'true') return false;
      dismiss();
      active = { trigger, tip, touch };
      tip.hidden = false;
      positionTip();
      return !tip.hidden;
    }

    function endPress(event) {
      if (press?.id !== event.pointerId) return;
      window.clearTimeout(holdTimer);
      press = null;
    }

    function scheduleDismiss() {
      if (active?.trigger !== trigger || active.touch) return;
      window.clearTimeout(dismissTimer);
      dismissTimer = window.setTimeout(() => {
        if (!trigger.matches(':hover, :focus-visible') && !tip.matches(':hover')) dismiss();
      }, 150);
    }

    trigger.addEventListener('pointerenter', (event) => {
      if (event.pointerType === 'mouse') show();
    });
    trigger.addEventListener('focus', () => {
      if (trigger.matches(':focus-visible')) show();
    });
    trigger.addEventListener('pointerdown', (event) => {
      if (!event.isPrimary) return;
      suppressTap = false;
      if (event.pointerType !== 'touch') return;
      press = { id: event.pointerId, x: event.clientX, y: event.clientY };
      window.clearTimeout(holdTimer);
      holdTimer = window.setTimeout(() => {
        suppressTap = show(true);
      }, holdDelay);
    });
    trigger.addEventListener('pointermove', (event) => {
      if (press?.id !== event.pointerId) return;
      if (Math.hypot(event.clientX - press.x, event.clientY - press.y) <= touchSlop) return;
      if (active?.trigger === trigger && active.touch) dismiss();
      endPress(event);
    });
    function releasePress(event) {
      if (press?.id !== event.pointerId) return;
      endPress(event);
      if (active?.trigger === trigger && active.touch) {
        dismissTimer = window.setTimeout(dismiss, touchDismissDelay);
      }
    }

    trigger.addEventListener('pointerup', releasePress);
    trigger.addEventListener('pointercancel', releasePress);
    trigger.addEventListener('contextmenu', (event) => {
      if (press || (suppressTap && event.pointerType !== 'mouse')) event.preventDefault();
    });
    trigger.addEventListener('click', (event) => {
      if (!suppressTap || (event.detail === 0 && event.pointerType !== 'touch')) return;
      suppressTap = false;
      event.preventDefault();
      event.stopImmediatePropagation();
    }, true);
    trigger.addEventListener('pointerleave', scheduleDismiss);
    trigger.addEventListener('blur', scheduleDismiss);
    trigger.addEventListener('click', dismiss);
    tip.addEventListener('pointerenter', () => {
      if (!active?.touch) window.clearTimeout(dismissTimer);
    });
    tip.addEventListener('pointerleave', scheduleDismiss);
  });

  document.addEventListener('pointerdown', () => {
    if (active?.touch) dismiss();
  }, true);
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') dismiss();
  });
  window.addEventListener('scroll', positionTip, { passive: true });
  window.addEventListener('resize', positionTip, { passive: true });
})();

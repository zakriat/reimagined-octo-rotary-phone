
document.addEventListener('DOMContentLoaded', () => {
  const triggerBtn = document.getElementById('accessibility-toggle-btn');
  const panel = document.getElementById('accessibility-panel');
  const closeBtn = document.getElementById('accessibility-close-btn');
  const resetBtn = document.getElementById('accessibility-reset-btn');
  const contrastButtons = document.querySelectorAll('[data-a11y-contrast]');
  const fontButtons = document.querySelectorAll('[data-a11y-font]');
  const dyslexicToggle = document.getElementById('a11y-toggle-dyslexic');
  const spacingToggle = document.getElementById('a11y-toggle-spacing');
  const linksToggle = document.getElementById('a11y-toggle-links');
  const motionToggle = document.getElementById('a11y-toggle-motion');
  if (!triggerBtn || !panel) return;
  let savedSettings = {};
  try {
    const raw = localStorage.getItem('mld_accessibility');
    if (raw) {
      savedSettings = JSON.parse(raw);
    }
  } catch (e) {
    savedSettings = {};
  }
  function applySettings(settings) {
    document.body.classList.remove(
      'accessibility-contrast-dark',
      'accessibility-contrast-light',
      'accessibility-contrast-yellow'
    );
    if (settings.contrast && settings.contrast !== 'default') {
      document.body.classList.add(`accessibility-contrast-${settings.contrast}`);
    }
    document.documentElement.classList.remove(
      'accessibility-font-md',
      'accessibility-font-lg',
      'accessibility-font-xl'
    );
    document.body.classList.remove(
      'accessibility-font-md',
      'accessibility-font-lg',
      'accessibility-font-xl'
    );
    if (settings.font && settings.font !== 'default') {
      document.documentElement.classList.add(`accessibility-font-${settings.font}`);
      document.body.classList.add(`accessibility-font-${settings.font}`);
    }
    if (settings.dyslexic) {
      document.body.classList.add('accessibility-dyslexic');
      if (dyslexicToggle) dyslexicToggle.checked = true;
    } else {
      document.body.classList.remove('accessibility-dyslexic');
      if (dyslexicToggle) dyslexicToggle.checked = false;
    }
    if (settings.spacing) {
      document.body.classList.add('accessibility-spacing');
      if (spacingToggle) spacingToggle.checked = true;
    } else {
      document.body.classList.remove('accessibility-spacing');
      if (spacingToggle) spacingToggle.checked = false;
    }
    if (settings.highlightLinks) {
      document.body.classList.add('accessibility-highlight-links');
      if (linksToggle) linksToggle.checked = true;
    } else {
      document.body.classList.remove('accessibility-highlight-links');
      if (linksToggle) linksToggle.checked = false;
    }
    if (settings.noMotion) {
      document.body.classList.add('accessibility-no-animations');
      if (motionToggle) motionToggle.checked = true;
    } else {
      document.body.classList.remove('accessibility-no-animations');
      if (motionToggle) motionToggle.checked = false;
    }
    contrastButtons.forEach(btn => {
      const mode = btn.getAttribute('data-a11y-contrast');
      if (mode === (settings.contrast || 'default')) {
        btn.classList.add('ring-2', 'ring-emerald-500', 'font-bold');
      } else {
        btn.classList.remove('ring-2', 'ring-emerald-500', 'font-bold');
      }
    });
    fontButtons.forEach(btn => {
      const size = btn.getAttribute('data-a11y-font');
      if (size === (settings.font || 'default')) {
        btn.classList.add('bg-emerald-600', 'text-white');
        btn.classList.remove('bg-slate-100', 'text-slate-800');
      } else {
        btn.classList.remove('bg-emerald-600', 'text-white');
        btn.classList.add('bg-slate-100', 'text-slate-800');
      }
    });
    try {
      localStorage.setItem('mld_accessibility', JSON.stringify(settings));
    } catch (e) {
    }
  }
  applySettings(savedSettings);
  triggerBtn.addEventListener('click', () => {
    const isOpen = !panel.classList.contains('hidden');
    if (isOpen) {
      panel.classList.add('hidden');
      triggerBtn.setAttribute('aria-expanded', 'false');
    } else {
      panel.classList.remove('hidden');
      triggerBtn.setAttribute('aria-expanded', 'true');
    }
  });
  if (closeBtn) {
    closeBtn.addEventListener('click', () => {
      panel.classList.add('hidden');
      triggerBtn.setAttribute('aria-expanded', 'false');
    });
  }
  document.addEventListener('click', (e) => {
    if (!panel.contains(e.target) && !triggerBtn.contains(e.target)) {
      panel.classList.add('hidden');
      triggerBtn.setAttribute('aria-expanded', 'false');
    }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !panel.classList.contains('hidden')) {
      panel.classList.add('hidden');
      triggerBtn.setAttribute('aria-expanded', 'false');
      triggerBtn.focus();
    }
  });
  contrastButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      const mode = btn.getAttribute('data-a11y-contrast');
      savedSettings.contrast = mode;
      applySettings(savedSettings);
    });
  });
  fontButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      const size = btn.getAttribute('data-a11y-font');
      savedSettings.font = size;
      applySettings(savedSettings);
    });
  });
  if (dyslexicToggle) {
    dyslexicToggle.addEventListener('change', () => {
      savedSettings.dyslexic = dyslexicToggle.checked;
      applySettings(savedSettings);
    });
  }
  if (spacingToggle) {
    spacingToggle.addEventListener('change', () => {
      savedSettings.spacing = spacingToggle.checked;
      applySettings(savedSettings);
    });
  }
  if (linksToggle) {
    linksToggle.addEventListener('change', () => {
      savedSettings.highlightLinks = linksToggle.checked;
      applySettings(savedSettings);
    });
  }
  if (motionToggle) {
    motionToggle.addEventListener('change', () => {
      savedSettings.noMotion = motionToggle.checked;
      applySettings(savedSettings);
    });
  }
  if (resetBtn) {
    resetBtn.addEventListener('click', () => {
      const defaults = {
        contrast: 'default',
        font: 'default',
        dyslexic: false,
        spacing: false,
        highlightLinks: false,
        noMotion: false
      };
      applySettings(defaults);
    });
  }
});

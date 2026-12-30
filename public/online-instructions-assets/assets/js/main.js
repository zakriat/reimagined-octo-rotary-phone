
document.addEventListener('DOMContentLoaded', () => {
  const sectionTiles = document.querySelectorAll('.mld-section-strip a');
  if (sectionTiles.length) {
    const markCurrentSection = () => {
      sectionTiles.forEach(link => {
        if (link.hash === window.location.hash) link.setAttribute('aria-current', 'location');
        else link.removeAttribute('aria-current');
      });
    };
    markCurrentSection();
    window.addEventListener('hashchange', markCurrentSection);
  }

  // Keep one mega menu active while the pointer moves between About Us and Services.
  const desktopNav = document.querySelector('#site-header .mld-desktop-nav');
  if (desktopNav) {
    const menuGroups = Array.from(desktopNav.querySelectorAll('.mld-nav-group'));
    let menuCloseTimer;
    const activateMenu = (group) => {
      window.clearTimeout(menuCloseTimer);
      menuGroups.forEach((item) => item.classList.toggle('is-mega-open', item === group));
    };
    const closeMenus = () => menuGroups.forEach((item) => item.classList.remove('is-mega-open'));
    menuGroups.forEach((group) => {
      group.addEventListener('pointerenter', () => activateMenu(group));
      group.addEventListener('focusin', () => activateMenu(group));
      // Keep the panel open while the pointer is over its trigger or panel,
      // then close it when the pointer leaves that menu group. The short grace
      // period lets the next menu activate first when moving between triggers.
      group.addEventListener('pointerleave', () => {
        window.clearTimeout(menuCloseTimer);
        menuCloseTimer = window.setTimeout(closeMenus, 140);
      });
    });
    desktopNav.addEventListener('pointerleave', () => {
      window.clearTimeout(menuCloseTimer);
      menuCloseTimer = window.setTimeout(closeMenus, 180);
    });
    desktopNav.addEventListener('focusout', (event) => {
      if (!desktopNav.contains(event.relatedTarget)) closeMenus();
    });
    desktopNav.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') return;
      const openGroup = desktopNav.querySelector('.is-mega-open');
      if (openGroup?.contains(document.activeElement)) {
        openGroup.querySelector('.mld-nav-trigger')?.focus();
      }
      closeMenus();
    });
  }
  // The round arrow opens the action; the expanded arrow closes it.
  document.querySelectorAll('.claim-more-toggle').forEach((button) => {
    button.addEventListener('click', () => {
      const control = button.closest('.claim-more-control');
      control.classList.add('is-expanded');
      button.setAttribute('aria-expanded', 'true');
      const expanded = control.querySelector('.claim-more-expanded');
      if (expanded) expanded.setAttribute('aria-hidden', 'false');
    });
  });
  document.querySelectorAll('.claim-more-close').forEach((button) => {
    button.addEventListener('click', () => {
      const control = button.closest('.claim-more-control');
      control.classList.remove('is-expanded');
      const toggle = control.querySelector('.claim-more-toggle');
      if (toggle) {
        toggle.setAttribute('aria-expanded', 'false');
        toggle.focus();
      }
      const expanded = control.querySelector('.claim-more-expanded');
      if (expanded) expanded.setAttribute('aria-hidden', 'true');
    });
  });

  // Turn Specialist Reports category cards into compact image-backed tiles with an expandable instruction action.
  const disciplineMotifs = {
    'Orthopaedic Surgery': '<path d="M39 18c-7 0-12 6-12 13 0 5 3 9 7 11l17 17-8 8c-5-2-11-1-15 3-5 5-5 13 0 18s13 5 18 0c4-4 5-10 3-15l8-8 17 17c2 5 6 7 11 7 7 0 13-5 13-12 0-5-3-10-8-12L71 48l8-8c5 2 11 1 15-3 5-5 5-13 0-18s-13-5-18 0c-4 4-5 10-3 15l-8 8-17-17c-2-4-5-7-9-7z"/><path d="m49 48 22 22m-9-31 22 22"/>',
    'Psychiatry': '<path d="M60 17c-13 0-22 10-22 23-9 2-15 10-15 20 0 9 6 16 14 19 2 13 11 21 23 21V17zm0 0c13 0 22 10 22 23 9 2 15 10 15 20 0 9-6 16-14 19-2 13-11 21-23 21"/><path d="M45 41c8 1 12 7 12 14M35 63c8-1 13 3 15 10m25-32c-8 1-12 7-12 14m25 8c-8-1-13 3-15 10M60 17v83"/>',
    'Psychology & Neuropsychology': '<path d="M60 20c-9-8-24-3-25 10-12 2-17 16-9 25-8 9-4 23 7 27 0 12 13 19 24 11 11 8 24 1 24-11 11-4 15-18 7-27 8-9 3-23-9-25-1-13-16-18-25-10z"/><path d="M60 20v72M42 33l11 9-8 11 14 8-9 14 10 7m18-49-11 9 8 11-14 8 9 14-10 7"/><circle cx="42" cy="33" r="3"/><circle cx="45" cy="53" r="3"/><circle cx="60" cy="61" r="3"/><circle cx="78" cy="33" r="3"/><circle cx="75" cy="53" r="3"/>',
    'Accident & Emergency Medicine': '<path d="M60 18v24m0 36v24M18 60h24m36 0h24"/><path d="M47 47h26v26H47z"/><path d="M18 88h18l8-16 10 25 10-42 10 26 8-13h20"/>',
    'Spinal Surgery': '<path d="M60 16c-10 6-10 12 0 17-10 6-10 12 0 17-10 6-10 12 0 17-10 6-10 12 0 17-10 6-10 12 0 17"/><path d="M48 22h24m-28 14h32m-34 14h36m-36 14h36m-34 14h32m-28 14h24"/><path d="m48 24-10 8m34-8 10 8M44 53l-11 7m43-7 11 7M46 82l-10 7m36-7 10 7"/>',
    'Neurology': '<path d="M60 18c-12-9-27 0-25 14-13 4-15 20-5 27-8 12-1 26 12 27 4 13 15 15 23 7 8 8 19 6 23-7 13-1 20-15 12-27 10-7 8-23-5-27 2-14-13-23-25-14z"/><path d="M60 18v75M43 35l13 8-7 13 12 8-10 15m26-44-13 8 7 13-12 8 10 15"/>',
    'Catastrophic Injury Reports': '<circle cx="60" cy="28" r="12"/><path d="M60 40v32m-22-18 22 8 22-8M60 72 43 97m17-25 17 25"/><circle cx="60" cy="60" r="42" stroke-dasharray="3 6"/>',
    'Audiovestibular Medicine': '<path d="M43 72c-7-6-10-14-10-23 0-17 12-29 28-29s28 12 28 29c0 10-4 17-12 23-6 5-8 9-8 15H51c0-6-2-10-8-15z"/><path d="M50 58c0-10 5-16 12-16 6 0 10 4 10 10 0 5-3 8-7 11-3 2-4 5-4 9m-7 21h16m-14 7h12"/><path d="M18 39c-6 13-6 28 0 41m84-41c6 13 6 28 0 41"/>',
    'Ear, Nose & Throat (ENT)': '<path d="M35 24c14-10 38-8 48 5 8 11 6 26-3 36-6 6-10 12-10 22H48c0-9-3-15-10-22-13-13-14-31-3-41z"/><path d="M48 49c-7 1-10 7-8 12 2 4 7 4 9 1m12-24v21l10 9m-26 20h30"/>',
    'Hand & Upper Limb Surgery': '<path d="M48 92c-5-9-11-19-15-28-3-7 5-11 9-5l9 12V36c0-7 10-7 10 0v25-31c0-7 10-7 10 0v31-26c0-7 10-7 10 0v29l5-9c4-7 13-2 10 5l-11 27c-4 9-11 13-22 13H59c-5 0-8-3-11-8z"/><path d="M49 78h32"/>',
    'Hip & Knee Surgery': '<path d="M38 18c-8 10-8 23 0 33l13 12-10 10c-8 10-8 23 0 33m41-88c8 10 8 23 0 33L69 63l10 10c8 10 8 23 0 33"/><circle cx="60" cy="61" r="10"/><path d="m45 52 11 4m19-4-11 4m-17 18 12-6m18 6-12-6"/>',
    'Foot & Ankle Surgery': '<path d="M42 19c-3 17-3 33-1 47 1 7-1 14-7 20-6 7-8 15-3 20 7 6 22 3 34-1 9-3 17-5 23-8 6-3 7-10 2-14l-18-12c-7-5-10-12-11-21l-2-31"/><path d="m42 67 25 3m-26 9 32 3m-37 9 38 4m-34 8 28 2"/>',
    'Dental Surgery': '<path d="M39 24c10-7 17-2 21 1 4-3 11-8 21-1 13 9 8 27 3 39-4 9-5 28-13 31-6 2-8-13-11-18-3 5-5 20-11 18-8-3-9-22-13-31-5-12-10-30 3-39z"/><path d="M47 31c7-4 13-2 16 2m10-2c-3 0-6 1-8 3"/>',
    'Maxillofacial Surgery': '<path d="M34 24c15-12 38-10 50 4 10 11 8 29 2 40-5 9-11 14-14 26H48c-3-12-9-17-14-26-7-12-11-33 0-44z"/><path d="M43 56c5-4 10-4 15 0m4 0c5-4 10-4 15 0M50 71c6 5 14 5 20 0m-10-9v7"/>',
    'Plastic & Reconstructive Surgery': '<path d="M24 38c18-15 54-15 72 0M24 48c18-15 54-15 72 0M24 58c18-15 54-15 72 0M24 68c18-15 54-15 72 0M24 78c18-15 54-15 72 0"/><path d="M60 24v72m-13-42 13 10 13-10m-13 10v22"/>',
    'Dermatology': '<circle cx="60" cy="60" r="39"/><circle cx="60" cy="60" r="27"/><circle cx="60" cy="60" r="15"/><circle cx="48" cy="49" r="3"/><circle cx="70" cy="48" r="4"/><circle cx="51" cy="69" r="4"/><circle cx="70" cy="69" r="3"/><path d="M60 21v11m39 28H88M60 99V88M21 60h11"/>',
    'Respiratory Medicine': '<path d="M58 23v34m4-34v34m-5-16c-9-10-13-16-18-14-7 3-13 24-15 40-2 17 5 27 18 24 10-2 17-14 17-30m3-20c9-10 13-16 18-14 7 3 13 24 15 40 2 17-5 27-18 24-10-2-17-14-17-30"/><path d="m57 46-11 8m16-8 11 8m-16 2-12 11m17-11 12 11"/>',
    'Pain Medicine': '<path d="M60 20v80m-1-57c-13-13-25-7-29 3m29 3c13-13 25-7 29 3M59 65c-13-13-25-7-29 3m29 3c13-13 25-7 29 3"/><circle cx="60" cy="60" r="9"/><path d="M60 15v-7m0 104v-7M15 60H8m104 0h-7M28 28l-5-5m74 74-5-5m0-64 5-5m-74 74 5-5"/>',
    'General Surgery': '<path d="M30 90 83 37c6-6 15-6 21 0l-7 7 8 8-7 7c-6-6-15-6-21 0L38 106z"/><path d="m41 78 17 17m-5-43 16 16"/><circle cx="36" cy="95" r="4"/>',
    'General Practice (GP)': '<path d="M60 20v32c0 17 28 17 28 0V40m-56 0v12c0 17 28 17 28 0V20"/><path d="M32 40V29c0-7 10-7 10 0v11m46 0V29c0-7 10-7 10 0v11"/><circle cx="60" cy="81" r="19"/><path d="M60 70v22m-11-11h22"/>',
    'Gynaecology & Obstetrics': '<path d="M60 20c-13 0-22 10-22 23 0 10 5 17 12 22v12h20V65c7-5 12-12 12-22 0-13-9-23-22-23z"/><path d="M50 77v12c0 9 5 13 10 13s10-4 10-13V77m-10-36c-8 3-12 10-12 17m12-17c8 3 12 10 12 17"/><circle cx="60" cy="57" r="8"/>',
    'Ophthalmology': '<path d="M16 60s16-25 44-25 44 25 44 25-16 25-44 25-44-25-44-25z"/><circle cx="60" cy="60" r="17"/><circle cx="60" cy="60" r="7"/><path d="M80 41c8-8 14-12 22-13"/>',
    'Rheumatology': '<path d="M43 20c-7 10-7 21 0 31l12 10-10 11c-7 10-7 21 0 31m34-83c7 10 7 21 0 31L67 61l10 11c7 10 7 21 0 31"/><circle cx="60" cy="61" r="11"/><circle cx="60" cy="61" r="25" stroke-dasharray="4 5"/>',
    'Urology': '<path d="M43 24c-12-7-23 2-23 17v24c0 14 8 22 20 18 12-4 17-16 17-29V37c0-6-5-10-14-13zm34 0c12-7 23 2 23 17v24c0 14-8 22-20 18-12-4-17-16-17-29V37c0-6 5-10 14-13z"/><path d="M60 69v17c0 8-8 10-8 18m8-35v17c0 8 8 10 8 18"/>',
    'Vascular Surgery': '<path d="M60 18v84m0-62L42 47 30 35m30 5 18 7 12-12M60 64 42 73 30 88m30-24 18 9 12 15"/><circle cx="30" cy="35" r="5"/><circle cx="90" cy="35" r="5"/><circle cx="30" cy="88" r="5"/><circle cx="90" cy="88" r="5"/>',
    'Occupational Therapy': '<path d="M23 58 60 24l37 34M34 51v43h52V51M50 94V69h20v25"/><path d="m46 54 8 8 19-18"/>',
    'Forensic Toxicology': '<path d="M46 24h28m-24 0v28l-17 29c-5 9 1 16 10 16h34c9 0 15-7 10-16L70 52V24M43 73h34"/><circle cx="55" cy="84" r="3"/><circle cx="68" cy="88" r="2"/>',
    'Life Expectancy Reports': '<circle cx="60" cy="60" r="42"/><path d="M60 32v29l20 12"/><path d="M37 19c10-7 20-10 32-9m18 5 9 8-12 2"/><path d="M40 84c10 10 25 14 39 9"/>'
  };
  document.querySelectorAll('#disciplines-grid .discipline-card').forEach((card) => {
    if (card.dataset.mldCompactReady) return;
    const image = card.querySelector('img');
    const action = card.querySelector('a[href*="instruct-online"]');
    if (image) {
      card.style.setProperty('--discipline-image', `url("${new URL(image.getAttribute('src'), document.baseURI).href}")`);
      const imageFrame = image.closest('.relative');
      if (imageFrame) imageFrame.remove();
    }
    const actionLabel = action?.querySelector('span')?.textContent.trim() || 'INSTRUCT ONLINE';
    const destination = action?.getAttribute('href') || 'instruct-online.html';
    const actionBlock = action?.parentElement;
    if (actionBlock) actionBlock.remove();
    card.classList.add('mld-specialist-tile');
    card.dataset.mldCompactReady = 'true';
    const discipline = card.querySelector('h3')?.textContent.trim();
    const motifSvg = disciplineMotifs[discipline];
    if (motifSvg) {
      const motif = document.createElement('span');
      motif.className = 'mld-specialist-motif';
      motif.setAttribute('aria-hidden', 'true');
      const titleRow = card.querySelector('h3')?.parentElement;
      if (titleRow) {
        titleRow.classList.add('mld-specialist-title-row');
        const gradientId = `specialist-motif-${Array.from(document.querySelectorAll('#disciplines-grid .discipline-card')).indexOf(card)}`;
        const motifPaint = `<defs><linearGradient id="${gradientId}" x1="0" y1="0" x2="1" y2="0"><stop offset="0%" stop-color="#0F766E"/><stop offset="52%" stop-color="#275D9C"/><stop offset="100%" stop-color="#B85C50"/></linearGradient></defs><g style="fill:none;stroke:url(#${gradientId});stroke-width:4;stroke-linecap:round;stroke-linejoin:round">${motifSvg}</g>`;
        motif.innerHTML = `<svg viewBox="0 0 120 120" focusable="false">${motifPaint}</svg>`;
        const heading = titleRow.querySelector('h3');
        if (heading) heading.after(motif);
      }
    }
    const actionWrap = document.createElement('div');
    actionWrap.className = 'claim-card-more mld-specialist-action';
    actionWrap.innerHTML = `<div class="claim-more-control"><button class="claim-more-toggle" type="button" aria-expanded="false" aria-label="Open ${actionLabel}"><span class="claim-arrow-ring"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg></span></button><div class="claim-more-expanded" aria-hidden="true"><a class="claim-more-link" href="${destination}">${actionLabel}</a><button class="claim-more-close" type="button" aria-label="Close instruction link"><span class="claim-arrow-ring"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg></span></button></div></div>`;
    card.appendChild(actionWrap);
    const control = actionWrap.querySelector('.claim-more-control');
    const toggle = actionWrap.querySelector('.claim-more-toggle');
    const close = actionWrap.querySelector('.claim-more-close');
    toggle.addEventListener('click', () => {
      control.classList.add('is-expanded');
      toggle.setAttribute('aria-expanded', 'true');
      actionWrap.querySelector('.claim-more-expanded').setAttribute('aria-hidden', 'false');
    });
    close.addEventListener('click', () => {
      control.classList.remove('is-expanded');
      toggle.setAttribute('aria-expanded', 'false');
      actionWrap.querySelector('.claim-more-expanded').setAttribute('aria-hidden', 'true');
      toggle.focus();
    });
  });

  // Place a centered diamond divider in each gap between rows of specialist cards.
  const specialistGrid = document.querySelector('#disciplines-grid');
  if (specialistGrid) {
    let dividerFrame = 0;
    const placeRowDividers = () => {
      cancelAnimationFrame(dividerFrame);
      dividerFrame = requestAnimationFrame(() => {
        specialistGrid.querySelectorAll('.mld-row-divider').forEach((divider) => divider.remove());
        const cards = Array.from(specialistGrid.querySelectorAll('.discipline-card'));
        const rowTops = [...new Set(cards.map((card) => card.offsetTop))].sort((a, b) => a - b);
        rowTops.slice(1).forEach((top) => {
          const divider = document.createElement('div');
          divider.className = 'mld-row-divider';
          divider.setAttribute('aria-hidden', 'true');
          divider.innerHTML = '<span></span>';
          divider.style.top = `${top - 30}px`;
          specialistGrid.appendChild(divider);
        });
      });
    };
    placeRowDividers();
    window.addEventListener('resize', placeRowDividers, { passive: true });
  }

  // Add light wayfinding between the diagnostic service cards at each breakpoint.
  const diagnosticGrid = document.querySelector('#diagnostic-care-grid');
  if (diagnosticGrid) {
    let diagnosticDividerFrame = 0;
    const placeDiagnosticDividers = () => {
      cancelAnimationFrame(diagnosticDividerFrame);
      diagnosticDividerFrame = requestAnimationFrame(() => {
        diagnosticGrid.querySelectorAll('.mld-diagnostic-row-divider, .mld-diagnostic-chevron').forEach((marker) => marker.remove());
        const cards = Array.from(diagnosticGrid.querySelectorAll('.mld-diagnostic-card'));
        const gridRect = diagnosticGrid.getBoundingClientRect();
        const rows = new Map();
        cards.forEach((card) => {
          const rowTop = card.offsetTop;
          if (!rows.has(rowTop)) rows.set(rowTop, []);
          rows.get(rowTop).push(card);
        });
        const rowTops = [...rows.keys()].sort((a, b) => a - b);
        const rowGap = parseFloat(getComputedStyle(diagnosticGrid).rowGap) || 54;
        rows.forEach((rowCards) => {
          rowCards.sort((a, b) => a.getBoundingClientRect().left - b.getBoundingClientRect().left);
          rowCards.slice(0, -1).forEach((card, index) => {
            const nextCard = rowCards[index + 1];
            const cardRect = card.getBoundingClientRect();
            const nextRect = nextCard.getBoundingClientRect();
            const chevron = document.createElement('span');
            chevron.className = 'mld-diagnostic-chevron';
            chevron.setAttribute('aria-hidden', 'true');
            chevron.textContent = '›';
            chevron.style.left = `${(cardRect.right + nextRect.left) / 2 - gridRect.left - 10}px`;
            chevron.style.top = `${cardRect.top - gridRect.top + cardRect.height / 2 - 10}px`;
            diagnosticGrid.appendChild(chevron);
          });
        });
        rowTops.slice(1).forEach((top) => {
          const divider = document.createElement('div');
          divider.className = 'mld-diagnostic-row-divider';
          divider.setAttribute('aria-hidden', 'true');
          divider.innerHTML = '<span></span>';
          divider.style.top = `${top - rowGap / 2 - 9}px`;
          diagnosticGrid.appendChild(divider);
        });
      });
    };
    placeDiagnosticDividers();
    window.addEventListener('resize', placeDiagnosticDividers, { passive: true });
  }

  // Reuse the What We Cover tile language for linked informational cards site-wide.
  const claimGrid = document.querySelector('#claim-spectrum-grid');
  const arrowSvg = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>';
  document.querySelectorAll('.grid:not(#claim-spectrum-grid):not(#diagnostic-care-grid)').forEach((grid) => {
    if (grid.closest('header, footer, nav, form, #site-header, #mobile-menu-drawer')) return;
    Array.from(grid.children).forEach((tile) => {
      if (!['DIV', 'ARTICLE'].includes(tile.tagName) || tile.querySelector('form, input, select, textarea')) return;
      const heading = tile.querySelector('h3, h4');
      const paragraph = tile.querySelector('p');
      if (!heading || !paragraph) return;
      if (tile.matches('[data-custom-card]') || tile.closest('#stats-section')) return;
      const destination = Array.from(tile.querySelectorAll('a[href]')).find((a) => !a.href.startsWith('javascript:'));
      tile.classList.add('mld-unified-tile');
      if (destination && !tile.querySelector('.claim-card-more')) {
        const control = document.createElement('div');
        control.className = 'claim-card-more';
        control.innerHTML = `<div class="claim-more-control"><button class="claim-more-toggle" type="button" aria-expanded="false" aria-label="Show learn more link for ${heading.textContent.trim().replace(/"/g, '&quot;')}"><span class="claim-arrow-ring">${arrowSvg}</span></button><div class="claim-more-expanded" aria-hidden="true"><a class="claim-more-link" href="${destination.getAttribute('href')}">LEARN MORE</a><button class="claim-more-close" type="button" aria-label="Close learn more link"><span class="claim-arrow-ring">${arrowSvg}</span></button></div></div>`;
        tile.appendChild(control);
        const toggle = control.querySelector('.claim-more-toggle');
        const close = control.querySelector('.claim-more-close');
        toggle.addEventListener('click', () => {
          control.querySelector('.claim-more-control').classList.add('is-expanded');
          toggle.setAttribute('aria-expanded', 'true');
          control.querySelector('.claim-more-expanded').setAttribute('aria-hidden', 'false');
        });
        close.addEventListener('click', () => {
          control.querySelector('.claim-more-control').classList.remove('is-expanded');
          toggle.setAttribute('aria-expanded', 'false');
          control.querySelector('.claim-more-expanded').setAttribute('aria-hidden', 'true');
          toggle.focus();
        });
      }
    });
  });

  // Highlight the current page or section, plus its owning dropdown when present.
  const menuPath = (url) => url.pathname.replace(/\/index(?:\.html)?$/, '/').replace(/\.html$/, '').replace(/\/$/, '');
  const currentPath = menuPath(window.location);
  const parentPaths = {
    '/claimant-questionnaire': '/accident-claims',
    '/medical-negligence-questionnaire': '/accident-claims',
    '/diagnostics-instruction': '/diagnostic-tests'
  };
  const submenuSelector = '.mld-nav-mega, .mobile-submenu';
  const markCurrentMenu = () => {
    document.querySelectorAll('#site-header .mld-desktop-nav, #mobile-menu-drawer nav').forEach((menu) => {
      const links = [...menu.querySelectorAll('a[href]')];
      const destinations = links.map((link) => ({ link, url: new URL(link.href) }))
        .filter(({ url }) => url.origin === window.location.origin);
      const match = (path, hash) => destinations.filter(({ url }) => menuPath(url) === path && url.hash === hash)
        .map(({ link }) => link);
      const section = window.location.hash && match(currentPath, window.location.hash)[0];
      const pageLinks = match(currentPath, '');
      const page = pageLinks.find(link => !link.closest(submenuSelector)) || pageLinks[0];
      const current = section || page;
      const related = current || (parentPaths[currentPath] && match(parentPaths[currentPath], '')[0]);
      const group = related?.closest('.mld-nav-group, .mobile-accordion');
      const parent = group?.querySelector('.mld-nav-trigger, .mobile-accordion > div:first-child > a');
      const submenu = related?.closest('.mobile-submenu');

      links.forEach((link) => {
        link.removeAttribute('aria-current');
        link.toggleAttribute('data-nav-parent', link !== current && (link === parent || link === related));
      });
      current?.setAttribute('aria-current', section ? 'location' : 'page');
      if (submenu) {
        submenu.classList.remove('hidden');
        const toggle = group.querySelector('.mobile-submenu-toggle');
        toggle?.setAttribute('aria-expanded', 'true');
        toggle?.querySelector('svg')?.classList.add('rotate-180');
      }
    });
    document.querySelectorAll('#site-header .mld-header-logo, #site-header .mld-desktop-cta, #mobile-menu-drawer a[href="instruct-online.html"]:not(nav a)').forEach((link) => {
      if (menuPath(new URL(link.href)) === currentPath) link.setAttribute('aria-current', 'page');
    });
  };
  markCurrentMenu();
  window.addEventListener('hashchange', markCurrentMenu);

  const mobileMenuBtn = document.getElementById('mobile-menu-btn');
  const mobileMenuDrawer = document.getElementById('mobile-menu-drawer');
  const mobileMenuClose = document.getElementById('mobile-menu-close');
  function openDrawer() {
    if (mobileMenuDrawer) {
      mobileMenuDrawer.classList.remove('hidden');
      document.body.classList.add('overflow-hidden');
      if (mobileMenuBtn) {
        mobileMenuBtn.setAttribute('aria-expanded', 'true');
      }
    }
  }
  function closeDrawer() {
    if (mobileMenuDrawer) {
      mobileMenuDrawer.classList.add('hidden');
      document.body.classList.remove('overflow-hidden');
      if (mobileMenuBtn) {
        mobileMenuBtn.setAttribute('aria-expanded', 'false');
      }
    }
  }
  if (mobileMenuBtn && mobileMenuDrawer) {
    mobileMenuBtn.setAttribute('aria-expanded', 'false');
    mobileMenuBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      if (mobileMenuDrawer.classList.contains('hidden')) {
        openDrawer();
      } else {
        closeDrawer();
      }
    });
  }
  if (mobileMenuClose && mobileMenuDrawer) {
    mobileMenuClose.addEventListener('click', (e) => {
      e.stopPropagation();
      closeDrawer();
    });
  }
  if (mobileMenuDrawer) {
    mobileMenuDrawer.addEventListener('click', (e) => {
      if (e.target === mobileMenuDrawer) {
        closeDrawer();
      }
    });
  }
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && mobileMenuDrawer && !mobileMenuDrawer.classList.contains('hidden')) {
      closeDrawer();
    }
  });
  const header = document.getElementById('site-header');
  let isHeaderScrolled = null;
  let headerRafPending = false;
  const updateHeaderScrollState = () => {
    headerRafPending = false;
    if (!header) return;
    const shouldBeScrolled = window.scrollY > 30;
    if (shouldBeScrolled !== isHeaderScrolled) {
      isHeaderScrolled = shouldBeScrolled;
      if (shouldBeScrolled) {
        header.classList.add('shadow-md');
      } else {
        header.classList.remove('shadow-md');
      }
    }
  };
  window.addEventListener('scroll', () => {
    if (!headerRafPending) {
      headerRafPending = true;
      requestAnimationFrame(updateHeaderScrollState);
    }
  }, { passive: true });
  updateHeaderScrollState();
  const waToggleBtn = document.getElementById('whatsapp-toggle-btn');
  const waPanel = document.getElementById('whatsapp-panel');
  const waCloseBtn = document.getElementById('whatsapp-close-btn');
  const waTemplates = document.querySelectorAll('[data-wa-template]');
  if (waToggleBtn && waPanel) {
    waToggleBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      waPanel.classList.toggle('hidden');
      waToggleBtn.setAttribute('aria-expanded', !waPanel.classList.contains('hidden'));
    });
  }
  if (waCloseBtn && waPanel) {
    waCloseBtn.addEventListener('click', () => {
      waPanel.classList.add('hidden');
      if (waToggleBtn) waToggleBtn.setAttribute('aria-expanded', 'false');
    });
  }
  document.addEventListener('click', (e) => {
    if (waPanel && !waPanel.contains(e.target) && waToggleBtn && !waToggleBtn.contains(e.target)) {
      waPanel.classList.add('hidden');
      if (waToggleBtn) waToggleBtn.setAttribute('aria-expanded', 'false');
    }
  });
  waTemplates.forEach(btn => {
    btn.addEventListener('click', () => {
      const templateText = btn.getAttribute('data-wa-template');
      const waUrl = `https://api.whatsapp.com/send?phone=447506246660&text=${encodeURIComponent(templateText)}`;
      window.open(waUrl, '_blank');
      if (waPanel) waPanel.classList.add('hidden');
    });
  });
  const estimatorForm = document.getElementById('quick-estimator-form');
  const estimatorResult = document.getElementById('estimator-result');
  const estClaimType = document.getElementById('est-claim-type');
  const estDiscipline = document.getElementById('est-discipline');
  const estPostcode = document.getElementById('est-postcode');
  const turnaroundMap = {
    'Orthopaedic Consultant': '7 - 10 working days',
    'Consultant Psychiatrist': '10 - 14 working days',
    'Clinical Psychologist': '10 - 14 working days',
    'Consultant Neurologist': '12 - 16 working days',
    'ENT & Audiology Specialist': '10 - 14 working days',
    'Dental & Maxillofacial': '10 - 14 working days',
    'Plastic & Reconstructive Surgeon': '12 - 16 working days',
    'General Practitioner (GP)': '5 - 7 working days'
  };
  if (estimatorForm) {
    estimatorForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const disc = estDiscipline ? estDiscipline.value : 'Orthopaedic Consultant';
      const postcode = estPostcode ? estPostcode.value.toUpperCase().trim() : 'M8 8RE';
      const claim = estClaimType ? estClaimType.value : 'Road Traffic Accident';
      const time = turnaroundMap[disc] || '7 - 12 working days';
      if (estimatorResult) {
        const result = document.getElementById('estimator-result-template').content.cloneNode(true);
        result.querySelector('[data-estimator-discipline]').textContent = disc;
        result.querySelector('[data-estimator-matter]').textContent = postcode ? `${claim} · ${postcode}` : claim;
        result.querySelector('[data-estimator-time]').textContent = time;
        const params = new URLSearchParams({ discipline: disc, claim, postcode });
        result.querySelector('a').href = `instruct-online.html?${params}`;
        estimatorResult.replaceChildren(result);
      }
    });
  }
  const statElements = document.querySelectorAll('[data-counter-target]');
  let statsCounted = false;
  const countObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting && !statsCounted) {
        statsCounted = true;
        statElements.forEach(el => {
          const target = parseInt(el.getAttribute('data-counter-target'), 10);
          const duration = 1500;
          const stepTime = 30;
          const steps = duration / stepTime;
          const increment = target / steps;
          let current = 0;
          const timer = setInterval(() => {
            current += increment;
            if (current >= target) {
              el.innerText = target;
              clearInterval(timer);
            } else {
              el.innerText = Math.floor(current);
            }
          }, stepTime);
        });
      }
    });
  }, { threshold: 0.3 });
  const statsSection = document.getElementById('stats-section');
  if (statsSection) {
    countObserver.observe(statsSection);
  }
  const submenuToggles = document.querySelectorAll('.mobile-submenu-toggle');
  submenuToggles.forEach(toggle => {
    toggle.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const parent = toggle.closest('.mobile-accordion');
      if (parent) {
        const submenu = parent.querySelector('.mobile-submenu');
        const icon = toggle.querySelector('svg');
        if (submenu) {
          const expanded = !submenu.classList.toggle('hidden');
          toggle.setAttribute('aria-expanded', String(expanded));
          if (icon) {
            icon.classList.toggle('rotate-180');
          }
        }
      }
    });
  });
  function initScrollReveal() {
    const targets = document.querySelectorAll(
      '.scroll-reveal, .scroll-reveal-left, .scroll-reveal-right, .card-hover-lift, .img-zoom-hover'
    );
    if (!targets.length) return;
    const noMotion = document.body.classList.contains('accessibility-no-animations') ||
                     (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    if (!('IntersectionObserver' in window) || noMotion) {
      targets.forEach(el => el.classList.add('revealed'));
      return;
    }
    const observer = new IntersectionObserver((entries, obs) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          entry.target.classList.remove('pre-reveal');
          entry.target.classList.add('revealed');
          obs.unobserve(entry.target);
        }
      });
    }, {
      rootMargin: '0px 0px -40px 0px',
      threshold: 0.06
    });
    const windowHeight = window.innerHeight || document.documentElement.clientHeight;
    targets.forEach((el) => {
      if (el.closest('#site-header') || el.closest('section.hero-hd-bg')) {
        el.classList.add('revealed');
        return;
      }
      el.classList.add('scroll-reveal');
      const parentGrid = el.closest('.grid');
      if (parentGrid && !el.style.transitionDelay) {
        const siblings = Array.from(parentGrid.children);
        const idx = siblings.indexOf(el);
        if (idx !== -1) {
          el.style.transitionDelay = `${(idx % 4) * 80}ms`;
        }
      }
      const rect = el.getBoundingClientRect();
      if (rect.top < windowHeight && rect.bottom > 0) {
        el.classList.add('revealed');
      } else {
        el.classList.add('pre-reveal');
        observer.observe(el);
      }
    });
  }
  initScrollReveal();
  const backToTopBtn = document.getElementById('back-to-top-btn');
  if (backToTopBtn) {
    let isBackToTopVisible = null;
    let bttRafPending = false;
    const handleScrollBackToTop = () => {
      bttRafPending = false;
      const scrollPos = window.scrollY || document.documentElement.scrollTop;
      const shouldBeVisible = scrollPos > 320;
      if (shouldBeVisible !== isBackToTopVisible) {
        isBackToTopVisible = shouldBeVisible;
        if (shouldBeVisible) {
          backToTopBtn.classList.remove('opacity-0', 'pointer-events-none', 'translate-y-3');
          backToTopBtn.classList.add('opacity-100', 'pointer-events-auto', 'translate-y-0');
        } else {
          backToTopBtn.classList.add('opacity-0', 'pointer-events-none', 'translate-y-3');
          backToTopBtn.classList.remove('opacity-100', 'pointer-events-auto', 'translate-y-0');
        }
      }
    };
    window.addEventListener('scroll', () => {
      if (!bttRafPending) {
        bttRafPending = true;
        requestAnimationFrame(handleScrollBackToTop);
      }
    }, { passive: true });
    handleScrollBackToTop(); // check on initial load
    backToTopBtn.addEventListener('click', (e) => {
      e.preventDefault();
      const noMotion = document.body.classList.contains('accessibility-no-animations') ||
                       (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
      window.scrollTo({
        top: 0,
        behavior: noMotion ? 'auto' : 'smooth'
      });
    });
  }
  const gdprBanner = document.getElementById('gdpr-consent-banner');
  const gdprModal = document.getElementById('gdpr-preferences-modal');
  const gdprModalCard = gdprModal ? gdprModal.querySelector('.modal-card-inner') : null;
  const gdprAcceptAllBtn = document.getElementById('gdpr-accept-all-btn');
  const gdprRejectBtn = document.getElementById('gdpr-reject-btn');
  const gdprCustomizeBtn = document.getElementById('gdpr-customize-btn');
  const gdprOpenCustomLink = document.getElementById('gdpr-open-custom-link');
  const gdprModalCloseBtn = document.getElementById('gdpr-modal-close-btn');
  const gdprSavePreferencesBtn = document.getElementById('gdpr-save-preferences-btn');
  const gdprModalAcceptAllBtn = document.getElementById('gdpr-modal-accept-all-btn');
  const gdprOptAnalytics = document.getElementById('gdpr-opt-analytics');
  const gdprOptFunctional = document.getElementById('gdpr-opt-functional');
  const GDPR_STORAGE_KEY = 'mld_gdpr_consent_v1';
  function getStoredConsent() {
    try {
      const raw = localStorage.getItem(GDPR_STORAGE_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch (e) {
      return null;
    }
  }
  function saveConsent(choice, analytics = false, functional = true) {
    try {
      const payload = {
        choice,
        essential: true, // Always required under UK GDPR
        analytics: Boolean(analytics),
        functional: Boolean(functional),
        timestamp: new Date().toISOString()
      };
      localStorage.setItem(GDPR_STORAGE_KEY, JSON.stringify(payload));
    } catch (e) {
      console.warn('LocalStorage error while saving GDPR consent:', e);
    }
    hideBanner();
    closePreferencesModal();
  }
  function showBanner() {
    if (gdprBanner) {
      gdprBanner.classList.remove('gdpr-hidden');
      gdprBanner.classList.add('gdpr-visible');
    }
  }
  function hideBanner() {
    if (gdprBanner) {
      gdprBanner.classList.remove('gdpr-visible');
      gdprBanner.classList.add('gdpr-hidden');
    }
  }
  function openPreferencesModal() {
    if (!gdprModal) return;
    const current = getStoredConsent() || { analytics: false, functional: true };
    if (gdprOptAnalytics) gdprOptAnalytics.checked = Boolean(current.analytics);
    if (gdprOptFunctional) gdprOptFunctional.checked = Boolean(current.functional);
    gdprModal.classList.remove('hidden');
    gdprModal.classList.add('modal-open');
    document.body.classList.add('overflow-hidden');
    if (gdprModalCard) {
      gdprModalCard.classList.remove('scale-95', 'opacity-0');
      gdprModalCard.classList.add('scale-100', 'opacity-100');
    }
  }
  function closePreferencesModal() {
    if (!gdprModal) return;
    if (gdprModalCard) {
      gdprModalCard.classList.remove('scale-100', 'opacity-100');
      gdprModalCard.classList.add('scale-95', 'opacity-0');
    }
    setTimeout(() => {
      gdprModal.classList.remove('modal-open');
      gdprModal.classList.add('hidden');
      document.body.classList.remove('overflow-hidden');
    }, 150);
  }
  const storedConsent = getStoredConsent();
  if (!storedConsent) {
    showBanner();
  } else {
    hideBanner();
  }
  if (gdprAcceptAllBtn) {
    gdprAcceptAllBtn.addEventListener('click', (e) => {
      e.preventDefault();
      saveConsent('all', true, true);
    });
  }
  if (gdprRejectBtn) {
    gdprRejectBtn.addEventListener('click', (e) => {
      e.preventDefault();
      saveConsent('essential', false, false);
    });
  }
  if (gdprCustomizeBtn) {
    gdprCustomizeBtn.addEventListener('click', (e) => {
      e.preventDefault();
      openPreferencesModal();
    });
  }
  if (gdprOpenCustomLink) {
    gdprOpenCustomLink.addEventListener('click', (e) => {
      e.preventDefault();
      openPreferencesModal();
    });
  }
  if (gdprModalCloseBtn) {
    gdprModalCloseBtn.addEventListener('click', (e) => {
      e.preventDefault();
      closePreferencesModal();
    });
  }
  if (gdprModal) {
    gdprModal.addEventListener('click', (e) => {
      if (e.target === gdprModal) {
        closePreferencesModal();
      }
    });
  }
  if (gdprSavePreferencesBtn) {
    gdprSavePreferencesBtn.addEventListener('click', (e) => {
      e.preventDefault();
      const analytics = gdprOptAnalytics ? gdprOptAnalytics.checked : false;
      const functional = gdprOptFunctional ? gdprOptFunctional.checked : true;
      saveConsent('custom', analytics, functional);
    });
  }
  if (gdprModalAcceptAllBtn) {
    gdprModalAcceptAllBtn.addEventListener('click', (e) => {
      e.preventDefault();
      saveConsent('all', true, true);
    });
  }
  document.querySelectorAll('[data-gdpr-open], a[href="#cookies"], a[href="#gdpr-consent"]').forEach(el => {
    el.addEventListener('click', (e) => {
      e.preventDefault();
      openPreferencesModal();
    });
  });
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && gdprModal && !gdprModal.classList.contains('hidden')) {
      closePreferencesModal();
    }
  });
});

// Give the existing icon artwork a common finish, including icons inserted by page controls.
document.addEventListener('DOMContentLoaded', () => {
  const iconSelector = 'svg, .mld-nav-arrow, .mld-diagnostic-chevron, .lang-check-icon, .home-hero-note-icon, span';
  const glyphs = /^[✓✔✕×›→←▼⌄⌃▾+]$/u;
  const palettes = ['teal', 'coral', 'blue', 'gold', 'violet'];
  const rendered = new WeakSet();

  const finishIcon = (icon) => {
    if (rendered.has(icon)) return;
    if (icon.matches('span') && (icon.childElementCount || !glyphs.test(icon.textContent.trim()))) return;
    if (icon.closest('[data-icon-brand], [role="img"]')) return;
    rendered.add(icon);

    if (!icon.matches('svg')) {
      icon.dataset.iconFinish = 'glyph';
      return;
    }

    const shapes = [...icon.querySelectorAll('path, circle, rect, line, polyline, polygon, ellipse, use')]
      .filter((shape) => !shape.closest('defs, mask, clipPath, pattern, symbol'));
    if (!shapes.length) return;
    if (icon.querySelector('linearGradient, radialGradient, pattern, use')) {
      icon.dataset.iconFinish = 'artwork';
      return;
    }

    const signature = shapes.map((shape) => shape.getAttribute('d') || shape.getAttribute('points') || shape.localName).join('|');
    const hash = [...signature].reduce((value, letter) => Math.imul(value, 31) + letter.charCodeAt(0) | 0, 0);
    icon.dataset.iconPalette = palettes[(hash >>> 0) % palettes.length];
    const control = icon.closest('button, summary, a, [role="button"]');
    const smallControl = control && shapes.length === 1 && signature.length < 85 && !icon.matches('.home-how-icon');
    if (smallControl) {
      // Inherit the control's foreground so a hover or selected state keeps its contrast.
      icon.dataset.iconFinish = 'control';
      return;
    }

    const foreground = getComputedStyle(icon).color.match(/\d+(?:\.\d+)?/g);
    const lightInk = foreground && foreground.slice(0, 3).every((channel) => Number(channel) >= 190);
    icon.dataset.iconFinish = 'motif';
    if (lightInk || icon.closest('.home-estimator-clock, .home-why-card-action')) icon.dataset.iconLight = '';
    const primary = shapes[0];
    const secondary = shapes[shapes.length - 1];
    primary.dataset.iconPart = 'primary';
    if (secondary !== primary) secondary.dataset.iconPart = 'accent';
  };

  const finishWithin = (root) => {
    if (root.matches?.(iconSelector)) finishIcon(root);
    root.querySelectorAll(iconSelector).forEach(finishIcon);
  };

  finishWithin(document.body);
  new MutationObserver((records) => {
    for (const record of records) {
      for (const node of record.addedNodes) {
        if (node.nodeType === Node.ELEMENT_NODE) finishWithin(node);
      }
    }
  }).observe(document.body, { childList: true, subtree: true });
});

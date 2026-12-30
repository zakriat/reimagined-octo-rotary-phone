/* Search and native modal guidance; no network requests or patient data. */
(() => {
  const root = document.getElementById('mldGuide');
  if (!root) return;
  const search = root.querySelector('#guideSearch');
  const cards = [...root.querySelectorAll('[data-guide-search]')];
  const noResults = root.querySelector('#guideNoResults');
  search.addEventListener('input', () => {
    const term = search.value.trim().toLocaleLowerCase();
    let visible = 0;
    cards.forEach(card => {
      card.hidden = !card.dataset.guideSearch.toLocaleLowerCase().includes(term);
      if (!card.hidden) visible++;
    });
    noResults.hidden = visible !== 0;
  });
  root.addEventListener('click', event => {
    const open = event.target.closest('[data-guide-open]');
    if (open && root.contains(open)) {
      const dialog = document.getElementById('guide-dialog-' + open.dataset.guideOpen);
      if (dialog && typeof dialog.showModal === 'function') {
        if (!dialog.open) dialog.showModal();
      }
      return;
    }
    const close = event.target.closest('[data-guide-close]');
    if (close) close.closest('dialog')?.close();
    if (event.target instanceof HTMLDialogElement && event.target.open) {
      const r = event.target.getBoundingClientRect();
      if (event.clientX < r.left || event.clientX > r.right || event.clientY < r.top || event.clientY > r.bottom) event.target.close();
    }
  });
})();

(() => {
  const form = document.getElementById('formal-instruction-form');
  const status = document.getElementById('instruction-status-box');
  const progress = form.querySelector('.mld-instruction-progress');
  const indicators = [...progress.querySelectorAll('li')];
  const count = progress.querySelector('[data-instruction-count]');
  const steps = [...form.querySelectorAll('[data-instruction-step]')];
  const back = form.querySelector('[data-instruction-back]');
  const next = form.querySelector('[data-instruction-next]');
  const finish = form.querySelector('[data-instruction-finish]');
  const navigation = form.querySelector('.mld-instruction-navigation');
  const preview = form.closest('details');
  const utilityDocks = [...document.querySelectorAll('.mld-utility-dock')];
  const mobile = window.matchMedia('(max-width: 639px)');
  let current = 0;
  let utilityFrame = 0;
  let sending = false;
  let receiptShown = false;
  const finishButton = finish.querySelector('button');
  const uploadStep = steps[3];
  const maxTotalBytes = 20 * 1024 * 1024;
  const maxFileBytes = 10 * 1024 * 1024;

  function updateUtilityDocks() {
    utilityFrame = 0;
    const actions = mobile.matches && preview.open
      ? [...navigation.querySelectorAll('button'), ...status.querySelectorAll('a')]
        .flatMap(control => [...control.getClientRects()])
      : [];
    const clearance = 8; // Leave room for the raised edge and keyboard focus ring.
    for (const dock of utilityDocks) {
      const bounds = dock.getBoundingClientRect();
      const overlaps = actions.some(action =>
        action.left < bounds.right + clearance && action.right > bounds.left - clearance &&
        action.top < bounds.bottom + clearance && action.bottom > bounds.top - clearance
      );
      dock.toggleAttribute('data-instruction-overlap', overlaps);
    }
  }

  function scheduleUtilityUpdate() {
    if (!utilityFrame) utilityFrame = requestAnimationFrame(updateUtilityDocks);
  }

  function showStep(index, moveFocus = true) {
    current = index;
    status.hidden = true;
    steps.forEach((step, position) => {
      step.hidden = position !== current;
      indicators[position].classList.toggle('is-complete', position < current);
      if (position === current) {
        indicators[position].setAttribute('aria-current', 'step');
      } else {
        indicators[position].removeAttribute('aria-current');
      }
    });
    const isLast = current === steps.length - 1;
    back.hidden = current === 0;
    next.hidden = isLast;
    finish.hidden = !isLast;
    count.textContent = `Step ${current + 1} of ${steps.length}`;
    scheduleUtilityUpdate();
    if (moveFocus) {
      const heading = steps[current].querySelector('h2');
      heading.focus({ preventScroll: true });
      progress.scrollIntoView({ block: 'start' });
    }
  }

  function invalidField(step) {
    return [...step.querySelectorAll('input, select, textarea')]
      .find(field => field.willValidate && !field.validity.valid);
  }

  function showStatus(message, state) {
    status.textContent = message;
    status.dataset.state = state;
    status.hidden = false;
    status.focus();
    status.scrollIntoView({ block: 'center' });
  }

  function checkDocuments() {
    const rows = [...uploadStep.querySelectorAll('.document-row')];
    const documents = rows.map(row => ({
      category: row.querySelector('select').value,
      file: row.querySelector('input[type="file"]').files[0]
    }));
    const selected = documents.filter(document => document.file || document.category);
    if (selected.some(document => !document.category || !document.file)) {
      return 'Select a category and a file for every document, or remove the incomplete row.';
    }
    if (selected.length > 5 || selected.reduce((bytes, item) => bytes + item.file.size, 0) > maxTotalBytes) {
      return 'Choose up to 5 files with a combined size of 20 MB or less.';
    }
    if (selected.some(({ file }) => !/\.pdf$/i.test(file.name) || !file.size || file.size > maxFileBytes)) {
      return 'Each document must be a PDF between 1 byte and 10 MB.';
    }
    return '';
  }

  back.addEventListener('click', () => showStep(current - 1));
  form.addEventListener('input', () => {
    if (!sending) status.hidden = true;
  });
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (sending || receiptShown) return;
    const documentError = current >= 3 ? checkDocuments() : '';
    if (documentError) {
      if (current !== 3) showStep(3);
      showStatus(documentError, 'error');
      return;
    }
    if (current < steps.length - 1) {
      const invalid = invalidField(steps[current]);
      if (invalid) {
        invalid.reportValidity();
        return;
      }
      showStep(current + 1);
      return;
    }
    for (const [index, step] of steps.entries()) {
      const invalid = invalidField(step);
      if (invalid) {
        showStep(index, false);
        invalid.reportValidity();
        return;
      }
    }
    const data = new FormData(form);
    // Pair each selected file with its category independently of unused rows.
    data.delete('instruction_file[]');
    data.delete('document_category[]');
    for (const row of uploadStep.querySelectorAll('.document-row')) {
      const file = row.querySelector('input[type="file"]').files[0];
      if (!file) continue;
      data.append('instruction_file[]', file);
      data.append('document_category[]', row.querySelector('select').value);
    }
    sending = true;
    back.disabled = true;
    finishButton.disabled = true;
    form.setAttribute('aria-busy', 'true');
    showStatus('Sending your instruction…', 'pending');
    try {
      const response = await fetch(form.action, {
        method: 'POST', body: data, credentials: 'same-origin', redirect: 'error',
        headers: { Accept: 'application/json' }
      });
      const receipt = await response.json();
      if (response.ok && /^MLD[A-Z0-9-]+$/.test(receipt.reference)) {
        receiptShown = true;
        form.reset();
        form.hidden = true;
        showStatus(`Instruction received. Your reference is ${receipt.reference}.`, 'success');
      } else {
        showStatus(response.status === 422 ? receipt.errors?.instruction_file?.[0] ?? 'Check the form details and PDF attachments, then try again.'
          : 'The portal could not confirm receipt. Your details are still in the form. Please try again.', 'error');
      }
    } catch {
      showStatus('The portal could not confirm receipt. Your details are still in the form. Please try again.', 'error');
    } finally {
      sending = false;
      back.disabled = false;
      finishButton.disabled = false;
      form.removeAttribute('aria-busy');
      scheduleUtilityUpdate();
    }
  });

  form.noValidate = true;
  progress.hidden = false;
  window.addEventListener('scroll', scheduleUtilityUpdate, { passive: true });
  window.addEventListener('resize', scheduleUtilityUpdate);
  preview.addEventListener('toggle', scheduleUtilityUpdate);
  const layoutObserver = new ResizeObserver(scheduleUtilityUpdate);
  [form, navigation, status, ...utilityDocks].forEach(element => layoutObserver.observe(element));
  showStep(0, false);
})();

const form = document.querySelector('[data-relation-form]');
const pickers = Array.from(form.querySelectorAll('[data-relation-picker]'));
const values = pickers.map((picker) => picker.querySelector('[data-relation-value]'));
const submit = form.querySelector('[data-relation-submit]');

function updateSubmit() {
  const [source, target] = values;
  submit.disabled = source.value === '' || target.value === '' || source.value === target.value;
}

for (const [index, picker] of pickers.entries()) {
  const value = values[index];
  const otherValue = values[1 - index];
  const selection = picker.querySelector('[data-relation-selection]');
  const title = picker.querySelector('[data-relation-title]');
  const change = picker.querySelector('[data-relation-change]');
  const search = picker.querySelector('[data-relation-search]');
  const input = picker.querySelector('[data-relation-query]');
  const results = picker.querySelector('[data-relation-results]');
  const feedback = picker.querySelector('[data-relation-feedback]');
  let timeout;
  let pending;

  function clearResults() {
    clearTimeout(timeout);
    pending?.abort();
    results.replaceChildren();
    results.hidden = true;
    feedback.textContent = '';
  }

  change.addEventListener('click', () => {
    value.value = '';
    input.value = '';
    selection.hidden = true;
    search.hidden = false;
    input.focus();
    updateSubmit();
  });

  input.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
      event.preventDefault();
    }
    if (event.key === 'ArrowDown') {
      const first = results.querySelector('button');
      if (first) {
        event.preventDefault();
        first.focus();
      }
    }
  });

  input.addEventListener('input', () => {
    clearResults();
    const query = input.value.trim();
    if (query === '') return;

    feedback.textContent = 'Searching…';
    timeout = setTimeout(async () => {
      const controller = new AbortController();
      pending = controller;
      const url = new URL(form.dataset.searchUrl, window.location.href);
      url.searchParams.set('q', query);
      if (picker.hasAttribute('data-relation-editable')) {
        url.searchParams.set('editable', '1');
      }

      try {
        const response = await fetch(url, {
          headers: { Accept: 'application/json' },
          cache: 'no-store',
          signal: controller.signal,
        });
        if (!response.ok) throw new Error('Page search failed');
        const { pages } = await response.json();
        if (controller.signal.aborted) return;

        for (const page of pages) {
          if (page.uid === otherValue.value) continue;
          const item = document.createElement('li');
          const button = document.createElement('button');
          button.type = 'button';
          button.className =
            'block w-full break-words px-3 py-2 text-left text-sm hover:bg-zinc-100 focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-indigo-500 dark:hover:bg-zinc-800';
          const name = document.createElement('span');
          name.className = 'block font-medium';
          name.textContent = page.title;
          const meta = document.createElement('span');
          meta.className = 'block text-xs text-zinc-600 dark:text-zinc-400';
          meta.textContent = [page.workspace, page.type].filter(Boolean).join(' · ');
          button.append(name, meta);
          button.addEventListener('click', () => {
            if (page.uid === otherValue.value) {
              button.remove();
              feedback.textContent = 'Choose a different page.';
              input.focus();
              return;
            }
            value.value = page.uid;
            title.textContent = page.title;
            clearResults();
            search.hidden = true;
            selection.hidden = false;
            change.focus();
            updateSubmit();
          });
          item.append(button);
          results.append(item);
        }
        results.hidden = results.childElementCount === 0;
        feedback.textContent = results.hidden ? 'No matching pages.' : '';
      } catch {
        if (!controller.signal.aborted)
          feedback.textContent = 'Page search is unavailable. Try again.';
      }
    }, 200);
  });
}

updateSubmit();
form.setAttribute('data-relation-picker-ready', '');

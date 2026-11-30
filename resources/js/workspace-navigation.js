for (const navigation of document.querySelectorAll('[data-workspace-navigation]')) {
  const search = navigation.querySelector('[data-workspace-search]');
  const options = navigation.querySelectorAll('[data-workspace-option]');
  const branches = new Map();

  for (const toggle of navigation.querySelectorAll('.af-workspace-toggle')) {
    const branch = document.getElementById(toggle.getAttribute('aria-controls'));
    branches.set(toggle, branch);
    toggle.disabled = false;
    toggle.addEventListener('click', () => {
      const opening = toggle.getAttribute('aria-expanded') === 'false';
      branch.classList.add('is-animated');
      toggle.setAttribute('aria-expanded', String(opening));
      branch.inert = !opening;
    });
  }

  function filterWorkspaces() {
    const query = search.value.trim().toLocaleLowerCase();
    const filtering = query !== '';
    navigation.toggleAttribute('data-workspace-filtering', filtering);
    for (const [toggle, branch] of branches) {
      toggle.disabled = filtering;
      branch.classList.remove('is-animated');
      branch.inert = !filtering && toggle.getAttribute('aria-expanded') === 'false';
    }

    let matches = 0;
    for (const option of options) {
      option.hidden = !option.dataset.workspaceLabel.toLocaleLowerCase().includes(query);
      if (!option.hidden) matches += 1;
    }
    for (const option of options) {
      const item = option.parentElement;
      item.hidden = filtering && !item.querySelector('[data-workspace-option]:not([hidden])');
    }
    navigation.querySelector('[data-workspace-empty]').hidden = !filtering || matches > 0;
  }

  search.addEventListener('input', filterWorkspaces);
  if (search.value !== '') filterWorkspaces();
}

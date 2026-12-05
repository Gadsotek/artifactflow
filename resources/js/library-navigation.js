const actor = document.querySelector('[data-navigation-user]')?.dataset.navigationUser;
for (const menu of document.querySelectorAll('.af-more-tools')) {
  menu.addEventListener('toggle', () => {
    if (menu.open) menu.querySelector('.af-detail-menu').scrollIntoView({ block: 'nearest' });
  });
  document.addEventListener('click', (event) => {
    if (!menu.contains(event.target)) menu.open = false;
  });
  menu.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && menu.open) {
      menu.open = false;
      menu.querySelector('summary').focus();
    }
  });
  menu.addEventListener('focusout', (event) => {
    const next = event.relatedTarget;
    // WebKit can focus the enclosing main on pointerdown, before the menu item receives its click.
    if (next instanceof Node && !menu.contains(next) && !next.contains(menu)) menu.open = false;
  });
}
const key = `artifactflow-library-return:${actor}`;
const allowed = new Set(['/pages', '/recent', '/favorites', '/dashboard']);
for (const link of document.querySelectorAll(
  '[data-library-results] a[data-page-uid], .af-navigation-page',
)) {
  link.addEventListener('click', () => {
    if (!actor || !allowed.has(location.pathname)) return;
    try {
      sessionStorage.setItem(key, location.pathname + location.search);
    } catch {
      /* Optional navigation convenience. */
    }
  });
}
const back = document.querySelector('[data-back-to-library]');
if (actor && back) {
  try {
    const saved = sessionStorage.getItem(key);
    if (saved && saved.length <= 4096) {
      const url = new URL(saved, location.origin);
      if (url.origin === location.origin && allowed.has(url.pathname)) {
        back.href = url.href;
        back.hidden = url.pathname === '/pages' && !url.search;
        back.textContent =
          url.pathname === '/recent'
            ? '← Recently opened'
            : url.pathname === '/favorites'
              ? '← Favorites'
              : url.pathname === '/dashboard'
                ? '← Home'
                : '← Back to results';
      }
    }
  } catch {
    /* The default Library link remains available. */
  }
}

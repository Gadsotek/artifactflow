function closeDialog(dialog) {
  if (dialog instanceof HTMLDialogElement && dialog.open) {
    if (!dialog.dispatchEvent(new Event('artifactflow:before-editor-close', { cancelable: true })))
      return;
    dialog.close();
  }
}

for (const trigger of document.querySelectorAll('[data-open-editor-dialog]')) {
  trigger.addEventListener('click', () => {
    const dialogId = trigger.getAttribute('data-open-editor-dialog');

    if (!dialogId) {
      return;
    }

    const dialog = document.getElementById(dialogId);

    if (!(dialog instanceof HTMLDialogElement)) {
      return;
    }

    const disclosure = trigger.closest('.af-more-tools');
    if (disclosure instanceof HTMLDetailsElement) {
      disclosure.open = false;
      // The dialog restores focus to the visible disclosure after closing.
      disclosure.querySelector('summary').focus();
    }

    dialog.showModal();
    dialog
      .querySelector('[data-source-editor-mount]')
      ?.dispatchEvent(new Event('artifactflow:editor-visible'));
  });

  trigger.setAttribute('data-editor-dialog-trigger-ready', '');
}

for (const dialog of document.querySelectorAll('[data-editor-dialog]')) {
  dialog.addEventListener('cancel', (event) => {
    event.preventDefault();
    closeDialog(dialog);
  });
  if (dialog instanceof HTMLDialogElement && dialog.hasAttribute('data-auto-open-editor-dialog')) {
    dialog.showModal();
  }

  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) {
      closeDialog(dialog);
    }
  });

  for (const closeButton of dialog.querySelectorAll('[data-close-editor-dialog]')) {
    closeButton.addEventListener('click', () => closeDialog(dialog));
  }
}

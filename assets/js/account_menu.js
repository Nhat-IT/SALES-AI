(() => {
  'use strict';
  const account = document.getElementById('salesAccountButton');
  const menu = document.getElementById('salesAccountMenu');
  if (!account || !menu) return;
  if (account.dataset.salesAccountBound === '1') return;
  account.dataset.salesAccountBound = '1';
  account.setAttribute('aria-haspopup', 'menu');
  menu.setAttribute('role', 'menu');
  menu.querySelectorAll('a').forEach((a) => a.setAttribute('role', 'menuitem'));

  const bell = document.getElementById('salesNotificationButton');
  const panel = document.getElementById('salesNotificationPanel');
  let skipDocumentClose = false;

  function closeNotifications() {
    if (!panel || panel.hidden) return;
    panel.hidden = true;
    if (bell) bell.setAttribute('aria-expanded', 'false');
  }

  function setOpen(open) {
    menu.hidden = !open;
    account.setAttribute('aria-expanded', String(open));
    if (open) closeNotifications();
  }

  function isOpen() {
    return !menu.hidden;
  }

  function isAccountEvent(t) {
    return t instanceof Node && (account.contains(t) || menu.contains(t));
  }

  account.addEventListener('click', (e) => {
    e.preventDefault();
    e.stopImmediatePropagation();
    skipDocumentClose = true;
    setOpen(!isOpen());
    queueMicrotask(() => { skipDocumentClose = false; });
  }, true);

  document.addEventListener('click', (e) => {
    if (skipDocumentClose || !isOpen()) return;
    if (isAccountEvent(e.target)) return;
    setOpen(false);
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && isOpen()) {
      setOpen(false);
      account.focus();
    }
  });

  account.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      setOpen(true);
      menu.querySelector('a,button')?.focus();
    }
  });

  menu.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      e.preventDefault();
      setOpen(false);
      account.focus();
    }
  });

  if (bell) {
    bell.addEventListener('click', () => setOpen(false), true);
  }
})();

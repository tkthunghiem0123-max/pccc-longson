document.addEventListener('error', event => {
  const image = event.target;
  if (!image?.classList?.contains('transfer-qr')) return;
  if (image.dataset.fallbackSrc && image.dataset.fallbackTried !== '1') {
    image.dataset.fallbackTried = '1';
    image.src = image.dataset.fallbackSrc;
    return;
  }
  image.hidden = true;
  if (image.nextElementSibling) image.nextElementSibling.hidden = false;
}, true);

document.addEventListener('click', async event => {
  const tab = event.target.closest('[data-transfer-bank-tab]');
  if (tab) {
    const card = tab.closest('.transfer-payment-card');
    const selected = tab.dataset.transferBankTab;
    card?.querySelectorAll('[data-transfer-bank-tab]').forEach(item => {
      const active = item === tab;
      item.classList.toggle('active', active);
      item.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    card?.querySelectorAll('[data-transfer-bank-panel]').forEach(panel => {
      panel.hidden = panel.dataset.transferBankPanel !== selected;
    });
    return;
  }
  const button = event.target.closest('[data-copy-value]');
  if (!button) return;

  const value = button.dataset.copyValue;
  try {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(value);
    } else {
      const input = document.createElement('textarea');
      input.value = value;
      input.setAttribute('readonly', '');
      input.style.position = 'fixed';
      input.style.opacity = '0';
      document.body.appendChild(input);
      input.select();
      const copied = document.execCommand('copy');
      input.remove();
      if (!copied) throw new Error('Clipboard unavailable');
    }
    const original = button.textContent;
    button.textContent = 'Đã sao chép';
    button.disabled = true;
    window.setTimeout(() => {
      button.textContent = original;
      button.disabled = false;
    }, 2000);
  } catch {
    button.textContent = 'Không sao chép được';
    window.setTimeout(() => { button.textContent = 'Sao chép'; }, 2000);
  }
});

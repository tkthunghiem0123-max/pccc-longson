document.addEventListener('submit', async event => {
  const form = event.target.closest('.add-to-cart-form');
  if (!form) return;
  if (event.submitter?.formAction && new URL(event.submitter.formAction).pathname.endsWith('/cart/buy-now')) return;
  event.preventDefault();
  const button = event.submitter || form.querySelector('button[type="submit"]');
  button.disabled = true;
  try {
    const response = await fetch(form.action, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content || '' },
      body: JSON.stringify(Object.fromEntries(new FormData(form)))
    });
    const result = await response.json();
    if (!response.ok || !result.success) throw new Error(result.message || 'Không thể thêm sản phẩm vào giỏ.');
    document.querySelectorAll('.cart-count').forEach(element => { element.textContent = result.count; });
    showCartMessage(result.message, false);
  } catch (error) {
    showCartMessage(error.message, true);
  } finally {
    button.disabled = false;
  }
});

document.addEventListener('click', event => {
  const button = event.target.closest('[data-quantity-step]');
  if (!button) return;
  const input = button.closest('.quantity-stepper')?.querySelector('input[type="number"]');
  if (!input || input.disabled) return;
  const minimum = Number(input.min) || 1;
  const maximum = Number(input.max);
  const current = Number(input.value) || minimum;
  input.value = String(Math.max(minimum, Math.min(maximum, current + Number(button.dataset.quantityStep))));
  input.dispatchEvent(new Event('input', { bubbles: true }));
  input.dispatchEvent(new Event('change', { bubbles: true }));
});

document.addEventListener('input', event => {
  const input = event.target;
  if (!input.matches('.quantity-stepper input[type="number"]')) return;
  const value = Number(input.value);
  const minimum = Number(input.min) || 1;
  const maximum = Number(input.max);
  input.closest('.quantity-stepper').querySelectorAll('[data-quantity-step]').forEach(button => {
    const step = Number(button.dataset.quantityStep);
    button.disabled = input.disabled || !Number.isFinite(value)
      || (step < 0 && value <= minimum) || (step > 0 && value >= maximum);
  });
});

document.querySelectorAll('.quantity-stepper input[type="number"]').forEach(input => {
  input.dispatchEvent(new Event('input', { bubbles: true }));
});

function showCartMessage(message, isError) {
  const holder = document.getElementById('toast-holder');
  if (!holder) return;
  holder.innerHTML = '';
  const toast = document.createElement('div');
  toast.className = `cart-toast ${isError ? 'error' : ''}`;
  toast.textContent = message;
  holder.appendChild(toast);
  window.setTimeout(() => toast.remove(), 3500);
}

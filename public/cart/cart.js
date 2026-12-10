'use strict';

let productNames = {};

async function loadProductNames() {
  const res = await apiFetch('/api/catalog/products');
  if (!res || !res.ok) return;
  const body = await res.json();
  if (body.data) {
    body.data.forEach((p) => { productNames[p.id] = p.name; });
  }
}

async function loadCart() {
  const res = await apiFetch('/api/cart');
  const container = document.getElementById('cart-lines');
  const totalEl = document.getElementById('cart-total');
  
  if (!res) return; // apiFetch already showed the 503 banner

  if (res.status === 401) {
    container.innerHTML = '<p>Please log in to view your cart.</p>';
    totalEl.textContent = '0.00';
    return;
  }

  const body = await res.json();
  
  if (!body.data || body.data.length === 0) {
    container.innerHTML = '<p>Your cart is empty.</p>';
    totalEl.textContent = '0.00';
    return;
  }

  container.innerHTML = body.data.map((line) => {
    const name = productNames[line.product_id] ? escapeHtml(productNames[line.product_id]) : `Product #${line.product_id}`;
    return `
      <div class="cart-line" data-id="${line.id}" style="margin-bottom: 10px; padding: 10px; border: 1px solid #ccc;">
        <strong>${name}</strong> — $${Number(line.unit_price).toFixed(2)}<br>
        Qty: <input type="number" class="qty-input" value="${line.qty}" min="1" style="width: 50px;">
        <button class="update-btn">Update</button>
        <button class="remove-btn">Remove</button>
        <span style="float:right;">Subtotal: $${Number(line.subtotal).toFixed(2)}</span>
      </div>
    `;
  }).join('');
  
  totalEl.textContent = Number(body.total).toFixed(2);

  container.querySelectorAll('.cart-line').forEach((div) => {
    const id = div.dataset.id;
    div.querySelector('.update-btn').addEventListener('click', async () => {
      const qty = parseInt(div.querySelector('.qty-input').value, 10);
      await updateLine(id, qty);
    });
    div.querySelector('.remove-btn').addEventListener('click', async () => {
      await removeLine(id);
    });
  });
}

async function updateLine(id, qty) {
  if (qty < 1) {
    alert('Quantity must be >= 1');
    return;
  }
  const res = await apiFetch(`/api/cart/${id}`, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ qty })
  });
  if (res && res.ok) loadCart();
}

async function removeLine(id) {
  const res = await apiFetch(`/api/cart/${id}`, { method: 'DELETE' });
  if (res && res.ok) loadCart();
}

async function init() {
  await loadProductNames();
  await loadCart();
}

document.addEventListener('DOMContentLoaded', init);
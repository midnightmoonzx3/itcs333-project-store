// PROVIDED — shared frontend shell with graceful-degradation helper.
// Each module's page lives under public/<module>/; this is the shared shell.

'use strict';

// Graceful degradation: show an inline banner when a dependency endpoint errors
// (e.g., a module returns MODULE_UNAVAILABLE / 503). Never let the page crash.
function showBanner(message) {
  const banner = document.getElementById('error-banner');
  if (!banner) return;
  banner.textContent = message;
  banner.style.display = 'block';
}

function hideBanner() {
  const banner = document.getElementById('error-banner');
  if (banner) banner.style.display = 'none';
}

// Fetch wrapper that degrades gracefully on 503/network errors.
async function apiFetch(path, options) {
  try {
    const res = await fetch(path, options);
    if (res.status === 503) {
      showBanner('A service is temporarily unavailable (503). Some features may not work.');
      return null;
    }
    return res;
  } catch (e) {
    showBanner('A service is unreachable. Some features may not work.');
    return null;
  }
}

async function loadProducts() {
  const res = await apiFetch('/api/catalog/products');
  if (!res) return;
  const body = await res.json();
  const list = document.getElementById('product-list');
  if (!list || !body.data) return;
  list.innerHTML = body.data.map((p) =>
    `<div class="card"><h3>${escapeHtml(p.name)}</h3><p>$${Number(p.price).toFixed(2)}</p></div>`
  ).join('');
}

function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[c]));
}

function getApiBase() {
  const path = window.location.pathname;
  const publicIdx = path.indexOf('/public/');
  if (publicIdx !== -1) {
    return `${path.slice(0, publicIdx + 7)}/api.php`;
  }
  if (path.endsWith('/public')) {
    return `${path}/api.php`;
  }
  return '/api';
}

function getInputValue(id) {
  const el = document.getElementById(id);
  return el ? el.value.trim() : '';
}

function setText(id, text) {
  const el = document.getElementById(id);
  if (el) {
    el.textContent = text;
  }
}


async function requestJson(endpoint, options = {}) {
  const url = `${getApiBase()}${endpoint}`;
  const headers = Object.assign({}, options.headers || {});
  if (options.body !== undefined && !headers['Content-Type']) {
    headers['Content-Type'] = 'application/json';
  }

  const res = await apiFetch(
    url,
    Object.assign({ credentials: 'same-origin' }, options, { headers })
  );
  if (!res) {
    return { ok: false, status: 0, data: null };
  }

  const raw = await res.text();
  let data = raw;
  try {
    data = raw ? JSON.parse(raw) : null;
  } catch (_) {
  }

  if (res.status !== 503) {
    hideBanner();
  }

  return { ok: res.ok, status: res.status, data };
}

function formatErrorMessage(data, fallbackStatus) {
  if (data && typeof data === 'object') {
    const code = data.error ? String(data.error) : `HTTP ${fallbackStatus}`;
    if (data.fields && typeof data.fields === 'object') {
      const details = Object.entries(data.fields)
        .map(([k, v]) => `${k}: ${v}`)
        .join(', ');
      return `${code} (${details})`;
    }
    if (data.product_id !== undefined) {
      return `${code} (product_id: ${data.product_id})`;
    }
    return code;
  }
  return `Request failed (HTTP ${fallbackStatus})`;
}

async function handleRegister() {
  const username = getInputValue('auth-username');
  const password = getInputValue('auth-password');
  const adminCheckbox = document.getElementById('auth-is-admin');
  const isAdmin = adminCheckbox && adminCheckbox.checked ? 1 : 0;

  const res = await requestJson('/auth/register', {
    method: 'POST',
    body: JSON.stringify({ username, password, is_admin: isAdmin })
  });
  if (!res.status) return;

  if (res.ok) {
    const name = res.data && res.data.username ? res.data.username : username;
    setText('auth-session-info', `Registered (${res.status}): ${name}`);
  } else {
    setText('auth-session-info', `Register failed (${res.status}): ${formatErrorMessage(res.data, res.status)}`);
  }
}

async function handleLogin() {
  const username = getInputValue('auth-username');
  const password = getInputValue('auth-password');

  const res = await requestJson('/auth/login', {
    method: 'POST',
    body: JSON.stringify({ username, password })
  });
  if (!res.status) return;

  if (res.ok) {
    const user = res.data && res.data.user ? res.data.user : res.data;
    const label = user && user.username ? user.username : username;
    setText('auth-session-info', `Signed in (${res.status}): ${label}`);
  } else {
    setText('auth-session-info', `Login failed (${res.status}): ${formatErrorMessage(res.data, res.status)}`);
  }
}

async function handleGetMe() {
  const res = await requestJson('/auth/me', { method: 'GET' });
  if (!res.status) return;

  if (res.ok) {
    const user = res.data && res.data.user ? res.data.user : res.data;
    const label = user && user.username ? `${user.username} (admin=${user.is_admin ?? 0})` : JSON.stringify(res.data);
    setText('auth-session-info', `Current user (${res.status}): ${label}`);
  } else {
    setText('auth-session-info', `Session check (${res.status}): ${formatErrorMessage(res.data, res.status)}`);
  }
}

async function handleLogout() {
  const res = await requestJson('/auth/logout', { method: 'POST' });
  if (!res.status) return;

  if (res.ok) {
    setText('auth-session-info', `Logged out (${res.status}).`);
  } else {
    setText('auth-session-info', `Logout failed (${res.status}): ${formatErrorMessage(res.data, res.status)}`);
  }
}

function renderProductCards(products) {
  const list = document.getElementById('product-list');
  if (!list) return;
  if (!Array.isArray(products) || products.length === 0) {
    list.innerHTML = '<p>No products found.</p>';
    return;
  }
  list.innerHTML = products.map((p) =>
    `<div class="card"><h3>${escapeHtml(p.name)}</h3><p>ID: ${escapeHtml(p.id)} | Category: ${escapeHtml(p.category_id)} | Stock: ${escapeHtml(p.stock)}</p><p>$${Number(p.price).toFixed(2)}</p></div>`
  ).join('');
}

async function loadCategories() {
  const select = document.getElementById('category-filter');
  if (!select) return;
  const res = await requestJson('/catalog/categories', { method: 'GET' });
  if (!res.ok || !res.data || !Array.isArray(res.data.data)) return;

  const currentVal = select.value;
  select.innerHTML = '<option value="">All Categories</option>' + res.data.data.map((c) =>
    `<option value="${escapeHtml(c.id)}">${escapeHtml(c.name)}</option>`
  ).join('');
  select.value = currentVal;
}

async function handleFilterProducts() {
  const categoryId = getInputValue('category-filter');
  const q = getInputValue('product-search');
  const params = new URLSearchParams();
  if (categoryId) params.set('category_id', categoryId);
  if (q) params.set('q', q);

  const query = params.toString() ? `?${params.toString()}` : '';
  const res = await requestJson(`/catalog/products${query}`, { method: 'GET' });
  if (!res.status) return;

  if (res.ok && res.data && Array.isArray(res.data.data)) {
    renderProductCards(res.data.data);
  } else {
    showBanner(formatErrorMessage(res.data, res.status));
  }
}

async function handleResetProducts() {
  const catEl = document.getElementById('category-filter');
  const searchEl = document.getElementById('product-search');
  if (catEl) catEl.value = '';
  if (searchEl) searchEl.value = '';
  await handleFilterProducts();
}

async function handleInspectProduct() {
  const id = getInputValue('product-lookup-id');
  if (!id) {
    showBanner('Please enter a Product ID.');
    return;
  }
  const res = await requestJson(`/catalog/products/${encodeURIComponent(id)}`, { method: 'GET' });
  if (!res.status) return;

  if (res.ok && res.data) {
    renderProductCards([res.data]);
  } else {
    showBanner(formatErrorMessage(res.data, res.status));
  }
}

function renderCart(payload) {
  const tbody = document.getElementById('cart-items');
  const rows = payload && Array.isArray(payload.data) ? payload.data : [];
  if (tbody) {
    if (rows.length === 0) {
      tbody.innerHTML = '<tr><td colspan="6">Cart is empty.</td></tr>';
    } else {
      tbody.innerHTML = rows.map((line) => {
        const lineId = escapeHtml(line.id);
        return `<tr>
          <td>${lineId}</td>
          <td>${escapeHtml(line.product_id)}</td>
          <td><input type="number" min="1" value="${escapeHtml(line.qty)}" data-qty-for="${lineId}"></td>
          <td>$${Number(line.unit_price).toFixed(2)}</td>
          <td>$${Number(line.subtotal).toFixed(2)}</td>
          <td>
            <button type="button" data-update-line="${lineId}">Update</button>
            <button type="button" data-delete-line="${lineId}">Remove</button>
          </td>
        </tr>`;
      }).join('');
    }
  }
  const total = payload && payload.total !== undefined ? Number(payload.total) : 0;
  setText('cart-total', `Total: $${total.toFixed(2)}`);
}

async function handleRefreshCart() {
  const res = await requestJson('/cart', { method: 'GET' });
  if (!res.status) return;

  if (res.ok) {
    renderCart(res.data);
  } else {
    showBanner(formatErrorMessage(res.data, res.status));
  }
}

async function handleAddToCart() {
  const productId = Number(getInputValue('cart-product-id'));
  const qty = Number(getInputValue('cart-qty'));

  const res = await requestJson('/cart', {
    method: 'POST',
    body: JSON.stringify({ product_id: productId, qty })
  });
  if (!res.status) return;

  if (res.ok) {
    await handleRefreshCart();
  } else {
    showBanner(formatErrorMessage(res.data, res.status));
  }
}

async function handleCartTableClick(event) {
  const target = event.target;
  if (!(target instanceof HTMLElement)) return;

  const updateId = target.getAttribute('data-update-line');
  if (updateId) {
    const qtyInput = document.querySelector(`input[data-qty-for="${updateId}"]`);
    const qty = qtyInput ? Number(qtyInput.value) : 1;
    const res = await requestJson(`/cart/${encodeURIComponent(updateId)}`, {
      method: 'PATCH',
      body: JSON.stringify({ qty })
    });
    if (!res.status) return;
    if (res.ok) {
      await handleRefreshCart();
    } else {
      showBanner(formatErrorMessage(res.data, res.status));
    }
    return;
  }

  const deleteId = target.getAttribute('data-delete-line');
  if (deleteId) {
    const res = await requestJson(`/cart/${encodeURIComponent(deleteId)}`, {
      method: 'DELETE'
    });
    if (!res.status) return;
    if (res.ok) {
      await handleRefreshCart();
    } else {
      showBanner(formatErrorMessage(res.data, res.status));
    }
  }
}

function renderOrders(orders) {
  const container = document.getElementById('orders-list');
  if (!container) return;
  if (!Array.isArray(orders) || orders.length === 0) {
    container.innerHTML = '<p>No orders found.</p>';
    return;
  }
  container.innerHTML = orders.map((order) => {
    const itemsHtml = Array.isArray(order.items) && order.items.length > 0
      ? `<ul>${order.items.map((item) =>
          `<li>Product #${escapeHtml(item.product_id)} — qty: ${escapeHtml(item.qty)} @ $${Number(item.unit_price).toFixed(2)}</li>`
        ).join('')}</ul>`
      : '';
    return `<div class="card"><p><strong>Order #${escapeHtml(order.id)}</strong> (User ${escapeHtml(order.user_id ?? '')}) — Total: $${Number(order.total).toFixed(2)} — ${escapeHtml(order.created_at)}</p>${itemsHtml}</div>`;
  }).join('');
}

async function handleCheckout() {
  const res = await requestJson('/orders', { method: 'POST' });
  if (!res.status) return;

  if (res.ok && res.data) {
    renderOrders([res.data]);
    await handleRefreshCart();
  } else {
    showBanner(formatErrorMessage(res.data, res.status));
  }
}

async function handleLoadOrders() {
  const res = await requestJson('/orders', { method: 'GET' });
  if (!res.status) return;

  if (res.ok && res.data && Array.isArray(res.data.data)) {
    renderOrders(res.data.data);
  } else {
    showBanner(formatErrorMessage(res.data, res.status));
  }
}

async function handleGetOrder() {
  const id = getInputValue('order-lookup-id');
  if (!id) {
    showBanner('Please enter an Order ID.');
    return;
  }
  const res = await requestJson(`/orders/${encodeURIComponent(id)}`, { method: 'GET' });
  if (!res.status) return;

  if (res.ok && res.data) {
    renderOrders([res.data]);
  } else {
    showBanner(formatErrorMessage(res.data, res.status));
  }
}

async function handleCreateProduct() {
  const payload = {
    category_id: Number(getInputValue('admin-category-id')),
    name: getInputValue('admin-product-name'),
    price: Number(getInputValue('admin-product-price')),
    stock: Number(getInputValue('admin-product-stock'))
  };

  const res = await requestJson('/admin/products', {
    method: 'POST',
    body: JSON.stringify(payload)
  });
  if (!res.status) return;

  if (res.ok) {
    setText('admin-report-output', `Created product #${res.data && res.data.id ? res.data.id : ''} (${res.status}).`);
    await handleFilterProducts();
  } else {
    showBanner(formatErrorMessage(res.data, res.status));
  }
}

async function handleUpdateProduct() {
  const id = getInputValue('admin-target-product-id');
  if (!id) {
    showBanner('Please enter a Target Product ID.');
    return;
  }
  const payload = {
    category_id: Number(getInputValue('admin-category-id')),
    name: getInputValue('admin-product-name'),
    price: Number(getInputValue('admin-product-price')),
    stock: Number(getInputValue('admin-product-stock'))
  };

  const res = await requestJson(`/admin/products/${encodeURIComponent(id)}`, {
    method: 'PUT',
    body: JSON.stringify(payload)
  });
  if (!res.status) return;

  if (res.ok) {
    setText('admin-report-output', `Updated product #${id} (${res.status}).`);
    await handleFilterProducts();
  } else {
    showBanner(formatErrorMessage(res.data, res.status));
  }
}

async function handleDeleteProduct() {
  const id = getInputValue('admin-target-product-id');
  if (!id) {
    showBanner('Please enter a Target Product ID.');
    return;
  }

  const res = await requestJson(`/admin/products/${encodeURIComponent(id)}`, {
    method: 'DELETE'
  });
  if (!res.status) return;

  if (res.ok) {
    setText('admin-report-output', `Deleted product #${id} (${res.status}).`);
    await handleFilterProducts();
  } else {
    showBanner(formatErrorMessage(res.data, res.status));
  }
}

async function handleSalesReport() {
  const res = await requestJson('/admin/reports/sales', { method: 'GET' });
  if (!res.status) return;

  const container = document.getElementById('admin-report-output');
  if (!container) return;

  if (res.ok && res.data) {
    const revenue = Number(res.data.revenue ?? 0).toFixed(2);
    const rows = Array.isArray(res.data.data) ? res.data.data : [];
    const listHtml = rows.map((r) =>
      `<li>Order #${escapeHtml(r.order_id)} (User ${escapeHtml(r.user_id)}) — $${Number(r.total).toFixed(2)} (${escapeHtml(r.created_at)})</li>`
    ).join('');
    container.innerHTML = `<p>Total Revenue: $${revenue}</p><ul>${listHtml}</ul>`;
  } else {
    showBanner(formatErrorMessage(res.data, res.status));
  }
}

document.addEventListener('DOMContentLoaded', () => {
  loadProducts();

  const bind = (id, event, handler) => {
    const el = document.getElementById(id);
    if (el) el.addEventListener(event, handler);
  };

  bind('btn-register', 'click', handleRegister);
  bind('btn-login', 'click', handleLogin);
  bind('btn-me', 'click', handleGetMe);
  bind('btn-logout', 'click', handleLogout);

  bind('btn-filter-products', 'click', handleFilterProducts);
  bind('btn-reset-products', 'click', handleResetProducts);
  bind('btn-get-product', 'click', handleInspectProduct);

  bind('btn-add-to-cart', 'click', handleAddToCart);
  bind('btn-refresh-cart', 'click', handleRefreshCart);
  bind('cart-items', 'click', handleCartTableClick);

  bind('btn-checkout', 'click', handleCheckout);
  bind('btn-load-orders', 'click', handleLoadOrders);
  bind('btn-get-order', 'click', handleGetOrder);

  bind('btn-create-product', 'click', handleCreateProduct);
  bind('btn-update-product', 'click', handleUpdateProduct);
  bind('btn-delete-product', 'click', handleDeleteProduct);
  bind('btn-sales-report', 'click', handleSalesReport);

  loadCategories();
});

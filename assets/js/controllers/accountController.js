import { getCustomerSession, signOutCustomer } from "../models/customerAuthModel.js";
import {
  addCustomerAddress, deleteCustomerAddress, getCustomerAccount, updateCustomerAddress, updateCustomerProfile
} from "../models/customerAccountModel.js";
import { readCart } from "../models/storefrontModel.js";
import { initializeStoreNavigation, renderStoreNavigation } from "../models/customerMenuModel.js";
import {
  formatVietnamAddress, initializeVietnamAddressFields, readVietnamAddressForm, renderVietnamAddressFields
} from "../models/vietnamAddressModel.js";
import {
  normalizeCustomerName, normalizeVietnamesePhone
} from "../models/customerValidationModel.js";

let customerAccount = null;
const requestedTab = new URLSearchParams(window.location.search).get("tab");
let activeTab = ["profile", "orders", "addresses"].includes(requestedTab) ? requestedTab : "profile";

const escapeHtml = value => String(value).replace(/[&<>"']/g, character => ({
  "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
})[character]);

const formatMoney = value => new Intl.NumberFormat("vi-VN", {
  style: "currency", currency: "VND", maximumFractionDigits: 0
}).format(value);

function renderShell() {
  const session = getCustomerSession();
  if (!session) {
    window.location.replace("customer-login.php");
    return false;
  }
  document.querySelector("#account-app").innerHTML = `
    <header class="store-header">
      <a class="store-brand" href="index.php">WOODCRAFT<span>NỘI THẤT GỖ · CỬA HÀNG</span></a>
      ${renderStoreNavigation(session, `
        <a href="index.php">Sản phẩm</a>
        <a class="store-cart-link" href="cart.php">Giỏ hàng (<span id="account-cart-count">0</span>)</a>
      `, "", "account-navigation-menu")}
    </header>
    <main class="store-profile-main">
      <a class="store-page-back" href="index.php">← Quay lại cửa hàng</a>
      <section class="store-profile-hero">
        <div class="store-profile-cover" aria-hidden="true"></div>
        <div class="store-profile-identity">
          <div class="store-profile-avatar" id="account-avatar" aria-hidden="true">W</div>
          <div class="store-profile-heading">
            <div class="store-eyebrow">Tài khoản khách hàng</div>
            <h1 id="account-greeting">Đang tải tài khoản...</h1>
            <p id="account-meta" class="store-account-meta"></p>
          </div>
        </div>
      </section>
      <nav class="store-profile-tabs" role="tablist" aria-label="Các mục tài khoản">
        <button type="button" role="tab" data-account-tab="profile">Thông tin cá nhân</button>
        <button type="button" role="tab" data-account-tab="addresses">Địa chỉ giao hàng</button>
        <button type="button" role="tab" data-account-tab="orders">Lịch sử mua hàng</button>
      </nav>
      <section class="store-account-page" id="account-panel" role="tabpanel" aria-live="polite">
        <p>Đang tải...</p>
      </section>
    </main>
    <footer class="store-footer">Woodcraft · Nội thất gỗ cho không gian sống của bạn</footer>
    <div class="store-toast" id="account-toast" role="status" aria-live="polite" hidden></div>
    <dialog class="store-dialog store-order-dialog" id="order-detail-dialog">
      <div class="store-dialog-content" id="order-detail-content"></div>
    </dialog>`;
  document.querySelector("#account-app").insertAdjacentHTML("beforeend", `
    <dialog class="store-dialog store-account-dialog" id="account-action-dialog">
      <div class="store-dialog-content" id="account-action-content"></div>
    </dialog>`);

  document.querySelectorAll("[data-account-tab]").forEach(button =>
    button.addEventListener("click", () => {
      renderAccountTab(button.dataset.accountTab);
    })
  );
  const actionDialog = document.querySelector("#account-action-dialog");
  actionDialog.addEventListener("click", event => {
    if (event.target === event.currentTarget || event.target.closest("[data-account-dialog-close]")) {
      actionDialog.close();
    }
  });
  document.querySelector("#order-detail-dialog").addEventListener("click", event => {
    if (event.target === event.currentTarget) event.currentTarget.close();
  });
  updateCartCount();
  window.addEventListener("storage", event => {
    if (event.key === "woodcraft-customer-cart") updateCartCount();
  });
  window.addEventListener("woodcraft-cart-expired", updateCartCount);
  initializeStoreNavigation(document.querySelector(".store-nav"));
  return true;
}

function showMessage(message, success = false) {
  const node = document.querySelector("#account-toast");
  node.textContent = message;
  node.classList.toggle("success", success);
  node.hidden = false;
  window.setTimeout(() => {
    node.hidden = true;
  }, 3000);
}

function renderAccountTab(tab, message = "") {
  activeTab = tab;
  const panel = document.querySelector("#account-panel");
  document.querySelectorAll("[data-account-tab]").forEach(button => {
    const active = button.dataset.accountTab === tab;
    button.classList.toggle("active", active);
    button.setAttribute("aria-selected", String(active));
    button.setAttribute("aria-controls", "account-panel");
  });

  if (tab === "profile") {
    panel.innerHTML = `<div class="store-profile-details">
      <h2>Chi tiết thông tin</h2>
      ${message ? `<p class="store-profile-success" role="status">${escapeHtml(message)}</p>` : ""}
      ${renderProfileRow("Họ và tên", "fullName", customerAccount.profile.hoten, true)}
      ${renderProfileRow("Email", "email", customerAccount.profile.email, false)}
      ${renderProfileRow("Số điện thoại", "phone", customerAccount.profile.sdt, true)}
    </div>`;
    panel.querySelectorAll("[data-profile-edit]").forEach(button =>
      button.addEventListener("click", () => renderProfileEditor(button.dataset.profileEdit))
    );
    return;
  }

  if (tab === "addresses") {
    panel.innerHTML = `<form id="account-address-form">
      <h2>Thêm địa chỉ giao hàng</h2>
      ${renderVietnamAddressFields("account-address")}
      <button class="store-button" type="submit">Lưu địa chỉ</button>
      <p class="store-form-message" id="account-address-error" data-address-error role="alert" hidden></p>
    </form>
    ${customerAccount.addresses.length ? `<div class="store-profile-details store-saved-addresses">
      <h2>Địa chỉ đã lưu</h2>
      ${customerAccount.addresses.map((address, index) => `
        <div class="store-profile-row store-address-row" data-address-row="${index}">
          <span class="store-profile-label">Địa chỉ ${index + 1}${Number(address.macdinh) === 1 ? `<small class="store-address-default">Mặc định</small>` : ""}</span>
          <span class="store-profile-value">${escapeHtml(address.displayAddress)}</span>
          <span class="store-address-actions">
            <button class="store-profile-edit" type="button" data-edit-address="${index}" aria-label="Chỉnh sửa địa chỉ ${index + 1}">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 16.5V20h3.5L18.8 8.7l-3.5-3.5L4 16.5Zm17.7-10.2a.93.93 0 0 0 0-1.3l-2.7-2.7a.93.93 0 0 0-1.3 0l-1.7 1.7 3.5 3.5 2.2-1.2Z"/></svg>
            </button>
            <button class="store-address-delete" type="button" data-delete-address="${index}" aria-label="Xóa địa chỉ ${index + 1}">
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 19c0 1.1.9 2 2 2h8c1.1 0 2-.9 2-2V7H6v12ZM19 4h-3.5l-1-1h-5l-1 1H5v2h14V4Z"/></svg>
            </button>
          </span>
        </div>`).join("")}
    </div>` : `<p class="store-address-empty">Chưa lưu địa chỉ giao hàng.</p>`}`;
    const form = panel.querySelector("#account-address-form");
    form.addEventListener("submit", submitAddress);
    initializeAddressEditor(form);
    panel.querySelectorAll("[data-edit-address]").forEach(button =>
      button.addEventListener("click", () => renderAddressEditor(Number(button.dataset.editAddress)))
    );
    panel.querySelectorAll("[data-delete-address]").forEach(button =>
      button.addEventListener("click", () => renderAddressDeleteConfirmation(Number(button.dataset.deleteAddress)))
    );
    return;
  }

  panel.innerHTML = customerAccount.orders.length ? `
    <section class="store-order-history" aria-labelledby="order-history-title">
      <div class="store-order-history-heading">
        <div>
          <h2 id="order-history-title">Lịch sử mua hàng</h2>
          <p>${customerAccount.orders.length} đơn hàng gần đây</p>
        </div>
      </div>
      <div class="store-order-history-wrap">
        <table class="store-order-history-table">
          <thead>
            <tr>
              <th scope="col">Mã đơn</th>
              <th scope="col">Ngày đặt</th>
              <th scope="col">Trạng thái</th>
              <th scope="col">Tổng tiền</th>
              <th scope="col"><span class="store-visually-hidden">Thao tác</span></th>
            </tr>
          </thead>
          <tbody>${customerAccount.orders.map(order => `
            <tr>
              <td data-label="Mã đơn"><strong>HD${order.id}</strong></td>
              <td data-label="Ngày đặt">${escapeHtml(String(order.date || "").slice(0, 10))}</td>
              <td data-label="Trạng thái"><span class="store-order-status">${escapeHtml(order.status)}</span></td>
              <td data-label="Tổng tiền" class="store-order-history-total">${formatMoney(order.total)}</td>
              <td data-label="Chi tiết">
                <button class="store-button secondary store-order-view-button" type="button" data-order-details="${order.id}">
                  Xem chi tiết
                </button>
              </td>
            </tr>`).join("")}
          </tbody>
        </table>
      </div>
    </section>` : `<p class="store-order-history-empty">Bạn chưa có đơn hàng nào.</p>`;
  panel.querySelectorAll("[data-order-details]").forEach(button => {
    button.addEventListener("click", () => showOrderDetails(Number(button.dataset.orderDetails)));
  });
}

function showOrderDetails(orderId) {
  const order = customerAccount.orders.find(item => item.id === orderId);
  if (!order) return;

  const dialog = document.querySelector("#order-detail-dialog");
  const content = document.querySelector("#order-detail-content");
  content.innerHTML = `
    <button class="store-dialog-close" type="button" aria-label="Đóng">×</button>
    <div class="store-eyebrow">Hóa đơn HD${order.id}</div>
    <h2>Chi tiết đơn hàng</h2>
    <div class="store-order-dialog-meta">
      <p><span>Trạng thái</span><strong>${escapeHtml(order.status)}</strong></p>
      <p><span>Ngày đặt</span><strong>${escapeHtml(String(order.date || "").slice(0, 10))}</strong></p>
      ${order.deliveredAt
        ? `<p class="store-order-dialog-full"><span>Ngày giao</span><strong>${escapeHtml(String(order.deliveredAt).slice(0, 10))}</strong></p>`
        : ""}
      <p class="store-order-dialog-full"><span>Địa chỉ giao hàng</span>
        <strong>${escapeHtml(order.addressText || "Không có địa chỉ giao hàng")}</strong>
      </p>
      <p class="store-order-dialog-full"><span>Thanh toán</span><strong>Tiền mặt khi nhận hàng (COD)</strong></p>
    </div>
    <h3 class="store-order-dialog-subtitle">Sản phẩm đã đặt</h3>
    ${order.items.length ? `<div class="store-order-items-wrap">
      <table class="store-order-items">
        <thead><tr><th scope="col">Sản phẩm</th><th scope="col">Số lượng</th><th scope="col">Đơn giá</th><th scope="col">Thành tiền</th></tr></thead>
        <tbody>${order.items.map(item => `<tr>
          <td>${escapeHtml(item.name)}</td>
          <td>${item.quantity}</td>
          <td>${formatMoney(item.price)}</td>
          <td>${formatMoney(item.total)}</td>
        </tr>`).join("")}</tbody>
      </table>
    </div>` : `<p class="store-order-no-items">Đơn hàng chưa có thông tin sản phẩm.</p>`}
    <div class="store-order-dialog-total"><span>Tổng thanh toán</span><strong>${formatMoney(order.total)}</strong></div>`;
  content.querySelector(".store-dialog-close").addEventListener("click", () => dialog.close());
  dialog.showModal();
}

async function refreshAccount() {
  customerAccount = await getCustomerAccount();
  await Promise.all(customerAccount.addresses.map(async address => {
    address.displayAddress = await formatVietnamAddress(address);
  }));
  const addressesById = new Map(customerAccount.addresses.map(address => [Number(address.id_diachi), address]));
  await Promise.all(customerAccount.orders.map(async order => {
    const address = addressesById.get(Number(order.address?.id_diachi)) || order.address;
    order.addressText = address ? await formatVietnamAddress(address) : "";
  }));
  const session = getCustomerSession();
  document.querySelector("#account-greeting").textContent = `Xin chào, ${customerAccount.profile.hoten || ""}`;
  document.querySelector("#account-meta").textContent =
    `Tên đăng nhập: ${session.user.username}${customerAccount.profile.email ? ` · ${customerAccount.profile.email}` : ""}`;
  const name = customerAccount.profile.hoten || "";
  const initials = name.trim().split(/\s+/).slice(-2).map(part => part[0]).join("").toLocaleUpperCase("vi") || "W";
  document.querySelector("#account-avatar").textContent = initials;
  document.querySelector('[data-account-tab="orders"]').textContent =
    `Lịch sử mua hàng (${customerAccount.orders.length})`;
  document.querySelector('[data-account-tab="addresses"]').textContent =
    `Địa chỉ giao hàng (${customerAccount.addresses.length})`;
  renderAccountTab(activeTab);
}

function updateCartCount() {
  const count = document.querySelector("#account-cart-count");
  if (count) count.textContent = String(readCart().reduce((sum, item) => sum + item.quantity, 0));
}

function renderProfileRow(label, field, value, editable) {
  const displayValue = value
    ? escapeHtml(value)
    : `<span class="store-profile-empty-value">Chưa cập nhật</span>`;
  return `<div class="store-profile-row${editable ? "" : " store-profile-row-no-action"}">
    <span class="store-profile-label">${label}</span>
    <span class="store-profile-value">${displayValue}</span>
    ${editable
      ? `<button class="store-profile-edit" type="button" data-profile-edit="${field}" aria-label="Chỉnh sửa ${label}">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 16.5V20h3.5L18.8 8.7l-3.5-3.5L4 16.5Zm17.7-10.2a.93.93 0 0 0 0-1.3l-2.7-2.7a.93.93 0 0 0-1.3 0l-1.7 1.7 3.5 3.5 2.2-1.2Z"/></svg>
        </button>`
      : ""}
  </div>`;
}

function renderProfileEditor(field) {
  if (!["fullName", "phone"].includes(field)) return;
  const isName = field === "fullName";
  const label = isName ? "Họ và tên" : "Số điện thoại";
  const currentValue = isName ? customerAccount.profile.hoten || "" : customerAccount.profile.sdt || "";
  const dialog = document.querySelector("#account-action-dialog");
  const content = document.querySelector("#account-action-content");
  content.innerHTML = `<button class="store-dialog-close" type="button" data-account-dialog-close aria-label="Đóng">×</button>
    <div class="store-eyebrow">Thông tin cá nhân</div>
    <h2>Chỉnh sửa ${label.toLocaleLowerCase("vi")}</h2>
    <form data-profile-form="${field}">
      <label class="store-field" for="account-profile-${field}">
        <span>${label}</span>
      <input id="account-profile-${field}" name="value" value="${escapeHtml(currentValue)}"
        ${isName ? 'minlength="2" maxlength="120" required' : 'type="tel" inputmode="tel" maxlength="24" placeholder="Ví dụ: 0912345678" required'} autocomplete="${isName ? "name" : "tel"}">
      </label>
      <p class="store-form-message" role="alert" hidden></p>
      <div class="store-profile-edit-actions">
        <button class="store-profile-save" type="submit">Lưu thay đổi</button>
        <button type="button" data-account-dialog-close>Hủy</button>
      </div>
    </form>`;
  const form = content.querySelector(`[data-profile-form="${field}"]`);
  form.querySelector("input").focus();
  form.addEventListener("submit", event => submitProfileUpdate(event, field));
  dialog.showModal();
}

function renderAddressEditor(index) {
  const address = customerAccount.addresses[index];
  if (address === undefined) return;
  const dialog = document.querySelector("#account-action-dialog");
  const content = document.querySelector("#account-action-content");
  content.innerHTML = `<button class="store-dialog-close" type="button" data-account-dialog-close aria-label="Đóng">×</button>
    <div class="store-eyebrow">Địa chỉ giao hàng</div>
    <h2>Chỉnh sửa địa chỉ ${index + 1}</h2>
    <form data-address-form="${index}">
      ${renderVietnamAddressFields(`edit-address-${index}`, address)}
      <p class="store-form-message" data-address-error role="alert" hidden></p>
      <div class="store-profile-edit-actions">
        <button class="store-profile-save" type="submit">Lưu thay đổi</button>
        <button type="button" data-account-dialog-close>Hủy</button>
      </div>
    </form>`;
  const form = content.querySelector(`[data-address-form="${index}"]`);
  form.addEventListener("submit", event => submitAddressUpdate(event, address.id_diachi));
  initializeAddressEditor(form, address);
  dialog.showModal();
}

function renderAddressDeleteConfirmation(index) {
  const address = customerAccount.addresses[index];
  if (!address) return;
  const dialog = document.querySelector("#account-action-dialog");
  const content = document.querySelector("#account-action-content");
  content.innerHTML = `<button class="store-dialog-close" type="button" data-account-dialog-close aria-label="Đóng">×</button>
    <div class="store-eyebrow">Địa chỉ giao hàng</div>
    <h2>Xóa địa chỉ này?</h2>
    <p>${escapeHtml(address.displayAddress)}</p>
    <p>Các địa chỉ đã được gắn với đơn hàng có thể không xóa được.</p>
    <p class="store-form-message" data-delete-address-error role="alert" hidden></p>
    <div class="store-profile-edit-actions">
      <button class="store-address-delete-confirm" type="button" data-confirm-delete-address="${index}">Xóa địa chỉ</button>
      <button type="button" data-account-dialog-close>Hủy</button>
    </div>`;
  content.querySelector("[data-confirm-delete-address]").addEventListener("click", () => deleteAddress(index));
  dialog.showModal();
}

function initializeAddressEditor(form, address = {}) {
  initializeVietnamAddressFields(form, address).catch(error => {
    const message = form.querySelector("[data-address-error]");
    message.textContent = error.message;
    message.hidden = false;
    form.querySelector('[type="submit"]').disabled = true;
  });
}

async function submitProfileUpdate(event, field) {
  event.preventDefault();
  const form = event.currentTarget;
  const value = String(new FormData(form).get("value") || "").trim();
  const messageNode = form.querySelector(".store-form-message");
  const button = form.querySelector('[type="submit"]');
  const normalizedValue = field === "fullName"
    ? normalizeCustomerName(value)
    : normalizeVietnamesePhone(value);
  if (!normalizedValue) {
    messageNode.textContent = field === "fullName"
      ? "Họ tên chỉ gồm chữ, dấu tiếng Việt và khoảng trắng, dấu nháy hoặc gạch nối; dài từ 2 đến 120 ký tự."
      : "Nhập số điện thoại Việt Nam hợp lệ: số di động 10 số hoặc số cố định đầu 02.";
    messageNode.hidden = false;
    return;
  }
  const fullName = field === "fullName" ? normalizedValue : customerAccount.profile.hoten || "";
  const phone = field === "phone" ? normalizedValue : customerAccount.profile.sdt || "";
  button.disabled = true;
  try {
    await updateCustomerProfile(fullName, phone, field);
    await refreshAccount();
    document.querySelector("#account-action-dialog").close();
    renderAccountTab("profile", `Đã cập nhật ${field === "fullName" ? "họ tên" : "số điện thoại"}.`);
  } catch (error) {
    messageNode.textContent = error.message;
    messageNode.hidden = false;
  } finally {
    button.disabled = false;
  }
}

async function submitAddress(event) {
  event.preventDefault();
  const form = event.currentTarget;
  const errorNode = document.querySelector("#account-address-error");
  const button = form.querySelector('[type="submit"]');
  button.disabled = true;
  try {
    const address = readVietnamAddressForm(form);
    await addCustomerAddress(address);
    await refreshAccount();
  } catch (error) {
    errorNode.textContent = error.message;
    errorNode.hidden = false;
  } finally {
    button.disabled = false;
  }
}

async function submitAddressUpdate(event, addressId) {
  event.preventDefault();
  const form = event.currentTarget;
  const button = form.querySelector('[type="submit"]');
  const message = form.querySelector("[data-address-error]");
  button.disabled = true;
  try {
    const address = readVietnamAddressForm(form);
    await updateCustomerAddress(addressId, address);
    await refreshAccount();
    document.querySelector("#account-action-dialog").close();
    showMessage("Đã cập nhật địa chỉ giao hàng.", true);
  } catch (error) {
    message.textContent = error.message;
    message.hidden = false;
  } finally {
    button.disabled = false;
  }
}

async function deleteAddress(index) {
  const address = customerAccount.addresses[index];
  if (!address) return;
  const dialog = document.querySelector("#account-action-dialog");
  const content = document.querySelector("#account-action-content");
  const button = content.querySelector("[data-confirm-delete-address]");
  const message = content.querySelector("[data-delete-address-error]");
  button.disabled = true;
  try {
    await deleteCustomerAddress(address.id_diachi);
    await refreshAccount();
    dialog.close();
  } catch (error) {
    message.textContent = error.message;
    message.hidden = false;
  } finally {
    button.disabled = false;
  }
}

async function startAccountPage() {
  if (!renderShell()) return;
  try {
    await refreshAccount();
  } catch (error) {
    if (error.status === 401) {
      try {
        await signOutCustomer();
      } catch (logoutError) {
        console.error("Không thể kết thúc phiên đăng nhập:", logoutError);
      }
      window.location.replace("customer-login.php");
      return;
    }
    document.querySelector("#account-greeting").textContent = "Không thể tải tài khoản";
    document.querySelector("#account-panel").innerHTML = `
      <p class="store-form-message" role="alert">${escapeHtml(error.message)}</p>
      <button class="store-button" id="account-retry" type="button">Thử lại</button>`;
    document.querySelector("#account-retry").addEventListener("click", startAccountPage);
  }
}

startAccountPage();
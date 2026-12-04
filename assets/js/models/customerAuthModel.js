const SESSION_KEY = "woodcraft-customer-session";
const LEGACY_SESSION_KEY = "woodcraft-customer-auth";

function saveSession(session) {
  if (!session?.user?.id || !session.user.username) {
    throw new Error("Máy chủ không trả về thông tin tài khoản hợp lệ.");
  }
  sessionStorage.removeItem(LEGACY_SESSION_KEY);
  const saved = { user: session.user };
  sessionStorage.setItem(SESSION_KEY, JSON.stringify(saved));
  return saved;
}

export function getCustomerSession() {
  try {
    sessionStorage.removeItem(LEGACY_SESSION_KEY);
    const session = JSON.parse(sessionStorage.getItem(SESSION_KEY) || "null");
    if (!session?.user?.id || !session.user.username) {
      sessionStorage.removeItem(SESSION_KEY);
      return null;
    }
    return session;
  } catch {
    sessionStorage.removeItem(SESSION_KEY);
    return null;
  }
}

async function requestAuth(body) {
  const response = await fetch("api/customer-auth.php", {
    method: "POST",
    credentials: "same-origin",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(body)
  });
  const payload = await response.json().catch(() => ({}));
  if (!response.ok) {
    const error = new Error(payload.error || "Không thể xác thực tài khoản.");
    error.status = response.status;
    error.code = payload.code;
    throw error;
  }
  return payload;
}

export async function getValidCustomerSession() {
  return getCustomerSession();
}

export async function signInCustomer(username, password) {
  return saveSession(await requestAuth({ action: "signin", username: username.trim(), password }));
}

export async function signUpCustomer({ username, email, password, fullName, phone }) {
  return saveSession(await requestAuth({
    action: "signup",
    username: username.trim(),
    email: String(email || "").trim(),
    password,
    fullName: fullName.trim(),
    phone: phone.trim()
  }));
}

export async function signOutCustomer() {
  sessionStorage.removeItem(SESSION_KEY);
  await requestAuth({ action: "signout" });
}

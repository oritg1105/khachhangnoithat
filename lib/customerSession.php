<?php

class CustomerHttpException extends RuntimeException
{
    public int $httpStatus;
    public ?string $errorCode;

    public function __construct(int $httpStatus, string $message, ?string $errorCode = null)
    {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
        $this->errorCode = $errorCode;
    }
}

function getCustomerPublicConfig(): array
{
    return ['pdo' => customerDatabaseConnection()];
}

function createHttpError(int $status, string $message, ?string $code = null): CustomerHttpException
{
    return new CustomerHttpException($status, $message, $code);
}

function createCustomerSessionError(
    int $status,
    string $message,
    string $code = 'CUSTOMER_SESSION_INVALID'
): CustomerHttpException {
    return createHttpError($status, $message, $code);
}

require_once dirname(__DIR__) . '/models/customerDatabaseModel.php';

function base64UrlEncode(string $value): string
{
    return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
}

function base64UrlDecode(string $value): string|false
{
    $padding = (4 - strlen($value) % 4) % 4;

    return base64_decode(strtr($value . str_repeat('=', $padding), '-_', '+/'), true);
}

function startCustomerSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string) (30 * 24 * 60 * 60));
    session_name('WOODCRAFTSESSID');
    session_set_cookie_params([
        'lifetime' => 30 * 24 * 60 * 60,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (!session_start()) {
        throw new RuntimeException('Không thể khởi tạo phiên khách hàng trên máy chủ.');
    }
}

function destroyCustomerSession(): void
{
    startCustomerSession();
    $_SESSION = [];

    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $cookie['path'] ?: '/',
        'domain' => $cookie['domain'],
        'secure' => $cookie['secure'],
        'httponly' => $cookie['httponly'],
        'samesite' => $cookie['samesite'] ?? 'Lax',
    ]);
    session_destroy();
}

function createCustomerSession(array $account): array
{
    startCustomerSession();
    session_regenerate_id(true);

    $user = [
        'id' => (int) $account['id_khachhang'],
        'username' => $account['tendangnhap'],
        'email' => $account['email'] ?? null,
    ];
    $_SESSION['customer'] = $user;
    $_SESSION['customer_last_activity'] = time();

    return ['user' => $user];
}

function getAuthenticatedCustomer(array $config): array
{
    startCustomerSession();
    $user = $_SESSION['customer'] ?? null;
    $lastActivity = $_SESSION['customer_last_activity'] ?? null;
    if (!is_array($user) || !isset($user['id'], $user['username']) ||
        !is_int($user['id']) || $user['id'] < 1 || !is_string($user['username']) ||
        !is_int($lastActivity) || $lastActivity > time() ||
        time() - $lastActivity > 30 * 24 * 60 * 60) {
        destroyCustomerSession();
        throw createCustomerSessionError(401, 'Vui lòng đăng nhập.', 'CUSTOMER_SESSION_MISSING');
    }

    $rows = customerDatabaseRequest(
        $config,
        '/dangnhap?' . http_build_query([
            'select' => 'tendangnhap,loaitaikhoan,id_khachhang,trangthai',
            'tendangnhap' => 'eq.' . $user['username'],
            'loaitaikhoan' => 'eq.KHACHHANG',
            'limit' => '1',
        ])
    );
    $account = $rows[0] ?? null;
    if (!$account || (int) $account['id_khachhang'] !== $user['id']) {
        destroyCustomerSession();
        throw createCustomerSessionError(
            401,
            'Tài khoản trong phiên không khớp với tài khoản khách hàng trong database.',
            'CUSTOMER_ACCOUNT_NOT_LINKED'
        );
    }
    if ((int) $account['trangthai'] === 0) {
        destroyCustomerSession();
        throw createCustomerSessionError(403, 'Tài khoản khách hàng đã bị khóa.', 'CUSTOMER_ACCOUNT_DISABLED');
    }

    $_SESSION['customer_last_activity'] = time();

    return ['user' => $user, 'account' => $account];
}

function statusFor(Throwable $error): int
{
    return $error instanceof CustomerHttpException ? $error->httpStatus : 502;
}

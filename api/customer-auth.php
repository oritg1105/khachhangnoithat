<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/customerValidation.php';

const CUSTOMER_PASSWORD_ITERATIONS = 120000;

function hashCustomerPassword(string $password): string
{
    $salt = random_bytes(16);
    $hash = hash_pbkdf2('sha256', $password, $salt, CUSTOMER_PASSWORD_ITERATIONS, 32, true);

    return 'pbkdf2-sha256$' . CUSTOMER_PASSWORD_ITERATIONS . '$' .
        base64UrlEncode($salt) . '$' . base64UrlEncode($hash);
}

function verifyCustomerPassword(string $password, $storedPassword): bool
{
    if (!is_string($storedPassword)) {
        return false;
    }
    if (strpos($storedPassword, 'pbkdf2-sha256$') !== 0) {
        return hash_equals($storedPassword, $password);
    }
    $parts = explode('$', $storedPassword);
    if (count($parts) !== 4 || $parts[0] !== 'pbkdf2-sha256' ||
        !ctype_digit($parts[1]) || (int) $parts[1] < 10000 || (int) $parts[1] > 1000000) {
        return false;
    }
    $salt = base64UrlDecode($parts[2]);
    $expected = base64UrlDecode($parts[3]);
    if ($salt === false || $expected === false || strlen($salt) !== 16 || strlen($expected) !== 32) {
        return false;
    }
    $actual = hash_pbkdf2('sha256', $password, $salt, (int) $parts[1], strlen($expected), true);

    return hash_equals($expected, $actual);
}

function findCustomerAccount(array $config, string $username): ?array
{
    $query = http_build_query([
        'select' => 'tendangnhap,matkhau,loaitaikhoan,id_khachhang,trangthai',
        'tendangnhap' => 'ilike.' . $username,
        'loaitaikhoan' => 'eq.KHACHHANG',
        'limit' => '1',
    ]);
    $rows = customerDatabaseRequest($config, '/dangnhap?' . $query);

    return $rows[0] ?? null;
}

function ensureCustomerUsernameAvailable(array $config, string $username): void
{
    $query = http_build_query([
        'select' => 'tendangnhap',
        'tendangnhap' => 'ilike.' . $username,
        'limit' => '1000',
    ]);
    $rows = customerDatabaseRequest($config, '/dangnhap?' . $query);
    foreach ($rows ?: [] as $row) {
        if (strtolower(trim((string) ($row['tendangnhap'] ?? ''))) === $username) {
            throw createHttpError(409, 'Tên đăng nhập đã được sử dụng.');
        }
    }
}

function validateCustomerCredentials($username, $password): array
{
    if (!is_string($username) || !preg_match('/^[a-zA-Z0-9._-]{3,40}$/', trim($username)) ||
        !is_string($password) || strlen($password) < 6 || strlen($password) > 128) {
        throw createHttpError(400, 'Tên đăng nhập cần 3–40 ký tự chữ/số/._-; mật khẩu cần 6–128 ký tự.');
    }

    return ['username' => strtolower(trim($username)), 'password' => $password];
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    apiMethodNotAllowed('POST');
}

try {
    $body = apiRequestBody();
    $action = $body['action'] ?? null;
    if ($action === 'signout') {
        destroyCustomerSession();
        apiJsonResponse(200, ['data' => true]);
    }

    try {
        $config = getCustomerPublicConfig();
    } catch (Throwable $error) {
        error_log('Customer authentication configuration failed: ' . $error->getMessage());
        apiErrorResponse($error, 500);
    }

    if ($action === 'signup') {
        $credentials = validateCustomerCredentials($body['username'] ?? null, $body['password'] ?? null);
        $fullName = normalizeCustomerName($body['fullName'] ?? null);
        $phone = normalizeVietnamesePhone($body['phone'] ?? null);
        $email = is_string($body['email'] ?? null) ? strtolower(trim($body['email'])) : '';
        if (!$fullName) {
            throw createHttpError(400, 'Họ tên cần từ 2 đến 120 ký tự chữ, cách nhau bằng khoảng trắng, dấu nháy hoặc gạch nối.');
        }
        if (!$phone) {
            throw createHttpError(400, 'Số điện thoại Việt Nam không hợp lệ. Hãy nhập số di động 10 số hoặc số cố định đầu 02.');
        }
        if ($email && (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            throw createHttpError(400, 'Email không hợp lệ.');
        }

        ensureCustomerUsernameAvailable($config, $credentials['username']);
        $createdCustomers = customerDatabaseRequest($config, '/khachhang', [
            'method' => 'POST',
            'prefer' => 'return=representation',
            'body' => ['hoten' => $fullName, 'sdt' => $phone, 'email' => $email ?: null],
        ]);
        $profile = $createdCustomers[0] ?? null;
        $customerId = (int) ($profile['id_khachhang'] ?? 0);
        if ($customerId < 1) {
            throw new RuntimeException('Database không trả về mã khách hàng sau đăng ký.');
        }

        try {
            customerDatabaseRequest($config, '/dangnhap', [
                'method' => 'POST',
                'prefer' => 'return=minimal',
                'body' => [
                    'tendangnhap' => $credentials['username'],
                    'loaitaikhoan' => 'KHACHHANG',
                    'matkhau' => hashCustomerPassword($credentials['password']),
                    'id_khachhang' => $customerId,
                    'cccd_nhanvien' => null,
                    'trangthai' => 1,
                ],
            ]);
        } catch (Throwable $error) {
            try {
                $rollback = http_build_query(['id_khachhang' => 'eq.' . $customerId]);
                customerDatabaseRequest($config, '/khachhang?' . $rollback, ['method' => 'DELETE']);
            } catch (Throwable $rollbackError) {
                error_log('Customer signup profile rollback failed: ' . $rollbackError->getMessage());
                throw new RuntimeException('Không thể tạo tài khoản và cũng không thể hoàn tác hồ sơ khách. Kiểm tra dữ liệu KHACHHANG trong database.');
            }
            throw $error;
        }

        $session = createCustomerSession([
            'id_khachhang' => $customerId,
            'tendangnhap' => $credentials['username'],
            'email' => $profile['email'] ?? null,
        ]);
        apiJsonResponse(201, $session);
    }

    if ($action === 'signin') {
        $credentials = validateCustomerCredentials($body['username'] ?? null, $body['password'] ?? null);
        $account = findCustomerAccount($config, $credentials['username']);
        if (!$account || !verifyCustomerPassword($credentials['password'], $account['matkhau'] ?? null)) {
            throw createHttpError(401, 'Tên đăng nhập hoặc mật khẩu chưa đúng.');
        }
        if ((int) $account['trangthai'] === 0) {
            throw createHttpError(403, 'Tài khoản khách hàng đã bị khóa.');
        }
        $customerId = (int) ($account['id_khachhang'] ?? 0);
        if ($customerId < 1) {
            throw createHttpError(409, 'Tài khoản khách hàng chưa được liên kết với hồ sơ.');
        }
        if (strpos((string) $account['matkhau'], 'pbkdf2-sha256$') !== 0) {
            customerDatabaseRequest($config, '/dangnhap?' . http_build_query([
                'tendangnhap' => 'eq.' . $account['tendangnhap'],
                'loaitaikhoan' => 'eq.KHACHHANG',
            ]), [
                'method' => 'PATCH',
                'body' => ['matkhau' => hashCustomerPassword($credentials['password'])],
            ]);
        }
        $customers = customerDatabaseRequest(
            $config,
            '/khachhang?' . http_build_query([
                'select' => 'id_khachhang,email',
                'id_khachhang' => 'eq.' . $customerId,
                'limit' => '1',
            ])
        );
        apiJsonResponse(200, createCustomerSession([
            'id_khachhang' => $customerId,
            'tendangnhap' => $account['tendangnhap'],
            'email' => $customers[0]['email'] ?? null,
        ]));
    }

    throw createHttpError(400, 'Thao tác xác thực không hợp lệ.');
} catch (Throwable $error) {
    if (statusFor($error) >= 500) {
        error_log('Customer password authentication failed: ' . $error->getMessage());
    }
    $status = statusFor($error);
    $message = $status === 409 && ($action ?? null) === 'signup'
        ? 'Tên đăng nhập có thể đã được sử dụng. Hãy chọn tên khác.'
        : $error->getMessage();
    $payload = ['error' => $message];
    if ($error instanceof CustomerHttpException && $error->errorCode) {
        $payload['code'] = $error->errorCode;
    }
    apiJsonResponse($status, $payload);
}

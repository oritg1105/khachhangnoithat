<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/customerValidation.php';

function loadCustomerProfile(array $config, int $customerId): array
{
    $rows = customerDatabaseRequest($config, '/khachhang?' . http_build_query([
        'select' => 'id_khachhang,hoten,sdt,email',
        'id_khachhang' => 'eq.' . $customerId,
        'limit' => '1',
    ]));
    if (empty($rows[0])) {
        throw createHttpError(404, 'Không tìm thấy hồ sơ khách hàng.');
    }

    return $rows[0];
}

function loadCustomerAddresses(array $config, int $customerId): array
{
    return customerDatabaseRequest($config, '/diachigiaohang?' . http_build_query([
        'select' => 'id_diachi,id_khachhang,tinhthanh,phuongxa,duong,macdinh',
        'id_khachhang' => 'eq.' . $customerId,
        'order' => 'macdinh.desc,id_diachi.desc',
    ])) ?: [];
}

function loadCustomerOrders(array $config, int $customerId, array $addresses): array
{
    $orders = customerDatabaseRequest($config, '/hoadon?' . http_build_query([
        'select' => 'id_hoadon,ngaydat,id_diachigiaohang,ngaygiao,tongtien,thanhtien,trangthai',
        'id_khachhang' => 'eq.' . $customerId,
        'order' => 'id_hoadon.desc',
        'limit' => '50',
    ]));
    if (!$orders) {
        return [];
    }

    $orderIds = array_values(array_filter(array_map(
        static fn($order) => (int) $order['id_hoadon'],
        $orders
    ), static fn($id) => $id > 0));
    $addressIds = array_values(array_unique(array_filter(array_map(
        static fn($order) => (int) $order['id_diachigiaohang'],
        $orders
    ), static fn($id) => $id > 0)));
    $addressMap = [];
    foreach ($addresses as $address) {
        $addressMap[(int) $address['id_diachi']] = $address;
    }
    $missingAddressIds = array_values(array_filter($addressIds, static fn($id) => !isset($addressMap[$id])));
    $details = customerDatabaseRequest($config, '/chitiethoadon?' . http_build_query([
        'select' => 'id_hoadon,id_sanpham,soluong,dongia,thanhtien',
        'id_hoadon' => 'in.(' . implode(',', $orderIds) . ')',
    ])) ?: [];
    $products = customerDatabaseRequest($config, '/sanpham?select=id_sanpham,tensanpham') ?: [];
    $missingAddresses = $missingAddressIds
        ? customerDatabaseRequest($config, '/diachigiaohang?' . http_build_query([
            'select' => 'id_diachi,tinhthanh,phuongxa,duong,macdinh',
            'id_khachhang' => 'eq.' . $customerId,
            'id_diachi' => 'in.(' . implode(',', $missingAddressIds) . ')',
        ]))
        : [];
    foreach ($missingAddresses ?: [] as $address) {
        $addressMap[(int) $address['id_diachi']] = $address;
    }

    $result = [];
    foreach ($orders as $order) {
        $orderId = (int) $order['id_hoadon'];
        $status = (int) $order['trangthai'] === 0
            ? 'Đã hủy'
            : ((int) $order['trangthai'] === 3 || !empty($order['ngaygiao']) ? 'Đã hoàn thành' : 'Đang duyệt');
        $items = [];
        foreach ($details as $detail) {
            if ((int) $detail['id_hoadon'] !== $orderId) {
                continue;
            }
            $productName = 'Sản phẩm #' . $detail['id_sanpham'];
            foreach ($products as $product) {
                if ((int) $product['id_sanpham'] === (int) $detail['id_sanpham']) {
                    $productName = $product['tensanpham'];
                    break;
                }
            }
            $items[] = [
                'name' => $productName,
                'quantity' => (int) $detail['soluong'],
                'price' => (float) $detail['dongia'],
                'total' => (float) $detail['thanhtien'],
            ];
        }
        $result[] = [
            'id' => $orderId,
            'date' => $order['ngaydat'],
            'address' => $addressMap[(int) $order['id_diachigiaohang']] ?? null,
            'deliveredAt' => $order['ngaygiao'],
            'total' => (float) ($order['thanhtien'] ?? $order['tongtien'] ?? 0),
            'status' => $status,
            'items' => $items,
        ];
    }

    return $result;
}

function parseCustomerAddress(array $body): ?array
{
    $province = filter_var($body['tinhThanh'] ?? null, FILTER_VALIDATE_INT);
    $ward = filter_var($body['phuongXa'] ?? null, FILTER_VALIDATE_INT);
    $street = trim(is_string($body['duong'] ?? null) ? $body['duong'] : '');
    $streetLength = customerTextLength($street);
    if ($province === false || $province < 1 || $ward === false || $ward < 1 ||
        $streetLength === null || $streetLength < 2 || $streetLength > 255) {
        return null;
    }

    return [
        'tinhthanh' => $province,
        'phuongxa' => $ward,
        'duong' => $street,
        'macdinh' => ($body['macDinh'] ?? false) === true,
    ];
}

function setCustomerDefaultAddress(array $config, int $customerId, int $addressId): array
{
    customerDatabaseRequest($config, '/diachigiaohang?' . http_build_query([
        'id_khachhang' => 'eq.' . $customerId,
        'macdinh' => 'eq.1',
    ]), [
        'method' => 'PATCH',
        'prefer' => 'return=minimal',
        'body' => ['macdinh' => 0],
    ]);
    $updated = customerDatabaseRequest($config, '/diachigiaohang?' . http_build_query([
        'id_khachhang' => 'eq.' . $customerId,
        'id_diachi' => 'eq.' . $addressId,
    ]), [
        'method' => 'PATCH',
        'prefer' => 'return=representation',
        'body' => ['macdinh' => 1],
    ]);
    if (empty($updated[0])) {
        throw createHttpError(409, 'Không thể đặt địa chỉ mặc định.');
    }

    return $updated[0];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'PATCH', 'POST'], true)) {
    apiMethodNotAllowed('GET, PATCH, POST');
}

try {
    $config = getCustomerPublicConfig();
    $context = getAuthenticatedCustomer($config);
} catch (Throwable $error) {
    error_log('Customer account authorization failed: ' . $error->getMessage());
    apiErrorResponse($error);
}

$customerId = (int) $context['user']['id'];
try {
    $body = $method === 'GET' ? [] : apiRequestBody();
    $action = $body['action'] ?? null;

    if ($method === 'GET') {
        $profile = loadCustomerProfile($config, $customerId);
        $addresses = loadCustomerAddresses($config, $customerId);
        $orders = loadCustomerOrders($config, $customerId, $addresses);
        apiJsonResponse(200, ['data' => [
            'profile' => $profile,
            'addresses' => $addresses,
            'orders' => $orders,
            'username' => $context['user']['username'],
        ]]);
    }

    if ($method === 'PATCH' && $action === 'profile') {
        $field = $body['field'] ?? null;
        $fullName = normalizeCustomerName($body['fullName'] ?? null);
        $phoneText = is_string($body['phone'] ?? null) ? trim($body['phone']) : '';
        if ($field === 'fullName') {
            if (!$fullName) {
                throw createHttpError(400, 'Họ tên cần từ 2 đến 120 ký tự chữ, cách nhau bằng khoảng trắng, dấu nháy hoặc gạch nối.');
            }
            $updates = ['hoten' => $fullName];
        } elseif ($field === 'phone') {
            $phone = normalizeVietnamesePhone($phoneText);
            if (!$phone) {
                throw createHttpError(400, 'Số điện thoại Việt Nam không hợp lệ. Hãy nhập số di động 10 số hoặc số cố định đầu 02.');
            }
            $updates = ['sdt' => $phone];
        } else {
            $phone = $phoneText ? normalizeVietnamesePhone($phoneText) : null;
            if (!$fullName || ($phoneText && !$phone)) {
                throw createHttpError(400, 'Họ tên hoặc số điện thoại không đúng định dạng.');
            }
            $updates = ['hoten' => $fullName, 'sdt' => $phone];
        }
        $result = customerDatabaseRequest($config, '/khachhang?' . http_build_query([
            'id_khachhang' => 'eq.' . $customerId,
        ]), [
            'method' => 'PATCH',
            'prefer' => 'return=representation',
            'body' => $updates,
        ]);
        if (empty($result[0])) {
            throw createHttpError(403, 'Không thể cập nhật hồ sơ khách hàng.');
        }
        apiJsonResponse(200, ['data' => $result[0]]);
    }

    if ($method === 'POST' && $action === 'address') {
        $address = parseCustomerAddress($body);
        if (!$address) {
            throw createHttpError(400, 'Vui lòng chọn tỉnh/thành, phường/xã và nhập số nhà, tên đường hợp lệ.');
        }
        $currentAddresses = loadCustomerAddresses($config, $customerId);
        $result = customerDatabaseRequest($config, '/diachigiaohang', [
            'method' => 'POST',
            'prefer' => 'return=representation',
            'body' => [
                'tinhthanh' => $address['tinhthanh'],
                'phuongxa' => $address['phuongxa'],
                'duong' => $address['duong'],
                'macdinh' => ($address['macdinh'] || !$currentAddresses) ? 1 : 0,
                'id_khachhang' => $customerId,
            ],
        ]);
        if (empty($result[0])) {
            throw createHttpError(403, 'Không thể lưu địa chỉ giao hàng.');
        }
        $saved = $address['macdinh'] && $currentAddresses
            ? setCustomerDefaultAddress($config, $customerId, (int) $result[0]['id_diachi'])
            : $result[0];
        apiJsonResponse(201, ['data' => $saved]);
    }

    if ($method === 'PATCH' && $action === 'update-address') {
        $addressId = filter_var($body['addressId'] ?? null, FILTER_VALIDATE_INT);
        $address = parseCustomerAddress($body);
        if ($addressId === false || $addressId < 1 || !$address) {
            throw createHttpError(400, 'Địa chỉ giao hàng không hợp lệ.');
        }
        $result = customerDatabaseRequest($config, '/diachigiaohang?' . http_build_query([
            'id_khachhang' => 'eq.' . $customerId,
            'id_diachi' => 'eq.' . $addressId,
        ]), [
            'method' => 'PATCH',
            'prefer' => 'return=representation',
            'body' => [
                'tinhthanh' => $address['tinhthanh'],
                'phuongxa' => $address['phuongxa'],
                'duong' => $address['duong'],
                'macdinh' => $address['macdinh'] ? 1 : 0,
            ],
        ]);
        if (!$result) {
            throw createHttpError(404, 'Không tìm thấy địa chỉ giao hàng cần sửa.');
        }
        $saved = $address['macdinh']
            ? setCustomerDefaultAddress($config, $customerId, (int) $addressId)
            : $result[0];
        apiJsonResponse(200, ['data' => $saved]);
    }

    if ($method === 'POST' && $action === 'delete-address') {
        $addressId = filter_var($body['addressId'] ?? null, FILTER_VALIDATE_INT);
        if ($addressId === false || $addressId < 1) {
            throw createHttpError(400, 'Mã địa chỉ cần xóa không hợp lệ.');
        }
        $linkedOrders = customerDatabaseRequest($config, '/hoadon?' . http_build_query([
            'id_khachhang' => 'eq.' . $customerId,
            'id_diachigiaohang' => 'eq.' . $addressId,
            'select' => 'id_hoadon',
            'limit' => '1',
        ]));
        if ($linkedOrders) {
            throw createHttpError(409, 'Địa chỉ đã được dùng cho đơn hàng nên không thể xóa. Bạn có thể sửa địa chỉ hoặc chọn địa chỉ khác.');
        }
        $result = customerDatabaseRequest($config, '/diachigiaohang?' . http_build_query([
            'id_khachhang' => 'eq.' . $customerId,
            'id_diachi' => 'eq.' . $addressId,
        ]), [
            'method' => 'DELETE',
            'prefer' => 'return=representation',
        ]);
        if (!$result) {
            throw createHttpError(404, 'Không tìm thấy địa chỉ giao hàng cần xóa.');
        }
        if ((int) ($result[0]['macdinh'] ?? 0) === 1) {
            $remainingAddresses = loadCustomerAddresses($config, $customerId);
            if ($remainingAddresses) {
                setCustomerDefaultAddress($config, $customerId, (int) $remainingAddresses[0]['id_diachi']);
            }
        }
        apiJsonResponse(200, ['data' => true]);
    }

    throw createHttpError(400, 'Thao tác tài khoản không hợp lệ.');
} catch (Throwable $error) {
    error_log('Customer account request failed: ' . $error->getMessage());
    apiErrorResponse($error);
}

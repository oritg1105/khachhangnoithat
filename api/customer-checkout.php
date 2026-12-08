<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../lib/customerPromotions.php';

function normalizeCheckoutItems($requestedItems): array
{
    if (!is_array($requestedItems) || count($requestedItems) < 1 || count($requestedItems) > 30) {
        throw createHttpError(400, 'Giỏ hàng hoặc địa chỉ giao hàng không hợp lệ.');
    }

    $quantities = [];
    foreach ($requestedItems as $item) {
        if (!is_array($item)) {
            throw createHttpError(400, 'Giỏ hàng hoặc địa chỉ giao hàng không hợp lệ.');
        }
        $rawId = $item['id_sanPham'] ?? null;
        $rawQuantity = $item['soLuong'] ?? null;
        if ((!is_int($rawId) && !(is_string($rawId) && preg_match('/^\d+$/', $rawId))) ||
            (!is_int($rawQuantity) && !(is_string($rawQuantity) && preg_match('/^\d+$/', $rawQuantity)))) {
            throw createHttpError(400, 'Mã hoặc số lượng sản phẩm không hợp lệ.');
        }
        $id = (int) $rawId;
        $quantity = (int) $rawQuantity;
        if ($id < 1 || $id > 9007199254740991 || $quantity < 1 || $quantity > 100) {
            throw createHttpError(400, 'Mã hoặc số lượng sản phẩm không hợp lệ.');
        }
        $quantities[$id] = ($quantities[$id] ?? 0) + $quantity;
        if ($quantities[$id] > 100) {
            throw createHttpError(400, 'Số lượng mỗi sản phẩm không được vượt quá 100.');
        }
    }

    $items = [];
    foreach ($quantities as $id => $quantity) {
        $items[] = ['id_sanpham' => (int) $id, 'soluong' => $quantity];
    }

    return [$quantities, $items];
}

function normalizeExpectedItems($expectedItems): ?array
{
    if (!is_array($expectedItems) || count($expectedItems) > 30) {
        return null;
    }
    $quantities = [];
    foreach ($expectedItems as $item) {
        if (!is_array($item)) {
            return null;
        }
        $rawId = $item['id_sanPham'] ?? null;
        $rawQuantity = $item['soLuong'] ?? null;
        if ((!is_int($rawId) && !(is_string($rawId) && preg_match('/^\d+$/', $rawId))) ||
            (!is_int($rawQuantity) && !(is_string($rawQuantity) && preg_match('/^\d+$/', $rawQuantity)))) {
            return null;
        }
        $id = (int) $rawId;
        $quantity = (int) $rawQuantity;
        if ($id < 1 || $id > 9007199254740991 || $quantity < 1 || $quantity > 100) {
            return null;
        }
        $quantities[$id] = ($quantities[$id] ?? 0) + $quantity;
        if ($quantities[$id] > 100) {
            return null;
        }
    }
    ksort($quantities, SORT_NUMERIC);

    return $quantities;
}

function restoreCheckoutReservations(
    array $config,
    ?int $orderId,
    array $reservedProducts,
    ?array $reservedVoucher
): array {
    $rollbackErrors = [];
    if ($orderId) {
        try {
            customerDatabaseRequest($config, '/chitiethoadon?' . http_build_query([
                'id_hoadon' => 'eq.' . $orderId,
            ]), ['method' => 'DELETE']);
            customerDatabaseRequest($config, '/hoadon?' . http_build_query([
                'id_hoadon' => 'eq.' . $orderId,
            ]), ['method' => 'DELETE']);
        } catch (Throwable $rollbackError) {
            $rollbackErrors[] = 'hóa đơn ' . $orderId . ': ' . $rollbackError->getMessage();
        }
    }

    foreach (array_reverse($reservedProducts) as $product) {
        try {
            $restored = customerDatabaseRequest($config, '/sanpham?' . http_build_query([
                'id_sanpham' => 'eq.' . $product['id'],
                'soluong' => 'eq.' . $product['reservedStock'],
            ]), [
                'method' => 'PATCH',
                'prefer' => 'return=representation',
                'body' => ['soluong' => $product['previousStock']],
            ]);
            if (empty($restored[0])) {
                $rollbackErrors[] = 'tồn kho sản phẩm ' . $product['id'] . ' đã thay đổi, không thể hoàn tác tự động';
            }
        } catch (Throwable $rollbackError) {
            $rollbackErrors[] = 'tồn kho sản phẩm ' . $product['id'] . ': ' . $rollbackError->getMessage();
        }
    }

    if ($reservedVoucher) {
        try {
            $restored = customerDatabaseRequest($config, '/kmtheovoucher?' . http_build_query([
                'id_voucher' => 'eq.' . $reservedVoucher['id'],
                'soluonghientai' => 'eq.' . $reservedVoucher['reservedQuantity'],
            ]), [
                'method' => 'PATCH',
                'prefer' => 'return=representation',
                'body' => ['soluonghientai' => $reservedVoucher['previousQuantity']],
            ]);
            if (empty($restored[0])) {
                $rollbackErrors[] = 'lượt voucher ' . $reservedVoucher['id'] . ' đã thay đổi, không thể hoàn tác tự động';
            }
        } catch (Throwable $rollbackError) {
            $rollbackErrors[] = 'lượt voucher ' . $reservedVoucher['id'] . ': ' . $rollbackError->getMessage();
        }
    }

    return $rollbackErrors;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    apiMethodNotAllowed('POST');
}

$orderId = null;
$reservedProducts = [];
$reservedVoucher = null;
$config = null;

try {
    $body = apiRequestBody();
    $config = getCustomerPublicConfig();
    $context = getAuthenticatedCustomer($config);
} catch (Throwable $error) {
    apiErrorResponse($error);
}

try {
    $isQuoteRequest = ($body['action'] ?? null) === 'quote';
    [$quantities, $items] = normalizeCheckoutItems($body['items'] ?? null);
    $selectedPromotion = $body['selectedPromotion'] ?? null;
    $addressId = filter_var($body['addressId'] ?? null, FILTER_VALIDATE_INT);
    if (!$isQuoteRequest && ($addressId === false || $addressId < 1)) {
        throw createHttpError(400, 'Giỏ hàng hoặc địa chỉ giao hàng không hợp lệ.');
    }

    if (!$isQuoteRequest && array_key_exists('expectedItems', $body)) {
        $expectedQuantities = normalizeExpectedItems($body['expectedItems']);
        $actualQuantities = $quantities;
        ksort($actualQuantities, SORT_NUMERIC);
        if ($expectedQuantities === null || $expectedQuantities !== $actualQuantities) {
            throw createHttpError(409, 'Giỏ hàng đã thay đổi. Vui lòng tải lại trang thanh toán.');
        }
    }

    if (!$isQuoteRequest) {
        $addresses = customerDatabaseRequest($config, '/diachigiaohang?' . http_build_query([
            'select' => 'id_diachi,id_khachhang,tinhthanh,phuongxa,duong',
            'id_diachi' => 'eq.' . $addressId,
            'id_khachhang' => 'eq.' . $context['user']['id'],
            'limit' => '1',
        ]));
        if (empty($addresses[0])) {
            throw createHttpError(400, 'Địa chỉ giao hàng không tồn tại trong tài khoản này.');
        }
    }

    $productIds = array_column($items, 'id_sanpham');
    sort($productIds, SORT_NUMERIC);
    $products = customerDatabaseRequest($config, '/sanpham?' . http_build_query([
        'select' => 'id_sanpham,dongia,soluong,trangthai',
        'id_sanpham' => 'in.(' . implode(',', $productIds) . ')',
        'isdeleted' => 'eq.0',
    ]));
    $productsById = [];
    foreach ($products ?: [] as $product) {
        $productsById[(int) $product['id_sanpham']] = $product;
    }
    $orderLines = [];
    foreach ($items as $item) {
        $product = $productsById[$item['id_sanpham']] ?? null;
        $price = isset($product['dongia']) ? (float) $product['dongia'] : NAN;
        $stock = isset($product['soluong']) ? (int) $product['soluong'] : -1;
        if (!$product || (int) ($product['trangthai'] ?? 1) !== 1 ||
            $stock < $item['soluong'] || !is_finite($price) || $price < 0) {
            throw createHttpError(409, 'Sản phẩm không còn đủ hàng hoặc đã ngừng bán. Vui lòng kiểm tra lại giỏ hàng.');
        }
        $orderLines[] = $item + ['price' => $price, 'stock' => $stock];
    }

    $quote = buildPromotionQuote($config, $orderLines, $selectedPromotion);
    if (!is_int($quote['total']) || !is_int($quote['subtotal']) || !is_int($quote['originalSubtotal'])) {
        throw createHttpError(400, 'Tổng tiền đơn hàng vượt quá giới hạn hợp lệ.');
    }
    if ($isQuoteRequest) {
        $promotions = array_map(static function ($promotion): array {
            $result = [
                'type' => $promotion['type'],
                'id' => $promotion['id'],
                'name' => $promotion['name'],
                'description' => $promotion['description'],
                'discount' => $promotion['discount'],
                'discountPercent' => $promotion['discountPercent'],
                'discountPercentLabel' => $promotion['discountPercentLabel'],
            ];
            if (array_key_exists('available', $promotion)) {
                $result['available'] = $promotion['available'];
            }
            return $result;
        }, $quote['promotionOptions']);
        $lines = array_map(static fn($item): array => [
            'id_sanpham' => $item['id_sanpham'],
            'soluong' => $item['soluong'],
            'originalSubtotal' => $item['originalSubtotal'],
            'subtotal' => $item['subtotal'],
            'productDiscount' => $item['productDiscount'],
            'productDiscountPercent' => $item['productDiscountPercent'],
            'discountedUnitPrice' => $item['discountedUnitPrice'],
            'productPromotionName' => $item['productPromotionName'],
            'total' => $item['amountAfterProductDiscount'],
        ], $quote['lines']);
        apiJsonResponse(200, ['data' => [
            'subtotal' => $quote['subtotal'],
            'originalSubtotal' => $quote['originalSubtotal'],
            'productDiscount' => $quote['productDiscount'],
            'invoiceDiscount' => $quote['invoiceDiscount'],
            'voucherDiscount' => $quote['voucherDiscount'],
            'totalDiscount' => $quote['totalDiscount'],
            'total' => $quote['total'],
            'invoicePromotionName' => $quote['invoicePromotionName'],
            'selectedPromotion' => $quote['selectedPromotion'],
            'selectedPromotionName' => $quote['selectedPromotionName'],
            'promotions' => $promotions,
            'lines' => $lines,
        ]]);
    }

    if (array_key_exists('expectedTotal', $body) &&
        ((!is_int($body['expectedTotal']) && !(is_string($body['expectedTotal']) && preg_match('/^\d+$/', $body['expectedTotal']))) ||
         (int) $body['expectedTotal'] !== $quote['total'])) {
        throw createHttpError(409, 'Giá hoặc khuyến mãi vừa thay đổi. Vui lòng tải lại trang thanh toán để xác nhận lại.');
    }
    if (array_key_exists('expectedPromotion', $body) &&
        ($body['expectedPromotion'] !== $quote['selectedPromotion'])) {
        throw createHttpError(409, 'Lựa chọn khuyến mãi vừa thay đổi. Vui lòng tải lại trang thanh toán.');
    }

    if ($quote['voucherId']) {
        $selectedVoucher = null;
        foreach ($quote['promotionOptions'] as $promotion) {
            if ($promotion['type'] === 'voucher' && $promotion['id'] === $quote['voucherId']) {
                $selectedVoucher = $promotion;
                break;
            }
        }
        $updated = customerDatabaseRequest($config, '/kmtheovoucher?' . http_build_query([
            'id_voucher' => 'eq.' . $quote['voucherId'],
            'soluonghientai' => 'eq.' . $selectedVoucher['available'],
            'trangthai' => 'eq.1',
        ]), [
            'method' => 'PATCH',
            'prefer' => 'return=representation',
            'body' => ['soluonghientai' => $selectedVoucher['available'] - 1],
        ]);
        if (empty($updated[0])) {
            throw createHttpError(409, 'Voucher vừa hết lượt sử dụng. Vui lòng chọn ưu đãi khác.');
        }
        $reservedVoucher = [
            'id' => $quote['voucherId'],
            'previousQuantity' => $selectedVoucher['available'],
            'reservedQuantity' => $selectedVoucher['available'] - 1,
        ];
    }

    foreach ($orderLines as $item) {
        $updated = customerDatabaseRequest($config, '/sanpham?' . http_build_query([
            'id_sanpham' => 'eq.' . $item['id_sanpham'],
            'soluong' => 'eq.' . $item['stock'],
            'trangthai' => 'eq.1',
            'isdeleted' => 'eq.0',
        ]), [
            'method' => 'PATCH',
            'prefer' => 'return=representation',
            'body' => ['soluong' => $item['stock'] - $item['soluong']],
        ]);
        if (empty($updated[0])) {
            throw createHttpError(409, 'Tồn kho vừa thay đổi. Vui lòng tải lại giỏ hàng và thử lại.');
        }
        $reservedProducts[] = [
            'id' => $item['id_sanpham'],
            'previousStock' => $item['stock'],
            'reservedStock' => $item['stock'] - $item['soluong'],
        ];
    }

    $invoices = customerDatabaseRequest($config, '/hoadon', [
        'method' => 'POST',
        'prefer' => 'return=representation',
        'body' => [
            'ngaydat' => gmdate('Y-m-d'),
            'id_diachigiaohang' => $addressId,
            'tongtien' => $quote['originalSubtotal'],
            'thanhtien' => $quote['total'],
            'trangthai' => 1,
            'cccd_nhanvien' => null,
            'id_khachhang' => $context['user']['id'],
            'id_mactkm' => $quote['promotionCampaignId'],
            'id_voucher' => $quote['voucherId'],
        ],
    ]);
    $orderId = (int) ($invoices[0]['id_hoadon'] ?? 0);
    if ($orderId < 1) {
        throw new RuntimeException('Database không trả về mã hóa đơn sau khi tạo đơn hàng.');
    }

    $promotionByProductId = [];
    foreach ($quote['lines'] as $line) {
        $promotionByProductId[$line['id_sanpham']] = $line;
    }
    $details = [];
    foreach ($orderLines as $item) {
        $line = $promotionByProductId[$item['id_sanpham']];
        $details[] = [
            'id_sanpham' => $item['id_sanpham'],
            'id_hoadon' => $orderId,
            'soluong' => $item['soluong'],
            'dongia' => $line['discountedUnitPrice'],
            'thanhtien' => $line['amountAfterProductDiscount'],
            'id_mactkm' => $line['productPromotionId'],
        ];
    }
    customerDatabaseRequest($config, '/chitiethoadon', [
        'method' => 'POST',
        'prefer' => 'return=minimal',
        'body' => $details,
    ]);
    apiJsonResponse(201, ['data' => [
        'id_hoadon' => $orderId,
        'tongtien' => $quote['total'],
        'giamgia' => $quote['totalDiscount'],
    ]]);
} catch (Throwable $error) {
    error_log('Customer checkout failed: ' . $error->getMessage());
    $rollbackErrors = $config
        ? restoreCheckoutReservations($config, $orderId, $reservedProducts, $reservedVoucher)
        : [];
    if ($rollbackErrors) {
        error_log('Customer checkout rollback failed: ' . implode('; ', $rollbackErrors));
        apiJsonResponse(502, [
            'error' => 'Không thể hoàn tất đơn hàng và có lỗi khi hoàn tác. Vui lòng liên hệ cửa hàng để kiểm tra.',
        ]);
    }
    apiErrorResponse($error);
}

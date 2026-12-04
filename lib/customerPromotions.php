<?php

require_once __DIR__ . '/customerSession.php';

function roundPromotionMoney(float $amount): int
{
    return (int) round($amount, 0, PHP_ROUND_HALF_UP);
}

function isActiveCampaign(array $campaign, string $today): bool
{
    return (int) ($campaign['trangthai'] ?? 0) === 1 &&
        (int) ($campaign['isdeleted'] ?? 1) === 0 &&
        !empty($campaign['ngaybd']) &&
        !empty($campaign['ngaykt']) &&
        $campaign['ngaybd'] <= $today &&
        $campaign['ngaykt'] >= $today;
}

function promotionPercentValue($value, string $label): ?float
{
    if ($value === null || $value === '') {
        return null;
    }
    if (!is_numeric($value)) {
        throw new RuntimeException('Tỷ lệ giảm giá của chương trình ' . $label . ' không hợp lệ.');
    }
    $percent = (float) $value;
    if (!is_finite($percent) || $percent < 0 || $percent > 100) {
        throw new RuntimeException('Tỷ lệ giảm giá của chương trình ' . $label . ' không hợp lệ.');
    }

    return $percent;
}

function formatPromotionPercent(float $value): string
{
    return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
}

function quotedPromotionIds(array $ids): string
{
    $quoted = array_map(static function ($id): string {
        $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $id);
        return '"' . $escaped . '"';
    }, $ids);

    return 'in.(' . implode(',', $quoted) . ')';
}

function promotionKey(array $promotion): string
{
    return json_encode([$promotion['type'], (string) $promotion['id']]);
}

function requestedPromotionKey($promotion): ?string
{
    if (!is_array($promotion) || ($promotion['type'] ?? null) !== 'voucher' ||
        !isset($promotion['id']) || !is_string($promotion['id']) || $promotion['id'] === '') {
        return null;
    }

    return promotionKey($promotion);
}

function loadActiveCampaigns(array $config): array
{
    $query = http_build_query([
        'select' => 'id_mactkm,tenctkm,ngaybd,ngaykt,isdeleted,trangthai',
        'trangthai' => 'eq.1',
        'isdeleted' => 'eq.0',
    ]);
    $campaigns = customerDatabaseRequest($config, '/chuongtrinhkhuyenmai?' . $query);
    $today = gmdate('Y-m-d');

    return array_values(array_filter($campaigns ?: [], static fn($campaign) => isActiveCampaign($campaign, $today)));
}

function loadProductDiscounts(array $config, array $productIds, array $campaigns): array
{
    $campaignById = [];
    foreach ($campaigns as $campaign) {
        $campaignById[(string) $campaign['id_mactkm']] = $campaign;
    }
    $campaignIds = array_keys($campaignById);
    if (!$campaignIds || !$productIds) {
        return [];
    }
    $query = http_build_query([
        'select' => 'id_mactkm,phantram,id_sanpham,trangthai',
        'id_mactkm' => quotedPromotionIds($campaignIds),
        'id_sanpham' => quotedPromotionIds($productIds),
    ]);
    $rows = customerDatabaseRequest($config, '/kmtheosanpham?' . $query);
    $discounts = [];
    foreach ($rows ?: [] as $row) {
        $campaignId = (string) $row['id_mactkm'];
        $campaign = $campaignById[$campaignId] ?? null;
        $percent = promotionPercentValue($row['phantram'] ?? null, $campaign['tenctkm'] ?? $campaignId);
        $productId = (int) $row['id_sanpham'];
        if (!$campaign || (int) ($row['trangthai'] ?? 0) !== 1 || $percent === null || $percent <= 0) {
            continue;
        }
        if (!isset($discounts[$productId]) || $percent > $discounts[$productId]['percent']) {
            $discounts[$productId] = [
                'percent' => $percent,
                'campaignId' => $campaignId,
                'campaignName' => $campaign['tenctkm'] ?: $campaignId,
            ];
        }
    }

    return $discounts;
}

function getActiveProductDiscounts(array $config, array $products): array
{
    $campaigns = loadActiveCampaigns($config);
    $productIds = array_values(array_filter(
        array_map(static fn($product) => (int) $product['id_sanpham'], $products),
        static fn($id) => $id > 0
    ));

    return loadProductDiscounts($config, $productIds, $campaigns);
}

function buildPromotionQuote(array $config, array $orderLines, $selectedPromotion = null): array
{
    $campaigns = loadActiveCampaigns($config);
    $campaignById = [];
    foreach ($campaigns as $campaign) {
        $campaignById[(string) $campaign['id_mactkm']] = $campaign;
    }
    $campaignIds = array_keys($campaignById);
    $productIds = array_map(static fn($item) => (int) $item['id_sanpham'], $orderLines);
    $productDiscounts = loadProductDiscounts($config, $productIds, $campaigns);
    $voucherRows = $campaignIds
        ? customerDatabaseRequest($config, '/kmtheovoucher?' . http_build_query([
            'select' => 'id_voucher,id_mactkm,phantram,soluonghientai,trangthai',
            'id_mactkm' => quotedPromotionIds($campaignIds),
            'soluonghientai' => 'gt.0',
            'trangthai' => 'eq.1',
        ]))
        : [];

    $originalSubtotal = 0;
    $lines = [];
    foreach ($orderLines as $item) {
        $id = (int) $item['id_sanpham'];
        $quantity = (int) $item['soluong'];
        $price = (float) $item['price'];
        $promotion = $productDiscounts[$id] ?? null;
        $percent = (float) ($promotion['percent'] ?? 0);
        $originalLineSubtotal = roundPromotionMoney($price * $quantity);
        $discountedUnitPrice = $price * (1 - $percent / 100);
        $discountedLineSubtotal = roundPromotionMoney($discountedUnitPrice * $quantity);
        $productDiscount = max(0, $originalLineSubtotal - $discountedLineSubtotal);
        $originalSubtotal += $originalLineSubtotal;
        $lines[] = $item + [
            'originalSubtotal' => $originalLineSubtotal,
            'subtotal' => $discountedLineSubtotal,
            'productDiscount' => $productDiscount,
            'productDiscountPercent' => $productDiscount ? $percent : null,
            'discountedUnitPrice' => $discountedUnitPrice,
            'productPromotionId' => $productDiscount ? $promotion['campaignId'] : null,
            'productPromotionName' => $productDiscount ? $promotion['campaignName'] : null,
            'amountAfterProductDiscount' => $discountedLineSubtotal,
        ];
    }
    $subtotal = array_sum(array_column($lines, 'subtotal'));
    $productDiscountTotal = array_sum(array_column($lines, 'productDiscount'));
    $promotionOptions = [];
    foreach ($voucherRows ?: [] as $row) {
        $campaignId = (string) $row['id_mactkm'];
        $campaign = $campaignById[$campaignId] ?? null;
        $voucherId = (string) $row['id_voucher'];
        $percent = promotionPercentValue($row['phantram'] ?? null, $voucherId);
        $available = filter_var($row['soluonghientai'] ?? null, FILTER_VALIDATE_INT);
        if (!$campaign || (int) ($row['trangthai'] ?? 0) !== 1 || $voucherId === '' || $percent === null || $percent == 0 ||
            $available === false || $available < 1) {
            continue;
        }
        $discount = min($subtotal, roundPromotionMoney($subtotal * $percent / 100));
        if ($discount > 0) {
            $promotionOptions[] = [
                'type' => 'voucher',
                'id' => $voucherId,
                'campaignId' => $campaignId,
                'name' => $voucherId,
                'description' => ($campaign['tenctkm'] ?: $campaignId) . ' · giảm ' . formatPromotionPercent($percent) . '%',
                'discount' => $discount,
                'discountPercent' => $percent,
                'discountPercentLabel' => formatPromotionPercent($percent) . '%',
                'available' => $available,
            ];
        }
    }
    usort($promotionOptions, static fn($left, $right) =>
        strcasecmp($left['name'], $right['name']) ?: strcmp($left['type'], $right['type'])
    );

    $selectedKey = $selectedPromotion === null ? null : requestedPromotionKey($selectedPromotion);
    if ($selectedPromotion !== null && $selectedKey === null) {
        throw createHttpError(400, 'Lựa chọn khuyến mãi không hợp lệ.');
    }
    $selected = null;
    if ($selectedKey !== null) {
        foreach ($promotionOptions as $option) {
            if (promotionKey($option) === $selectedKey) {
                $selected = $option;
                break;
            }
        }
        if (!$selected) {
            throw createHttpError(409, 'Khuyến mãi đã hết hạn hoặc không còn áp dụng cho giỏ hàng.');
        }
    }

    $voucherDiscount = $selected['discount'] ?? 0;
    $totalDiscount = $productDiscountTotal + $voucherDiscount;

    return [
        'lines' => $lines,
        'subtotal' => $subtotal,
        'originalSubtotal' => $originalSubtotal,
        'productDiscount' => $productDiscountTotal,
        'invoiceDiscount' => 0,
        'voucherDiscount' => $voucherDiscount,
        'totalDiscount' => $totalDiscount,
        'total' => max(0, $subtotal - $voucherDiscount),
        'promotionOptions' => $promotionOptions,
        'selectedPromotion' => $selected ? ['type' => $selected['type'], 'id' => $selected['id']] : null,
        'selectedPromotionName' => $selected['name'] ?? null,
        'promotionCampaignId' => null,
        'invoicePromotionId' => null,
        'voucherId' => $selected['id'] ?? null,
        'invoicePromotionName' => null,
    ];
}

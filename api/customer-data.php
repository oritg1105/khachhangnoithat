<?php

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/customerStoreModel.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    apiMethodNotAllowed('GET');
}

try {
    $config = getCustomerPublicConfig();
} catch (Throwable $error) {
    error_log('Customer storefront configuration failed: ' . $error->getMessage());
    apiErrorResponse($error, 500);
}

try {
    $data = loadCustomerStoreCatalog($config);
    header('Cache-Control: public, max-age=30, s-maxage=60, stale-while-revalidate=300');
    apiJsonResponse(200, ['data' => $data]);
} catch (Throwable $error) {
    error_log('Customer storefront catalog request failed: ' . $error->getMessage());
    apiErrorResponse($error);
}

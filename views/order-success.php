<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/head.php';
?>
<body>
  <main class="store-order-success" id="order-success" aria-live="polite">
    <div class="store-eyebrow">Woodcraft · Xác nhận đơn hàng</div>
    <p>Đang tải thông tin đơn hàng...</p>
  </main>
  <script type="module" src="assets/js/controllers/orderSuccessController.js"></script>
</body>
</html>

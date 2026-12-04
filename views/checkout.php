<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/head.php';
?>
<body>
  <div id="checkout-app"></div>
  <script type="module" src="assets/js/controllers/checkoutController.js"></script>
</body>
</html>

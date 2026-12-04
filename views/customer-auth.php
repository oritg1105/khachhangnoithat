<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}
require __DIR__ . '/head.php';
?>
<body>
  <main class="customer-auth-shell" id="customer-auth-app" data-auth-mode="<?= htmlspecialchars($authMode, ENT_QUOTES, 'UTF-8') ?>"></main>
  <script type="module" src="assets/js/controllers/customerAuthController.js"></script>
</body>
</html>

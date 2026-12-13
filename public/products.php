<?php
// public/products.php — Legacy storefront retired; redirect to live marketplace services.
require_once __DIR__ . '/../includes/gate.php';
require_once __DIR__ . '/../includes/ui.php';
header('Location: ' . nu_url('public/index.php#services'), true, 301);
exit;

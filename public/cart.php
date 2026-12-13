<?php
// public/cart.php — Legacy storefront cart retired; redirect to live bookings.
require_once __DIR__ . '/../includes/gate.php';
require_once __DIR__ . '/../includes/ui.php';
header('Location: ' . nu_url('public/bookings.php'), true, 301);
exit;

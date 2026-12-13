<?php
// actions/add_to_cart.php — Legacy storefront retired.
require_once __DIR__ . '/../includes/gate.php';
http_response_code(410);
header('Content-Type: text/plain; charset=utf-8');
exit('Legacy cart endpoint retired.');

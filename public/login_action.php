<?php
// public/login_action.php — Retired legacy endpoint. All logins must go through actions/login_action.php.
require_once __DIR__ . '/../includes/gate.php';
http_response_code(410);
header('Content-Type: text/plain; charset=utf-8');
exit('This legacy sign-in endpoint has been retired. Use public/login.php.');

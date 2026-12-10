<?php
// Legacy registration endpoint retired: all signups go through public/register.php -> actions/onboarding.php
// with bot guard, honeypot, and DB-backed IP rate limiting.
require_once __DIR__ . '/../includes/gate.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    http_response_code(410);
    header('Content-Type: text/plain; charset=utf-8');
    exit('This registration endpoint is retired. Please use /public/register.php.');
}
header('Location: ../public/register.php', true, 302);
exit;


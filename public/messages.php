<?php
// public/messages.php — Redirect fixture-only messages shell to live DB-backed inbox.
require_once __DIR__ . '/../config/init.php';
header('Location: ' . nu_url('public/inbox.php'), true, 301);
exit;

<?php
require_once __DIR__ . '/../../includes/gate.php';
require_once __DIR__ . '/../../config/init.php';

if (!isset($_SESSION['user_id']) || !isStaff()) {
    header('Location: ' . nu_url('admin/'));
    exit;
}
header('Location: dashboard.php');
exit;

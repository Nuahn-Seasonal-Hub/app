<?php
require_once "../config/init.php";
// Staff only: superadmin, manager (and legacy admin).
requireLogin(STAFF_ROLES);

// Collect filters
$group   = isset($_GET['group']) && is_string($_GET['group']) ? trim($_GET['group']) : '';
$keyword = isset($_GET['keyword']) && is_string($_GET['keyword']) ? trim($_GET['keyword']) : '';
$start   = isset($_GET['start']) && is_string($_GET['start']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['start']) ? $_GET['start'] : '';
$end     = isset($_GET['end']) && is_string($_GET['end']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['end']) ? $_GET['end'] : '';

$query = "SELECT subject, recipient_group, override, sent_at FROM notifications_log WHERE 1=1";
$params = [];

if ($group !== '') {
    $query .= " AND recipient_group = ?";
    $params[] = $group;
}
if ($keyword !== '') {
    $query .= " AND subject LIKE ?";
    $params[] = "%$keyword%";
}
if ($start !== '') {
    $query .= " AND sent_at >= ?";
    $params[] = $start . ' 00:00:00';
}
if ($end !== '') {
    $query .= " AND sent_at <= ?";
    $params[] = $end . ' 23:59:59';
}

$query .= " ORDER BY sent_at DESC";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=notifications_export.csv');

$output = fopen('php://output', 'w');

// Write header row
fputcsv($output, ['Subject', 'Recipients', 'Override', 'Sent At'], ',', '"', '\\');

$csvSafe = function ($v): string {
    $s = (string) ($v ?? '');
    if ($s !== '' && preg_match('/^[\s]*[=+\-@]|^[\t\r\n]/', $s)) {
        return "'" . $s;
    }
    return $s;
};

// Write data rows
foreach ($logs as $row) {
    fputcsv($output, [
        $csvSafe($row['subject']),
        $csvSafe($row['recipient_group']),
        $row['override'] ? 'Yes' : 'No',
        $csvSafe($row['sent_at'])
    ], ',', '"', '\\');
}

fclose($output);
exit;
?>

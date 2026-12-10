<?php
// includes/notifications_dropdown.php — Compact header notification bell dropdown.
if (!isset($_SESSION['user_id']) || !isset($pdo)) {
    return;
}

$ndUserId = (int) $_SESSION['user_id'];
$ndItems  = [];
$ndUnread = 0;

try {
    $stmt = $pdo->prepare("
        SELECT id, title, message, type, is_read, related_job_id, created_at
        FROM notifications
        WHERE user_id = ?
        ORDER BY created_at DESC
        LIMIT 8
    ");
    $stmt->execute([$ndUserId]);
    $ndItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $cStmt->execute([$ndUserId]);
    $ndUnread = (int) $cStmt->fetchColumn();
} catch (Throwable $e) {
    return;
}
?>
<div class="nu-notif-wrap" style="position:relative;display:inline-flex;align-items:center">
  <a class="icon-btn" href="<?= nu_e(nu_url('public/notifications.php')) ?>" aria-label="Notifications" title="Notifications" style="position:relative">
    <?= nu_icon('bell') ?>
    <?php if ($ndUnread > 0): ?>
      <span class="badge rounded-pill bg-danger" style="position:absolute;top:2px;right:2px;font-size:10px;line-height:1;padding:2px 5px"><?= $ndUnread > 99 ? '99+' : $ndUnread ?></span>
    <?php endif; ?>
  </a>
</div>

<?php
// includes/notifications_dropdown.php — Compact header notification bell dropdown.
if (!isset($_SESSION['user_id']) || !isset($pdo)) {
    return;
}

$ndUserId = (int) $_SESSION['user_id'];
$ndUnread = 0;

try {
    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $cStmt->execute([$ndUserId]);
    $ndUnread = (int) $cStmt->fetchColumn();
} catch (Throwable $e) {
    return;
}
?>
<div class="nu-notif-wrap" style="position:relative;display:inline-flex;align-items:center">
  <a class="icon-btn" href="<?= nu_e(nu_url('public/notifications.php')) ?>" aria-label="Notifications" title="Notifications" style="position:relative">
    <?= nu_lucide('bell', 18) ?>
    <?php if ($ndUnread > 0): ?>
      <span class="nu-notif-badge"><?= $ndUnread > 99 ? '99+' : $ndUnread ?></span>
    <?php endif; ?>
  </a>
</div>

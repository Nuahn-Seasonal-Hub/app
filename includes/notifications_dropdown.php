<?php
// includes/notifications_dropdown.php — Compact header notification bell dropdown.
if (!isset($_SESSION['user_id'])) {
    return;
}

$ndUnread = function_exists('nu_unread_count') ? (int) nu_unread_count() : 0;
?>
<div class="nu-notif-wrap" style="position:relative;display:inline-flex;align-items:center">
  <a class="icon-btn" href="<?= nu_e(nu_url('public/notifications.php')) ?>" aria-label="Notifications" title="Notifications" style="position:relative">
    <?= nu_lucide('bell', 18) ?>
    <?php if ($ndUnread > 0): ?>
      <span class="nu-notif-badge"><?= $ndUnread > 99 ? '99+' : $ndUnread ?></span>
    <?php endif; ?>
  </a>
</div>

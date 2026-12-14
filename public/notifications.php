<?php
// public/notifications.php — User notification center with CSRF-protected actions.
require_once("../config/init.php");
require_once("../config/csrf.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

$userId = (int) $_SESSION['user_id'];
$filter = ($_GET['filter'] ?? 'all') === 'unread' ? 'unread' : 'all';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flashError('Invalid security token.');
        header("Location: notifications.php");
        exit;
    }

    $action  = (string) ($_POST['action'] ?? '');
    $notifId = (int) ($_POST['id'] ?? 0);
    $source  = (string) ($_POST['source'] ?? 'notif');
    if (isset($_POST['filter']) && $_POST['filter'] === 'unread') {
        $filter = 'unread';
    }

    try {
        if ($action === 'read' && $notifId > 0) {
            if ($source === 'job') {
                $stmt = $pdo->prepare("UPDATE job_notifications SET read_at = NOW() WHERE id = ? AND user_id = ?");
                $stmt->execute([$notifId, $userId]);
            } else {
                $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
                $stmt->execute([$notifId, $userId]);
            }
        } elseif ($action === 'delete' && $notifId > 0) {
            if ($source === 'job') {
                $stmt = $pdo->prepare("DELETE FROM job_notifications WHERE id = ? AND user_id = ?");
                $stmt->execute([$notifId, $userId]);
            } else {
                $stmt = $pdo->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
                $stmt->execute([$notifId, $userId]);
            }
        } elseif ($action === 'read_all') {
            try { $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$userId]); } catch (Throwable $e) {}
            try { $pdo->prepare("UPDATE job_notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL")->execute([$userId]); } catch (Throwable $e) {}
        }
    } catch (Throwable $e) {
    }

    header("Location: notifications.php" . ($filter === 'unread' ? '?filter=unread' : ''));
    exit;
}

$notifications = [];
$unreadCount   = 0;
try {
    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $cStmt->execute([$userId]);
    $unreadCount += (int) $cStmt->fetchColumn();

    $sql = "SELECT id, title, message, is_read, created_at, '' AS link, 'notif' AS source FROM notifications WHERE user_id = ?";
    if ($filter === 'unread') {
        $sql .= " AND is_read = 0";
    }
    $sql .= " ORDER BY created_at DESC LIMIT 80";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
}

try {
    $jcStmt = $pdo->prepare("SELECT COUNT(*) FROM job_notifications WHERE user_id = ? AND read_at IS NULL");
    $jcStmt->execute([$userId]);
    $unreadCount += (int) $jcStmt->fetchColumn();

    $jsql = "SELECT id, title, body AS message, (read_at IS NOT NULL) AS is_read, created_at, link, 'job' AS source FROM job_notifications WHERE user_id = ?";
    if ($filter === 'unread') {
        $jsql .= " AND read_at IS NULL";
    }
    $jsql .= " ORDER BY created_at DESC LIMIT 80";
    $jStmt = $pdo->prepare($jsql);
    $jStmt->execute([$userId]);
    $jobNotifs = $jStmt->fetchAll(PDO::FETCH_ASSOC);
    if ($jobNotifs) {
        $notifications = array_merge($notifications, $jobNotifs);
        usort($notifications, function ($a, $b) {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });
        $notifications = array_slice($notifications, 0, 100);
    }
} catch (Throwable $e) {
}

$csrf = csrf_token();
include_once("../includes/header.php");
?>
<?php nu_workspace_open(nu_workspace_role(), 'updates'); ?>
  <header class="pd-head">
    <div><h1>Your Notifications</h1><p>Job updates, direct messages, weather alerts, and account notices.</p></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <?php if ($unreadCount > 0): ?>
        <form method="post" action="notifications.php" style="display:inline">
          <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
          <input type="hidden" name="action" value="read_all">
          <button type="submit" class="btn btn-primary btn-sm"><?= nu_lucide('check', 14) ?> Mark all read (<?= (int) $unreadCount ?>)</button>
        </form>
      <?php endif; ?>
      <a class="btn btn-soft btn-sm" href="profile_notifications.php" data-spa-link><?= nu_lucide('settings', 14) ?> Preferences</a>
    </div>
  </header>

  <div style="margin-bottom:18px">
    <nav class="filters" aria-label="Filter notifications">
      <a href="?filter=all"<?= $filter === 'all' ? ' aria-current="true"' : '' ?>>All</a>
      <a href="?filter=unread"<?= $filter === 'unread' ? ' aria-current="true"' : '' ?>>Unread (<?= (int) $unreadCount ?>)</a>
    </nav>
  </div>

  <?php if (!$notifications): ?>
    <div class="nu-empty-card">
      <div class="nu-empty-box__ic"><?= nu_lucide('bell', 24) ?></div>
      <div style="font-weight:700"><?= $filter === 'unread' ? 'All caught up' : 'No notifications yet' ?></div>
      <p style="font-size:13px;color:var(--muted);margin:0"><?= $filter === 'unread' ? 'You have no unread notifications.' : 'Job updates, messages, and weather alerts will appear here.' ?></p>
    </div>
  <?php else: ?>
    <div class="nu-thread-list">
      <?php foreach ($notifications as $n):
        $isUnread = empty($n['is_read']);
      ?>
        <div class="nu-thread-row<?= $isUnread ? ' nu-thread-row--unread' : '' ?>" style="align-items:flex-start;justify-content:space-between">
          <div style="min-width:0;flex:1">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
              <?php if ($isUnread): ?><span class="nu-pill">New</span><?php endif; ?>
              <strong style="font-size:14px"><?= nu_e($n['title']) ?></strong>
            </div>
            <div style="font-size:13px;color:var(--muted);margin-top:4px"><?= nu_e($n['message']) ?></div>
            <div style="font-size:11.5px;color:var(--muted);margin-top:6px;display:inline-flex;align-items:center;gap:5px" class="nu-tabnums"><?= nu_lucide('clock', 12) ?> <?= nu_e(date('M j, Y g:i A', strtotime($n['created_at']))) ?></div>
          </div>
          <div style="display:flex;gap:6px;flex-shrink:0;align-items:center">
            <?php if (!empty($n['link'])): ?>
              <a class="btn btn-primary btn-sm" href="<?= nu_e($n['link']) ?>">Open</a>
            <?php endif; ?>
            <?php if ($isUnread): ?>
              <form method="post" action="notifications.php<?= $filter === 'unread' ? '?filter=unread' : '' ?>">
                <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
                <input type="hidden" name="filter" value="<?= nu_e($filter) ?>">
                <input type="hidden" name="source" value="<?= nu_e($n['source'] ?? 'notif') ?>">
                <input type="hidden" name="action" value="read">
                <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                <button type="submit" class="btn btn-soft btn-sm" title="Mark as read"><?= nu_lucide('check', 14) ?> Read</button>
              </form>
            <?php endif; ?>
            <form method="post" action="notifications.php<?= $filter === 'unread' ? '?filter=unread' : '' ?>">
              <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
              <input type="hidden" name="filter" value="<?= nu_e($filter) ?>">
              <input type="hidden" name="source" value="<?= nu_e($n['source'] ?? 'notif') ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
              <button type="submit" class="btn btn-danger-soft btn-sm" title="Delete notification" aria-label="Delete"><?= nu_lucide('trash-2', 14) ?></button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php nu_workspace_close(); ?>
<?php include_once("../includes/footer.php"); ?>

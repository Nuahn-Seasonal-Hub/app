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
        $_SESSION['flash_error'] = 'Invalid security token.';
        header("Location: notifications.php");
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $notifId = (int) ($_POST['id'] ?? 0);

    try {
        if ($action === 'read' && $notifId > 0) {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
            $stmt->execute([$notifId, $userId]);
        } elseif ($action === 'delete' && $notifId > 0) {
            $stmt = $pdo->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?");
            $stmt->execute([$notifId, $userId]);
        } elseif ($action === 'read_all') {
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?");
            $stmt->execute([$userId]);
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
    $unreadCount = (int) $cStmt->fetchColumn();

    $sql = "SELECT * FROM notifications WHERE user_id = ?";
    if ($filter === 'unread') {
        $sql .= " AND is_read = 0";
    }
    $sql .= " ORDER BY created_at DESC LIMIT 100";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId]);
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $notifications = [];
}

$csrf = csrf_token();
include_once("../includes/header.php");
?>
<main class="screen">
  <div class="screen__head">
    <div>
      <h1>Notifications</h1>
      <p>Job updates, messages, weather alerts, and account notices.</p>
    </div>
    <?php if ($unreadCount > 0): ?>
      <form method="post" action="notifications.php">
        <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
        <input type="hidden" name="action" value="read_all">
        <button type="submit" class="btn btn-outline-primary btn-sm">Mark all read (<?= $unreadCount ?>)</button>
      </form>
    <?php endif; ?>
  </div>

  <nav class="filters mb-3" aria-label="Filter notifications">
    <a href="?filter=all"<?= $filter === 'all' ? ' aria-current="true"' : '' ?>>All</a>
    <a href="?filter=unread"<?= $filter === 'unread' ? ' aria-current="true"' : '' ?>>Unread (<?= $unreadCount ?>)</a>
  </nav>

  <?php if (!$notifications): ?>
    <div class="card shadow-sm">
      <div class="card-body text-center py-5 text-muted">
        <?= $filter === 'unread' ? 'No unread notifications.' : 'You have no notifications yet.' ?>
      </div>
    </div>
  <?php else: ?>
    <div class="list-group shadow-sm">
      <?php foreach ($notifications as $n): ?>
        <div class="list-group-item d-flex justify-content-between align-items-start gap-3 <?= empty($n['is_read']) ? 'bg-light' : '' ?>">
          <div>
            <div class="fw-semibold">
              <?php if (empty($n['is_read'])): ?><span class="badge bg-primary me-1">New</span><?php endif; ?>
              <?= nu_e($n['title']) ?>
            </div>
            <div class="small text-muted mt-1"><?= nu_e($n['message']) ?></div>
            <div class="small text-muted mt-1"><?= nu_e(date('M j, Y g:i A', strtotime($n['created_at']))) ?></div>
          </div>
          <div class="d-flex gap-1">
            <?php if (empty($n['is_read'])): ?>
              <form method="post" action="notifications.php">
                <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
                <input type="hidden" name="action" value="read">
                <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-secondary">Read</button>
              </form>
            <?php endif; ?>
            <form method="post" action="notifications.php">
              <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger">&times;</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
<?php include_once("../includes/footer.php"); ?>

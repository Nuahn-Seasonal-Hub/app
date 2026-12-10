<?php
// public/inbox.php — Live direct-messaging inbox (conversations & unread counts).
require_once("../config/init.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

$userId = (int) $_SESSION['user_id'];
$search = trim((string) ($_GET['q'] ?? ''));

$threads = [];
try {
    $stmt = $pdo->prepare("
        SELECT
            u.id,
            COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))), ''), u.name, u.email) AS display_name,
            u.role,
            u.photo,
            m.content AS last_message,
            m.created_at AS last_time,
            m.job_id,
            (
                SELECT COUNT(*)
                FROM messages unread
                WHERE unread.sender_id = u.id
                  AND unread.receiver_id = ?
                  AND unread.is_read = 0
            ) AS unread_count
        FROM users u
        INNER JOIN (
            SELECT
                CASE WHEN sender_id = ? THEN receiver_id ELSE sender_id END AS other_user,
                MAX(id) AS last_msg_id
            FROM messages
            WHERE sender_id = ? OR receiver_id = ?
            GROUP BY other_user
        ) latest ON latest.other_user = u.id
        INNER JOIN messages m ON m.id = latest.last_msg_id
        ORDER BY m.created_at DESC
    ");
    $stmt->execute([$userId, $userId, $userId, $userId]);
    $threads = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $threads = [];
}

if ($search !== '') {
    $qLower = mb_strtolower($search);
    $threads = array_values(array_filter($threads, function ($t) use ($qLower) {
        return str_contains(mb_strtolower((string) $t['display_name']), $qLower)
            || str_contains(mb_strtolower((string) $t['last_message']), $qLower);
    }));
}

include_once("../includes/header.php");
?>
<main class="screen">
  <div class="screen__head">
    <div>
      <h1>Inbox</h1>
      <p>Direct messages with clients and service providers.</p>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="<?= nu_e(nu_url('public/provider_directory.php')) ?>">Find a Provider</a>
  </div>

  <form method="get" class="mb-4" style="max-width:420px">
    <div class="input-group">
      <input type="search" name="q" class="form-control" value="<?= nu_e($search) ?>" placeholder="Search conversations…">
      <button class="btn btn-outline-secondary" type="submit">Search</button>
    </div>
  </form>

  <?php if (!$threads): ?>
    <div class="card">
      <div class="nu-empty-box">
        <div class="nu-empty-box__ic"><?= nu_lucide('inbox', 24) ?></div>
        <div class="fw-semibold mb-1">No conversations yet</div>
        <p class="small text-muted mb-3">Start a message with any local provider from the directory.</p>
        <a class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1" href="<?= nu_e(nu_url('public/provider_directory.php')) ?>">Browse Providers <?= nu_lucide('arrow-right', 14) ?></a>
      </div>
    </div>
  <?php else: ?>
    <div class="list-group shadow-sm">
      <?php foreach ($threads as $t):
        $initials = strtoupper(mb_substr(trim((string) $t['display_name']), 0, 2));
        $href = nu_url('public/chat.php') . '?user_id=' . (int) $t['id'] . (!empty($t['job_id']) ? '&job_id=' . (int) $t['job_id'] : '');
      ?>
        <a href="<?= nu_e($href) ?>" class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3">
          <span class="avatar"><?= nu_e($initials) ?></span>
          <div class="flex-grow-1 min-w-0">
            <div class="d-flex justify-content-between align-items-baseline gap-2">
              <strong class="text-truncate"><?= nu_e($t['display_name']) ?></strong>
              <small class="text-muted text-nowrap"><?= nu_e(date('M j, g:i A', strtotime($t['last_time']))) ?></small>
            </div>
            <div class="small text-muted text-truncate"><?= nu_e($t['last_message']) ?></div>
          </div>
          <?php if ((int) $t['unread_count'] > 0): ?>
            <span class="badge rounded-pill bg-danger"><?= (int) $t['unread_count'] ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
<?php include_once("../includes/footer.php"); ?>

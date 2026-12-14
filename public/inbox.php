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
<?php
  $isProv = nu_role() === 'provider';
  $ctaHref = $isProv ? nu_url('public/open_jobs.php') : nu_url('public/provider_directory.php');
  $ctaIcon = $isProv ? nu_lucide('briefcase', 14) : nu_lucide('users', 14);
  $ctaText = $isProv ? 'Browse Open Jobs' : 'Find a Provider';
  $emptyCopy = $isProv
    ? 'Messages with clients will appear here once you send an offer or quote on a job.'
    : 'Start a message with any local provider from the directory.';
  $emptyCta = $isProv ? 'Browse Open Jobs' : 'Browse Providers';
?>
<?php nu_workspace_open(nu_workspace_role(), 'inbox'); ?>
  <header class="pd-head">
    <div><h1>Your Inbox</h1><p>Real-time conversations with local clients and vetted service providers.</p></div>
    <a class="btn btn-primary btn-sm" href="<?= nu_e($ctaHref) ?>" data-spa-link><?= $ctaIcon ?> <?= nu_e($ctaText) ?></a>
  </header>

  <form method="get" class="nu-filter-pillbar" style="max-width:520px">
    <div class="nu-filter-pillbar__seg">
      <?= nu_lucide('search', 15) ?>
      <input type="search" name="q" value="<?= nu_e($search) ?>" placeholder="Search conversations…">
    </div>
    <button class="btn btn-primary btn-sm" type="submit" style="padding:9px 18px">Search</button>
  </form>

  <?php if (!$threads): ?>
    <div class="nu-empty-card">
      <div class="nu-empty-box__ic"><?= nu_lucide('inbox', 24) ?></div>
      <div style="font-weight:700">No conversations yet</div>
      <p style="font-size:13px;color:var(--muted);margin:0"><?= nu_e($emptyCopy) ?></p>
      <a class="btn btn-primary btn-sm" style="margin-top:6px" href="<?= nu_e($ctaHref) ?>" data-spa-link><?= nu_e($emptyCta) ?> <?= nu_lucide('arrow-right', 14) ?></a>
    </div>
  <?php else: ?>
    <div class="nu-thread-list">
      <?php foreach ($threads as $t):
        $initials = strtoupper(mb_substr(trim((string) $t['display_name']), 0, 2));
        $href = nu_url('public/chat.php') . '?user_id=' . (int) $t['id'] . (!empty($t['job_id']) ? '&job_id=' . (int) $t['job_id'] : '');
        $hasUnread = (int) $t['unread_count'] > 0;
      ?>
        <a href="<?= nu_e($href) ?>" class="nu-thread-row<?= $hasUnread ? ' nu-thread-row--unread' : '' ?>">
          <span class="nu-dir-card__av" style="width:42px;height:42px"><?= nu_e($initials) ?></span>
          <div style="flex:1;min-width:0">
            <div style="display:flex;justify-content:space-between;align-items:baseline;gap:10px">
              <strong style="font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= nu_e($t['display_name']) ?></strong>
              <span style="font-size:11.5px;color:var(--muted);white-space:nowrap" class="nu-tabnums"><?= nu_e(date('M j, g:i A', strtotime($t['last_time']))) ?></span>
            </div>
            <div style="font-size:12.5px;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:2px"><?= nu_e($t['last_message']) ?></div>
          </div>
          <?php if ($hasUnread): ?>
            <span class="nu-pill nu-pill--danger"><?= (int) $t['unread_count'] ?></span>
          <?php else: ?>
            <span style="color:var(--muted)"><?= nu_lucide('arrow-right', 14) ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?php nu_workspace_close(); ?>
<?php include_once("../includes/footer.php"); ?>

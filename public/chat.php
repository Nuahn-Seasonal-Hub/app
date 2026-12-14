<?php
// public/chat.php — Live database-backed messaging thread with polling & CSRF protection.
require_once("../config/init.php");
require_once("../config/csrf.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

$userId      = (int) $_SESSION['user_id'];
$isStaff     = in_array($_SESSION['role'] ?? '', STAFF_ROLES, true);
$otherUserId = (int) ($_GET['user_id'] ?? $_POST['receiver_id'] ?? 0);
$jobId       = (int) ($_GET['job_id'] ?? $_POST['job_id'] ?? 0);

// Resolve ?thread=support to a designated Nuahn staff support account
if ($otherUserId <= 0 && (($_GET['thread'] ?? '') === 'support')) {
    try {
        $sup = $pdo->prepare("SELECT id FROM users WHERE role IN ('superadmin','manager','admin') AND id <> ? ORDER BY FIELD(role,'manager','admin','superadmin'), id ASC LIMIT 1");
        $sup->execute([$userId]);
        $otherUserId = (int) $sup->fetchColumn();
    } catch (Throwable $e) {
        $otherUserId = 0;
    }
}

/** Check whether $userId is authorized to message $peerId (staff, prior thread, shared job/application, or shared marketplace task/offer). */
$canMessagePeer = function (int $peerId) use ($pdo, $userId, $isStaff): bool {
    if ($peerId <= 0 || $peerId === $userId) return false;
    if ($isStaff) return true;
    // Allow messaging Nuahn staff support
    try {
        $s = $pdo->prepare("SELECT 1 FROM users WHERE id = ? AND role IN ('superadmin','manager','admin') LIMIT 1");
        $s->execute([$peerId]);
        if ($s->fetchColumn()) return true;
    } catch (Throwable $e) {}
    // Allow if a conversation already exists
    try {
        $s = $pdo->prepare("SELECT 1 FROM messages WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?) LIMIT 1");
        $s->execute([$userId, $peerId, $peerId, $userId]);
        if ($s->fetchColumn()) return true;
    } catch (Throwable $e) {}
    // Allow if linked via legacy jobs/applications
    try {
        $s = $pdo->prepare("
            SELECT 1 FROM jobs j
            JOIN applications a ON a.job_id = j.id
            WHERE (j.client_id = ? AND a.provider_id = ?) OR (j.client_id = ? AND a.provider_id = ?)
            LIMIT 1
        ");
        $s->execute([$userId, $peerId, $peerId, $userId]);
        if ($s->fetchColumn()) return true;
    } catch (Throwable $e) {}
    // Allow if linked via marketplace tasks or task_offers
    try {
        $s = $pdo->prepare("
            SELECT 1 FROM tasks t
            LEFT JOIN task_offers o ON o.task_id = t.id
            WHERE (t.client_id = ? AND (t.contractor_id = ? OR o.contractor_id = ?))
               OR (t.client_id = ? AND (t.contractor_id = ? OR o.contractor_id = ?))
            LIMIT 1
        ");
        $s->execute([$userId, $peerId, $peerId, $peerId, $userId, $userId]);
        if ($s->fetchColumn()) return true;
    } catch (Throwable $e) {}
    // Allow contacting an approved vetted contractor
    try {
        $s = $pdo->prepare("SELECT 1 FROM contractor_profiles WHERE user_id = ? AND vetting_status = 'approved' LIMIT 1");
        $s->execute([$peerId]);
        if ($s->fetchColumn()) return true;
    } catch (Throwable $e) {}
    return false;
};

// Handle message POST (supports both JSON AJAX and normal form POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isAjax = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false
        || isset($_SERVER['HTTP_X_REQUESTED_WITH']);
    $input = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false
        ? (json_decode((string) file_get_contents('php://input'), true) ?: [])
        : $_POST;

    $token   = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['_csrf'] ?? ($input['csrf_token'] ?? null));
    $recvId  = (int) ($input['receiver_id'] ?? $otherUserId);
    $jId     = !empty($input['job_id']) ? (int) $input['job_id'] : ($jobId > 0 ? $jobId : null);
    $content = trim((string) ($input['content'] ?? $input['message'] ?? ''));

    if (!csrf_validate($token)) {
        if ($isAjax) {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
            exit;
        }
        flashError('Invalid security token.');
        header("Location: chat.php?user_id=" . $recvId . ($jId ? "&job_id=" . $jId : ""));
        exit;
    }

    if ($recvId > 0 && $recvId !== $userId && $content !== '') {
        if (!$canMessagePeer($recvId)) {
            if ($isAjax) {
                header('Content-Type: application/json');
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'You can only message users you share an active job or booking with.']);
                exit;
            }
            flashError('You can only message users you share an active job or booking with.');
            header("Location: inbox.php");
            exit;
        }
        try {
            $ins = $pdo->prepare("
                INSERT INTO messages (sender_id, receiver_id, content, job_id, message_type, is_read, created_at)
                VALUES (?, ?, ?, ?, 'text', 0, NOW())
            ");
            $ins->execute([$userId, $recvId, $content, $jId]);

            // Create in-app notification for recipient
            try {
                $senderName = $_SESSION['user_name'] ?? 'Someone';
                $nIns = $pdo->prepare("
                    INSERT INTO notifications (user_id, title, message, type, related_job_id, is_read, created_at)
                    VALUES (?, ?, ?, 'message', ?, 0, NOW())
                ");
                $nIns->execute([$recvId, 'New message from ' . $senderName, mb_substr($content, 0, 140), $jId]);
            } catch (Throwable $e) {
            }

            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => true, 'id' => (int) $pdo->lastInsertId()]);
                exit;
            }
        } catch (Throwable $e) {
            if ($isAjax) {
                header('Content-Type: application/json');
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Could not send message.']);
                exit;
            }
            flashError('Could not send message.');
        }
    } elseif ($isAjax) {
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Message cannot be empty.']);
        exit;
    }

    header("Location: chat.php?user_id=" . $recvId . ($jId ? "&job_id=" . $jId : ""));
    exit;
}

if ($otherUserId <= 0 || $otherUserId === $userId) {
    header("Location: inbox.php");
    exit;
}

if (!$canMessagePeer($otherUserId)) {
    flashError('You do not have an active conversation or job relationship with that user.');
    header("Location: inbox.php");
    exit;
}

$otherUser = null;
try {
    $uStmt = $pdo->prepare("
        SELECT id, role, photo,
               COALESCE(NULLIF(TRIM(CONCAT(COALESCE(firstname, ''), ' ', COALESCE(lastname, ''))), ''), NULLIF(TRIM(name), ''), 'Nuahn Member') AS display_name
        FROM users WHERE id = ? LIMIT 1
    ");
    $uStmt->execute([$otherUserId]);
    $otherUser = $uStmt->fetch(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
}

if (!$otherUser) {
    header("Location: inbox.php");
    exit;
}

$jobContext = null;
if ($jobId > 0) {
    try {
        if ($isStaff) {
            $jStmt = $pdo->prepare("SELECT id, title, status FROM jobs WHERE id = ? LIMIT 1");
            $jStmt->execute([$jobId]);
        } else {
            $jStmt = $pdo->prepare("
                SELECT j.id, j.title, j.status
                FROM jobs j
                WHERE j.id = ?
                  AND (
                      j.client_id = ?
                      OR EXISTS (SELECT 1 FROM applications a WHERE a.job_id = j.id AND a.provider_id = ?)
                  )
                LIMIT 1
            ");
            $jStmt->execute([$jobId, $userId, $userId]);
        }
        $jobContext = $jStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
    }
    if (!$jobContext) {
        try {
            require_once __DIR__ . '/../includes/marketplace/bootstrap.php';
            if (function_exists('mk_task_access')) {
                $ta = mk_task_access($jobId);
                if ($ta) {
                    $jobContext = [
                        'id' => (int) $ta[0]['id'],
                        'title' => (string) $ta[0]['title'],
                        'status' => (string) $ta[0]['status'],
                        'is_task' => true,
                    ];
                }
            }
        } catch (Throwable $e) {
        }
    }
}

$initials = strtoupper(mb_substr(trim((string) $otherUser['display_name']), 0, 2));
$csrf     = csrf_token();
include_once("../includes/header.php");
nu_workspace_open(nu_workspace_role(), 'inbox');
?>
  <h1 class="sr-only">Conversation with <?= nu_e($otherUser['display_name']) ?></h1>
  <div class="chat">
    <div class="chat__head">
      <a class="btn btn-soft btn-sm me-2" href="<?= nu_e(nu_url('public/inbox.php')) ?>">&larr; Inbox</a>
      <span class="avatar"><?= nu_e($initials) ?></span>
      <div>
        <div class="team__name"><?= nu_e($otherUser['display_name']) ?></div>
        <div class="team__sub"><?= nu_e(ucfirst((string) $otherUser['role'])) ?></div>
      </div>
      <span class="spacer"></span>
    </div>

    <?php if ($jobContext):
      if (!empty($jobContext['is_task'])) {
          $jobCtxHref = ($jobContext['status'] ?? '') === 'quote_pending'
              ? nu_url('public/quote.php') . '?task=' . (int) $jobContext['id']
              : nu_url('public/track.php') . '?id=' . (int) $jobContext['id'];
      } else {
          $jobCtxHref = nu_role() === 'provider' ? nu_url('public/provider_home.php') : (nu_is_staff() ? nu_url('public/operations.php') : nu_url('public/bookings.php'));
      }
    ?>
      <div class="chat__ctx">
        <?= nu_icon('calendar-event') ?> <?= nu_e($jobContext['title']) ?>
        <a class="btn btn-soft btn-sm" href="<?= nu_e($jobCtxHref) ?>">View</a>
      </div>
    <?php endif; ?>

    <div class="chat__log" id="chatLog" aria-live="polite">
      <div class="nu-chat-skeleton" aria-label="Loading messages">
        <div class="nu-chat-skeleton__row">
          <div class="nu-shimmer" style="width:28px;height:28px;border-radius:999px"></div>
          <div class="nu-shimmer" style="width:190px;height:36px"></div>
        </div>
        <div class="nu-chat-skeleton__row nu-chat-skeleton__row--me">
          <div class="nu-shimmer" style="width:150px;height:36px"></div>
        </div>
        <div class="nu-chat-skeleton__row">
          <div class="nu-shimmer" style="width:28px;height:28px;border-radius:999px"></div>
          <div class="nu-shimmer" style="width:220px;height:36px"></div>
        </div>
      </div>
    </div>

    <div class="quick" id="chatQuick">
      <button type="button">Sounds good</button>
      <button type="button">On my way</button>
      <button type="button">Can we reschedule?</button>
    </div>

    <form class="composer" id="chatForm" method="post" action="chat.php">
      <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
      <input type="hidden" name="receiver_id" value="<?= (int) $otherUserId ?>">
      <?php if ($jobId > 0): ?>
        <input type="hidden" name="job_id" value="<?= (int) $jobId ?>">
      <?php endif; ?>
      <label class="sr-only" for="chatInput">Message</label>
      <input id="chatInput" name="content" placeholder="Write a message…" autocomplete="off" required>
      <button class="btn btn-primary btn-icon" type="submit" aria-label="Send"><?= nu_lucide('send', 16) ?></button>
    </form>
  </div>
<?php nu_workspace_close(); ?>

<script>
(function () {
  var log   = document.getElementById('chatLog');
  var form  = document.getElementById('chatForm');
  var input = document.getElementById('chatInput');
  var quick = document.getElementById('chatQuick');
  var otherId = <?= (int) $otherUserId ?>;
  var jobId   = <?= (int) $jobId ?>;
  var csrf    = <?= json_encode($csrf) ?>;
  var lastSig = '';

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  var pollId = null;
  function loadMessages() {
    if (!log || !document.body.contains(log)) {
      if (pollId) { clearInterval(pollId); pollId = null; }
      return;
    }
    var url = 'fetch_messages.php?user_id=' + otherId + (jobId > 0 ? '&job_id=' + jobId : '');
    fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (rows) {
        if (!Array.isArray(rows)) return;
        var sig = rows.length + ':' + (rows.length ? (rows[rows.length - 1].id || '') : '');
        if (sig === lastSig) return;
        lastSig = sig;
        if (!rows.length) {
          log.innerHTML = '<p class="text-muted small text-center my-4">No messages yet. Say hello!</p>';
          return;
        }
        log.innerHTML = rows.map(function (m) {
          return '<div class="bub' + (m.me ? ' bub--me' : '') + '">' +
            esc(m.content) +
            '<span class="bub__time">' + esc(m.time) + '</span>' +
          '</div>';
        }).join('');
        log.scrollTop = log.scrollHeight;
      })
      .catch(function () {});
  }

  function sendText(text) {
    if (!text) return;
    fetch('chat.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': csrf
      },
      body: JSON.stringify({
        receiver_id: otherId,
        job_id: jobId || null,
        content: text,
        _csrf: csrf
      })
    })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res && res.success) {
        input.value = '';
        lastSig = '';
        loadMessages();
      }
    });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    sendText(input.value.trim());
  });

  if (quick) {
    quick.addEventListener('click', function (e) {
      var btn = e.target.closest('button');
      if (btn) sendText(btn.textContent.trim());
    });
  }

  loadMessages();
  pollId = setInterval(loadMessages, 5000);
})();
</script>
<?php include_once("../includes/footer.php"); ?>

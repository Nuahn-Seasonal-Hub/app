<?php
// public/chat.php — Live database-backed messaging thread with polling & CSRF protection.
require_once("../config/init.php");
require_once("../config/csrf.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

$userId      = (int) $_SESSION['user_id'];
$otherUserId = (int) ($_GET['user_id'] ?? $_POST['receiver_id'] ?? 0);
$jobId       = (int) ($_GET['job_id'] ?? $_POST['job_id'] ?? 0);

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
        $_SESSION['flash_error'] = 'Invalid security token.';
        header("Location: chat.php?user_id=" . $recvId . ($jId ? "&job_id=" . $jId : ""));
        exit;
    }

    if ($recvId > 0 && $recvId !== $userId && $content !== '') {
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
            $_SESSION['flash_error'] = 'Could not send message.';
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

$otherUser = null;
try {
    $uStmt = $pdo->prepare("
        SELECT id, role, photo, email,
               COALESCE(NULLIF(TRIM(CONCAT(COALESCE(firstname, ''), ' ', COALESCE(lastname, ''))), ''), name, email) AS display_name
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
        $jStmt = $pdo->prepare("SELECT id, title, status FROM jobs WHERE id = ? LIMIT 1");
        $jStmt->execute([$jobId]);
        $jobContext = $jStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
    }
}

$initials = strtoupper(mb_substr(trim((string) $otherUser['display_name']), 0, 2));
$csrf     = csrf_token();
include_once("../includes/header.php");
nu_workspace_open(nu_workspace_role(), 'inbox');
?>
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

    <?php if ($jobContext): ?>
      <div class="chat__ctx">
        <?= nu_icon('calendar-event') ?> <?= nu_e($jobContext['title']) ?>
        <a class="btn btn-soft btn-sm" href="<?= nu_e(nu_url('public/bookings.php')) ?>">View</a>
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
  var lastCount = -1;

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
  }

  function loadMessages() {
    var url = 'fetch_messages.php?user_id=' + otherId + (jobId > 0 ? '&job_id=' + jobId : '');
    fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (rows) {
        if (!Array.isArray(rows)) return;
        if (rows.length === lastCount) return;
        lastCount = rows.length;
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
        lastCount = -1;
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
  setInterval(loadMessages, 5000);
})();
</script>
<?php include_once("../includes/footer.php"); ?>

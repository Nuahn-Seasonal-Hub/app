<?php
// public/schedule.php — Interactive Schedule & Event Manager (FullCalendar + weather risk).
// Complements public/calendar.php (Live Weather & Service Calendar).
require_once("../config/init.php");
require_once("../config/csrf.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

$userId  = (int) $_SESSION['user_id'];
$role    = $_SESSION['role'] ?? 'client';
$isStaff = in_array($role, ['superadmin', 'manager', 'admin'], true);

$selectedJob = null;
if (!empty($_GET['job_id'])) {
    try {
        if ($isStaff) {
            $stmt = $pdo->prepare("SELECT id, title, location_address, city FROM jobs WHERE id = ? LIMIT 1");
            $stmt->execute([(int) $_GET['job_id']]);
        } else {
            // Enforce ownership or approved provider assignment to prevent cross-user address IDOR
            $stmt = $pdo->prepare("
                SELECT j.id, j.title, j.location_address, j.city
                FROM jobs j
                WHERE j.id = ?
                  AND (
                      j.client_id = ?
                      OR EXISTS (
                          SELECT 1 FROM applications a
                          WHERE a.job_id = j.id AND a.provider_id = ? AND a.status IN ('approved', 'accepted')
                      )
                  )
                LIMIT 1
            ");
            $stmt->execute([(int) $_GET['job_id'], $userId, $userId]);
        }
        $selectedJob = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
    }
}

$events = [];
try {
    if ($isStaff) {
        $stmt = $pdo->query("SELECT * FROM schedule_events ORDER BY start_datetime ASC LIMIT 200");
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM schedule_events WHERE user_id = ? ORDER BY start_datetime ASC LIMIT 200");
        $stmt->execute([$userId]);
        $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $events = [];
}

$csrf = csrf_token();
$GLOBALS['nuPreload'] = '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.css" crossorigin="anonymous">';
include_once("../includes/header.php");
?>
<?php nu_workspace_open(nu_workspace_role(), 'calendar'); ?>
  <header class="pd-head">
    <div><h1>Schedule Manager</h1><p>Create, drag-to-reschedule, and track appointments with automatic weather-risk checks.</p></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn btn-soft btn-sm" href="<?= nu_e(nu_url('public/calendar.php')) ?>"><?= nu_lucide('cloud-sun', 14) ?> Weather Calendar</a>
      <a class="btn btn-primary btn-sm" href="<?= nu_e(nu_url('public/weather_map.php')) ?>"><?= nu_lucide('map', 14) ?> Weather Map</a>
    </div>
  </header>

  <div class="nu-split-aside">
    <div style="display:flex;flex-direction:column;gap:16px">
      <div class="nu-bento">
        <div class="nu-bento__head">
          <h2 class="nu-bento__title"><?= nu_lucide('plus', 16) ?> New Schedule Event</h2>
        </div>
        <form method="post" action="save_event.php" style="display:flex;flex-direction:column;gap:12px">
          <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
          <?php if ($selectedJob): ?>
            <input type="hidden" name="job_id" value="<?= (int) $selectedJob['id'] ?>">
          <?php endif; ?>
          <label class="field">
            <span class="label">Title</span>
            <input type="text" name="title" class="input" required value="<?= nu_e($selectedJob['title'] ?? '') ?>" placeholder="e.g. Snow clearing visit">
          </label>
          <label class="field">
            <span class="label">Event Type</span>
            <select name="event_type" class="input">
              <option value="appointment">Appointment</option>
              <option value="job">Job</option>
              <option value="availability">Availability</option>
              <option value="personal">Personal</option>
            </select>
          </label>
          <div class="nu-grid-2">
            <label class="field">
              <span class="label">Start</span>
              <input type="datetime-local" name="start_datetime" class="input" required>
            </label>
            <label class="field">
              <span class="label">End (optional)</span>
              <input type="datetime-local" name="end_datetime" class="input">
            </label>
          </div>
          <div class="nu-grid-2">
            <label class="field">
              <span class="label">Location</span>
              <input type="text" name="location" class="input" value="<?= nu_e($selectedJob['location_address'] ?? '') ?>" placeholder="Address or area">
            </label>
            <label class="field">
              <span class="label">City</span>
              <input type="text" name="city" class="input" value="<?= nu_e($selectedJob['city'] ?? '') ?>" placeholder="e.g. Edmonton">
            </label>
          </div>
          <label class="field">
            <span class="label">Notes</span>
            <textarea name="description" class="input" rows="2"></textarea>
          </label>
          <button type="submit" class="btn btn-primary btn-block">Save Event <?= nu_lucide('arrow-right', 14) ?></button>
        </form>
      </div>

      <div class="nu-bento">
        <div class="nu-bento__head">
          <h2 class="nu-bento__title"><?= nu_lucide('calendar', 16) ?> Upcoming Events</h2>
          <span class="nu-pill nu-pill--muted"><?= count($events) ?></span>
        </div>
        <?php if (!$events): ?>
          <p style="color:var(--muted);font-size:13px;margin:0">No scheduled events yet.</p>
        <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:8px">
            <?php foreach (array_slice($events, 0, 10) as $ev):
              $rCls = ($ev['weather_risk'] === 'high' || $ev['weather_risk'] === 'severe') ? 'nu-pill--danger' : ($ev['weather_risk'] === 'moderate' ? 'nu-pill--warn' : 'nu-pill--muted');
            ?>
              <div style="padding:12px 14px;border-radius:18px;background:var(--surface-2);display:flex;justify-content:space-between;align-items:flex-start;gap:10px">
                <div style="min-width:0">
                  <div style="font-size:13.5px;font-weight:700"><?= nu_e($ev['title']) ?></div>
                  <div style="font-size:11.5px;color:var(--muted);margin-top:2px" class="nu-tabnums">
                    <?= nu_e(date('M j, Y g:i A', strtotime($ev['start_datetime']))) ?>
                    <?php if (!empty($ev['city'])): ?> · <?= nu_e($ev['city']) ?><?php endif; ?>
                  </div>
                  <div style="margin-top:6px"><span class="nu-pill <?= $rCls ?>">Risk: <?= nu_e($ev['weather_risk'] ?? 'low') ?></span></div>
                </div>
                <button type="button" class="btn btn-danger-soft btn-sm" onclick="deleteScheduleEvent(<?= (int) $ev['id'] ?>)" aria-label="Delete"><?= nu_lucide('trash-2', 13) ?></button>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="nu-bento" style="padding:20px">
      <div id="nuScheduleCalendar"></div>
    </div>
  </div>
<?php nu_workspace_close(); ?>

<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js" defer crossorigin="anonymous"></script>
<script>
const NU_SCHED_CSRF = <?= json_encode($csrf, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

function saveEventDrag(info) {
  fetch('update_event.php', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-Token': NU_SCHED_CSRF
    },
    body: JSON.stringify({
      id: info.event.id,
      title: info.event.title,
      start: info.event.start ? info.event.start.toISOString() : '',
      end: info.event.end ? info.event.end.toISOString() : '',
      _csrf: NU_SCHED_CSRF
    })
  })
  .then(r => r.json())
  .then(data => {
    if (!data.success) {
      info.revert();
      alert(data.message || 'Unable to update event.');
    }
  })
  .catch(() => {
    info.revert();
    alert('Unable to save changes.');
  });
}

function deleteScheduleEvent(eventId) {
  if (!confirm('Delete this event?')) return;
  fetch('delete_event.php', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      'X-Requested-With': 'XMLHttpRequest',
      'X-CSRF-Token': NU_SCHED_CSRF
    },
    body: JSON.stringify({ event_id: eventId, _csrf: NU_SCHED_CSRF })
  })
  .then(r => r.json())
  .then(data => {
    if (data.success) location.reload();
    else alert(data.message || 'Unable to delete event.');
  })
  .catch(() => alert('Request failed.'));
}

document.addEventListener('DOMContentLoaded', function () {
  var el = document.getElementById('nuScheduleCalendar');
  if (!el || typeof FullCalendar === 'undefined') return;
  var calendar = new FullCalendar.Calendar(el, {
    initialView: 'dayGridMonth',
    headerToolbar: {
      left: 'prev,next today',
      center: 'title',
      right: 'dayGridMonth,timeGridWeek,listWeek'
    },
    editable: true,
    events: 'get_events.php',
    eventDrop: saveEventDrag,
    eventResize: saveEventDrag,
    eventClick: function (info) {
      var e = info.event.extendedProps || {};
      alert(
        'Title: ' + info.event.title +
        '\nLocation: ' + (e.location || '-') +
        '\nWeather Risk: ' + (e.weather_risk || 'low') +
        '\nStatus: ' + (e.status || 'scheduled')
      );
    }
  });
  calendar.render();
});
</script>
<?php include_once("../includes/footer.php"); ?>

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
        $stmt = $pdo->prepare("SELECT id, title, location_address, city FROM jobs WHERE id = ? LIMIT 1");
        $stmt->execute([(int) $_GET['job_id']]);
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
include_once("../includes/header.php");
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.css">
<main class="screen">
  <div class="screen__head">
    <div>
      <h1>Schedule Manager</h1>
      <p>Create, drag-to-reschedule, and track appointments with automatic weather-risk checks.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn btn-outline-secondary btn-sm" href="<?= nu_e(nu_url('public/calendar.php')) ?>">Live Weather Calendar</a>
      <a class="btn btn-outline-secondary btn-sm" href="<?= nu_e(nu_url('public/weather_map.php')) ?>">Weather Map</a>
    </div>
  </div>

  <?php if (!empty($_SESSION['flash_success'])): ?>
    <div class="alert alert-success"><?= nu_e($_SESSION['flash_success']); unset($_SESSION['flash_success']); ?></div>
  <?php endif; ?>
  <?php if (!empty($_SESSION['flash_error'])): ?>
    <div class="alert alert-danger"><?= nu_e($_SESSION['flash_error']); unset($_SESSION['flash_error']); ?></div>
  <?php endif; ?>

  <div class="row g-4">
    <div class="col-lg-4">
      <div class="card shadow-sm">
        <div class="card-body">
          <h2 class="h5 mb-3">New Schedule Event</h2>
          <form method="post" action="save_event.php">
            <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
            <?php if ($selectedJob): ?>
              <input type="hidden" name="job_id" value="<?= (int) $selectedJob['id'] ?>">
            <?php endif; ?>
            <div class="mb-3">
              <label class="form-label">Title</label>
              <input type="text" name="title" class="form-control" required
                     value="<?= nu_e($selectedJob['title'] ?? '') ?>" placeholder="e.g. Snow clearing visit">
            </div>
            <div class="mb-3">
              <label class="form-label">Event Type</label>
              <select name="event_type" class="form-select">
                <option value="appointment">Appointment</option>
                <option value="job">Job</option>
                <option value="availability">Availability</option>
                <option value="personal">Personal</option>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label">Start</label>
              <input type="datetime-local" name="start_datetime" class="form-control" required>
            </div>
            <div class="mb-3">
              <label class="form-label">End (optional)</label>
              <input type="datetime-local" name="end_datetime" class="form-control">
            </div>
            <div class="mb-3">
              <label class="form-label">Location</label>
              <input type="text" name="location" class="form-control"
                     value="<?= nu_e($selectedJob['location_address'] ?? '') ?>" placeholder="Address or area">
            </div>
            <div class="mb-3">
              <label class="form-label">City</label>
              <input type="text" name="city" class="form-control"
                     value="<?= nu_e($selectedJob['city'] ?? '') ?>" placeholder="e.g. Edmonton">
            </div>
            <div class="mb-3">
              <label class="form-label">Notes</label>
              <textarea name="description" class="form-control" rows="2"></textarea>
            </div>
            <button type="submit" class="btn btn-primary w-100">Save Event</button>
          </form>
        </div>
      </div>

      <div class="card shadow-sm mt-4">
        <div class="card-body">
          <h2 class="h6 mb-3">Upcoming Events (<?= count($events) ?>)</h2>
          <?php if (!$events): ?>
            <p class="text-muted small mb-0">No scheduled events yet.</p>
          <?php else: ?>
            <ul class="list-group list-group-flush">
              <?php foreach (array_slice($events, 0, 10) as $ev): ?>
                <li class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                  <div>
                    <div class="fw-semibold"><?= nu_e($ev['title']) ?></div>
                    <div class="small text-muted">
                      <?= nu_e(date('M j, Y g:i A', strtotime($ev['start_datetime']))) ?>
                      <?php if (!empty($ev['city'])): ?> · <?= nu_e($ev['city']) ?><?php endif; ?>
                    </div>
                    <span class="badge bg-<?= ($ev['weather_risk'] === 'high' || $ev['weather_risk'] === 'severe') ? 'danger' : ($ev['weather_risk'] === 'moderate' ? 'warning text-dark' : 'secondary') ?>">
                      Risk: <?= nu_e($ev['weather_risk'] ?? 'low') ?>
                    </span>
                  </div>
                  <button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteScheduleEvent(<?= (int) $ev['id'] ?>)">Delete</button>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="col-lg-8">
      <div class="card shadow-sm">
        <div class="card-body">
          <div id="nuScheduleCalendar"></div>
        </div>
      </div>
    </div>
  </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js"></script>
<script>
const NU_SCHED_CSRF = <?= json_encode($csrf) ?>;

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

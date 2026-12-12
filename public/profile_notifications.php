<?php
// Launch gate: public domain shows only the Coming Soon page until launch (includes/gate.php).
require_once __DIR__ . '/../includes/gate.php';
require_once "../config/init.php";
if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/login.php"));
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$prefs = ['email_pref' => 1, 'sms_pref' => 0, 'inapp_pref' => 1];
try {
    $stmt = $pdo->prepare("SELECT * FROM notification_preferences WHERE user_id=?");
    $stmt->execute([$user_id]);
    $row = $stmt->fetch();
    if ($row) $prefs = $row;
} catch (Throwable $e) {
}

include "../includes/header.php";
?>

<?php nu_workspace_open(nu_workspace_role(), 'profile'); ?>
  <header class="pd-head">
    <div><h1>Notification Settings</h1><p>Choose how Nuahn alerts you about offers, bookings, and weather updates.</p></div>
    <a class="btn btn-soft btn-sm" href="profile.php" data-spa-link><?= nu_lucide('chevron-left', 14) ?> Profile Settings</a>
  </header>

  <div class="nu-bento">
    <form action="../actions/update_notifications.php" method="POST" style="display:flex;flex-direction:column;gap:12px">
      <?= nu_csrf_field(false) ?>
      <label class="nu-thread-row" style="cursor:pointer;justify-content:space-between">
        <div>
          <strong style="display:block;font-size:14px">Email Notifications</strong>
          <span style="font-size:12.5px;color:var(--muted)">Receipts, booking confirmations, and seasonal reminders.</span>
        </div>
        <input type="checkbox" name="email_pref" id="email_pref" style="width:20px;height:20px;accent-color:var(--accent)"<?= !empty($prefs['email_pref']) ? ' checked' : '' ?>>
      </label>

      <label class="nu-thread-row" style="cursor:pointer;justify-content:space-between">
        <div>
          <strong style="display:block;font-size:14px">SMS Notifications</strong>
          <span style="font-size:12.5px;color:var(--muted)">Instant contractor arrival &amp; roadside dispatch texts.</span>
        </div>
        <input type="checkbox" name="sms_pref" id="sms_pref" style="width:20px;height:20px;accent-color:var(--accent)"<?= !empty($prefs['sms_pref']) ? ' checked' : '' ?>>
      </label>

      <label class="nu-thread-row" style="cursor:pointer;justify-content:space-between">
        <div>
          <strong style="display:block;font-size:14px">In-App Notifications</strong>
          <span style="font-size:12.5px;color:var(--muted)">Live badge alerts in your top bar and notification center.</span>
        </div>
        <input type="checkbox" name="inapp_pref" id="inapp_pref" style="width:20px;height:20px;accent-color:var(--accent)"<?= !empty($prefs['inapp_pref']) ? ' checked' : '' ?>>
      </label>

      <button type="submit" class="btn btn-primary btn-lg btn-block" style="margin-top:8px">Save Preferences <?= nu_lucide('check', 15) ?></button>
    </form>
  </div>
<?php nu_workspace_close(); ?>

<?php include "../includes/footer.php"; ?>

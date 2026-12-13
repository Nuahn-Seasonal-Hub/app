<?php
require_once "../../config/init.php";
// Staff only: superadmin, manager (and legacy admin).
requireLogin(STAFF_ROLES);

include "../../includes/header.php";
nu_workspace_open('admin', 'broadcasts');
?>
  <header class="pd-head">
    <div><h1>Admin Notification Control Panel</h1><p>Send a notice to everyone or to one group of users.</p></div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn btn-soft btn-sm" href="notifications_history.php" data-spa-link><?= nu_icon('clock') ?> History</a>
      <a class="btn btn-primary btn-sm" href="notifications_analytics.php"><?= nu_icon('bar-chart-line') ?> Analytics</a>
    </div>
  </header>
  <div class="card card-pad" data-reveal>
    <form action="../../actions/send_notification.php" method="POST">
      <?= nu_csrf_field() ?>
      <div class="form-grid">
        <label class="field span-2" for="subject"><span class="label">Subject</span>
          <input type="text" class="input" id="subject" name="subject" required></label>
        <label class="field span-2" for="message"><span class="label">Message</span>
          <textarea class="input" id="message" name="message" rows="4" required></textarea></label>
        <label class="field span-2"><span class="label">Recipients</span>
          <select class="input" name="recipient_group" required>
            <option value="all">All Users</option>
            <option value="manager">Managers</option>
            <option value="provider">Providers</option>
            <option value="client">Clients</option>
          </select></label>
        <label class="form-check span-2" for="override">
          <input class="form-check-input" type="checkbox" name="override" id="override">
          <span>Override user preferences (critical alert)</span>
        </label>
      </div>
      <button type="submit" class="btn btn-danger mt-6"><?= nu_icon('send') ?> Send Notification</button>
    </form>
  </div>
<?php nu_workspace_close(); ?>

<?php include "../../includes/footer.php"; ?>

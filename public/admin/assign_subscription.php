<?php
require_once "../../config/init.php";
// Staff only: superadmin, manager (and legacy admin).
requireLogin(STAFF_ROLES);

// Fetch users
$users = $pdo->query("SELECT id, name, email FROM users ORDER BY name")->fetchAll();

// Fetch plans
$plans = $pdo->query("SELECT id, name, price, duration FROM plans ORDER BY name")->fetchAll();

include "../../includes/header.php";
nu_workspace_open('admin', 'subscriptions');
?>
  <header class="pd-head">
    <div><h1>Assign Subscription</h1><p>The subscription starts today and runs for the plan duration.</p></div>
    <a class="btn btn-soft btn-sm" href="subscriptions.php" data-spa-link><?= nu_lucide('chevron-left', 14) ?> Back to Subscriptions</a>
  </header>
<?php if (empty($plans)): ?>
  <?php nu_empty('award', 'Create a plan first.', 'There are no plans to assign yet.', '<a class="btn btn-primary" href="create_plan.php">' . nu_icon('plus-lg') . ' Create plan</a>'); ?>
<?php else: ?>
  <div class="card card-pad" style="max-width:640px" data-reveal>
    <form action="../../actions/assign_subscription.php" method="POST">
      <?= nu_csrf_field() ?>
      <div class="form-grid">
        <label class="field span-2" for="user_id"><span class="label">Select User</span>
          <select class="input" id="user_id" name="user_id" required>
            <?php foreach ($users as $user): ?>
              <option value="<?= (int) $user['id'] ?>"><?= nu_e($user['name'] . " (" . $user['email'] . ")") ?></option>
            <?php endforeach; ?>
          </select></label>
        <label class="field span-2" for="plan_id"><span class="label">Select Plan</span>
          <select class="input" id="plan_id" name="plan_id" required>
            <?php foreach ($plans as $plan): ?>
              <option value="<?= (int) $plan['id'] ?>"><?= nu_e($plan['name'] . " - $" . $plan['price'] . " / " . $plan['duration'] . " days") ?></option>
            <?php endforeach; ?>
          </select></label>
      </div>
      <div class="row-flex mt-6">
        <button type="submit" class="btn btn-primary"><?= nu_icon('check2') ?> Assign Subscription</button>
        <a class="btn btn-ghost" href="subscriptions.php">Cancel</a>
      </div>
    </form>
  </div>
<?php endif; ?>
<?php nu_workspace_close(); ?>

<?php include "../../includes/footer.php"; ?>

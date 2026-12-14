<?php
require_once "../../config/init.php";
// Staff only: superadmin, manager (and legacy admin).
requireLogin(STAFF_ROLES);

include "../../includes/header.php";
nu_workspace_open('admin', 'subscriptions');
?>
  <header class="pd-head">
    <div><h1>Create Subscription Plan</h1><p>Name the plan, set a price and how long it lasts.</p></div>
    <a class="btn btn-soft btn-sm" href="subscriptions.php" data-spa-link><?= nu_lucide('chevron-left', 14) ?> Back to Subscriptions</a>
  </header>
  <div class="card card-pad" style="max-width:640px" data-reveal>
    <form action="../../actions/create_plan.php" method="POST">
      <?= nu_csrf_field() ?>
      <div class="form-grid">
        <label class="field span-2" for="name"><span class="label">Plan Name</span>
          <input type="text" class="input" id="name" name="name" maxlength="50" placeholder="e.g. Seasonal Pro" required></label>
        <label class="field" for="price"><span class="label">Price (CAD)</span>
          <input type="number" step="0.01" min="0" class="input" id="price" name="price" required></label>
        <label class="field" for="duration"><span class="label">Duration (days)</span>
          <input type="number" min="1" class="input" id="duration" name="duration" required></label>
      </div>
      <div class="row-flex mt-6">
        <button type="submit" class="btn btn-primary"><?= nu_icon('plus-lg') ?> Create Plan</button>
        <a class="btn btn-ghost" href="subscriptions.php">Cancel</a>
      </div>
    </form>
  </div>
<?php nu_workspace_close(); ?>

<?php include "../../includes/footer.php"; ?>

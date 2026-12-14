<?php
require_once "../../config/init.php";
// Staff only: superadmin, manager (and legacy admin).
requireLogin(STAFF_ROLES);

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM plans WHERE id = ?");
$stmt->execute([$id]);
$plan = $stmt->fetch();

if (!$plan) {
    flashError("That plan doesn't exist.", 'toast');
    header("Location: subscriptions.php");
    exit;
}

include "../../includes/header.php";
nu_workspace_open('admin', 'subscriptions');
?>
  <header class="pd-head">
    <div><h1>Edit Subscription Plan</h1><p>Changes apply to subscriptions linked to this plan.</p></div>
    <a class="btn btn-soft btn-sm" href="subscriptions.php" data-spa-link><?= nu_lucide('chevron-left', 14) ?> Back to Subscriptions</a>
  </header>
  <div class="card card-pad" style="max-width:640px" data-reveal>
    <form action="../../actions/edit_plan.php" method="POST">
      <?= nu_csrf_field() ?>
      <input type="hidden" name="id" value="<?= (int) $plan['id'] ?>">
      <div class="form-grid">
        <label class="field span-2" for="name"><span class="label">Plan Name</span>
          <input type="text" class="input" id="name" name="name" maxlength="50" value="<?= nu_e($plan['name']) ?>" required></label>
        <label class="field" for="price"><span class="label">Price (CAD)</span>
          <input type="number" step="0.01" min="0" class="input" id="price" name="price" value="<?= nu_e($plan['price']) ?>" required></label>
        <label class="field" for="duration"><span class="label">Duration (days)</span>
          <input type="number" min="1" class="input" id="duration" name="duration" value="<?= (int) $plan['duration'] ?>" required></label>
      </div>
      <div class="row-flex mt-6">
        <button type="submit" class="btn btn-primary"><?= nu_icon('check2') ?> Update Plan</button>
        <a class="btn btn-ghost" href="subscriptions.php">Cancel</a>
      </div>
    </form>
  </div>
<?php nu_workspace_close(); ?>

<?php include "../../includes/footer.php"; ?>

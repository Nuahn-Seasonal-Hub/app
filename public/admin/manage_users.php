<?php
require_once "../../config/init.php";
require_once "../../config/csrf.php";
// Staff only: superadmin, manager (and legacy admin).
requireLogin(STAFF_ROLES);

// Handle Suspend / Reactivate POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'], $_POST['target_id'])) {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flashError('Invalid security token.');
        header('Location: manage_users.php');
        exit;
    }
    $targetId = (int) $_POST['target_id'];
    $newStatus = $_POST['toggle_status'] === 'suspended' ? 'suspended' : 'active';
    if ($targetId <= 0 || $targetId === (int) $_SESSION['user_id']) {
        flashError('You cannot change your own account status.');
    } else {
        $tSt = $pdo->prepare('SELECT id, role, status FROM users WHERE id = ? LIMIT 1');
        $tSt->execute([$targetId]);
        $target = $tSt->fetch(PDO::FETCH_ASSOC);
        if (!$target) {
            flashError('User not found.');
        } elseif ($target['role'] === 'superadmin' && !isRole('superadmin')) {
            flashError('Only a superadmin can suspend or reactivate another superadmin.');
        } else {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $targetId]);
                if ($newStatus === 'suspended') {
                    try { $pdo->prepare('UPDATE contractor_profiles SET is_online = 0 WHERE user_id = ?')->execute([$targetId]); } catch (Throwable $e) {}
                    try { $pdo->prepare("UPDATE task_offers SET status = 'withdrawn' WHERE contractor_id = ? AND status = 'sent'")->execute([$targetId]); } catch (Throwable $e) {}
                    try { $pdo->prepare("UPDATE quotes SET status = 'superseded' WHERE contractor_id = ? AND kind = 'initial' AND status IN ('sent','question')")->execute([$targetId]); } catch (Throwable $e) {}
                }
                try {
                    $pdo->prepare("INSERT INTO audit_logs (admin_id, action, target_user_id, created_at, performed_by, role) VALUES (?, ?, ?, NOW(), ?, ?)")
                        ->execute([(int) $_SESSION['user_id'], 'User status set to ' . $newStatus, $targetId, (int) $_SESSION['user_id'], (string) ($_SESSION['role'] ?? 'staff')]);
                } catch (Throwable $e) {}
                $pdo->commit();
                flashSuccess('Account ' . ($newStatus === 'suspended' ? 'suspended' : 'reactivated') . '.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                flashError('Could not update user status.');
            }
        }
    }
    header('Location: manage_users.php');
    exit;
}

$csrf = csrf_token();
// Fetch all users
$stmt = $pdo->query("SELECT id, name, email, role, status, created_at FROM users ORDER BY created_at DESC");
$users = $stmt->fetchAll();

$byRole = array_count_values(array_column($users, 'role'));

include "../../includes/header.php";
nu_workspace_open('admin', 'users');
?>
  <header class="pd-head">
    <div><h1>Manage users</h1><p>Everyone on Nuahn Seasonal Hub, newest first.</p></div>
    <?php if (isRole('superadmin')): ?><a class="btn btn-primary btn-sm" href="manage_admins.php" data-spa-link><?= nu_icon('shield-check') ?> Manage staff</a><?php endif; ?>
  </header>
  <div class="grid grid-stats">
    <div class="stat" data-reveal style="--i:0"><span class="stat__icon stat__icon--navy"><?= nu_icon('people-fill') ?></span><div><div class="stat__label">All users</div><div class="stat__value"><?= count($users) ?></div></div></div>
    <div class="stat" data-reveal style="--i:1"><span class="stat__icon"><?= nu_icon('briefcase') ?></span><div><div class="stat__label">Clients</div><div class="stat__value"><?= (int) ($byRole['client'] ?? 0) ?></div></div></div>
    <div class="stat" data-reveal style="--i:2"><span class="stat__icon stat__icon--success"><?= nu_icon('person-badge') ?></span><div><div class="stat__label">Providers</div><div class="stat__value"><?= (int) ($byRole['provider'] ?? 0) ?></div></div></div>
    <div class="stat" data-reveal style="--i:3"><span class="stat__icon stat__icon--warning"><?= nu_icon('shield-check') ?></span><div><div class="stat__label">Staff</div><div class="stat__value"><?= (int) (($byRole['superadmin'] ?? 0) + ($byRole['manager'] ?? 0)) ?></div></div></div>
  </div>

  <!-- Search bar -->
  <div class="searchbar mt-6" data-reveal>
    <span class="input-icon"><?= nu_icon('search') ?><input type="search" id="searchInput" class="input" placeholder="Search by name or email..." aria-label="Search users"></span>
  </div>

  <!-- Users table -->
  <div class="table-wrap mt-4" data-reveal>
    <table class="table table--stack" id="usersTable">
      <thead>
        <tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col">Joined</th><th scope="col" style="text-align:right">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($users as $user):
          $uSuspended = (($user['status'] ?? 'active') === 'suspended');
          $canToggle = ((int) $user['id'] !== (int) $_SESSION['user_id']) && ($user['role'] !== 'superadmin' || isRole('superadmin'));
        ?>
          <tr>
            <td data-label="Name"><span class="row-flex" style="gap:10px;flex-wrap:nowrap"><span class="list-row__icon" style="width:34px;height:34px;border-radius:11px;font-size:.8rem"><?= nu_e(nu_initials($user['name'])) ?></span><strong><?= htmlspecialchars($user['name']) ?></strong></span></td>
            <td data-label="Email"><?= htmlspecialchars($user['email']) ?></td>
            <td data-label="Role"><span class="chip chip--navy chip--plain"><?= htmlspecialchars($user['role']) ?></span></td>
            <td data-label="Status"><?= nu_status_chip($user['status']) ?></td>
            <td class="muted" data-label="Joined"><?= nu_e(nu_date($user['created_at'])) ?></td>
            <td style="text-align:right" data-label="Actions">
              <?php if ($canToggle): ?>
                <form method="POST" action="manage_users.php" class="inline-form">
                  <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
                  <input type="hidden" name="target_id" value="<?= (int) $user['id'] ?>">
                  <input type="hidden" name="toggle_status" value="<?= $uSuspended ? 'active' : 'suspended' ?>">
                  <button type="submit" class="btn <?= $uSuspended ? 'btn-success-soft' : 'btn-danger-soft' ?> btn-sm"><?= $uSuspended ? 'Reactivate' : 'Suspend' ?></button>
                </form>
              <?php else: ?>
                <span class="muted" style="font-size:12px">—</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="muted mt-4" id="noMatch" hidden>No users match that search.</p>
<?php nu_workspace_close(); ?>

<!-- Client-side search -->
<script>
  (function () {
    var searchInput = document.getElementById('searchInput');
    var tableRows = document.querySelectorAll('#usersTable tbody tr');
    var none = document.getElementById('noMatch');
    searchInput.addEventListener('input', function () {
      var query = this.value.toLowerCase(), shown = 0;
      tableRows.forEach(function (row) {
        var name = row.cells[0].textContent.toLowerCase();
        var email = row.cells[1].textContent.toLowerCase();
        var hit = name.includes(query) || email.includes(query);
        row.style.display = hit ? '' : 'none';
        if (hit) shown++;
      });
      none.hidden = shown > 0;
    });
  })();
</script>

<?php include "../../includes/footer.php"; ?>

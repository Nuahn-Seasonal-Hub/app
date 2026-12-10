<?php
// public/provider_directory.php — Searchable & filterable directory of vetted service providers.
require_once("../config/init.php");

if (!isset($_SESSION['user_id'])) {
    header("Location: " . nu_url("public/auth.php"));
    exit;
}

$search     = trim((string) ($_GET['search'] ?? ''));
$location   = trim((string) ($_GET['location'] ?? $_GET['city'] ?? ''));
$profession = trim((string) ($_GET['profession'] ?? ''));

$providers = [];
try {
    $sql = "
        SELECT
            u.id,
            COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))), ''), u.name, 'Provider') AS display_name,
            u.photo,
            COALESCE(NULLIF(u.location, ''), u.address, '') AS location_label,
            u.profession,
            u.professional_bio,
            u.years_experience,
            u.verification_status,
            u.identity_verified,
            COALESCE(AVG(pr.rating), 0) AS avg_rating,
            COUNT(pr.id) AS review_count
        FROM users u
        LEFT JOIN provider_reviews pr ON pr.provider_id = u.id
        WHERE u.role = 'provider'
    ";
    $params = [];

    if ($search !== '') {
        $sql .= " AND (u.firstname LIKE ? OR u.lastname LIKE ? OR u.name LIKE ? OR u.profession LIKE ? OR u.professional_bio LIKE ?)";
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if ($location !== '') {
        $sql .= " AND (u.location LIKE ? OR u.address LIKE ?)";
        $locLike = '%' . $location . '%';
        array_push($params, $locLike, $locLike);
    }
    if ($profession !== '') {
        $sql .= " AND u.profession LIKE ?";
        $params[] = '%' . $profession . '%';
    }

    $sql .= " GROUP BY u.id ORDER BY avg_rating DESC, review_count DESC, u.id DESC LIMIT 60";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $providers = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $providers = [];
}

include_once("../includes/header.php");
?>
<main class="screen">
  <div class="screen__head">
    <div>
      <h1>Provider Directory</h1>
      <p>Browse local seasonal service pros, view ratings, and message providers directly.</p>
    </div>
    <a class="btn btn-outline-secondary btn-sm" href="<?= nu_e(nu_url('public/inbox.php')) ?>">Inbox</a>
  </div>

  <form method="get" class="card shadow-sm mb-4">
    <div class="card-body">
      <div class="row g-2">
        <div class="col-md-4">
          <input type="search" name="search" class="form-control" value="<?= nu_e($search) ?>" placeholder="Search name, skill, or bio…">
        </div>
        <div class="col-md-3">
          <input type="text" name="location" class="form-control" value="<?= nu_e($location) ?>" placeholder="City or area…">
        </div>
        <div class="col-md-3">
          <input type="text" name="profession" class="form-control" value="<?= nu_e($profession) ?>" placeholder="Trade / profession…">
        </div>
        <div class="col-md-2 d-grid">
          <button type="submit" class="btn btn-primary">Filter</button>
        </div>
      </div>
    </div>
  </form>

  <?php if (!$providers): ?>
    <div class="card shadow-sm">
      <div class="card-body text-center py-5 text-muted">No providers matched your search criteria.</div>
    </div>
  <?php else: ?>
    <div class="row g-3">
      <?php foreach ($providers as $p):
        $initials = strtoupper(mb_substr(trim((string) $p['display_name']), 0, 2));
        $rating   = number_format((float) $p['avg_rating'], 1);
      ?>
        <div class="col-md-6 col-lg-4">
          <div class="card shadow-sm h-100">
            <div class="card-body d-flex flex-column">
              <div class="d-flex align-items-center gap-3 mb-2">
                <span class="avatar"><?= nu_e($initials) ?></span>
                <div class="min-w-0">
                  <div class="fw-semibold text-truncate"><?= nu_e($p['display_name']) ?></div>
                  <div class="small text-muted text-truncate">
                    <?= nu_e($p['profession'] ?: 'Seasonal Service Provider') ?>
                  </div>
                </div>
              </div>
              <div class="small text-muted mb-2">
                <?php if ($p['location_label'] !== ''): ?>
                  <?= nu_icon('geo-alt') ?> <?= nu_e($p['location_label']) ?> ·
                <?php endif; ?>
                ★ <?= nu_e($rating) ?> (<?= (int) $p['review_count'] ?>)
                <?php if (!empty($p['identity_verified']) || ($p['verification_status'] ?? '') === 'approved'): ?>
                  <span class="badge bg-success ms-1">Verified</span>
                <?php endif; ?>
              </div>
              <?php if (!empty($p['professional_bio'])): ?>
                <p class="small text-muted flex-grow-1 mb-3"><?= nu_e(mb_substr((string) $p['professional_bio'], 0, 140)) ?></p>
              <?php else: ?>
                <p class="small text-muted flex-grow-1 mb-3">Available for local seasonal bookings.</p>
              <?php endif; ?>
              <div class="d-flex gap-2 mt-auto">
                <a class="btn btn-sm btn-outline-primary flex-grow-1" href="provider_profile.php?id=<?= (int) $p['id'] ?>">View Profile</a>
                <a class="btn btn-sm btn-primary" href="chat.php?user_id=<?= (int) $p['id'] ?>">Message</a>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
<?php include_once("../includes/footer.php"); ?>

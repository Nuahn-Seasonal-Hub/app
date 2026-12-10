<?php
// public/provider_profile.php — Detailed provider profile, skills, stats, and reviews.
require_once("../config/init.php");
require_once("../config/csrf.php");

$providerId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$providerId) {
    header("Location: provider_directory.php");
    exit;
}

$stmt = $pdo->prepare("
    SELECT u.*,
           COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))), ''), u.name, 'Provider') AS display_name
    FROM users u
    WHERE u.id = ? AND u.role = 'provider'
    LIMIT 1
");
$stmt->execute([$providerId]);
$provider = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$provider) {
    http_response_code(404);
    $_SESSION['flash_error'] = 'Provider not found.';
    header("Location: provider_directory.php");
    exit;
}

// Handle new review submission (clients only, CSRF protected)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'client') {
    if (csrf_validate($_POST['_csrf'] ?? null)) {
        $rating = max(1, min(5, (int) ($_POST['rating'] ?? 5)));
        $review = trim((string) ($_POST['review'] ?? ''));
        if ($review !== '') {
            try {
                $rIns = $pdo->prepare("
                    INSERT INTO provider_reviews (provider_id, client_id, rating, review, created_at)
                    VALUES (?, ?, ?, ?, NOW())
                ");
                $rIns->execute([$providerId, (int) $_SESSION['user_id'], $rating, $review]);
                $_SESSION['flash_success'] = 'Thank you for leaving a review!';
            } catch (Throwable $e) {
                $_SESSION['flash_error'] = 'Unable to save review.';
            }
        }
    }
    header("Location: provider_profile.php?id=" . $providerId);
    exit;
}

$skills = [];
try {
    $sStmt = $pdo->prepare("
        SELECT ps.*, jc.category_name
        FROM provider_skills ps
        LEFT JOIN job_categories jc ON jc.id = ps.category_id
        WHERE ps.provider_id = ?
    ");
    $sStmt->execute([$providerId]);
    $skills = $sStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
}

$reviews   = [];
$avgRating = 0.0;
try {
    $rStmt = $pdo->prepare("
        SELECT pr.*,
               COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))), ''), u.name, 'Client') AS client_name
        FROM provider_reviews pr
        LEFT JOIN users u ON u.id = pr.client_id
        WHERE pr.provider_id = ?
        ORDER BY pr.created_at DESC
        LIMIT 30
    ");
    $rStmt->execute([$providerId]);
    $reviews = $rStmt->fetchAll(PDO::FETCH_ASSOC);
    if ($reviews) {
        $avgRating = array_sum(array_column($reviews, 'rating')) / count($reviews);
    }
} catch (Throwable $e) {
}

$totalApps = 0;
$completedJobs = 0;
try {
    $aStmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE provider_id = ?");
    $aStmt->execute([$providerId]);
    $totalApps = (int) $aStmt->fetchColumn();

    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE provider_id = ? AND status = 'completed'");
    $cStmt->execute([$providerId]);
    $completedJobs = (int) $cStmt->fetchColumn();
} catch (Throwable $e) {
}

$initials = strtoupper(mb_substr(trim((string) $provider['display_name']), 0, 2));
$csrf     = csrf_token();
include_once("../includes/header.php");
?>
<main class="screen">
  <div class="screen__head">
    <div class="d-flex align-items-center gap-3">
      <span class="avatar" style="width:52px;height:52px;font-size:1.1rem"><?= nu_e($initials) ?></span>
      <div>
        <h1 class="mb-0"><?= nu_e($provider['display_name']) ?></h1>
        <p class="mb-0">
          <?= nu_e($provider['profession'] ?: 'Seasonal Service Provider') ?>
          <?php if (!empty($provider['location'])): ?> · <?= nu_e($provider['location']) ?><?php endif; ?>
        </p>
      </div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn btn-outline-secondary btn-sm" href="provider_directory.php">&larr; Directory</a>
      <?php if (isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] !== $providerId): ?>
        <a class="btn btn-primary btn-sm" href="chat.php?user_id=<?= (int) $providerId ?>">Message Provider</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!empty($_SESSION['flash_success'])): ?>
    <div class="alert alert-success"><?= nu_e($_SESSION['flash_success']); unset($_SESSION['flash_success']); ?></div>
  <?php endif; ?>

  <div class="row g-4">
    <div class="col-lg-4">
      <div class="card shadow-sm mb-3">
        <div class="card-body">
          <h2 class="h6 mb-3">Overview</h2>
          <div class="d-flex justify-content-between py-1 border-bottom">
            <span class="text-muted">Rating</span>
            <strong>★ <?= number_format($avgRating, 1) ?> (<?= count($reviews) ?>)</strong>
          </div>
          <div class="d-flex justify-content-between py-1 border-bottom">
            <span class="text-muted">Experience</span>
            <strong><?= !empty($provider['years_experience']) ? (int) $provider['years_experience'] . ' yrs' : '—' ?></strong>
          </div>
          <div class="d-flex justify-content-between py-1 border-bottom">
            <span class="text-muted">Applications</span>
            <strong><?= $totalApps ?></strong>
          </div>
          <div class="d-flex justify-content-between py-1">
            <span class="text-muted">Completed</span>
            <strong><?= $completedJobs ?></strong>
          </div>
        </div>
      </div>

      <?php if ($skills): ?>
        <div class="card shadow-sm">
          <div class="card-body">
            <h2 class="h6 mb-3">Skills</h2>
            <?php foreach ($skills as $sk): ?>
              <div class="mb-2">
                <span class="badge bg-light text-dark border"><?= nu_e($sk['category_name'] ?: 'General') ?></span>
                <?php if (!empty($sk['years_experience'])): ?>
                  <span class="small text-muted ms-1"><?= (int) $sk['years_experience'] ?> yrs</span>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <div class="col-lg-8">
      <div class="card shadow-sm mb-4">
        <div class="card-body">
          <h2 class="h6 mb-2">About</h2>
          <p class="mb-0 text-muted"><?= nl2br(nu_e($provider['professional_bio'] ?: 'No bio provided yet.')) ?></p>
        </div>
      </div>

      <div class="card shadow-sm">
        <div class="card-body">
          <h2 class="h6 mb-3">Client Reviews (<?= count($reviews) ?>)</h2>
          <?php if (!$reviews): ?>
            <p class="text-muted small">No reviews yet.</p>
          <?php else: ?>
            <?php foreach ($reviews as $rv): ?>
              <div class="border-bottom pb-3 mb-3">
                <div class="d-flex justify-content-between">
                  <strong><?= nu_e($rv['client_name']) ?></strong>
                  <span class="text-warning"><?= str_repeat('★', max(1, min(5, (int) $rv['rating']))) ?></span>
                </div>
                <p class="small mb-1 mt-1"><?= nu_e($rv['review']) ?></p>
                <div class="small text-muted"><?= nu_e(date('M j, Y', strtotime($rv['created_at']))) ?></div>
              </div>
            <?php endforeach; ?>
          <?php endif; ?>

          <?php if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'client'): ?>
            <form method="post" class="mt-3 pt-2">
              <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
              <h3 class="h6">Leave a Review</h3>
              <div class="mb-2">
                <select name="rating" class="form-select form-select-sm" style="max-width:160px">
                  <option value="5">★★★★★ (5)</option>
                  <option value="4">★★★★ (4)</option>
                  <option value="3">★★★ (3)</option>
                  <option value="2">★★ (2)</option>
                  <option value="1">★ (1)</option>
                </select>
              </div>
              <div class="mb-2">
                <textarea name="review" class="form-control" rows="2" required placeholder="Share your experience…"></textarea>
              </div>
              <button type="submit" class="btn btn-primary btn-sm">Submit Review</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</main>
<?php include_once("../includes/footer.php"); ?>

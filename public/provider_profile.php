<?php
// public/provider_profile.php — Detailed provider profile, skills, stats, and reviews.
require_once("../config/init.php");
require_once("../config/csrf.php");
require_once("../includes/onboarding.php");
ob_ensure_users_schema();

$providerId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$providerId) {
    header("Location: provider_directory.php");
    exit;
}

$stmt = $pdo->prepare("
    SELECT u.*,
           COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))), ''), u.name, 'Provider') AS display_name
    FROM users u
    WHERE u.id = ? AND u.role = 'provider' AND COALESCE(u.status, 'active') != 'suspended'
    LIMIT 1
");
$stmt->execute([$providerId]);
$provider = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$provider) {
    http_response_code(404);
    flashError('Provider not found.');
    header("Location: provider_directory.php");
    exit;
}

// Handle new review submission (clients only, CSRF protected, requires prior booking & prevents duplicates)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'client') {
    if (!csrf_validate($_POST['_csrf'] ?? null)) {
        flashError('Your session expired. Please refresh and try again.');
    } else {
        $clientId = (int) $_SESSION['user_id'];
        $rating = max(1, min(5, (int) ($_POST['rating'] ?? 5)));
        $review = trim((string) ($_POST['review'] ?? ''));
        if ($review === '') {
            flashError('Please write a short review before submitting.');
        } else {
            try {
                // Verify the client has booked/worked with this provider
                $worked = false;
                try {
                    $tChk = $pdo->prepare("SELECT 1 FROM tasks WHERE client_id = ? AND contractor_id = ? AND status IN ('confirmed','on_the_way','arrived','in_progress','pending_approval','approved') LIMIT 1");
                    $tChk->execute([$clientId, $providerId]);
                    if ($tChk->fetchColumn()) { $worked = true; }
                } catch (Throwable $e) {}
                if (!$worked) {
                    try {
                        $jChk = $pdo->prepare("SELECT 1 FROM jobs j JOIN applications a ON a.job_id = j.id WHERE j.client_id = ? AND a.provider_id = ? AND a.status IN ('approved','accepted') LIMIT 1");
                        $jChk->execute([$clientId, $providerId]);
                        if ($jChk->fetchColumn()) { $worked = true; }
                    } catch (Throwable $e) {}
                }

                if (!$worked) {
                    flashError('You can only review a provider after booking a service with them.');
                } else {
                    $dupChk = $pdo->prepare("SELECT 1 FROM provider_reviews WHERE provider_id = ? AND client_id = ? LIMIT 1");
                    $dupChk->execute([$providerId, $clientId]);
                    if ($dupChk->fetchColumn()) {
                        flashError('You have already reviewed this provider.');
                    } else {
                        $rIns = $pdo->prepare("
                            INSERT INTO provider_reviews (provider_id, client_id, rating, review, created_at)
                            VALUES (?, ?, ?, ?, NOW())
                        ");
                        $rIns->execute([$providerId, $clientId, $rating, $review]);
                        try {
                            require_once __DIR__ . '/../includes/marketplace/core.php';
                            if (mk_ready()) {
                                mk_profile_refresh_stats($providerId);
                                mk_notify($providerId, null, 'review', 'New ' . $rating . '-star review', mb_substr($review, 0, 120), nu_url('public/provider_profile.php?id=' . $providerId));
                            }
                        } catch (Throwable $e) {}
                        flashSuccess('Thank you for leaving a review!');
                    }
                }
            } catch (Throwable $e) {
                flashError('Unable to save review.');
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
        SELECT pr.rating, pr.review, pr.created_at,
               COALESCE(NULLIF(TRIM(CONCAT(COALESCE(u.firstname, ''), ' ', COALESCE(u.lastname, ''))), ''), u.name, 'Client') AS client_name
        FROM provider_reviews pr
        LEFT JOIN users u ON u.id = pr.client_id
        WHERE pr.provider_id = ?
        ORDER BY pr.created_at DESC
        LIMIT 30
    ");
    $rStmt->execute([$providerId]);
    $reviews = $rStmt->fetchAll(PDO::FETCH_ASSOC);
    try {
        $mrStmt = $pdo->prepare("
            SELECT r.rating, r.comment AS review, r.created_at, COALESCE(u.name, 'Client') AS client_name
            FROM reviews r
            LEFT JOIN users u ON u.id = r.client_id
            WHERE r.contractor_id = ?
            ORDER BY r.created_at DESC
            LIMIT 30
        ");
        $mrStmt->execute([$providerId]);
        $mReviews = $mrStmt->fetchAll(PDO::FETCH_ASSOC);
        if ($mReviews) {
            $reviews = array_merge($reviews, $mReviews);
            usort($reviews, function ($a, $b) { return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? '')); });
            $reviews = array_slice($reviews, 0, 30);
        }
    } catch (Throwable $e) {}
    if ($reviews) {
        $avgRating = array_sum(array_column($reviews, 'rating')) / count($reviews);
    }
} catch (Throwable $e) {
}

$totalApps = 0;
$completedJobs = 0;
$cpRow = null;
try {
    $cpSt = $pdo->prepare("SELECT * FROM contractor_profiles WHERE user_id = ? LIMIT 1");
    $cpSt->execute([$providerId]);
    $cpRow = $cpSt->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {}
try {
    $aStmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE provider_id = ?");
    $aStmt->execute([$providerId]);
    $totalApps = (int) $aStmt->fetchColumn();

    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE provider_id = ? AND status = 'completed'");
    $cStmt->execute([$providerId]);
    $completedJobs = (int) $cStmt->fetchColumn();
} catch (Throwable $e) {
}
try {
    $tStmt = $pdo->prepare("SELECT COUNT(*) FROM tasks WHERE contractor_id = ? AND status = 'approved'");
    $tStmt->execute([$providerId]);
    $completedJobs += (int) $tStmt->fetchColumn();
} catch (Throwable $e) {}

$initials = strtoupper(mb_substr(trim((string) $provider['display_name']), 0, 2));
$isIdVerified = ob_provider_identity_verified($provider, $cpRow);
$isStripeVerified = (string) ($provider['stripe_identity_status'] ?? '') === 'verified' && $isIdVerified;
$pdProf = ob_prof_data($provider);
$grApproved = (($pdProf['google_reviews_status'] ?? '') === 'approved') && !empty($pdProf['google_business_name']);
$csrf     = csrf_token();
include_once("../includes/header.php");
?>
<div class="nu-wrap">
  <?php
    $heroActs = '<a class="btn btn-soft btn-sm" href="provider_directory.php">' . nu_lucide('chevron-left', 14) . ' Directory</a>';
    if (isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] !== $providerId && (!$cpRow || ($cpRow['vetting_status'] ?? '') === 'approved')) {
        $heroActs .= '<a class="btn btn-primary btn-sm" href="chat.php?user_id=' . (int) $providerId . '">' . nu_lucide('message-circle', 14) . ' Message Provider</a>';
    }
    $heroSub = ($provider['profession'] ?: 'Seasonal Service Provider') . (!empty($provider['location']) ? ' · ' . $provider['location'] : '');
    $verBadgeHtml = $isIdVerified
        ? '<span class="nu-pill nu-pill--ok" style="margin-top:6px;display:inline-flex;align-items:center;gap:4px" title="' . ($isStripeVerified ? 'Biometric government ID and live selfie verified via Stripe Identity' : 'Government ID verified') . '">' . nu_lucide('badge-check', 13) . ' ID Verified</span>'
        : '';
    if ($grApproved) {
        $grHref = !empty($pdProf['google_maps_url']) ? nu_e($pdProf['google_maps_url']) : '';
        $verBadgeHtml .= $grHref !== ''
            ? ' <a class="nu-pill" style="margin-top:6px;display:inline-flex;align-items:center;gap:4px;text-decoration:none" href="' . $grHref . '" target="_blank" rel="noopener">' . nu_lucide('star', 13) . ' Google Business Verified</a>'
            : ' <span class="nu-pill" style="margin-top:6px;display:inline-flex;align-items:center;gap:4px">' . nu_lucide('star', 13) . ' Google Business Verified</span>';
    }
    $asideHtml = '<div class="nu-glass-card" style="display:flex;align-items:center;gap:14px">'
               . '<span class="nu-dir-card__av" style="width:54px;height:54px;font-size:1.1rem">' . nu_e($initials) . '</span>'
               . '<div><div style="font-size:1.15rem;font-weight:800;color:var(--accent)" class="nu-tabnums">★ ' . number_format($avgRating, 1) . '</div>'
               . '<div style="font-size:12px;color:var(--muted)">' . count($reviews) . ' client review' . (count($reviews) === 1 ? '' : 's') . ' · ' . (int) $completedJobs . ' completed</div>'
               . $verBadgeHtml . '</div>'
               . '</div>';
    nu_page_hero($isIdVerified ? 'Identity Verified Pro' : 'Service Provider Profile', nu_e($provider['display_name']), $heroSub, $heroActs, $asideHtml);
  ?>

  <?php if (!empty($_SESSION['flash_success'])): ?>
    <div class="alert alert-success" style="margin-bottom:18px"><?= nu_e($_SESSION['flash_success']); unset($_SESSION['flash_success']); ?></div>
  <?php endif; ?>

  <div class="nu-split-aside">
    <div style="display:flex;flex-direction:column;gap:16px">
      <div class="nu-bento nu-bento--grad">
        <div style="font-size:11px;text-transform:uppercase;letter-spacing:.1em;opacity:.8;font-weight:600;margin-bottom:12px">Pro Snapshot</div>
        <div style="display:flex;flex-direction:column;gap:10px;font-size:13px" class="nu-tabnums">
          <div style="display:flex;justify-content:space-between;padding-bottom:8px;border-bottom:1px solid rgba(255,255,255,.16)">
            <span style="opacity:.82">Average Rating</span>
            <strong>★ <?= number_format($avgRating, 1) ?> (<?= count($reviews) ?>)</strong>
          </div>
          <div style="display:flex;justify-content:space-between;padding-bottom:8px;border-bottom:1px solid rgba(255,255,255,.16)">
            <span style="opacity:.82">Experience</span>
            <strong><?= !empty($provider['years_experience']) ? (int) $provider['years_experience'] . ' yrs' : '—' ?></strong>
          </div>
          <div style="display:flex;justify-content:space-between;padding-bottom:8px;border-bottom:1px solid rgba(255,255,255,.16)">
            <span style="opacity:.82">Applications</span>
            <strong><?= (int) $totalApps ?></strong>
          </div>
          <div style="display:flex;justify-content:space-between;padding-bottom:8px;border-bottom:1px solid rgba(255,255,255,.16)">
            <span style="opacity:.82">Identity</span>
            <strong><?= $isIdVerified ? ($isStripeVerified ? '✓ Biometric ID Verified' : '✓ ID Verified') : 'Pending' ?></strong>
          </div>
          <div style="display:flex;justify-content:space-between">
            <span style="opacity:.82">Completed Jobs</span>
            <strong><?= (int) $completedJobs ?></strong>
          </div>
        </div>
      </div>

      <?php if ($skills): ?>
        <div class="nu-bento">
          <div class="nu-bento__head">
            <h2 class="nu-bento__title"><?= nu_lucide('award', 16) ?> Skills &amp; Trades</h2>
          </div>
          <div style="display:flex;flex-wrap:wrap;gap:8px">
            <?php foreach ($skills as $sk): ?>
              <span class="nu-pill">
                <?= nu_e($sk['category_name'] ?: 'General') ?>
                <?php if (!empty($sk['years_experience'])): ?> · <?= (int) $sk['years_experience'] ?>y<?php endif; ?>
              </span>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>

    <div style="display:flex;flex-direction:column;gap:16px">
      <div class="nu-bento">
        <div class="nu-bento__head">
          <h2 class="nu-bento__title"><?= nu_lucide('user', 16) ?> About</h2>
        </div>
        <p style="margin:0;color:var(--muted);font-size:13.5px;line-height:1.65"><?= nl2br(nu_e($provider['professional_bio'] ?: 'No bio provided yet.')) ?></p>
      </div>

      <div class="nu-bento">
        <div class="nu-bento__head">
          <h2 class="nu-bento__title"><?= nu_lucide('star', 16) ?> Client Reviews</h2>
          <span class="nu-pill nu-pill--muted"><?= count($reviews) ?></span>
        </div>

        <?php if (!$reviews): ?>
          <p style="color:var(--muted);font-size:13px;margin:0">No reviews yet.</p>
        <?php else: ?>
          <div style="display:flex;flex-direction:column;gap:10px">
            <?php foreach ($reviews as $rv): ?>
              <div style="padding:14px 16px;border-radius:18px;background:var(--surface-2)">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
                  <strong style="font-size:13.5px"><?= nu_e($rv['client_name']) ?></strong>
                  <span style="color:var(--accent);font-size:12px"><?= str_repeat('★', max(1, min(5, (int) $rv['rating']))) ?></span>
                </div>
                <p style="font-size:13px;margin:6px 0 4px;color:var(--ink)"><?= nu_e($rv['review']) ?></p>
                <div style="font-size:11px;color:var(--muted)"><?= nu_e(date('M j, Y', strtotime($rv['created_at']))) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'client'): ?>
          <form method="post" style="margin-top:18px;padding-top:16px;border-top:1px solid var(--line);display:flex;flex-direction:column;gap:10px">
            <input type="hidden" name="_csrf" value="<?= nu_e($csrf) ?>">
            <h3 style="font-size:14px;font-weight:700;margin:0">Leave a Review</h3>
            <select name="rating" class="input" style="max-width:190px">
              <option value="5">★★★★★ (5)</option>
              <option value="4">★★★★ (4)</option>
              <option value="3">★★★ (3)</option>
              <option value="2">★★ (2)</option>
              <option value="1">★ (1)</option>
            </select>
            <textarea name="review" class="input" rows="2" required placeholder="Share your experience…"></textarea>
            <div><button type="submit" class="btn btn-primary btn-sm">Submit Review <?= nu_lucide('arrow-right', 13) ?></button></div>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
<?php include_once("../includes/footer.php"); ?>

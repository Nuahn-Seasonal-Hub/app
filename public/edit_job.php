<?php
// public/edit_job.php
require_once("../config/init.php");
include_once("../includes/header.php");
requireLogin('client');

$client_id = $_SESSION['user_id'];

if (!isset($_GET['id'])) {
    header("Location: my_jobs.php?error=missing_id");
    exit;
}

$job_id = intval($_GET['id']);

// Fetch job
$stmt = $pdo->prepare("SELECT * FROM jobs WHERE id = ? AND client_id = ?");
$stmt->execute([$job_id, $client_id]);
$job = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$job) {
    header("Location: my_jobs.php?error=job_not_found");
    exit;
}

// Handle update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_job'])) {
    $title          = trim($_POST['title']);
    $description    = trim($_POST['description']);
    $payment_amount = isset($_POST['payment_amount']) ? (float) $_POST['payment_amount'] : (float) ($job['payment_amount'] ?? 0);
    $lat            = $_POST['location_lat'] ?? null;
    $lng            = $_POST['location_lng'] ?? null;
    $address        = $_POST['location_address'] ?? null;

    // Validate coordinates
    if (empty($lat) || empty($lng) || !is_numeric($lat) || !is_numeric($lng)) {
        flashError("Please select a valid location on the map.");
        header("Location: edit_job.php?id=$job_id&error=invalid_location");
        exit;
    }

    // Handle optional image update
    $imagePath = $job['image'];
    if (!empty($_FILES['job_image']['name'])) {
        $allowedTypes = ['image/jpeg', 'image/png'];
        $maxSize = 2 * 1024 * 1024; // 2MB

        $fileType = $_FILES['job_image']['type'];
        $fileSize = $_FILES['job_image']['size'];

        if (!in_array($fileType, $allowedTypes)) {
            flashError("Only JPG and PNG images are allowed.");
            header("Location: edit_job.php?id=$job_id&error=invalid_image");
            exit;
        }

        if ($fileSize > $maxSize) {
            flashError("Image must be smaller than 2MB.");
            header("Location: edit_job.php?id=$job_id&error=image_too_large");
            exit;
        }

        $uploadDir = "../uploads/jobs/";
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $filename = time() . "_" . preg_replace("/[^a-zA-Z0-9\._-]/", "_", basename($_FILES['job_image']['name']));
        $targetFile = $uploadDir . $filename;

        if (move_uploaded_file($_FILES['job_image']['tmp_name'], $targetFile)) {
            $imagePath = $filename;
        } else {
            flashError("Failed to upload image.");
            header("Location: edit_job.php?id=$job_id&error=upload_failed");
            exit;
        }
    }

    $update = $pdo->prepare("UPDATE jobs 
    SET title = ?, description = ?, location_lat = ?, location_lng = ?, location_address = ?, image = ?, payment_amount = ? 
    WHERE id = ? AND client_id = ?");
$update->execute([$title, $description, $lat, $lng, $address, $imagePath, $payment_amount, $job_id, $client_id]);


    // Audit log
    $log = $pdo->prepare("INSERT INTO audit_logs (action, target_user_id, job_id, created_at) 
                          VALUES (?, ?, ?, NOW())");
    $log->execute(["Job updated", $client_id, $job_id]);

    header("Location: my_jobs.php?success=job_updated");
    exit;
}
?>

<main class="nu-wrap">
  <?php
    $heroActs = '<a class="btn btn-soft btn-sm" href="my_jobs.php">' . nu_lucide('chevron-left', 14) . ' Back to My Jobs</a>';
    nu_page_hero('Manage Listing', 'Edit <span>Job</span>', 'Update details, payout budget, location pin, or job photo.', $heroActs);
  ?>

  <div class="nu-bento">
    <form method="POST" action="edit_job.php?id=<?= htmlspecialchars($job_id) ?>" enctype="multipart/form-data" style="display:flex;flex-direction:column;gap:16px">
      <div class="nu-grid-2">
        <label class="field">
          <span class="label">Job Title</span>
          <input type="text" name="title" class="input" value="<?= htmlspecialchars($job['title']) ?>" required>
        </label>
        <label class="field">
          <span class="label">Payment Amount (CAD)</span>
          <input type="number" step="0.01" name="payment_amount" class="input" value="<?= htmlspecialchars($job['payment_amount']) ?>" required>
        </label>
      </div>

      <label class="field">
        <span class="label">Description</span>
        <textarea name="description" class="input" rows="3" required><?= htmlspecialchars($job['description']) ?></textarea>
      </label>

      <div class="field">
        <span class="label">Select Location</span>
        <div id="editJobMap" style="height:300px;border-radius:20px;overflow:hidden;border:1px solid var(--line)"></div>
        <input type="hidden" name="location_lat" id="location_lat" value="<?= htmlspecialchars($job['location_lat']) ?>" required>
        <input type="hidden" name="location_lng" id="location_lng" value="<?= htmlspecialchars($job['location_lng']) ?>" required>
        <input type="text" name="location_address" id="location_address" class="input" style="margin-top:8px" value="<?= htmlspecialchars($job['location_address']) ?>" placeholder="Nearest address" readonly>
      </div>

      <div class="field">
        <span class="label">Job Photo</span>
        <input type="file" name="job_image" id="job_image" class="input" accept="image/*">
        <?php if (!empty($job['image'])): ?>
          <div style="margin-top:10px">
            <img src="../uploads/jobs/<?= htmlspecialchars($job['image']) ?>" alt="Current Job Image" style="max-height:180px;border-radius:16px">
          </div>
        <?php endif; ?>
        <div style="margin-top:10px">
          <img id="preview" src="#" alt="Image Preview" style="max-height:180px;border-radius:16px;display:none">
        </div>
      </div>

      <div style="display:flex;gap:10px;flex-wrap:wrap;padding-top:6px">
        <button type="submit" name="update_job" class="btn btn-primary btn-lg">Update Job <?= nu_lucide('arrow-right', 14) ?></button>
        <a href="my_jobs.php" class="btn btn-soft btn-lg">Cancel</a>
      </div>
    </form>
  </div>
</main>

<script>
  // Initialize map with existing coordinates
  if (typeof initMap === 'function') {
    initMap('editJobMap', {
        lat: <?= (float) ($job['location_lat'] ?: 53.5461) ?>,
        lng: <?= (float) ($job['location_lng'] ?: -113.4938) ?>,
        zoom: 13,
        selectable: true,
        onSelect: function(lat, lng) {
            document.getElementById('location_lat').value = lat;
            document.getElementById('location_lng').value = lng;
            if (typeof reverseGeocode === 'function') {
              reverseGeocode(lat, lng, function(address) {
                  document.getElementById('location_address').value = address;
              });
            }
        }
    });
  }

  // Image preview
  document.getElementById('job_image').addEventListener('change', function(event) {
      const preview = document.getElementById('preview');
      const file = event.target.files[0];
      if (file) {
          const reader = new FileReader();
          reader.onload = function(e) {
              preview.src = e.target.result;
              preview.style.display = 'block';
          };
          reader.readAsDataURL(file);
      } else {
          preview.src = "#";
          preview.style.display = 'none';
      }
  });
</script>

<?php include_once("../includes/footer.php"); ?>

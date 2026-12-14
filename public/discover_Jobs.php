<?php
// public/discover_jobs.php
require_once("../config/init.php");

// Both clients and providers can view this page
requireLogin(); 
include_once("../includes/header.php");

// Fetch all posted jobs with valid map coordinates
$stmt = $pdo->prepare("
    SELECT jobs.*, users.name AS client_name
    FROM jobs
    JOIN users ON jobs.client_id = users.id
    WHERE jobs.status = 'posted'
      AND jobs.location_lat IS NOT NULL
      AND jobs.location_lng IS NOT NULL
    ORDER BY jobs.created_at DESC
");
$stmt->execute();
$jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
$cnt = count($jobs);
?>

<?php nu_workspace_open(nu_workspace_role(), 'map'); ?>
  <header class="pd-head">
    <div>
      <h1>Discover Seasonal Jobs</h1>
      <p><?= $cnt ?> open <?= $cnt === 1 ? 'job' : 'jobs' ?> on the map. Tap a pin for details.</p>
    </div>
    <a class="btn btn-primary btn-sm" href="jobs.php"><?= nu_lucide('layers', 14) ?> List View</a>
  </header>

  <div class="nu-map-frame">
    <div id="discoverMap" style="height:min(68vh, 620px);width:100%"></div>
  </div>

    <script>
      document.addEventListener('DOMContentLoaded', function () {
        // Initialize map centered on Edmonton, AB
        const map = initMap('discoverMap', {
            lat: 53.5461,
            lng: -113.4938,
            zoom: 11
        });
        map.scrollWheelZoom.enable();

        // Use marker clustering for better UX
        const markers = L.markerClusterGroup();
        const jobs = <?= json_encode(array_map(function ($job) {
            return [
                'id' => (int) $job['id'],
                'lat' => (float) $job['location_lat'],
                'lng' => (float) $job['location_lng'],
                'title' => $job['title'],
                'description' => $job['description'],
                'client' => $job['client_name'],
            ];
        }, $jobs), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

        jobs.forEach(function (job) {
          const marker = L.marker([job.lat, job.lng]).bindPopup(
            '<strong>' + esc(job.title) + '</strong><br>' + esc(job.description) +
            '<br><em>Posted by: ' + esc(job.client) + '</em><br>' +
            '<a href="jobs.php#job' + job.id + '" class="btn btn-sm btn-primary mt-2">View Job</a>'
          );
          markers.addLayer(marker);
        });

        map.addLayer(markers);
      });
    </script>
<?php nu_workspace_close(); ?>

<?php include_once("../includes/footer.php"); ?>

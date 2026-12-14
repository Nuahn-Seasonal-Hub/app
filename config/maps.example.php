<?php
// Copy to config/maps.local.php (untracked, gitignored).
// Primary: Google Maps (GOOGLE_MAPS_API_KEY env var or Superadmin Settings -> Google Maps API Key).
// Fallback: Jawg Maps (JAWG_ACCESS_TOKEN env var or Superadmin Settings -> Jawg Maps Access Token).
return [
    'google_maps_key' => '',
    'google_map_id'   => 'DEMO_MAP_ID', // Optional Cloud-styled Map ID for Advanced Markers
    'jawg_token'      => '',
    'style_light'     => 'jawg-streets', // jawg-streets | jawg-sunny | jawg-light | jawg-terrain
    'style_dark'      => 'jawg-dark',    // jawg-dark | jawg-matrix
];

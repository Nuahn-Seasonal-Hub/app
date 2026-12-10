<?php
// Copy to config/maps.local.php (untracked, gitignored) and fill in your Jawg Maps access token.
// You can also set the JAWG_ACCESS_TOKEN environment variable instead (takes precedence).
// Get a token at: https://www.jawg.io/lab/access-tokens
return [
    'jawg_token'  => '',
    'style_light' => 'jawg-streets', // jawg-streets | jawg-sunny | jawg-light | jawg-terrain
    'style_dark'  => 'jawg-dark',    // jawg-dark | jawg-matrix
];

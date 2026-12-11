<?php
// config/recaptcha.example.php — Copy to config/recaptcha.local.php for local testing,
// or set RECAPTCHA_SITE_KEY and RECAPTCHA_SECRET_KEY in Railway environment variables.
return [
    'site_key'   => '',
    'secret_key' => '',
    'min_score'  => 0.5,
];

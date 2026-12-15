<?php
// Copy this file to config/onboarding.local.php to enable live SMS OTP/notifications or Google Places.
// Leave unconfigured (or omit) to run in Beta Sandbox mode (OTP codes display inline for testing).

return [
    // Twilio SMS credentials (API Key SID + Secret is recommended; Auth Token works as fallback)
    'twilio_sid'                   => '', // Account SID (AC...)
    'twilio_api_key_sid'           => '', // Optional API Key SID (SK...)
    'twilio_api_key_secret'        => '', // Optional API Key Secret
    'twilio_token'                 => '', // Auth Token (fallback if API Key not set)
    'twilio_from'                  => '', // E.164 Twilio phone number, e.g. '+15875551234'
    'twilio_messaging_service_sid' => '', // Optional Messaging Service SID (MG...)

    // Optional Google Maps Places API key (for Canada Google Business autocomplete in Step 3)
    'google_places_key' => '',

    // Optional sender address for email verification messages
    'mail_from' => 'no-reply@nuahnseasonalhub.com',
];

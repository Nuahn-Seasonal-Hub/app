<?php
// config/azure_face.example.php — Copy to config/azure_face.php (gitignored) or set AZURE_FACE_ENDPOINT / AZURE_FACE_KEY env vars.
return [
    'endpoint' => getenv('AZURE_FACE_ENDPOINT') ?: '',
    'key'      => getenv('AZURE_FACE_KEY') ?: '',
];

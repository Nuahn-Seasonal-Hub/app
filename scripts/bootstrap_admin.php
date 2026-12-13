<?php
// scripts/bootstrap_admin.php — One-time CLI script to create an initial superadmin account safely.
// Usage:
//   BOOTSTRAP_ADMIN_EMAIL=admin@nuahnseasonalhub.com \
//   BOOTSTRAP_ADMIN_PASSWORD='<strong-random-password>' \
//   BOOTSTRAP_ADMIN_NAME='Nuahn Superadmin' \
//   php scripts/bootstrap_admin.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/db.php';

$email = strtolower(trim((string) getenv('BOOTSTRAP_ADMIN_EMAIL')));
$pass  = (string) getenv('BOOTSTRAP_ADMIN_PASSWORD');
$name  = trim((string) (getenv('BOOTSTRAP_ADMIN_NAME') ?: 'Nuahn Superadmin'));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Error: Set a valid BOOTSTRAP_ADMIN_EMAIL environment variable.\n");
    exit(1);
}
if (strlen($pass) < 12) {
    fwrite(STDERR, "Error: BOOTSTRAP_ADMIN_PASSWORD must be at least 12 characters.\n");
    exit(1);
}

$chk = $pdo->prepare('SELECT id, role FROM users WHERE email = ? LIMIT 1');
$chk->execute([$email]);
$existing = $chk->fetch(PDO::FETCH_ASSOC);
if ($existing) {
    fwrite(STDERR, "Account already exists for {$email} (id={$existing['id']}, role={$existing['role']}). No changes made.\n");
    exit(0);
}

$parts = preg_split('/\s+/', $name, 2);
$first = $parts[0] ?? $name;
$last  = $parts[1] ?? null;
$hash  = password_hash($pass, PASSWORD_DEFAULT);

$stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, status, firstname, lastname, created_at) VALUES (?, ?, ?, 'superadmin', 'active', ?, ?, NOW())");
$stmt->execute([$name, $email, $hash, $first, $last]);
fwrite(STDOUT, "Created superadmin account for {$email} (id=" . $pdo->lastInsertId() . ").\n");

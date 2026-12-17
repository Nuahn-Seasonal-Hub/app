<?php
// actions/onboarding.php
// Handles SMS OTP, passwordless OTP login, 3-step provider onboarding wizard,
// email/phone verification, credentials save, selfie upload, and Google Reviews import.
require_once __DIR__ . '/../config/init.php';
require_once __DIR__ . '/../includes/onboarding.php';

function ob_json(array $payload, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function ob_redirect($path) {
    header('Location: ' . nu_url($path), true, 303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed');
}

$do = (string) ($_POST['do'] ?? '');
$wantsJson = in_array($do, ['otp_send', 'email_otp_send'], true) || (stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false);

if (!mk_csrf_ok()) {
    if ($wantsJson) ob_json(['ok' => false, 'error' => 'Session expired. Please refresh and try again.'], 403);
    flashError('Your session expired. Please refresh the page and try again.');
    $back = mk_safe_next($_POST['back'] ?? '');
    if ($back !== '') ob_redirect(strpos($back, 'public/') === 0 ? $back : 'public/' . $back);
    if (in_array($do, ['google_reviews_decide', 'run_migrations'], true) || nu_is_staff()) ob_redirect('public/operations.php');
    ob_redirect('public/provider_onboarding.php');
}

try {
    switch ($do) {
        // ---------- 1. Send SMS OTP (JSON) ----------
        case 'otp_send': {
            $ip = ob_client_ip();
            if (!ob_rate_limit_check('sotp_ip_1h:' . $ip, 5, 3600)) {
                throw new MkError('Too many verification code requests from this network. Please try again later.');
            }
            $purpose = in_array($_POST['purpose'] ?? 'signup', ['signup', 'login', 'verify'], true)
                ? (string) $_POST['purpose'] : 'signup';
            $phone = ob_phone_normalize($_POST['phone_code'] ?? '+1', $_POST['phone'] ?? '');
            if ($purpose === 'login') {
                $existing = ob_find_user_by_phone($phone);
                if (!$existing || in_array($existing['role'] ?? '', STAFF_ROLES, true) || ($existing['status'] ?? 'active') === 'suspended') {
                    // Uniform response prevents account enumeration and keeps staff off passwordless login.
                    ob_json(['ok' => true, 'sent' => true, 'sandbox' => false, 'phone' => $phone]);
                }
            }
            $res = ob_otp_send($phone, $purpose);
            ob_json(['ok' => true] + $res);
        }

        // ---------- 2. Passwordless SMS OTP Login ----------
        case 'otp_login': {
            nu_recaptcha_require('login_otp');
            $phone = ob_phone_normalize($_POST['phone_code'] ?? '+1', $_POST['phone'] ?? '');
            $code  = (string) ($_POST['otp'] ?? '');
            ob_otp_verify($phone, $code, 'login');
            $user = ob_find_user_by_phone($phone);
            if (!$user || in_array($user['role'] ?? '', STAFF_ROLES, true)) {
                throw new MkError('Invalid phone number or verification code.');
            }
            if (($user['status'] ?? 'active') === 'suspended') {
                throw new MkError('Your account has been suspended. Please contact support.');
            }
            ob_user_update($user['id'], ['phone_verified' => 1]);
            session_regenerate_id(true);
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['role']      = $user['role'];
            $_SESSION['theme']     = $user['theme_preference'] ?? 'light';
            $_SESSION['user_name'] = $user['name'];
            $next = mk_safe_next($_POST['next'] ?? '');
            if ($next !== '') {
                ob_redirect(strpos($next, 'public/') === 0 ? $next : 'public/' . $next);
            }
            redirectByRole($user['role']);
            exit;
        }

        // ---------- 2b. Send Email OTP (JSON) ----------
        case 'email_otp_send': {
            if (trim((string) ($_POST['website_url'] ?? '')) !== '' || trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')) === '') {
                throw new MkError('Unable to send verification code right now.');
            }
            $ip = ob_client_ip();
            if (!ob_rate_limit_check('eotp_ip_1h:' . $ip, 5, 3600)) {
                throw new MkError('Too many email code requests from this network. Please wait a while and try again.');
            }
            $purpose = in_array($_POST['purpose'] ?? 'login', ['signup', 'login', 'verify'], true)
                ? (string) $_POST['purpose'] : 'login';
            $email = strtolower(trim((string) filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL)));
            if ($email === '' || ob_is_placeholder_email($email)) {
                throw new MkError('Enter a valid email address.');
            }
            if (!ob_rate_limit_check('eotp_em_30s:' . hash('sha256', $email), 1, 30)
                || !ob_rate_limit_check('eotp_em_1h:' . hash('sha256', $email), 3, 3600)) {
                throw new MkError('Please wait before requesting another code for this email address.');
            }
            $userName = trim((string) ($_POST['name'] ?? ''));
            if ($purpose === 'login') {
                $existing = ob_find_user_by_email($email);
                if (!$existing || in_array($existing['role'] ?? '', STAFF_ROLES, true) || ($existing['status'] ?? 'active') === 'suspended') {
                    // Uniform response prevents account enumeration and blocks staff passwordless OTP.
                    ob_json(['ok' => true, 'sent' => true, 'sandbox' => false, 'email' => $email]);
                }
                $userName = (string) ($existing['name'] ?? '');
            } elseif ($purpose === 'verify' && isset($_SESSION['user_id'])) {
                $u = ob_user_get(mk_uid());
                if ($u) $userName = (string) ($u['name'] ?? '');
            }
            $res = ob_email_otp_send($email, $purpose, $userName);
            ob_json(['ok' => true] + $res);
        }

        // ---------- 2c. Passwordless Email OTP Login ----------
        case 'email_otp_login': {
            nu_recaptcha_require('login_otp');
            $email = strtolower(trim((string) filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL)));
            $code  = (string) ($_POST['otp'] ?? '');
            ob_email_otp_verify($email, $code, 'login');
            $user = ob_find_user_by_email($email);
            if (!$user || in_array($user['role'] ?? '', STAFF_ROLES, true)) {
                throw new MkError('Invalid email address or verification code.');
            }
            if (($user['status'] ?? 'active') === 'suspended') {
                throw new MkError('Your account has been suspended. Please contact support.');
            }
            ob_user_update($user['id'], ['email_verified' => 1, 'email_verified_at' => '@now']);
            session_regenerate_id(true);
            $_SESSION['user_id']   = $user['id'];
            $_SESSION['role']      = $user['role'];
            $_SESSION['theme']     = $user['theme_preference'] ?? 'light';
            $_SESSION['user_name'] = $user['name'];
            $next = mk_safe_next($_POST['next'] ?? '');
            if ($next !== '') {
                ob_redirect(strpos($next, 'public/') === 0 ? $next : 'public/' . $next);
            }
            redirectByRole($user['role']);
            exit;
        }

        // ---------- 2d. Logged-in Profile / Hub: Verify Email via 6-digit OTP ----------
        case 'verify_email_otp': {
            if (!isset($_SESSION['user_id'])) ob_redirect('public/login.php');
            ob_ensure_users_schema();
            $uid = mk_uid();
            $u = ob_user_get($uid);
            if (!$u || empty($u['email']) || ob_is_placeholder_email($u['email'])) {
                throw new MkError('Add an email address first.');
            }
            ob_email_otp_verify($u['email'], (string) ($_POST['otp'] ?? ''), 'verify');
            ob_user_update($uid, ['email_verified' => 1, 'email_verified_at' => '@now', 'verification_token' => null]);
            unset($_SESSION['ob_last_verify_link'], $_SESSION['ob_last_email_otp']);
            mk_audit('email.verified_otp', 'user', $uid, $u['email'], $uid, mk_role());
            flashSuccess('Email address verified!');
            $back = mk_safe_next($_POST['back'] ?? '');
            if ($back !== '') ob_redirect(strpos($back, 'public/') === 0 ? $back : 'public/' . $back);
            ob_redirect(nu_role() === 'provider' ? 'public/contractor_setup.php?tab=contact' : 'public/profile.php#verification');
        }

        // ---------- 3. Provider Onboarding Step 1 (Account + Trade + City + Phone OTP) ----------
        case 'provider_step1': {
            ob_bot_guard_verify(2);
            nu_recaptcha_require('register_provider');
            if (!ob_rate_limit_check('signup_ip_1h:' . ob_client_ip(), 3, 3600)) {
                throw new MkError('Too many signup attempts from this network. Please try again later.');
            }
            $name     = trim((string) ($_POST['name'] ?? ''));
            $email    = filter_var(strtolower(trim((string) ($_POST['email'] ?? ''))), FILTER_VALIDATE_EMAIL);
            $password = (string) ($_POST['password'] ?? '');
            $city     = mk_clean($_POST['primary_city'] ?? '', 120);
            $areas    = mk_clean($_POST['service_areas'] ?? '', 255);
            $services = array_values(array_intersect(
                array_map('trim', (array) ($_POST['services'] ?? [])),
                array_keys(ob_provider_services())
            ));
            $terms    = !empty($_POST['agree_terms']);

            if (mb_strlen($name) < 2) throw new MkError('Enter your full legal name (it must match your Government ID).');
            if (!$services) throw new MkError('Select at least one service you provide.');
            if (mb_strlen($city) < 2) throw new MkError('Select the primary city you operate in.');
            if (!$email) throw new MkError('Enter a valid email address.');
            if (!$terms) throw new MkError('You must agree to the Terms and Conditions to continue.');

            $pwErrs = [];
            if (strlen($password) < 8)              $pwErrs[] = 'at least 8 characters';
            if (!preg_match('/[A-Z]/', $password))  $pwErrs[] = 'an uppercase letter';
            if (!preg_match('/[a-z]/', $password))  $pwErrs[] = 'a lowercase letter';
            if (!preg_match('/[0-9]/', $password))  $pwErrs[] = 'a number';
            if (!preg_match('/[\W_]/', $password))  $pwErrs[] = 'a symbol';
            if ($pwErrs) throw new MkError('Password must include ' . implode(', ', $pwErrs) . '.');

            // Ensure email is unique BEFORE consuming the SMS OTP
            $chk = mk_db()->prepare('SELECT id FROM `users` WHERE `email` = ? LIMIT 1');
            $chk->execute([$email]);
            if ($chk->fetch()) throw new MkError('That email address is already registered. Try signing in instead.');

            $phone = ob_phone_normalize($_POST['phone_code'] ?? '+1', $_POST['phone'] ?? '');
            $verifyMethod = (string) ($_POST['verify_method'] ?? 'sms');
            $skipVerify = !empty($_POST['skip_verify']) || $verifyMethod === 'skip';
            $phoneVerified = 0;
            $emailVerified = 0;

            if ($verifyMethod === 'email' && !$skipVerify) {
                ob_email_otp_verify($email, (string) ($_POST['email_otp'] ?? ''), 'signup');
                $emailVerified = 1;
            } elseif (!$skipVerify) {
                ob_otp_verify($phone, (string) ($_POST['otp'] ?? ''), 'signup');
                $phoneVerified = 1;
            }

            $parts = preg_split('/\s+/', $name, 2);
            $first = $parts[0] ?? $name;
            $last  = $parts[1] ?? null;
            $hashed = password_hash($password, PASSWORD_DEFAULT);

            $stmt = mk_db()->prepare("INSERT INTO `users` (`name`, `email`, `password`, `role`, `firstname`, `lastname`) VALUES (?, ?, ?, 'provider', ?, ?)");
            $stmt->execute([$name, $email, $hashed, $first, $last]);
            $uid = (int) mk_db()->lastInsertId();

            $svcCatalog = ob_provider_services();
            $primaryProfession = $svcCatalog[$services[0]]['name'] ?? 'Service Provider';
            $location = $city . ($areas !== '' ? ' · ' . $areas : '');
            $userUpdate = [
                'phone'               => $phone,
                'phone_verified'      => $phoneVerified,
                'location'            => $location,
                'profession'          => $primaryProfession,
                'verification_status' => 'pending',
                'provider_status'     => 'pending',
                'contact_info'        => $phone,
                'professional_data'   => json_encode([
                    'services'      => $services,
                    'primary_city'  => $city,
                    'service_areas' => $areas,
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ];
            if ($emailVerified) {
                $userUpdate['email_verified'] = 1;
                $userUpdate['email_verified_at'] = '@now';
            }
            ob_user_update($uid, $userUpdate);

            // Create contractor_profiles draft synced with live marketplace trades
            if (mk_ready()) {
                mk_profile_ensure($uid);
                $liveTrades = array_values(array_intersect($services, ['snow-removal', 'mobile-mechanics']));
                mk_db()->prepare('UPDATE contractor_profiles SET trades = ?, base_address = ? WHERE user_id = ?')
                    ->execute([implode(',', $liveTrades), $city, $uid]);
                mk_audit('provider.registered', 'user', $uid, implode(',', $services) . ' @ ' . $city, $uid, 'provider');
            }

            // Issue email verification token if email wasn't already verified via OTP
            if (!$emailVerified) {
                ob_email_send_verification($uid);
            }

            // Log provider straight in so Steps 2 & 3 continue seamlessly
            session_regenerate_id(true);
            $_SESSION['user_id']   = $uid;
            $_SESSION['role']      = 'provider';
            $_SESSION['theme']     = 'light';
            $_SESSION['user_name'] = $name;

            if ($phoneVerified) {
                flashSuccess('Account created and phone verified! Next, add your profile photo and links.');
            } elseif ($emailVerified) {
                flashSuccess('Account created and email verified! You can verify your phone anytime in Verification Hub.');
            } else {
                flashSuccess('Account created! Check your email to verify, and verify your phone anytime in Verification Hub.');
            }
            ob_redirect('public/provider_onboarding.php?step=2');
        }

        // ---------- 4. Provider Onboarding Step 2 (Profile Picture + Bio + Social Links) ----------
        case 'provider_step2': {
            if (!isset($_SESSION['user_id']) || nu_role() !== 'provider') {
                flashError('Please sign in as a provider first.');
                ob_redirect('public/login.php');
            }
            $uid = mk_uid();
            if (!empty($_POST['skip_step'])) {
                ob_redirect('public/provider_onboarding.php?step=3');
            }

            if (!empty($_FILES['avatar']) && (int) ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                ob_avatar_store($uid, 'avatar');
            }

            $social = ob_validate_social_urls($_POST);
            $years  = ($_POST['years_experience'] ?? '') !== '' ? max(0, min(60, (int) $_POST['years_experience'])) : null;
            $bio    = mk_clean($_POST['professional_bio'] ?? '', 1500);
            $head   = mk_clean($_POST['headline'] ?? '', 160);
            $equip  = mk_clean($_POST['equipment'] ?? '', 255);

            ob_user_update($uid, [
                'years_experience' => $years,
                'professional_bio' => $bio,
            ]);
            ob_prof_data_merge($uid, $social + [
                'years_experience' => $years,
                'professional_bio' => $bio,
            ]);

            if (mk_ready()) {
                mk_profile_ensure($uid);
                mk_db()->prepare('UPDATE contractor_profiles SET headline = ?, about = ?, equipment = ? WHERE user_id = ?')
                    ->execute([$head, $bio, $equip, $uid]);
            }

            flashSuccess('Profile photo and links saved. One last optional step: Google Reviews.');
            ob_redirect('public/provider_onboarding.php?step=3');
        }

        // ---------- 5. Provider Onboarding Step 3 (Google Reviews Import) ----------
        case 'provider_step3': {
            if (!isset($_SESSION['user_id']) || nu_role() !== 'provider') {
                flashError('Please sign in as a provider first.');
                ob_redirect('public/login.php');
            }
            $uid = mk_uid();
            if (!empty($_POST['skip_step'])) {
                ob_prof_data_merge($uid, ['google_reviews_status' => 'skipped']);
                flashSuccess('Now upload your verification documents to activate your provider account.');
                ob_redirect('public/contractor_setup.php?tab=identity');
            }
            ob_google_reviews_save(
                $uid,
                $_POST['google_business_name'] ?? '',
                $_POST['google_maps_url'] ?? '',
                $_POST['google_place_id'] ?? ''
            );
            flashSuccess('Google Business submitted for verification (usually within 24 hours). Complete your ID & insurance below.');
            ob_redirect('public/contractor_setup.php?tab=identity');
        }

        // ---------- 6. Verification Hub / Client Profile: Verify Phone OTP ----------
        case 'verify_phone': {
            if (!isset($_SESSION['user_id'])) ob_redirect('public/login.php');
            ob_ensure_users_schema();
            $uid = mk_uid();
            $phone = ob_phone_normalize($_POST['phone_code'] ?? '+1', $_POST['phone'] ?? '');
            ob_otp_verify($phone, (string) ($_POST['otp'] ?? ''), 'verify');
            ob_user_update($uid, ['phone' => $phone, 'phone_verified' => 1, 'contact_info' => $phone]);
            mk_audit('phone.verified', 'user', $uid, $phone, $uid, mk_role());
            flashSuccess('Phone number verified.');
            $back = mk_safe_next($_POST['back'] ?? '');
            if ($back !== '') ob_redirect(strpos($back, 'public/') === 0 ? $back : 'public/' . $back);
            ob_redirect(nu_role() === 'provider' ? 'public/contractor_setup.php?tab=contact' : 'public/profile.php#verification');
        }

        // ---------- 7. Verification Hub / Client Profile: Resend Verification Email ----------
        case 'resend_email': {
            if (!isset($_SESSION['user_id'])) ob_redirect('public/login.php');
            ob_ensure_users_schema();
            $uid = mk_uid();
            $u = ob_user_get($uid);
            if (!$u || ob_is_placeholder_email($u['email'] ?? '')) {
                throw new MkError('Add an email address in Profile Settings first.');
            }
            if (!ob_rate_limit_check('resend_u_60s:' . $uid, 1, 60)
                || !ob_rate_limit_check('resend_u_1h:' . $uid, 3, 3600)) {
                throw new MkError('Please wait at least 60 seconds before requesting another verification email.');
            }
            if (!ob_email_send_verification($uid)) {
                throw new MkError('Could not send verification email right now. Please try again shortly.');
            }
            flashSuccess('Verification email sent. Please check your inbox.');
            $back = mk_safe_next($_POST['back'] ?? '');
            if ($back !== '') ob_redirect(strpos($back, 'public/') === 0 ? $back : 'public/' . $back);
            ob_redirect(nu_role() === 'provider' ? 'public/contractor_setup.php?tab=contact' : 'public/profile.php#verification');
        }

        // ---------- 7b. Client 3-Step Signup (Email + Password, Email OTP, OR SMS OTP) ----------
        case 'client_signup': {
            ob_bot_guard_verify(2);
            nu_recaptcha_require('register_client');
            if (!ob_rate_limit_check('signup_ip_1h:' . ob_client_ip(), 3, 3600)) {
                throw new MkError('Too many signup attempts from this network. Please try again later.');
            }
            ob_ensure_users_schema();
            $rawMode = (string) ($_POST['signup_mode'] ?? 'email');
            $mode   = in_array($rawMode, ['email', 'email_otp', 'otp'], true) ? $rawMode : 'email';
            $name   = trim((string) ($_POST['name'] ?? ''));
            $city   = mk_clean($_POST['city'] ?? '', 120);
            $postal = ob_postal_normalize($_POST['postal_code'] ?? '');
            $terms  = !empty($_POST['agree_terms']);
            $next   = mk_safe_next($_POST['next'] ?? '');

            if (mb_strlen($name) < 2) throw new MkError('Enter your full name to create your account.');
            if (!$terms) throw new MkError('You must agree to Nuahn’s Terms & Conditions and Privacy Policy.');

            $phone = '';
            $phoneVerified = 0;
            $emailVerified = 0;
            $email = '';
            $hashed = '';
            $hasRealEmail = false;

            if ($mode === 'email_otp') {
                $validEmail = strtolower(trim((string) filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL)));
                if (!$validEmail) throw new MkError('Enter a valid email address.');
                ob_email_otp_verify($validEmail, (string) ($_POST['email_otp'] ?? ''), 'signup');
                $emailVerified = 1;

                // If client account already exists for this email, sign them straight in!
                $existing = ob_find_user_by_email($validEmail);
                if ($existing) {
                    if (($existing['status'] ?? 'active') === 'suspended') {
                        throw new MkError('Your account has been suspended. Please contact support.');
                    }
                    if (($existing['role'] ?? '') !== 'client') {
                        throw new MkError('That email belongs to a provider or staff account. Sign in with Email OTP on the Sign in page.');
                    }
                    ob_user_update($existing['id'], ['email_verified' => 1, 'email_verified_at' => '@now']);
                    session_regenerate_id(true);
                    $_SESSION['user_id']   = $existing['id'];
                    $_SESSION['role']      = $existing['role'];
                    $_SESSION['theme']     = $existing['theme_preference'] ?? 'light';
                    $_SESSION['user_name'] = $existing['name'];
                    flashSuccess('Welcome back! Signed in with your verified email.');
                    if ($next !== '') ob_redirect(strpos($next, 'public/') === 0 ? $next : 'public/' . $next);
                    ob_redirect('public/client_home.php');
                }
                $email = $validEmail;
                $hasRealEmail = true;
                $hashed = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
                $rawPhone = trim((string) ($_POST['phone'] ?? ''));
                if ($rawPhone !== '') $phone = ob_phone_normalize($_POST['phone_code'] ?? '+1', $rawPhone);
            } elseif ($mode === 'otp') {
                $phone = ob_phone_normalize($_POST['phone_code'] ?? '+1', $_POST['phone'] ?? '');
                ob_otp_verify($phone, (string) ($_POST['otp'] ?? ''), 'signup');
                $phoneVerified = 1;

                // Unified OTP UX (matching UrbanTasker): if a client already exists for this phone, sign them right in
                $existing = ob_find_user_by_phone($phone);
                if ($existing) {
                    if (($existing['status'] ?? 'active') === 'suspended') {
                        throw new MkError('Your account has been suspended. Please contact support.');
                    }
                    if (($existing['role'] ?? '') !== 'client') {
                        throw new MkError('That phone number belongs to an existing provider or team account. Sign in with SMS OTP on the Sign in page.');
                    }
                    ob_user_update($existing['id'], ['phone_verified' => 1]);
                    session_regenerate_id(true);
                    $_SESSION['user_id']   = $existing['id'];
                    $_SESSION['role']      = $existing['role'];
                    $_SESSION['theme']     = $existing['theme_preference'] ?? 'light';
                    $_SESSION['user_name'] = $existing['name'];
                    flashSuccess('Welcome back! Signed in with your verified phone.');
                    if ($next !== '') ob_redirect(strpos($next, 'public/') === 0 ? $next : 'public/' . $next);
                    ob_redirect('public/client_home.php');
                }

                $rawEmail = trim((string) ($_POST['email'] ?? ''));
                if ($rawEmail !== '') {
                    $validEmail = filter_var($rawEmail, FILTER_VALIDATE_EMAIL);
                    if (!$validEmail) throw new MkError('Enter a valid email address, or leave it blank for now.');
                    $chk = mk_db()->prepare('SELECT id FROM `users` WHERE `email` = ? LIMIT 1');
                    $chk->execute([$validEmail]);
                    if ($chk->fetch()) throw new MkError('That email address is already registered. Try signing in instead.');
                    $email = $validEmail;
                    $hasRealEmail = true;
                } else {
                    $digits = preg_replace('/\D+/', '', $phone);
                    $email = 'phone_' . $digits . '@phone.nuahn.local';
                }
                $hashed = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
            } else {
                $validEmail = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
                if (!$validEmail) throw new MkError('Enter a valid email address.');
                $password = (string) ($_POST['password'] ?? '');
                $confirm  = (string) ($_POST['confirm_password'] ?? '');
                if ($password !== $confirm) throw new MkError('Passwords do not match.');
                $pwErrs = [];
                if (strlen($password) < 8)              $pwErrs[] = 'at least 8 characters';
                if (!preg_match('/[A-Z]/', $password))  $pwErrs[] = 'an uppercase letter';
                if (!preg_match('/[a-z]/', $password))  $pwErrs[] = 'a lowercase letter';
                if (!preg_match('/[0-9]/', $password))  $pwErrs[] = 'a number';
                if (!preg_match('/[\W_]/', $password))  $pwErrs[] = 'a symbol';
                if ($pwErrs) throw new MkError('Password must include ' . implode(', ', $pwErrs) . '.');

                $chk = mk_db()->prepare('SELECT id FROM `users` WHERE `email` = ? LIMIT 1');
                $chk->execute([$validEmail]);
                if ($chk->fetch()) throw new MkError('That email address is already registered. Try signing in instead.');

                $email = $validEmail;
                $hasRealEmail = true;
                $hashed = password_hash($password, PASSWORD_DEFAULT);

                // Phone is OPTIONAL on email signup; if provided AND OTP entered (and not skipped), verify it now
                $rawPhone = trim((string) ($_POST['phone'] ?? ''));
                $otpCode  = trim((string) ($_POST['otp'] ?? ''));
                $skipPhone = !empty($_POST['skip_phone']);
                if ($rawPhone !== '') {
                    $phone = ob_phone_normalize($_POST['phone_code'] ?? '+1', $rawPhone);
                    if (!$skipPhone && $otpCode !== '') {
                        ob_otp_verify($phone, $otpCode, 'signup');
                        $phoneVerified = 1;
                    }
                }
            }

            $parts = preg_split('/\s+/', $name, 2);
            $first = $parts[0] ?? $name;
            $last  = $parts[1] ?? null;

            $stmt = mk_db()->prepare("INSERT INTO `users` (`name`, `email`, `password`, `role`, `firstname`, `lastname`) VALUES (?, ?, ?, 'client', ?, ?)");
            $stmt->execute([$name, $email, $hashed, $first, $last]);
            $uid = (int) mk_db()->lastInsertId();

            $location = trim($city . ($city !== '' && $postal !== '' ? ' · ' : '') . $postal);
            $meta = [];
            if ($city !== '')   $meta['city'] = $city;
            if ($postal !== '') $meta['postal_code'] = $postal;

            ob_user_update($uid, [
                'phone'             => $phone !== '' ? $phone : null,
                'phone_verified'    => $phoneVerified,
                'email_verified'    => $emailVerified,
                'email_verified_at' => $emailVerified ? '@now' : null,
                'location'          => $location !== '' ? $location : null,
                'contact_info'      => $phone !== '' ? $phone : ($hasRealEmail ? $email : null),
                'professional_data' => $meta ? json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
            ]);

            if ($hasRealEmail && !$emailVerified) {
                ob_email_send_verification($uid);
            }
            if (mk_ready()) {
                mk_audit('client.registered', 'user', $uid, $mode . ($location !== '' ? ' @ ' . $location : ''), $uid, 'client');
            }

            // Auto-sign the client in immediately (eliminates forced second login!)
            session_regenerate_id(true);
            $_SESSION['user_id']   = $uid;
            $_SESSION['role']      = 'client';
            $_SESSION['theme']     = 'light';
            $_SESSION['user_name'] = $name;

            if ($next !== '') {
                flashSuccess('Account created! Your saved request is ready to send.');
                ob_redirect(strpos($next, 'public/') === 0 ? $next : 'public/' . $next);
            }
            flashSuccess($phoneVerified ? 'Welcome to Nuahn! Your account is ready and phone is verified.' : 'Welcome to Nuahn! Your account is ready.');
            ob_redirect('public/client_home.php');
        }

        // ---------- 7c. Client Profile: Add or Update Email & Send Verification ----------
        case 'update_client_email': {
            if (!isset($_SESSION['user_id'])) ob_redirect('public/login.php');
            ob_ensure_users_schema();
            $uid = mk_uid();
            if (!ob_rate_limit_check('resend_u_60s:' . $uid, 1, 60)
                || !ob_rate_limit_check('resend_u_1h:' . $uid, 3, 3600)) {
                throw new MkError('Please wait a minute before updating and re-verifying your email again.');
            }
            $email = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
            if (!$email) throw new MkError('Enter a valid email address.');
            $chk = mk_db()->prepare('SELECT id FROM `users` WHERE `email` = ? AND `id` != ? LIMIT 1');
            $chk->execute([$email, $uid]);
            if ($chk->fetch()) throw new MkError('That email address is already linked to another account.');
            ob_user_update($uid, [
                'email'             => $email,
                'email_verified'    => 0,
                'email_verified_at' => null,
            ]);
            ob_email_send_verification($uid);
            flashSuccess('Email updated! Open the verification link to confirm your address.');
            ob_redirect('public/profile.php#verification');
        }

        // ---------- 8. Verification Hub: Save Licence / Insurance / Certification Metadata ----------
        case 'save_credentials': {
            if (!isset($_SESSION['user_id']) || nu_role() !== 'provider') ob_redirect('public/login.php');
            $uid = mk_uid();
            $p = mk_ready() ? mk_profile($uid) : null;
            if ($p && in_array((string) ($p['vetting_status'] ?? ''), ['pending', 'in_review'], true)) {
                throw new MkError('Your application is under review and cannot be edited right now.', 409);
            }
            $tab = in_array($_POST['tab'] ?? 'licence', ['licence', 'insurance'], true) ? (string) $_POST['tab'] : 'licence';
            $fields = [];
            $pdPatch = [];
            if ($tab === 'licence') {
                $licNum = mk_clean($_POST['license_number'] ?? '', 100);
                $auth   = mk_clean($_POST['issuing_authority'] ?? '', 255);
                $cert   = mk_clean($_POST['certification_number'] ?? '', 100);
                $exp    = trim((string) ($_POST['license_expiry'] ?? ''));
                $expVal = preg_match('/^\d{4}-\d{2}-\d{2}$/', $exp) ? $exp : null;
                $fields = [
                    'license_number'       => $licNum,
                    'issuing_authority'    => $auth,
                    'certification_number' => $cert,
                    'license_expiry'       => $expVal,
                ];
                $pdPatch = $fields;
            } else {
                $insNum = mk_clean($_POST['insurance_number'] ?? '', 100);
                $fields = ['insurance_number' => $insNum];
                $pdPatch = $fields;
            }
            ob_user_update($uid, $fields);
            ob_prof_data_merge($uid, $pdPatch);
            flashSuccess(ucfirst($tab) . ' details saved.');
            ob_redirect('public/contractor_setup.php?tab=' . $tab);
        }

        // ---------- 9. Verification Hub: Upload Selfie Photo (manual fallback) ----------
        case 'upload_selfie': {
            if (!isset($_SESSION['user_id']) || nu_role() !== 'provider') ob_redirect('public/login.php');
            ob_ensure_users_schema();
            $uid = mk_uid();
            $u = ob_user_get($uid);
            $p = mk_ready() ? mk_profile($uid) : null;
            if ($p && in_array((string) ($p['vetting_status'] ?? ''), ['pending', 'in_review', 'approved'], true)) {
                throw new MkError('Your identity check is locked while your application is under review or approved.', 409);
            }
            if ($u && ob_provider_identity_verified($u, $p)) {
                throw new MkError('Your identity is already verified.', 409);
            }
            ob_selfie_store($uid, 'selfie');
            flashSuccess('Selfie uploaded for identity verification.');
            ob_redirect('public/contractor_setup.php?tab=identity');
        }

        // ---------- 9b. Verification Hub: Start Stripe Identity Biometric Verification ----------
        case 'stripe_identity_start': {
            if (!isset($_SESSION['user_id']) || nu_role() !== 'provider') ob_redirect('public/login.php');
            require_once __DIR__ . '/../services/StripeIdentityService.php';
            ob_ensure_users_schema();
            $uid = mk_uid();
            $u = ob_user_get($uid);
            if (!$u) ob_redirect('public/login.php');

            if (empty($_POST['biometric_consent'])) {
                throw new MkError('Please confirm your consent for biometric ID and live selfie verification before continuing.');
            }
            if (!empty($u['identity_verified']) && (string) ($u['stripe_identity_status'] ?? '') === 'verified') {
                flashSuccess('Your identity is already verified with Stripe Identity — your Verified badge is active.');
                ob_redirect('public/contractor_setup.php?tab=identity');
            }

            $svc = new StripeIdentityService();
            if (!$svc->isConfigured()) {
                throw new MkError('Stripe Identity is not configured yet. Ask a superadmin to add Stripe API keys in Operations -> Settings, or upload your Government ID below for manual review.');
            }

            // If a live session already exists and is still open without an error, reuse it instead of creating a duplicate billable session
            $existingId = trim((string) ($u['stripe_identity_session_id'] ?? ''));
            $forceNew   = !empty($_POST['force_new']);
            if (!$forceNew && $existingId !== '' && StripeIdentityService::isValidSessionId($existingId)) {
                $existing = $svc->retrieveVerificationSession($existingId);
                if (!empty($existing['ok']) && is_array($existing['session'] ?? null)) {
                    $sess = $existing['session'];
                    $st = (string) ($sess['status'] ?? '');
                    if ($st === 'verified') {
                        StripeIdentityService::applySessionResult(mk_db(), $uid, $sess, 'return');
                        flashSuccess('Your identity is verified! Your Verified badge is now live for clients.');
                        ob_redirect('public/contractor_setup.php?tab=identity');
                    }
                    if ($st === 'processing') {
                        StripeIdentityService::applySessionResult(mk_db(), $uid, $sess, 'return');
                        flashSuccess('Your identity verification is currently processing with Stripe. Check back in a moment.');
                        ob_redirect('public/contractor_setup.php?tab=identity');
                    }
                    if ($st === 'requires_input' && empty($sess['last_error']) && !empty($sess['url']) && StripeIdentityService::isSafeHostedUrl((string) $sess['url'])) {
                        header('Location: ' . $sess['url'], true, 303);
                        exit;
                    }
                }
            }

            if (!ob_rate_limit_check('idv_u_1h:' . $uid, 5, 3600)) {
                throw new MkError('Too many verification attempts in the last hour. Please wait a bit before starting a new session.');
            }

            $returnUrl = ob_abs_url('public/contractor_setup.php?tab=identity&identity_return=1');
            $idem = 'idv-' . $uid . '-' . ($forceNew ? bin2hex(random_bytes(6)) : (string) floor(time() / 60));
            $res = $svc->createVerificationSession($uid, $returnUrl, [
                'email'           => (string) ($u['email'] ?? ''),
                'idempotency_key' => $idem,
            ]);
            if (empty($res['ok']) || empty($res['url']) || !StripeIdentityService::isSafeHostedUrl((string) $res['url'])) {
                throw new MkError((string) ($res['message'] ?? 'Unable to start Stripe Identity verification right now. Please try again.'));
            }

            ob_user_update($uid, [
                'stripe_identity_session_id' => (string) $res['id'],
                'stripe_identity_status'     => (string) ($res['status'] ?? 'requires_input'),
            ]);
            ob_prof_data_merge($uid, [
                'stripe_identity_status'     => (string) ($res['status'] ?? 'requires_input'),
                'stripe_identity_last_error' => '',
                'stripe_identity_consent_at' => date('Y-m-d H:i:s'),
            ]);
            mk_audit('identity.stripe_started', 'user', $uid, (string) $res['id'], $uid, 'provider');

            header('Location: ' . $res['url'], true, 303);
            exit;
        }

        // ---------- 9c. Verification Hub: Refresh Stripe Identity Session Status ----------
        case 'stripe_identity_refresh': {
            if (!isset($_SESSION['user_id']) || nu_role() !== 'provider') ob_redirect('public/login.php');
            require_once __DIR__ . '/../services/StripeIdentityService.php';
            ob_ensure_users_schema();
            $uid = mk_uid();
            $u = ob_user_get($uid);
            $sid = trim((string) ($u['stripe_identity_session_id'] ?? ''));
            if ($sid === '' || !StripeIdentityService::isValidSessionId($sid)) {
                throw new MkError('No Stripe Identity verification session found yet. Start verification below.');
            }
            $svc = new StripeIdentityService();
            $res = $svc->retrieveVerificationSession($sid);
            if (empty($res['ok']) || !is_array($res['session'] ?? null)) {
                throw new MkError((string) ($res['message'] ?? 'Could not refresh verification status right now.'));
            }
            $sync = StripeIdentityService::applySessionResult(mk_db(), $uid, $res['session'], 'refresh');
            if ($sync['status'] === 'verified') {
                flashSuccess('Identity verified! Your Verified badge is now displayed to clients.');
            } elseif ($sync['status'] === 'processing') {
                flashSuccess('Stripe is still reviewing your live ID and selfie. Refresh again in a moment.');
            } elseif ($sync['reason'] !== '') {
                flashError($sync['reason']);
            } else {
                flashError('Verification is not complete yet. Click below to finish your ID and live selfie check.');
            }
            ob_redirect('public/contractor_setup.php?tab=identity');
        }

        // ---------- 10. Verification Hub: Update Avatar & Social Links ----------
        case 'save_social': {
            if (!isset($_SESSION['user_id']) || nu_role() !== 'provider') ob_redirect('public/login.php');
            $uid = mk_uid();
            if (!empty($_FILES['avatar']) && (int) ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                ob_avatar_store($uid, 'avatar');
            }
            $social = ob_validate_social_urls($_POST);
            ob_prof_data_merge($uid, $social);
            flashSuccess('Profile photo and social links updated.');
            ob_redirect('public/contractor_setup.php?tab=contact');
        }

        // ---------- 11. Verification Hub: Link / Resubmit Google Reviews ----------
        case 'save_google_reviews': {
            if (!isset($_SESSION['user_id']) || nu_role() !== 'provider') ob_redirect('public/login.php');
            $uid = mk_uid();
            ob_google_reviews_save(
                $uid,
                $_POST['google_business_name'] ?? '',
                $_POST['google_maps_url'] ?? '',
                $_POST['google_place_id'] ?? ''
            );
            flashSuccess('Google Business submitted for verification (usually within 24 hours).');
            ob_redirect('public/contractor_setup.php?tab=reviews');
        }

        // ---------- 12. Operations Staff: Decide Google Reviews Status ----------
        case 'google_reviews_decide': {
            requireLogin(STAFF_ROLES);
            $targetUid = (int) ($_POST['user_id'] ?? 0);
            $decision  = in_array($_POST['gr_decision'] ?? '', ['approved', 'rejected', 'in_review'], true)
                ? (string) $_POST['gr_decision'] : 'in_review';
            if ($targetUid > 0) {
                ob_prof_data_merge($targetUid, [
                    'google_reviews_status'     => $decision,
                    'google_reviews_checked_at' => date('Y-m-d H:i:s'),
                ]);
                mk_audit('google_reviews.' . $decision, 'user', $targetUid, 'staff decision');
                $grTitle = $decision === 'approved' ? 'Google Business Reviews verified' : ($decision === 'rejected' ? 'Google Business Reviews not approved' : 'Google Business Reviews under review');
                $grBody  = $decision === 'approved' ? 'Your verified Google Business badge is now live on your profile.' : 'Check your Verification Hub for details.';
                try { mk_notify($targetUid, null, 'vetting', $grTitle, $grBody, nu_url('public/contractor_setup.php?tab=reviews')); } catch (Throwable $e) {}
                flashSuccess('Google Reviews status updated to ' . str_replace('_', ' ', $decision) . '.');
            }
            ob_redirect('public/operations.php?view=vetting');
        }

        // ---------- 13. Operations Staff: Run idempotent database/migrations.sql ----------
        case 'run_migrations': {
            requireLogin(STAFF_ROLES);
            $r = ob_run_migrations_file();
            flashSuccess('Database migrations applied (' . (int) $r['users_columns_added'] . ' new user columns added, ' . (int) $r['statements_run'] . ' statements verified).');
            ob_redirect('public/operations.php');
        }

        default:
            throw new MkError('Unknown onboarding action.', 404);
    }
} catch (MkError $e) {
    if ($wantsJson) ob_json(['ok' => false, 'error' => $e->getMessage()], 422);
    flashError($e->getMessage());
    $back = mk_safe_next($_POST['back'] ?? '');
    if ($back !== '') ob_redirect(strpos($back, 'public/') === 0 ? $back : 'public/' . $back);
    if ($do === 'otp_login') ob_redirect('public/login.php?mode=sms_otp');
    if ($do === 'client_signup') ob_redirect('public/register.php');
    if (strpos($do, 'provider_step') === 0) ob_redirect('public/provider_onboarding.php?step=' . substr($do, -1));
    ob_redirect(nu_role() === 'provider' ? 'public/contractor_setup.php' : 'public/profile.php#verification');
} catch (Throwable $e) {
    error_log('onboarding ' . $do . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
    if ($wantsJson) ob_json(['ok' => false, 'error' => 'Something went wrong. Please try again.'], 500);
    flashError('Something went wrong on our side. Please try again.');
    $back = mk_safe_next($_POST['back'] ?? '');
    if ($back !== '') ob_redirect(strpos($back, 'public/') === 0 ? $back : 'public/' . $back);
    ob_redirect(nu_role() === 'provider' ? 'public/contractor_setup.php' : 'public/provider_onboarding.php');
}

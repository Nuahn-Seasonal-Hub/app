<?php
// public/auth.php
require_once("../config/init.php");
include_once("../includes/header.php");
?>

<div class="auth">
  <?php nu_auth_aside('Choose Your Role.', 'Continue as a homeowner to book vetted local pros with escrow protection, or join as an independent seasonal provider.'); ?>

  <section class="auth__main">
    <div class="auth-card">
      <?php nu_auth_head('Welcome to Nuahn', 'Select how you would like to sign in or create an account.'); ?>

      <?php if (isset($_GET['message']) && $_GET['message'] === 'loggedout'): ?>
        <div class="alert alert-success"><?= nu_icon('check-circle-fill') ?> You’ve been logged out successfully.</div>
      <?php endif; ?>
      <?php if (isset($_GET['message']) && $_GET['message'] === 'timeout'): ?>
        <div class="alert alert-info"><?= nu_icon('clock') ?> Your session timed out. Please sign in again.</div>
      <?php endif; ?>
      <?php include_once("../includes/flash.php"); ?>

      <div class="nu-auth-roles">
        <div class="nu-auth-role-box">
          <div class="nu-auth-role-box__top">
            <span class="nu-auth-role-box__ic"><?= nu_lucide('home', 19) ?></span>
            <div>
              <strong style="display:block;font-size:15px">Homeowner / Client</strong>
              <span style="font-size:12px;color:var(--muted)">Book snow clearing, mobile mechanics, and seasonal care with photo proof.</span>
            </div>
          </div>
          <div class="nu-auth-role-box__acts">
            <a href="login.php" class="btn btn-primary btn-sm">Sign in</a>
            <a href="register.php" class="btn btn-soft btn-sm">Create account</a>
          </div>
        </div>

        <div class="nu-auth-role-box">
          <div class="nu-auth-role-box__top">
            <span class="nu-auth-role-box__ic"><?= nu_lucide('wrench', 19) ?></span>
            <div>
              <strong style="display:block;font-size:15px">Service Provider</strong>
              <span style="font-size:12px;color:var(--muted)">Browse open jobs near you, send quotes, and get paid via escrow.</span>
            </div>
          </div>
          <div class="nu-auth-role-box__acts">
            <a href="login.php" class="btn btn-primary btn-sm">Pro sign in</a>
            <a href="provider_onboarding.php" class="btn btn-soft btn-sm">Apply as Pro</a>
          </div>
        </div>
      </div>

      <div class="nu-auth-foot">
        <p class="auth-alt">Staff member? <a href="<?= nu_e(nu_url('admin/index.php')) ?>">Open Admin Portal &rarr;</a></p>
      </div>
    </div>
  </section>
</div>

<?php include_once("../includes/footer.php"); ?>

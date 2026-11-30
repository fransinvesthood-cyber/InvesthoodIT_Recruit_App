<?php
/**
 * ================================================
 * INVESTHOOD IT - Verification Pending Page
 * ================================================
 * Shown after successful registration when email
 * verification is required. Informs the user they
 * need to verify their email before signing in.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

// Guest only — logged-in users should go to their dashboard
require_guest();

// The email that was just registered (stored by auth/register.php)
$pendingEmail = $_SESSION['_verification_email'] ?? null;

if ($pendingEmail === null) {
    // No pending registration — send them to login
    safe_redirect('login.php');
}

$supportEmail = 'support@investhoodit.co.za';
try {
    if (class_exists('SystemSettings', false)) {
        $supportEmail = SystemSettings::get('support_email', $supportEmail);
    }
} catch (Throwable $ex) {
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Verify Your Email - Investhood IT">
  <title>Verify Your Email | Investhood IT</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= url('css/styles.css') ?>">
</head>
<body class="auth-page">

  <main class="auth-main auth-main--split">
    <div class="auth-split">
      <!-- Left Side - Hero / Illustration -->
      <div class="auth-hero">
        <div class="auth-hero__content">
          <div class="auth-hero__icon">
            <i class="fas fa-envelope"></i>
          </div>
          <h1 class="auth-hero__title">Almost There!</h1>
          <p class="auth-hero__text">
            Your account has been created. Please verify your email address before signing in.
          </p>
          <div class="auth-hero__features">
            <span class="auth-hero__feature"><i class="fas fa-check"></i> Check your inbox</span>
            <span class="auth-hero__feature"><i class="fas fa-check"></i> Click the verification link</span>
            <span class="auth-hero__feature"><i class="fas fa-check"></i> Sign in and apply</span>
          </div>
        </div>
      </div>

      <!-- Right Side - Verification Card -->
      <div class="auth-card">
        <div class="auth-card__inner">
          <div class="auth-card__header">
            <h2 class="auth-card__title">Verify Your Email</h2>
            <p class="auth-card__subtitle">
              We sent a verification link to <strong><?= e($pendingEmail) ?></strong>.
            </p>
          </div>

          <?php if (!empty($pendingEmail)): ?>
          <div class="auth-notice" style="border-color:#1a56db;">
            <i class="fas fa-info-circle"></i>
            <div>
              <strong>Check your inbox</strong>
              <span>Open the email from Investhood IT and click the verification link to activate your account.</span>
            </div>
          </div>
          <?php endif; ?>

          <form class="form" id="resendForm" method="POST" action="<?= url('auth/resend-verification.php') ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="email" value="<?= e($pendingEmail) ?>" />

            <div class="form-group">
              <label for="resendEmail" class="form-label">Email Address</label>
              <input type="email" id="resendEmail" name="email" class="form-input" placeholder="you@example.com" value="<?= e($pendingEmail) ?>" required autocomplete="email" />
            </div>

            <button type="submit" class="btn btn--primary btn--full" style="margin-top:1rem;">
              <span class="btn__text">Resend Verification Link <i class="fas fa-arrow-right"></i></span>
            </button>
          </form>

          <div class="auth-footer">
            <p class="auth-footer__text">
              Already verified your email?
              <a href="<?= url('login.php') ?>" class="auth-footer__link">Sign in here</a>
            </p>
            <div class="auth-nav">
              <a href="<?= url('index.php') ?>" class="auth-nav__link"><i class="fas fa-arrow-left"></i> Back to Home</a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </main>

  <?= render_flashes() ?>
  <script src="<?= url('js/script.js') ?>"></script>
</body>
</html>
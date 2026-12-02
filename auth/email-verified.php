<?php
/**
 * ================================================
 * INVESTHOOD IT - Email Verified Page
 * ================================================
 * Shown after the user clicks the verification link
 * in their email. Displays the outcome (verified,
 * already verified, expired, or invalid) using flash
 * messages set by auth/verify_email.php.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

// Guest only — logged-in users should go to their dashboard
require_guest();

// Consume the verification result stored in the session
$verificationResult = $_SESSION['_verification_result'] ?? null;
unset($_SESSION['_verification_result']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Email Verification Result - Investhood IT">
  <title>Email Verification | Investhood IT</title>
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
          <h1 class="auth-hero__title">Email Verification</h1>
          <p class="auth-hero__text">
            Confirm your email address to activate your Investhood IT account.
          </p>
        </div>
      </div>

      <!-- Right Side - Result Card -->
      <div class="auth-card">
        <div class="auth-card__inner">
          <div class="auth-card__header">
            <h2 class="auth-card__title">Verification Result</h2>
            <p class="auth-card__subtitle">Your email verification status below.</p>
          </div>

          <?= render_flashes() ?>

          <?php if ($verificationResult === 'verified' || $verificationResult === 'already_verified'): ?>
            <div class="auth-notice" style="border-color:#10b981;background:#f0fdf4;">
              <i class="fas fa-check-circle" style="color:#10b981;"></i>
              <div>
                <strong>Email Verified Successfully!</strong>
                <span>Your account is now active. You can sign in and start applying for opportunities.</span>
              </div>
            </div>
            <a href="<?= url('login.php') ?>" class="btn btn--primary btn--full" style="margin-top:1rem;">
              <span class="btn__text">Sign In <i class="fas fa-arrow-right"></i></span>
            </a>
          <?php elseif ($verificationResult === 'expired'): ?>
            <div class="auth-notice" style="border-color:#f59e0b;background:#fffbeb;">
              <i class="fas fa-clock" style="color:#f59e0b;"></i>
              <div>
                <strong>Link Expired</strong>
                <span>Your verification link has expired. Please request a new one below.</span>
              </div>
            </div>
            <form class="form" id="resendForm" method="POST" action="<?= url('auth/resend-verification.php') ?>" novalidate>
              <?= csrf_field() ?>
              <button type="submit" class="btn btn--primary btn--full" style="margin-top:1rem;">
                <span class="btn__text">Resend Verification Link <i class="fas fa-arrow-right"></i></span>
              </button>
            </form>
          <?php else: ?>
            <div class="auth-notice" style="border-color:#ef4444;background:#fef2f2;">
              <i class="fas fa-times-circle" style="color:#ef4444;"></i>
              <div>
                <strong>Verification Failed</strong>
                <span>This verification link is invalid. Please request a new one below.</span>
              </div>
            </div>
            <form class="form" id="resendForm" method="POST" action="<?= url('auth/resend-verification.php') ?>" novalidate>
              <?= csrf_field() ?>
              <button type="submit" class="btn btn--primary btn--full" style="margin-top:1rem;">
                <span class="btn__text">Resend Verification Link <i class="fas fa-arrow-right"></i></span>
              </button>
            </form>
          <?php endif; ?>

          <div class="auth-footer">
            <div class="auth-nav">
              <a href="<?= url('index.php') ?>" class="auth-nav__link"><i class="fas fa-arrow-left"></i> Back to Home</a>
              <a href="<?= url('login.php') ?>" class="auth-nav__link">Sign In <i class="fas fa-arrow-right"></i></a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </main>

  <script src="<?= url('js/script.js') ?>"></script>
</body>
</html>
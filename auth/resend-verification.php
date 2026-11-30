<?php
/**
 * ================================================
 * INVESTHOOD IT - Resend Verification Page
 * ================================================
 * Allows users to request a new email verification
 * link. Supports GET (show form) and POST (process
 * the resend request via AuthController).
 */

require_once __DIR__ . '/../includes/bootstrap.php';

// Guest only — logged-in users should go to their dashboard
require_guest();

$email = '';
$message = '';
$messageType = 'info';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF protection
    enforce_csrf();

    $email = $_POST['email'] ?? '';
    $result = AuthController::resendVerification($email);

    if ($result['success']) {
        $messageType = 'success';
        $message = $result['message'];
        $email = ''; // clear the field after successful request
    } else {
        $messageType = 'error';
        $message = $result['message'];
    }

    // Store flash for redirect (PRG pattern)
    set_flash($messageType, $messageType === 'success' ? 'Verification Link Sent' : 'Resend Failed', $message);
    safe_redirect('resend-verification.php');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Resend Verification Email - Investhood IT">
  <title>Resend Verification | Investhood IT</title>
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
          <h1 class="auth-hero__title">Resend Verification</h1>
          <p class="auth-hero__text">
            Didn't receive the verification email? Request a new link below.
          </p>
        </div>
      </div>

      <!-- Right Side - Resend Card -->
      <div class="auth-card">
        <div class="auth-card__inner">
          <div class="auth-card__header">
            <h2 class="auth-card__title">Resend Verification Link</h2>
            <p class="auth-card__subtitle">Enter your email address and we'll send a new verification link.</p>
          </div>

          <?= render_flashes() ?>

          <form class="form" id="resendForm" method="POST" action="" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
              <label for="resendEmail" class="form-label">Email Address <span class="form-label__required">*</span></label>
              <input type="email" id="resendEmail" name="email" class="form-input" placeholder="you@example.com" value="<?= e($email) ?>" required autocomplete="email" />
            </div>

            <button type="submit" class="btn btn--primary btn--full" style="margin-top:1rem;">
              <span class="btn__text">Resend Link <i class="fas fa-arrow-right"></i></span>
            </button>
          </form>

          <div class="auth-footer">
            <p class="auth-footer__text">
              Already have a verified account?
              <a href="<?= url('login.php') ?>" class="auth-footer__link">Sign in here</a>
            </p>
            <div class="auth-nav">
              <a href="<?= url('index.php') ?>" class="auth-nav__link"><i class="fas fa-arrow-left"></i> Back to Home</a>
              <a href="<?= url('register.php') ?>" class="auth-nav__link">Create Account <i class="fas fa-arrow-right"></i></a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </main>

  <script src="<?= url('js/script.js') ?>"></script>
</body>
</html>
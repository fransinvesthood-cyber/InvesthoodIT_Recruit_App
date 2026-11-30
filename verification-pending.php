<?php
/**
 * Email-verification pending state after account registration.
 */
require_once __DIR__ . '/includes/bootstrap.php';

require_guest();

$email = (string) ($_SESSION['_verification_email'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Verify your email address - Investhood IT">
  <title>Verify Your Email | Investhood IT</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous">
  <link rel="stylesheet" href="<?= url('css/styles.css') ?>">
</head>
<body class="auth-page">
  <main class="auth-main">
    <div class="auth-card">
      <div class="auth-card__inner">
        <div class="auth-card__header">
          <div class="auth-hero__icon" style="margin:0 auto 1.25rem;width:76px;height:76px;display:flex;align-items:center;justify-content:center;border-radius:50%;background:rgba(26,86,219,0.12);color:#1a56db;">
            <i class="fas fa-envelope-open-text" style="font-size:1.8rem;"></i>
          </div>
          <h1 class="auth-card__title">Verify your email</h1>
          <p class="auth-card__subtitle">
            Your account is ready. Check your inbox<?= $email !== '' ? ' at <strong>' . e($email) . '</strong>' : '' ?>
            and use the verification link to activate it. The link expires in <?= (int) EMAIL_VERIFY_EXPIRY_HOURS ?> hour<?= EMAIL_VERIFY_EXPIRY_HOURS === 1 ? '' : 's' ?>.
          </p>
        </div>
        <div style="display:flex;flex-direction:column;gap:0.75rem;">
          <a href="<?= url('resend-verification.php') ?>" class="btn btn--primary btn--full">Resend Verification Email</a>
          <a href="<?= url('login.php') ?>" class="btn btn--outline btn--full">Return to Sign In</a>
        </div>
        <div class="auth-footer">
          <p class="auth-footer__text">If you did not create an account, you can ignore the verification email.</p>
          <div class="auth-nav">
            <a href="<?= url('index.php') ?>" class="auth-nav__link"><i class="fas fa-arrow-left"></i> Back to Home</a>
          </div>
        </div>
      </div>
    </div>
  </main>
  <?= render_flashes() ?>
  <script src="<?= url('js/script.js') ?>"></script>
</body>
</html>

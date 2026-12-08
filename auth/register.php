<?php
/**
 * ================================================
 * INVESTHOOD IT - Registration Processor
 * ================================================
 * Handles the registration form POST request.
 * On success, redirects to login with a success
 * message. On failure, returns to the registration
 * page with validation errors.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

// CSRF protection
enforce_csrf();

// Guest only
require_guest();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    safe_redirect('register.php');
}

$result = AuthController::register($_POST);

if ($result['success']) {
    if (empty($result['verification_required'])) {
        set_flash('success', 'Registration Successful!', 'Welcome to the Investhood IT Talent Community. You can now sign in.');
        safe_redirect('login.php');
    } elseif (!empty($result['verification_email_sent'])) {
        $msg = 'Welcome to the Investhood IT Talent Community. Please check your inbox for the verification link before signing in.';
        // Development helper: show the actual verification link when email delivery falls back to local outbox
        if (!empty($result['verification_token'])) {
            $link = url('auth/verify_email.php?token=' . rawurlencode($result['verification_token']));
            $msg .= ' <strong style="color:#1a56db;">Development link:</strong> <a href="' . e($link) . '" style="color:#1a56db;text-decoration:underline;">' . e($link) . '</a>';
        }
        set_flash('success', 'Registration Successful!', $msg);
    } else {
        set_flash('warning', 'Account Created', 'Your account was created, but we could not send the verification email. Use the resend option on the sign-in page to try again.');
    }
    $_SESSION['_verification_email'] = (string) ($result['user']['email'] ?? '');
    safe_redirect('verification-pending.php');
}

// Registration failed — return with errors
if (!empty($result['errors']['general'])) {
    set_flash('error', 'Registration Failed', $result['errors']['general']);
}

// Store errors & old input in session for re-display
$_SESSION['_form_errors']  = $result['errors'];
$_SESSION['_form_old']     = $_POST;
safe_redirect('register.php');


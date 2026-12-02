<?php
/**
 * ================================================
 * INVESTHOOD IT - Email Verification Processor
 * ================================================
 * Verifies a user's email address using the token
 * from the verification link. On success, redirects
 * to a confirmation page. Prevents token reuse.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');

$token = $_GET['token'] ?? '';
$token = is_string($token) ? $token : '';

$result = AuthController::verifyEmail($token);
$state = $result['status'] ?? 'invalid';
$_SESSION['_verification_result'] = $state;

if ($result['success']) {
    $type = $state === 'already_verified' ? 'info' : 'success';
    set_flash($type, $state === 'already_verified' ? 'Email Already Verified' : 'Email Verified!', $result['message']);
} else {
    set_flash($state === 'expired' ? 'warning' : 'error', $state === 'expired' ? 'Link Expired' : 'Verification Failed', $result['message']);
}

safe_redirect('email-verified.php');


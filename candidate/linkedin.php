<?php
/**
 * Candidate-owned LinkedIn profile URL and optional LinkedIn OIDC connection.
 * OAuth tokens are used only during the callback and are never persisted.
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('candidate');

$userId = (int) current_user_id();
if ($userId <= 0) {
    http_response_code(401);
    exit('Authentication required.');
}

const LINKEDIN_ISSUER = 'https://www.linkedin.com/oauth';
const LINKEDIN_DISCOVERY_URL = 'https://www.linkedin.com/oauth/.well-known/openid-configuration';

function linkedin_redirect(string $type, string $message): never
{
    set_flash($type, 'LinkedIn', $message);
    safe_redirect(url('candidate/profile.php#profile-linkedin'));
}

function linkedin_http(string $url, string $method = 'GET', array $headers = [], ?string $body = null): array
{
    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body ?? '',
            'timeout' => 20,
            'ignore_errors' => true,
            'protocol_version' => 1.1,
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
        ],
    ]);
    $response = @file_get_contents($url, false, $context);
    $status = 0;
    foreach (($http_response_header ?? []) as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $m)) {
            $status = (int) $m[1];
        }
    }
    if ($response === false || $status < 200 || $status >= 300) {
        throw new RuntimeException('LinkedIn could not complete the request. HTTP status: ' . $status);
    }
    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('LinkedIn returned an invalid response.');
    }
    return $decoded;
}

function linkedin_base64url_decode(string $value): string|false
{
    $value = strtr($value, '-_', '+/');
    $padding = strlen($value) % 4;
    if ($padding) $value .= str_repeat('=', 4 - $padding);
    return base64_decode($value, true);
}

function linkedin_der_length(int $length): string
{
    if ($length < 0x80) return chr($length);
    $bytes = ltrim(pack('N', $length), "\0");
    return chr(0x80 | strlen($bytes)) . $bytes;
}

function linkedin_der_integer(string $bytes): string
{
    $bytes = ltrim($bytes, "\0");
    if ($bytes === '') $bytes = "\0";
    if ((ord($bytes[0]) & 0x80) !== 0) $bytes = "\0" . $bytes;
    return "\x02" . linkedin_der_length(strlen($bytes)) . $bytes;
}

function linkedin_jwk_to_pem(array $jwk): string
{
    $n = isset($jwk['n']) ? linkedin_base64url_decode((string) $jwk['n']) : false;
    $e = isset($jwk['e']) ? linkedin_base64url_decode((string) $jwk['e']) : false;
    if ($n === false || $e === false) throw new RuntimeException('Invalid LinkedIn signing key.');
    $rsa = "\x30" . linkedin_der_length(strlen(linkedin_der_integer($n) . linkedin_der_integer($e)))
        . linkedin_der_integer($n) . linkedin_der_integer($e);
    $algorithm = hex2bin('300d06092a864886f70d0101010500');
    $bitString = "\x03" . linkedin_der_length(strlen($rsa) + 1) . "\0" . $rsa;
    $spki = "\x30" . linkedin_der_length(strlen($algorithm . $bitString)) . $algorithm . $bitString;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

function linkedin_verify_id_token(string $jwt, string $clientId, string $expectedNonce, array $discovery): array
{
    $parts = explode('.', $jwt);
    if (count($parts) !== 3) throw new RuntimeException('LinkedIn returned an invalid ID token.');
    $header = json_decode((string) linkedin_base64url_decode($parts[0]), true);
    $claims = json_decode((string) linkedin_base64url_decode($parts[1]), true);
    $signature = linkedin_base64url_decode($parts[2]);
    if (!is_array($header) || !is_array($claims) || $signature === false || ($header['alg'] ?? '') !== 'RS256') {
        throw new RuntimeException('LinkedIn ID token format is not supported.');
    }
    if (($claims['iss'] ?? '') !== (string) ($discovery['issuer'] ?? LINKEDIN_ISSUER) || !in_array($clientId, (array) ($claims['aud'] ?? []), true)) {
        throw new RuntimeException('LinkedIn ID token issuer or audience did not match.');
    }
    if ((int) ($claims['exp'] ?? 0) < time() || (int) ($claims['iat'] ?? 0) > time() + 120) {
        throw new RuntimeException('LinkedIn ID token has expired or is not yet valid.');
    }
    if (!isset($claims['nonce']) || !hash_equals($expectedNonce, (string) $claims['nonce'])) {
        throw new RuntimeException('LinkedIn ID token nonce validation failed.');
    }
    if (empty($claims['sub'])) throw new RuntimeException('LinkedIn did not return a member identifier.');

    $jwksUri = (string) ($discovery['jwks_uri'] ?? '');
    if (!str_starts_with($jwksUri, 'https://www.linkedin.com/oauth/')) throw new RuntimeException('Unexpected LinkedIn signing-key endpoint.');
    $jwks = linkedin_http($jwksUri);
    $key = null;
    foreach (($jwks['keys'] ?? []) as $candidate) {
        if (($candidate['kid'] ?? '') === ($header['kid'] ?? '') && ($candidate['kty'] ?? '') === 'RSA') {
            $key = $candidate;
            break;
        }
    }
    if (!$key) throw new RuntimeException('LinkedIn signing key was not found.');
    $publicKey = openssl_pkey_get_public(linkedin_jwk_to_pem($key));
    if ($publicKey === false || openssl_verify($parts[0] . '.' . $parts[1], $signature, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
        throw new RuntimeException('LinkedIn ID token signature validation failed.');
    }
    return $claims;
}

function linkedin_clip(string $value, int $maxChars): string
{
    if (function_exists('mb_substr')) return mb_substr($value, 0, $maxChars, 'UTF-8');
    if (function_exists('iconv_substr')) {
        $clipped = iconv_substr($value, 0, $maxChars, 'UTF-8');
        if ($clipped !== false) return $clipped;
    }
    return substr($value, 0, $maxChars * 4);
}

function linkedin_save_profile(int $userId, array $data): void
{
    Database::execute(
        'INSERT INTO candidate_linkedin_profiles (user_id, linkedin_sub, profile_url, display_name, given_name, family_name, email, picture_url, connected_at, consent_at, updated_at)
         VALUES (?, ?, NULL, ?, ?, ?, ?, ?, NOW(), NOW(), NOW())
         ON DUPLICATE KEY UPDATE linkedin_sub = VALUES(linkedin_sub), display_name = VALUES(display_name), given_name = VALUES(given_name), family_name = VALUES(family_name), email = VALUES(email), picture_url = VALUES(picture_url), connected_at = NOW(), consent_at = NOW(), updated_at = NOW()',
        'issssss', [
            $userId,
            (string) $data['sub'],
            linkedin_clip((string) ($data['name'] ?? ''), 190),
            linkedin_clip((string) ($data['given_name'] ?? ''), 100),
            linkedin_clip((string) ($data['family_name'] ?? ''), 100),
            linkedin_clip((string) ($data['email'] ?? ''), 190),
            linkedin_clip((string) ($data['picture'] ?? ''), 1000),
        ]
    );
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST') {
    if (!validate_csrf()) linkedin_redirect('error', 'Your security token expired. Refresh the page and try again.');
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_url') {
        $input = trim((string) ($_POST['profile_url'] ?? ''));
        $canonical = null;
        if ($input !== '') {
            $parts = parse_url($input);
            $host = strtolower((string) ($parts['host'] ?? ''));
            $path = (string) ($parts['path'] ?? '');
            if (($parts['scheme'] ?? '') !== 'https' || !in_array($host, ['linkedin.com', 'www.linkedin.com'], true)
                || !preg_match('#^/in/[A-Za-z0-9._%-]{2,100}/?$#', $path)) {
                linkedin_redirect('error', 'Enter a valid personal LinkedIn URL, for example https://www.linkedin.com/in/your-profile.');
            }
            $canonical = 'https://www.linkedin.com' . rtrim($path, '/') . '/';
        }
        Database::execute(
            'INSERT INTO candidate_linkedin_profiles (user_id, profile_url, updated_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE profile_url = VALUES(profile_url), updated_at = NOW()',
            'is', [$userId, $canonical]
        );
        linkedin_redirect('success', $canonical ? 'Your LinkedIn profile URL has been saved.' : 'Your LinkedIn profile URL was cleared.');
    }

    if ($action === 'remove_url') {
        Database::execute('UPDATE candidate_linkedin_profiles SET profile_url = NULL, updated_at = NOW() WHERE user_id = ?', 'i', [$userId]);
        linkedin_redirect('success', 'Your saved LinkedIn profile URL has been removed.');
    }

    if ($action === 'disconnect') {
        Database::execute(
            'UPDATE candidate_linkedin_profiles SET linkedin_sub = NULL, display_name = NULL, given_name = NULL, family_name = NULL, email = NULL, picture_url = NULL, connected_at = NULL, consent_at = NULL, updated_at = NOW() WHERE user_id = ?',
            'i', [$userId]
        );
        unset($_SESSION['linkedin_oauth_state'], $_SESSION['linkedin_oauth_nonce']);
        linkedin_redirect('success', 'LinkedIn has been disconnected and imported profile details have been deleted. Your manually saved profile URL remains.');
    }

    if ($action === 'connect') {
        if (empty($_POST['linkedin_consent'])) linkedin_redirect('error', 'Please provide consent before connecting LinkedIn.');
        $clientId = trim((string) env('LINKEDIN_CLIENT_ID', ''));
        $clientSecret = trim((string) env('LINKEDIN_CLIENT_SECRET', ''));
        if ($clientId === '' || $clientSecret === '') linkedin_redirect('error', 'LinkedIn OAuth has not been configured by the platform administrator.');
        $_SESSION['linkedin_oauth_state'] = bin2hex(random_bytes(32));
        $_SESSION['linkedin_oauth_nonce'] = bin2hex(random_bytes(32));
        $_SESSION['linkedin_oauth_started'] = time();
        $redirectUri = url('candidate/linkedin.php');
        $params = [
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'state' => $_SESSION['linkedin_oauth_state'],
            'scope' => 'openid profile email',
            'nonce' => $_SESSION['linkedin_oauth_nonce'],
        ];
        safe_redirect('https://www.linkedin.com/oauth/v2/authorization?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    }
    linkedin_redirect('error', 'Unsupported LinkedIn action.');
}

// OAuth callback (LinkedIn redirects with code/state or error).
if (isset($_GET['error'])) {
    unset($_SESSION['linkedin_oauth_state'], $_SESSION['linkedin_oauth_nonce'], $_SESSION['linkedin_oauth_started']);
    linkedin_redirect('warning', 'LinkedIn authorisation was cancelled or declined. No profile information was imported.');
}
if (isset($_GET['code']) || isset($_GET['state'])) {
    $expectedState = (string) ($_SESSION['linkedin_oauth_state'] ?? '');
    $expectedNonce = (string) ($_SESSION['linkedin_oauth_nonce'] ?? '');
    $startedAt = (int) ($_SESSION['linkedin_oauth_started'] ?? 0);
    $returnedState = (string) ($_GET['state'] ?? '');
    unset($_SESSION['linkedin_oauth_state'], $_SESSION['linkedin_oauth_nonce'], $_SESSION['linkedin_oauth_started']);

    if ($expectedState === '' || $expectedNonce === '' || $startedAt < time() - 600 || !hash_equals($expectedState, $returnedState)) {
        linkedin_redirect('error', 'LinkedIn authorisation could not be verified. Please try connecting again.');
    }

    try {
        $clientId = trim((string) env('LINKEDIN_CLIENT_ID', ''));
        $clientSecret = trim((string) env('LINKEDIN_CLIENT_SECRET', ''));
        $redirectUri = url('candidate/linkedin.php');
        if ($clientId === '' || $clientSecret === '') throw new RuntimeException('LinkedIn OAuth is not configured.');

        $discovery = linkedin_http(LINKEDIN_DISCOVERY_URL);
        if (($discovery['issuer'] ?? '') !== LINKEDIN_ISSUER || ($discovery['token_endpoint'] ?? '') !== 'https://www.linkedin.com/oauth/v2/accessToken'
            || ($discovery['userinfo_endpoint'] ?? '') !== 'https://api.linkedin.com/v2/userinfo') {
            throw new RuntimeException('LinkedIn OpenID configuration did not match the expected endpoints.');
        }

        $tokenResponse = linkedin_http(
            (string) $discovery['token_endpoint'],
            'POST',
            ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
            http_build_query([
                'grant_type' => 'authorization_code',
                'code' => (string) $_GET['code'],
                'redirect_uri' => $redirectUri,
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ], '', '&', PHP_QUERY_RFC3986)
        );
        $accessToken = (string) ($tokenResponse['access_token'] ?? '');
        $idToken = (string) ($tokenResponse['id_token'] ?? '');
        if ($accessToken === '' || $idToken === '') throw new RuntimeException('LinkedIn did not return the required authentication tokens.');

        $claims = linkedin_verify_id_token($idToken, $clientId, $expectedNonce, $discovery);
        $userinfo = linkedin_http((string) $discovery['userinfo_endpoint'], 'GET', [
            'Authorization: Bearer ' . $accessToken,
            'Accept: application/json',
        ]);
        if (empty($userinfo['sub']) || !hash_equals((string) $claims['sub'], (string) $userinfo['sub'])) {
            throw new RuntimeException('LinkedIn member information could not be matched to the verified ID token.');
        }
        $profileData = [
            'sub' => (string) $claims['sub'],
            'name' => (string) ($userinfo['name'] ?? $claims['name'] ?? ''),
            'given_name' => (string) ($userinfo['given_name'] ?? $claims['given_name'] ?? ''),
            'family_name' => (string) ($userinfo['family_name'] ?? $claims['family_name'] ?? ''),
            'email' => (!empty($userinfo['email_verified']) || !empty($claims['email_verified'])) ? (string) ($userinfo['email'] ?? $claims['email'] ?? '') : '',
            'picture' => (string) ($userinfo['picture'] ?? $claims['picture'] ?? ''),
        ];
        if ($profileData['picture'] !== '' && (!filter_var($profileData['picture'], FILTER_VALIDATE_URL) || parse_url($profileData['picture'], PHP_URL_SCHEME) !== 'https')) {
            $profileData['picture'] = '';
        }
        linkedin_save_profile($userId, $profileData);
        unset($accessToken, $idToken, $tokenResponse, $userinfo, $claims, $profileData);
        linkedin_redirect('success', 'Your LinkedIn profile has been connected successfully.');
    } catch (Throwable $ex) {
        error_log('[LinkedIn OAuth] ' . $ex->getMessage());
        linkedin_redirect('error', 'LinkedIn could not be connected. Check the application configuration and try again.');
    }
}

safe_redirect(url('candidate/profile.php#profile-linkedin'));

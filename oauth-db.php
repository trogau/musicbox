<?php

require_once("config.php");

const DROPBOX_TOKEN_CACHE = __DIR__ . '/config-access-token.php';

/**
 * Dropbox OAuth2 Handler (Standalone)
 *
 * Access tokens from the refresh-token grant are short-lived (~4 hours), so
 * we cache them in a PHP file (config-access-token.php) and only hit the token
 * endpoint when the cached token is missing or about to expire. A PHP file is
 * used so that a direct web request executes it and returns nothing instead of
 * exposing the token.
 */

/**
 * Read the cached access token, or return null if missing/expired.
 */
function getCachedDropboxAccessToken() {
    if (!is_file(DROPBOX_TOKEN_CACHE)) {
        return null;
    }
    $cached = include DROPBOX_TOKEN_CACHE;
    if (!is_array($cached) || !isset($cached['access_token'], $cached['expires_at'])) {
        return null;
    }
    if ($cached['expires_at'] <= time() + 60) {
        return null;
    }
    return $cached['access_token'];
}

/**
 * Store a fresh access token in the cache file (atomic write via tmp + rename).
 */
function cacheDropboxAccessToken($token, $expiresAt) {
    $contents = "<?php\n"
        . "// Cached Dropbox access token. Regenerated automatically by oauth-db.php; safe to delete.\n"
        . "return ['access_token' => " . var_export($token, true)
        . ", 'expires_at' => " . (int)$expiresAt
        . ", 'created_at' => " . time() . "];\n";
    $tmp = DROPBOX_TOKEN_CACHE . '.tmp';
    file_put_contents($tmp, $contents, LOCK_EX);
    rename($tmp, DROPBOX_TOKEN_CACHE);
}

/**
 * Function to get a fresh Access Token using the Refresh Token.
 * Cached in config-access-token.php for ~4 hours to save API calls.
 */
function getDropboxAccessToken($key, $secret, $refresh) {
    $cached = getCachedDropboxAccessToken();
    if ($cached !== null) {
        return $cached;
    }

    $endpoint = 'https://api.dropboxapi.com/oauth2/token';

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'grant_type'    => 'refresh_token',
        'refresh_token' => $refresh,
        'client_id'     => $key,
        'client_secret' => $secret
    ]));

    $response = curl_exec($ch);
    $data = json_decode($response, true);
    curl_close($ch);

    if (isset($data['access_token'])) {
        // Expire 5 minutes early to avoid the token dying mid-request.
        $expiresIn = isset($data['expires_in']) ? (int)$data['expires_in'] : 14400;
        cacheDropboxAccessToken($data['access_token'], time() + $expiresIn - 300);
        return $data['access_token'];
    } else {
        // Log error or die if authentication fails
        error_log("Dropbox OAuth Error: " . ($data['error_description'] ?? 'Unknown Error'));
        die("Critical Error: Unable to authenticate with Dropbox. Check your Refresh Token.");
    }
}

// Automatically populate the $accessToken variable whenever this file is included
$accessToken = getDropboxAccessToken($appKey, $appSecret, $refreshToken);

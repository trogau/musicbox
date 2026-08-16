<?php
require_once("oauth-db.php");

if (!isset($_GET['path'])) {
    header("HTTP/1.1 400 Bad Request");
    die("No path provided.");
}

$filePath = $_GET['path'];

// 1. Capture the Range header from the user's browser/player
$browserHeaders = getallheaders();
$dropboxHeaders = [
    "Authorization: Bearer $accessToken",
    "Dropbox-API-Arg: " . json_encode(['path' => $filePath])
];

if (isset($browserHeaders['Range'])) {
    $dropboxHeaders[] = "Range: " . $browserHeaders['Range'];
}

// 2. Setup cURL
$ch = curl_init('https://content.dropboxapi.com/2/files/download');
curl_setopt($ch, CURLOPT_HTTPHEADER, $dropboxHeaders);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, false); 

// 3. Forward the specific status code (like 206 Partial Content) back to the browser
curl_setopt($ch, CURLOPT_HEADERFUNCTION, function($curl, $header) {
    // Only forward relevant headers to the browser
    if (stripos($header, 'Content-Range:') === 0 || 
        stripos($header, 'HTTP/') === 0 || 
        stripos($header, 'Content-Length:') === 0 ||
        stripos($header, 'Accept-Ranges:') === 0) {
        header($header);
    }
    return strlen($header);
});

// 4. Set standard Audio headers (as fallback)
header('Content-Type: audio/mpeg');
header('Cache-Control: no-cache');

// 5. Execute and pipe the data
curl_exec($ch);
curl_close($ch);

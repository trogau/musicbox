<?php
require_once("config.php");

// temp-exchange.php
$code = $authCode;
$key  = $appKey;
$secret = $appSecret;

$ch = curl_init('https://api.dropboxapi.com/oauth2/token');
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'code' => $code,
    'grant_type' => 'authorization_code',
    'client_id' => $key,
    'client_secret' => $secret
]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$response = json_decode(curl_exec($ch), true);
print_r($response); // Your refresh_token is in this output!

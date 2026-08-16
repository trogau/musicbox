<?php
require_once("oauth-db.php");

$folderPath  = '/media/mp3';
$outputFile  = 'dropbox-files.txt';

$files = [];
$cursor = null;

echo "Starting scan of $folderPath...\n";

do {
    $ch = curl_init('https://api.dropboxapi.com/2/files/list_folder');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer $accessToken",
        "Content-Type: application/json"
    ]);

    // If we have a cursor, use list_folder/continue. Otherwise, start new search.
    if ($cursor) {
        curl_setopt($ch, CURLOPT_URL, 'https://api.dropboxapi.com/2/files/list_folder/continue');
        $params = json_encode(['cursor' => $cursor]);
    } else {
        $params = json_encode(['path' => $folderPath, 'recursive' => true]);
    }

    curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
    $response = json_decode(curl_exec($ch), true);

    if (isset($response['entries'])) {
        foreach ($response['entries'] as $entry) {
            // Only index files, skip folder entries
            if ($entry['.tag'] === 'file') {
                $files[] = $entry['path_display'];
            }
        }
    } else {
        die("Error: " . ($response['error_summary'] ?? 'Unknown API error'));
    }

    $cursor = $response['cursor'] ?? null;
    $hasMore = $response['has_more'] ?? false;

} while ($hasMore);

// Save results
file_put_contents($outputFile, implode(PHP_EOL, $files));
echo "Success! Indexed " . count($files) . " files into $outputFile.";

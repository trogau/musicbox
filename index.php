<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

$mediaBase = '/media';
$publicUrlBase = 'https://wp.trawg.com/media/';
$dropboxFilesLog = 'dropbox-files.txt';
$proxyScript = '/mb/dbstream.php';
$dropboxPrefix = '/media/mp3/';
$allowedExtensions = ['mp3', 'm4a', 'wav', 'ogg', 'flac'];

$source = $_GET['source'] ?? 'dropbox';
$currentSubDir = $_GET['dir'] ?? '';
$currentScriptUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]$_SERVER[PHP_SELF]";

// --- 1. HANDLE M3U GENERATION ---
if (isset($_GET['stream'])) {
    $relativePath = $_GET['play'] ?? '';
    $cleanName = ($relativePath === '' || $relativePath === '/') ? 'Root' : basename($relativePath);
    $shuffle = isset($_GET['shuffle']) && $_GET['shuffle'] == '1';

    header('Content-Type: audio/x-mpegurl');
    header('Content-Disposition: inline; filename="' . $cleanName . '.m3u"');
    echo "#EXTM3U\n#PLAYLIST:" . $cleanName . "\n";

    $tracks = [];

    if ($source === 'dropbox') {
        $allLines = file_exists($dropboxFilesLog) ? file($dropboxFilesLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        $matchPath = rtrim($relativePath, '/');
        foreach ($allLines as $line) {
            $virtualPath = ltrim(str_replace($dropboxPrefix, '', $line), '/');
            $isMatch = ($matchPath === '') ||
                       ($virtualPath === $matchPath) ||
                       (strpos($virtualPath, $matchPath . '/') === 0) ||
                       ($line === $relativePath) ||
                       (strpos($line, $relativePath . '/') === 0);
            if ($isMatch) {
                $ext = strtolower(pathinfo($line, PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExtensions)) {
                    $tracks[] = [
                        'name' => basename($line),
                        'url'  => "https://$_SERVER[HTTP_HOST]" . $proxyScript . "?path=" . urlencode($line)
                    ];
                }
            }
        }
    } else {
        function gatherLocalTracks($dir, $relBase, $publicUrlBase, $allowedExtensions) {
            $tracks = [];
            $files = array_diff(scandir($dir), ['.', '..']);
            natcasesort($files);
            foreach ($files as $f) {
                $fullPath = $dir . '/' . $f;
                $relPath  = ltrim($relBase . '/' . $f, '/');
                if (is_dir($fullPath)) {
                    $tracks = array_merge($tracks, gatherLocalTracks($fullPath, $relPath, $publicUrlBase, $allowedExtensions));
                } else {
                    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                    if (in_array($ext, $allowedExtensions)) {
                        $tracks[] = [
                            'name' => $f,
                            'url'  => $publicUrlBase . str_replace(' ', '%20', $relPath)
                        ];
                    }
                }
            }
            return $tracks;
        }

        $target = realpath($mediaBase . '/' . $relativePath);
        if ($target && strpos($target, realpath($mediaBase)) === 0) {
            if (is_dir($target)) {
                $tracks = gatherLocalTracks($target, $relativePath, $publicUrlBase, $allowedExtensions);
            } else {
                $tracks[] = [
                    'name' => basename($target),
                    'url'  => $publicUrlBase . str_replace(' ', '%20', $relativePath)
                ];
            }
        }
    }

    if ($shuffle) {
        shuffle($tracks);
    } else {
        usort($tracks, function($a, $b) { return strcasecmp($a['name'], $b['name']); });
    }

    foreach ($tracks as $track) {
        echo "#EXTINF:-1," . htmlspecialchars($track['name']) . "\n";
        echo $track['url'] . "\n";
    }
    exit;
}

// --- 2. PREPARE LISTING ---
$displayItems = [];
$globalItems  = [];

if ($source === 'dropbox') {
    $allLines      = file_exists($dropboxFilesLog) ? file($dropboxFilesLog, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    $foundDirs     = [];
    $foundFiles    = [];
    $globalDirPaths  = [];
    $globalFilePaths = [];

    foreach ($allLines as $path) {
        $virtualPath = ltrim(str_replace($dropboxPrefix, '', $path), '/');
        $parts       = explode('/', $virtualPath);

        // Build global pool: every directory level and every audio file
        for ($i = 0; $i < count($parts) - 1; $i++) {
            $dirPath = implode('/', array_slice($parts, 0, $i + 1));
            $globalDirPaths[$dirPath] = true;
        }
        $gExt = strtolower(pathinfo($virtualPath, PATHINFO_EXTENSION));
        if (in_array($gExt, $allowedExtensions)) {
            $globalFilePaths[$virtualPath] = $path;
        }

        // Build current directory view
        if ($currentSubDir === '' || strpos($virtualPath, $currentSubDir . '/') === 0) {
            $remainder = ($currentSubDir === '') ? $virtualPath : substr($virtualPath, strlen($currentSubDir) + 1);
            $dirParts  = explode('/', $remainder);
            $name      = $dirParts[0];
            if (count($dirParts) > 1) {
                $foundDirs[$name] = true;
            } else {
                $fileExt = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (in_array($fileExt, $allowedExtensions)) {
                    $foundFiles[$name] = $path;
                }
            }
        }
    }

    uksort($foundDirs,  'strnatcasecmp');
    uksort($foundFiles, 'strnatcasecmp');
    foreach (array_keys($foundDirs) as $d) {
        $displayItems[] = ['name' => $d, 'isDir' => true,  'rel' => ltrim($currentSubDir . '/' . $d, '/')];
    }
    foreach ($foundFiles as $n => $p) {
        $displayItems[] = ['name' => $n, 'isDir' => false, 'rel' => $p];
    }

    // Global pool is only needed at home level for deep search
    if ($currentSubDir === '') {
        foreach (array_keys($globalDirPaths) as $dirPath) {
            $globalItems[] = ['name' => basename($dirPath), 'isDir' => true,  'rel' => $dirPath];
        }
        foreach ($globalFilePaths as $vPath => $aPath) {
            $globalItems[] = ['name' => basename($aPath),   'isDir' => false, 'rel' => $aPath];
        }
        usort($globalItems, function($a, $b) {
            if ($a['isDir'] !== $b['isDir']) return $a['isDir'] ? -1 : 1;
            return strnatcasecmp($a['name'], $b['name']);
        });
    }
} else {
    $fullPath = realpath($mediaBase . '/' . $currentSubDir);
    $raw = ($fullPath && strpos($fullPath, realpath($mediaBase)) === 0)
        ? array_diff(scandir($fullPath), ['.', '..'])
        : [];
    natcasesort($raw);
    foreach ($raw as $f) {
        $rel   = ltrim($currentSubDir . '/' . $f, '/');
        $isDir = is_dir($mediaBase . '/' . $rel);
        $ext   = strtolower(pathinfo($f, PATHINFO_EXTENSION));
        if ($isDir || in_array($ext, $allowedExtensions)) {
            $displayItems[] = ['name' => $f, 'isDir' => $isDir, 'rel' => $rel];
        }
    }
}

function renderItem($item, $source, $currentScriptUrl) {
    $m3uLink = $currentScriptUrl . "?source=$source&stream=1&play=" . urlencode($item['rel']);
    $vlcLink = str_replace(['https://', 'http://'], 'vlc://', $m3uLink);
    echo '<li class="file-item">';
    echo '<a href="' . $m3uLink . '" class="btn play-btn action-btn" data-m3u="' . $m3uLink . '" data-vlc="' . $vlcLink . '">Play</a>';
    if ($item['isDir']) {
        echo '<a href="?source=' . $source . '&dir=' . urlencode($item['rel']) . '" class="dir-link">📁 ' . htmlspecialchars($item['name']) . '</a>';
    } else {
        echo '<span class="file-label">🎵 ' . htmlspecialchars($item['name']) . '</span>';
    }
    echo '</li>';
}

function formatAge($secs) {
    $secs = max(0, (int)$secs);
    if ($secs < 60) return $secs . ' seconds';
    $mins = (int)floor($secs / 60);
    if ($mins < 60) return $mins . ' minutes';
    $hours = (int)floor($mins / 60);
    $mins = $mins % 60;
    if ($hours < 24) return $hours . ($mins ? " hours, $mins minutes" : ' hours');
    $days = (int)floor($hours / 24);
    $hours = $hours % 24;
    return $days . ($hours ? " days, $hours hours" : ' days');
}

$cacheAgeText = file_exists($dropboxFilesLog)
    ? formatAge(time() - filemtime($dropboxFilesLog))
    : 'n/a (file missing)';

$tokenCacheFile = __DIR__ . '/config-access-token.php';
$tokenAgeText = 'n/a (no cached token)';
if (is_file($tokenCacheFile)) {
    $tokenCache = include $tokenCacheFile;
    if (is_array($tokenCache) && isset($tokenCache['expires_at'])) {
        if (isset($tokenCache['created_at'])) {
            $tokenAgeText = formatAge(time() - $tokenCache['created_at']);
        } else {
            // Fallback for caches written before created_at was stored:
            // assume the default ~4h lifetime minus the 5-minute safety margin.
            $tokenAgeText = formatAge(time() - ($tokenCache['expires_at'] - 14100));
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Stream Control</title>
    <style>
        :root {
            --bg:        #0d0d12;
            --surface:   #13131a;
            --surface-2: #1a1a24;
            --surface-3: #22222f;
            --text:      #ddddf0;
            --text-hi:   #ffffff;
            --text-muted:#6868a0;
            --border:    rgba(255,255,255,0.07);
            --border-hi: rgba(255,255,255,0.13);
            --overlay:        rgba(255,255,255,0.04);
            --overlay-hover:  rgba(255,255,255,0.04);
            --border-focus:   rgba(255,255,255,0.28);
            --ring:           rgba(255,255,255,0.05);
            --scroll-thumb:   rgba(255,255,255,0.1);
            --shadow-container: 0 12px 40px rgba(0,0,0,0.7), inset 0 1px 0 rgba(255,255,255,0.04);
            --shadow-btn:       0 2px 10px rgba(0,0,0,0.45);
            --shadow-btn-sm:    0 1px 6px rgba(0,0,0,0.4);
            color-scheme: dark;
        }

        [data-theme="light"] {
            --bg:        #eef0f5;
            --surface:   #ffffff;
            --surface-2: #eef0f6;
            --surface-3: #e2e6ef;
            --text:      #242a3a;
            --text-hi:   #0b0e17;
            --text-muted:#7b82a0;
            --border:    rgba(20,28,60,0.09);
            --border-hi: rgba(20,28,60,0.16);
            --overlay:        rgba(20,28,60,0.05);
            --overlay-hover:  rgba(20,28,60,0.08);
            --border-focus:   rgba(20,28,60,0.35);
            --ring:           rgba(20,28,60,0.08);
            --scroll-thumb:   rgba(20,28,60,0.18);
            --shadow-container: 0 12px 40px rgba(30,40,80,0.12), inset 0 1px 0 rgba(255,255,255,0.7);
            --shadow-btn:       0 2px 10px rgba(30,40,80,0.15);
            --shadow-btn-sm:    0 1px 6px rgba(30,40,80,0.12);
            color-scheme: light;
        }

        * { box-sizing: border-box; }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: var(--bg);
            margin: 0;
            padding: 12px;
            color: var(--text);
            min-height: 100vh;
        }

        .container {
            max-width: 800px;
            margin: 0 auto;
            background: var(--surface);
            padding: 16px;
            border-radius: 18px;
            border: 1px solid var(--border);
            box-shadow: var(--shadow-container);
        }

        /* Source toggle — pill segmented control */
        .source-toggle {
            display: flex;
            gap: 4px;
            margin-bottom: 16px;
            background: var(--overlay);
            border: 1px solid var(--border);
            padding: 4px;
            border-radius: 13px;
        }
        .source-toggle a {
            flex: 1;
            padding: 10px 12px;
            text-decoration: none;
            color: var(--text-muted);
            font-weight: 600;
            border-radius: 10px;
            text-align: center;
            font-size: 0.88em;
            letter-spacing: 0.01em;
            transition: background 0.18s, color 0.18s, box-shadow 0.18s;
        }
        .source-toggle a.active {
            background: var(--surface-3);
            color: var(--text);
            box-shadow: var(--shadow-btn);
        }
        @media (hover: hover) {
            .source-toggle a:not(.active):hover {
                background: var(--overlay-hover);
                color: var(--text);
            }
        }

        /* Search */
        .search-container { margin-bottom: 14px; }
        .search-wrap { position: relative; }
        .search-wrap::before {
            content: "⌕";
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            font-size: 17px;
            color: var(--text-muted);
            pointer-events: none;
            line-height: 1;
        }
        #searchBox {
            width: 100%;
            padding: 11px 14px 11px 38px;
            background: var(--surface-2);
            border: 1px solid var(--border-hi);
            border-radius: 11px;
            font-size: 15px;
            color: var(--text);
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }
        #searchBox::placeholder { color: var(--text-muted); }
        #searchBox:focus {
            border-color: var(--border-focus);
            box-shadow: 0 0 0 3px var(--ring);
        }

        /* Nav row */
        .nav-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
            padding-bottom: 13px;
            border-bottom: 1px solid var(--border);
        }
        nav {
            flex: 1;
            font-size: 0.82em;
            color: var(--text-muted);
            overflow-x: auto;
            white-space: nowrap;
            scrollbar-width: none;
        }
        nav::-webkit-scrollbar { display: none; }
        nav a { color: var(--text); text-decoration: none; transition: opacity 0.15s; }
        nav a:hover { opacity: 0.65; }
        .crumb-sep { margin: 0 5px; color: var(--text-hi); opacity: 0.9; }

        /* List */
        ul { list-style: none; padding: 0; margin: 0; }
        li.file-item {
            padding: 10px 8px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            gap: 10px;
            border-bottom: 1px solid var(--border);
            transition: background 0.14s;
        }
        li.file-item:last-child { border-bottom: none; }
        @media (hover: hover) {
            li.file-item:hover { background: var(--surface-2); }
        }

        /* Mode toggle */
        .mode-toggle-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 14px;
        }
        .mode-toggle-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .settings-btn {
            background: var(--surface-3);
            border: 1px solid var(--border-hi);
            color: var(--text);
            border-radius: 10px;
            padding: 6px 10px;
            font-size: 1.05em;
            line-height: 1;
            cursor: pointer;
            flex-shrink: 0;
            transition: filter 0.15s, transform 0.15s;
        }
        @media (hover: hover) {
            .settings-btn:hover { filter: brightness(1.15); }
        }
        .settings-btn:active { transform: scale(0.93); }
        .mode-label {
            font-size: 0.78em;
            color: var(--text-muted);
            font-weight: 500;
        }
        .mode-toggle {
            display: flex;
            gap: 3px;
            background: var(--overlay);
            border: 1px solid var(--border);
            padding: 3px;
            border-radius: 10px;
        }
        .mode-btn {
            padding: 5px 14px;
            background: none;
            border: none;
            color: var(--text-muted);
            font-weight: 700;
            font-size: 0.75em;
            letter-spacing: 0.06em;
            text-transform: uppercase;
            border-radius: 7px;
            cursor: pointer;
            transition: background 0.18s, color 0.18s, box-shadow 0.18s;
        }
        .mode-btn.active {
            background: var(--surface-3);
            color: var(--text);
            box-shadow: var(--shadow-btn-sm);
        }

        /* Settings dialog */
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.55);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 100;
            padding: 16px;
        }
        .modal-overlay[hidden] { display: none; }
        .modal {
            background: var(--surface);
            border: 1px solid var(--border-hi);
            border-radius: 14px;
            box-shadow: var(--shadow-container);
            width: 100%;
            max-width: 420px;
        }
        .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 16px;
            border-bottom: 1px solid var(--border);
        }
        .modal-title {
            font-weight: 700;
            font-size: 0.95em;
            color: var(--text);
        }
        .modal-close {
            background: none;
            border: none;
            color: var(--text-muted);
            font-size: 1.1em;
            line-height: 1;
            padding: 4px 8px;
            border-radius: 7px;
            cursor: pointer;
            transition: background 0.15s, color 0.15s;
        }
        @media (hover: hover) {
            .modal-close:hover { background: var(--overlay-hover); color: var(--text); }
        }
        .modal-body { padding: 16px; }
        .settings-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .settings-row + .settings-row { margin-top: 12px; }
        .settings-label {
            font-size: 0.88em;
            color: var(--text);
        }
        .update-btn {
            background: linear-gradient(150deg, #1e40af, #3b82f6);
            box-shadow: 0 2px 8px rgba(59,130,246,0.28);
            border: none;
            cursor: pointer;
            white-space: nowrap;
        }
        .update-status {
            margin: 12px 0 0;
            font-size: 0.8em;
            color: var(--text-muted);
        }

        /* Buttons */
        .btn {
            position: relative;
            color: #fff;
            padding: 7px 12px;
            border-radius: 8px;
            text-decoration: none;
            font-size: 0.72em;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            text-align: center;
            cursor: pointer;
            overflow: hidden;
            flex-shrink: 0;
            transition: filter 0.15s, transform 0.15s;
        }
        @media (hover: hover) {
            .btn:hover { filter: brightness(1.18); transform: translateY(-1px); }
        }
        .btn:active { transform: scale(0.93); filter: brightness(0.88); }

        .play-btn {
            background: linear-gradient(150deg, #166534, #16a34a);
            box-shadow: 0 2px 8px rgba(22,163,74,0.28);
        }
        .play-btn.vlc-mode {
            background: linear-gradient(150deg, #9a3412, #ea580c);
            box-shadow: 0 2px 8px rgba(234,88,12,0.28);
        }
        .random-btn {
            background: linear-gradient(150deg, #1e40af, #3b82f6);
            box-shadow: 0 2px 8px rgba(59,130,246,0.28);
            font-size: 0.75em;
            padding: 8px 13px;
            white-space: nowrap;
            border-radius: 9px;
        }

        .btn.loading { color: transparent !important; }
        .btn.loading::after {
            content: "";
            position: absolute;
            width: 12px; height: 12px;
            top: 50%; left: 50%;
            margin: -6px 0 0 -6px;
            border: 2px solid rgba(255,255,255,0.22);
            border-radius: 50%;
            border-top-color: #fff;
            animation: spin 0.7s linear infinite;
        }
        @keyframes spin { to { transform: rotate(360deg); } }

        /* Labels */
        .dir-link {
            font-weight: 600;
            color: var(--text);
            text-decoration: none;
            flex-grow: 1;
            font-size: 0.93em;
            display: block;
            padding: 4px 0;
            transition: opacity 0.15s;
        }
        .dir-link:hover { opacity: 0.72; }

        .file-label {
            flex-grow: 1;
            color: var(--text);
            font-size: 0.88em;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .empty { padding: 48px 20px; text-align: center; color: var(--text-muted); font-size: 0.9em; }

        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: var(--scroll-thumb); border-radius: 3px; }

        /* Theme toggle footer */
        .theme-footer {
            max-width: 800px;
            margin: 14px auto 0;
            display: flex;
            justify-content: center;
        }
        .theme-toggle {
            display: flex;
            align-items: center;
            gap: 3px;
            background: var(--overlay);
            border: 1px solid var(--border);
            padding: 3px;
            border-radius: 10px;
        }
        .theme-label {
            font-size: 0.7em;
            color: var(--text-muted);
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            margin: 0 8px;
        }
        .theme-btn {
            padding: 6px 14px;
            background: none;
            border: none;
            color: var(--text-muted);
            font-weight: 700;
            font-size: 0.75em;
            border-radius: 7px;
            cursor: pointer;
            transition: background 0.18s, color 0.18s, box-shadow 0.18s;
        }
        .theme-btn.active {
            background: var(--surface-3);
            color: var(--text);
            box-shadow: var(--shadow-btn-sm);
        }
        @media (hover: hover) {
            .theme-btn:not(.active):hover {
                background: var(--overlay-hover);
                color: var(--text);
            }
        }
    </style>
    <script>document.documentElement.setAttribute('data-theme', localStorage.getItem('theme') || 'dark');</script>
</head>
<body>

<div class="container">
    <div class="source-toggle">
        <a href="?source=local"    class="<?= $source === 'local'    ? 'active' : '' ?>">🏠 Local</a>
        <a href="?source=dropbox"  class="<?= $source === 'dropbox'  ? 'active' : '' ?>">☁️ Dropbox</a>
    </div>

    <div class="mode-toggle-row">
        <div class="mode-toggle-group">
            <span class="mode-label">Play via</span>
            <div class="mode-toggle">
                <button type="button" class="mode-btn" data-mode="m3u">M3U</button>
                <button type="button" class="mode-btn" data-mode="vlc">VLC</button>
            </div>
        </div>
        <button type="button" id="settingsBtn" class="settings-btn" title="System Settings" aria-label="System Settings">⚙️</button>
    </div>

    <div class="search-container">
        <div class="search-wrap">
            <input type="text" id="searchBox" placeholder="Search files…" onkeyup="filterList()">
        </div>
    </div>

    <div class="nav-row">
        <nav>
            <a href="?source=<?= $source ?>&dir=">Home</a>
            <?php
            if ($currentSubDir) {
                $parts = explode('/', $currentSubDir);
                $accumulated = '';
                foreach ($parts as $p) {
                    $accumulated .= ($accumulated ? '/' : '') . $p;
                    echo " <span class='crumb-sep'>›</span> <a href='?source=$source&dir=" . urlencode($accumulated) . "'>" . htmlspecialchars($p) . "</a>";
                }
            }
            ?>
        </nav>
        <?php
        $randomM3u = $currentScriptUrl . "?source=$source&stream=1&shuffle=1&play=" . urlencode($currentSubDir);
        $randomVlc = str_replace(['https://', 'http://'], 'vlc://', $randomM3u);
        ?>
        <a href="<?= $randomM3u ?>" class="btn random-btn action-btn" data-m3u="<?= $randomM3u ?>" data-vlc="<?= $randomVlc ?>">🔀 Random</a>
    </div>

    <ul id="fileList">
        <?php if (empty($displayItems)): ?>
            <li class="empty">No media found.</li>
        <?php else: ?>
            <?php foreach ($displayItems as $item): ?>
                <?php renderItem($item, $source, $currentScriptUrl); ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </ul>

    <?php if (!empty($globalItems)): ?>
    <ul id="globalList" style="display:none;">
        <?php foreach ($globalItems as $item): ?>
            <?php renderItem($item, $source, $currentScriptUrl); ?>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>

<footer class="theme-footer">
    <div class="theme-toggle">
        <span class="theme-label">Theme</span>
        <button type="button" class="theme-btn" data-theme-option="light">☀️ Light</button>
        <button type="button" class="theme-btn" data-theme-option="dark">🌙 Dark</button>
    </div>
</footer>

<div id="settingsDialog" class="modal-overlay" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="settingsTitle">
        <div class="modal-header">
            <span class="modal-title" id="settingsTitle">Settings</span>
            <button type="button" id="settingsClose" class="modal-close" aria-label="Close">✕</button>
        </div>
        <div class="modal-body">
            <div class="settings-row">
                <span class="settings-label">File cache age: <span id="cacheAge"><?= htmlspecialchars($cacheAgeText) ?></span></span>
                <button type="button" id="updateCacheBtn" class="btn update-btn">Update</button>
            </div>
            <div class="settings-row">
                <span class="settings-label">Access token age: <span id="tokenAge"><?= htmlspecialchars($tokenAgeText) ?></span></span>
            </div>
            <p id="updateStatus" class="update-status" hidden></p>
        </div>
    </div>
</div>

<script>
// --- Play mode toggle ---
function applyMode(mode) {
    localStorage.setItem('playMode', mode);

    document.querySelectorAll('.mode-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.mode === mode);
    });

    const isVlc = mode === 'vlc';
    document.querySelectorAll('[data-m3u]').forEach(btn => {
        btn.href = isVlc ? btn.dataset.vlc : btn.dataset.m3u;
        btn.classList.toggle('vlc-mode', isVlc);
    });
}

document.querySelectorAll('.mode-btn').forEach(btn => {
    btn.addEventListener('click', () => applyMode(btn.dataset.mode));
});

applyMode(localStorage.getItem('playMode') || 'm3u');

// --- Theme toggle ---
function applyTheme(theme) {
    localStorage.setItem('theme', theme);
    document.documentElement.setAttribute('data-theme', theme);
    document.querySelectorAll('.theme-btn').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.themeOption === theme);
    });
}

document.querySelectorAll('.theme-btn').forEach(btn => {
    btn.addEventListener('click', () => applyTheme(btn.dataset.themeOption));
});

applyTheme(localStorage.getItem('theme') || 'dark');

// --- Loading state ---
document.addEventListener('click', function(e) {
    if (e.target.classList.contains('action-btn')) {
        e.target.classList.add('loading');
        setTimeout(() => e.target.classList.remove('loading'), 2000);
    }
});

// --- Settings dialog ---
const settingsBtn    = document.getElementById('settingsBtn');
const settingsDialog = document.getElementById('settingsDialog');
const settingsClose  = document.getElementById('settingsClose');
const updateCacheBtn = document.getElementById('updateCacheBtn');
const cacheAgeEl     = document.getElementById('cacheAge');
const updateStatusEl = document.getElementById('updateStatus');

settingsBtn.addEventListener('click', () => {
    updateStatusEl.hidden = true;
    settingsDialog.hidden = false;
});
settingsClose.addEventListener('click', () => { settingsDialog.hidden = true; });
settingsDialog.addEventListener('click', (e) => {
    if (e.target === settingsDialog) settingsDialog.hidden = true;
});
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') settingsDialog.hidden = true;
});

updateCacheBtn.addEventListener('click', async () => {
    if (updateCacheBtn.disabled) return;
    updateCacheBtn.disabled = true;
    updateCacheBtn.classList.add('loading');
    updateStatusEl.hidden = false;
    updateStatusEl.textContent = 'Updating file cache…';

    try {
        const resp = await fetch('get-dropbox-files.php');
        const text = await resp.text();
        if (text.indexOf('Success!') === -1) {
            throw new Error(text.trim() || 'Unknown error');
        }
        location.reload();
    } catch (err) {
        updateStatusEl.textContent = 'Update failed: ' + err.message;
        updateCacheBtn.classList.remove('loading');
        updateCacheBtn.disabled = false;
    }
});

// --- Search ---
function filterList() {
    const filter        = document.getElementById('searchBox').value.toLowerCase().trim();
    const isHomeDropbox = <?= ($currentSubDir === '' && $source === 'dropbox') ? 'true' : 'false' ?>;
    const globalList    = document.getElementById('globalList');
    const fileList      = document.getElementById('fileList');

    if (isHomeDropbox && globalList) {
        if (filter === '') {
            fileList.style.display   = '';
            globalList.style.display = 'none';
        } else {
            fileList.style.display   = 'none';
            globalList.style.display = '';
            const items = globalList.getElementsByClassName('file-item');
            for (let i = 0; i < items.length; i++) {
                const text = items[i].textContent || items[i].innerText;
                items[i].style.display = text.toLowerCase().includes(filter) ? '' : 'none';
            }
        }
    } else {
        const items = document.getElementsByClassName('file-item');
        for (let i = 0; i < items.length; i++) {
            const text = items[i].textContent || items[i].innerText;
            items[i].style.display = text.toLowerCase().includes(filter) ? '' : 'none';
        }
    }
}
</script>

</body>
</html>

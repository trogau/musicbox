# Media Browser (`/php/mb`)

A self-contained, single-directory PHP "Stream Control" app that serves personal music files as streamable playlists. Lives inside a WordPress install at `https://wp.trawg.com/mb/`. No framework, no dependencies beyond PHP + cURL.

## What it does

Browse two media sources, generate playlists, and stream audio to a browser or VLC:

- **Local source** — scans files on disk under the web server's `/media` directory (audio extensions: `mp3`, `m4a`, `wav`, `ogg`, `flac`).
- **Dropbox source** — serves files stored in the Dropbox folder `/media/mp3` via the Dropbox API. The file tree is pre-indexed into a local text file (`dropbox-files.txt`, one `path_display` per line) rather than queried live.

Features: directory browsing with breadcrumbs, deep search across the whole Dropbox tree from the home view, "Random" shuffle playlists, and an M3U vs VLC (`vlc://`) play-mode toggle. Dark/light theme toggle persisted in `localStorage` (search, play mode, and theme are all client-side JS).

## Files

| File | Purpose |
|---|---|
| `index.php` | Main app. Single entry point; `source=local|dropbox`, `dir=<path>` for navigation, `stream=1&play=<path>` generates an `.m3u` playlist (`shuffle=1` randomizes). Renders the full HTML UI. |
| `dbstream.php` | Stream proxy for Dropbox audio. Takes `?path=<dropbox path>`, proxies `GET https://content.dropboxapi.com/2/files/download` via cURL, forwards `Range`/`Content-Range` headers so seeking/partial content (HTTP 206) works. |
| `oauth-db.php` | Dropbox OAuth2 handler. Reads credentials from `config.php` and exposes `$accessToken` on include via `getDropboxAccessToken()`, caching the short-lived token (~4h) in `config-access-token.php`. |
| `get-dropbox-files.php` | CLI/utility script. Walks Dropbox `/media/mp3` recursively (`list_folder` + `list_folder/continue`, paginated) and rewrites `dropbox-files.txt`. Run manually after uploading new files. |
| `get-refresh-key.php` | One-off helper to exchange an auth code (from `config.php` `$authCode`) for a refresh token. |
| `config.php` | Local secrets (Dropbox app key/secret, refresh token, auth code). **Gitignored — never commit.** |
| `config.php-default` | Committed template with placeholder values; copy to `config.php` and fill in on a new server. |
| `config-access-token.php` | Generated cache of the current Dropbox access token (`return ['access_token'=>..., 'expires_at'=>..., 'created_at'=>...]`). Written as a PHP file so a direct web request executes it and returns nothing. **Gitignored**; safe to delete to force a refresh. |
| `dropbox-files.txt` | Generated index of Dropbox file paths (`/media/mp3/...` per line). Consumed by `index.php`; safe to regenerate. |
| `opencode.json` | Per-directory opencode config pointing at a local Qwen model via an OpenAI-compatible provider. **Gitignored** because it holds an API key. |
| `opencode.json-default` | Committed template for the above with a placeholder API key. |

## Key behaviors / gotchas

- Dropbox is mapped into a virtual path tree by stripping the `/media/mp3/` prefix from `dropbox-files.txt` lines. The `dropboxPrefix` constant in `index.php` must match the folder scanned by `get-dropbox-files.php` (`$folderPath = '/media/mp3'`).
- The Dropbox index can contain non-audio files (e.g. `.txt`); the UI filters to `$allowedExtensions` only, but `dropbox-files.txt` itself is unfiltered.
- `oauth-db.php` only calls the Dropbox token endpoint when the cached token in `config-access-token.php` is missing or within 60s of expiry; the token is written with a 5-minute safety margin (expires ~5min before Dropbox's actual `expires_in`).
- Local source path resolution guards against path traversal via `realpath()` prefix checks against the media base.
- All Dropbox credentials live in `config.php` (`$appKey`, `$appSecret`, `$refreshToken`, `$authCode`), which is gitignored. `oauth-db.php` and `get-refresh-key.php` include it; `config.php-default` and `opencode.json-default` are the committed templates. Keep `config.php` and `opencode.json` out of any public/shared VCS.

## Common tasks

- **New music uploaded to Dropbox**: run `php get-dropbox-files.php` to refresh `dropbox-files.txt`, then reload `index.php?source=dropbox`.
- **Dropbox auth broke**: the refresh token in `config.php` (`$refreshToken`) is what keeps everything alive; re-run the code exchange flow if it expires. Delete `config-access-token.php` to force a fresh token exchange.
- **Local files**: drop them into the server's `/media` directory and use `?source=local`.

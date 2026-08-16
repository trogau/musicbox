# Media Browser — Stream Control

A tiny, no-framework PHP app for browsing and streaming your own music collection from a browser or VLC. Runs at `https://wp.trawg.com/mb/` inside a WordPress install. Only needs PHP + cURL.

## What it does

Browse two media sources and play music:

- **Local** — files sitting on the server's `/media` directory (mp3, m4a, wav, ogg, flac).
- **Dropbox** — your music stored in the `/media/mp3` Dropbox folder, served through the Dropbox API.

From the UI you can:

- Browse folders with breadcrumb navigation
- Search the whole Dropbox library from the home screen
- Play a folder or a single file as an M3U playlist
- Hit **Random** for a shuffled playlist of the current folder
- Toggle between **M3U** and **VLC** (`vlc://`) playback modes
- Switch between dark and light themes (saved in your browser)

## How it works

`index.php` is the single entry point:

| URL | What it does |
|---|---|
| `?source=local` | Browse the local `/media` folder |
| `?source=dropbox` | Browse the Dropbox library |
| `&dir=Artist/Album` | Navigate into a subfolder |
| `&stream=1&play=Artist/Album` | Generate an `.m3u` playlist for a folder or file |
| `&shuffle=1` | Randomize the playlist |

- Dropbox file paths are pre-indexed into `dropbox-files.txt` (one path per line). `index.php` strips the `/media/mp3/` prefix to build the virtual folder tree, so browsing is instant — no live Dropbox API calls for listing.
- `dbstream.php` proxies actual audio downloads from Dropbox and forwards `Range` headers, so seeking and HTTP 206 partial content work in players.

## Keeping it up to date

- **Uploaded new music to Dropbox?** Refresh the index:

  ```bash
  php get-dropbox-files.php
  ```

  This re-walks `/media/mp3` (paginated) and rewrites `dropbox-files.txt`. Then reload the page.

- **Local files?** Just drop them under the server's `/media` directory.

## Setup / auth

Dropbox access uses a refresh token held in `config.php` (gitignored — copy `config.php-default` to `config.php` and fill in credentials on a new server). The app exchanges it for a fresh access token and caches it in `config-access-token.php` (gitignored) for ~4 hours, so the token endpoint is only hit when the cache is empty or expiring. If streaming breaks, the refresh token is the first thing to check — it may have expired. `get-refresh-key.php` is the helper used to obtain a new one from an OAuth authorization code.

> **Security note:** real credentials live only in `config.php` and `opencode.json`, which are gitignored. The committed templates (`config.php-default`, `opencode.json-default`) contain placeholders only.

## File reference

| File | Purpose |
|---|---|
| `index.php` | Main app — UI + playlist generation |
| `dbstream.php` | Streams Dropbox audio (proxies the file download with Range support) |
| `oauth-db.php` | Dropbox OAuth token refresh |
| `get-dropbox-files.php` | Rebuilds `dropbox-files.txt` from Dropbox |
| `get-refresh-key.php` | One-off helper to mint a new refresh token |
| `config.php` | Local secrets — gitignored, not committed |
| `config.php-default` | Template for `config.php` (copy & fill in) |
| `config-access-token.php` | Cached Dropbox access token (gitignored, auto-regenerated; delete to force refresh) |
| `dropbox-files.txt` | Generated index of Dropbox paths (safe to regenerate) |

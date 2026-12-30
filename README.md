# GOOGOL Blog

GOOGOL Blog is an installable personal publishing system built from AstroPaper, Laravel 12, and Filament 5. It is designed for a personal site that combines technical writing, projects, private notes, galleries, video, and an approved guestbook.

## Features

- Astro static frontend with responsive Chinese typography, RSS, sitemap, Pagefind search, tags, archives, and article pages.
- Filament admin for articles, projects, diaries, galleries, videos, media, guestbook moderation, site settings, and publishing history.
- SQLite by default; MariaDB is available as an overlay.
- A first-run browser wizard creates the site and the first administrator. There is no default password.
- Only public, published content is exported. Private diaries never enter the static build.
- Publishing is atomic: a successful build creates a new release and switches `current`; a failed build leaves the previous release serving.
- Galleries accept multiple images. Local MP4/WebM videos use authenticated 8 MiB chunks (up to 500 MiB), with pause and same-tab refresh recovery; Bilibili uses its official embedded player.
- Docker Compose source builds. The demo is verified on Linux `amd64`; ARM64 validation and prebuilt multi-architecture images remain release tasks.

## Quick start

Requirements: Docker Engine or Docker Desktop with Compose v2.

```sh
cp .env.example .env
docker compose up -d --build
docker compose logs admin
```

Open `http://localhost:8080/setup`. Copy the one-time installation token from the admin log into the wizard and create the first administrator. The first public build will appear after the wizard is submitted. The admin is at `/admin`.

For a public deployment, set `APP_URL=https://your-domain.example`, `APP_PORT=8080`, and `SESSION_SECURE_COOKIE=true` in `.env`, then put a TLS reverse proxy in front of the bound port. Keep `APP_BIND=127.0.0.1` unless the host firewall is configured.

## MariaDB

SQLite is the default and requires no database service. To use MariaDB, generate two separate passwords, put them in `.env`, then start both files:

```sh
docker compose -f compose.yaml -f compose.mariadb.yaml up -d --build
```

Required variables are `DB_PASSWORD` and `DB_ROOT_PASSWORD`. Do not commit `.env`.

## Data and recovery

The `data` volume contains the SQLite database, Laravel private media, logs, and the one-time installation token. The `releases` volume contains static releases; `current` points at the active release. Back up the volumes before upgrades:

```sh
docker run --rm -v googol-blog_data:/data -v "$PWD/backups:/backup" alpine tar czf /backup/data.tgz -C /data .
docker run --rm -v googol-blog_releases:/releases -v "$PWD/backups:/backup" alpine tar czf /backup/releases.tgz -C /releases .
```

Restore into stopped volumes only. Do not expose the admin directly to the internet; route it through the same gateway so cookies and CSRF tokens stay same-origin.

## Development checks

```sh
cd apps/frontend
npm ci
npm run build
npm run test:publisher

cd ../admin
composer install
php artisan test
```

The frontend builder reads publication requests from `BLOG_EXCHANGE` and writes a successful static release to `BLOG_RELEASES`. The admin writes the private media path through `BLOG_MEDIA` and never exposes it directly.

Run maintenance commands as the application user so publication locks remain writable by the scheduler:

```sh
docker compose exec --user www-data admin php artisan blog:tick
```

The persistent application key is stored inside the private data volume. Do not delete it during upgrades, or sessions and encrypted application data will become unreadable.

## Media uploads

Upload gallery images together in the gallery editor (JPEG, PNG, GIF or WebP, up to 12 MiB per image). Video entries support a Bilibili URL or a local MP4/WebM file. Upload local video through the dedicated chunked uploader, then save the entry after it reaches completion. Cover images remain separate from the video.

If an upload pauses or the network fails, choose Continue / Retry. After refreshing the same browser tab, select the identical file to resume acknowledged chunks. Upload-session metadata is scoped to the signed-in administrator and retained for up to 24 hours of inactivity. Temporary chunks are private and cleaned hourly. Videos still need a browser-supported codec; uploading does not transcode them. The application enforces a 500 MiB limit, but production acceptance currently covers a 120.6 MiB H.264 MP4, not the upper boundary.

## License

MIT. See [LICENSE](LICENSE).

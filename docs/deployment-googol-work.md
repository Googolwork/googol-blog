# googol.work Deployment

## Runtime

- Public site: https://googol.work/
- Administration: https://googol.work/admin
- Deployment root: `/opt/googol-blog`
- Compose project: `googol-blog-demo`
- Internal listener: `127.0.0.1:8187`
- Runtime: Docker Engine, PHP 8.3, Laravel 12, Filament 5, Node 24, Astro, SQLite.
- Host Nginx terminates HTTPS and proxies only this domain to the container gateway.
- `/setup` is disabled after installation. Administrators use the account created through the first-run wizard.

## Preserved Data

The `googol-blog-demo_data`, `googol-blog-demo_exchange`, and `googol-blog-demo_releases` volumes contain the application database, private uploads, publishing requests, and static versions. Never run `docker compose down -v` during maintenance.

The existing certificate files, ACME configuration, and `googol-cert-renew.timer` were preserved. The ACME challenge directory remains at `/srv/googol.work/acme`.

## Legacy Cleanup

The previous project was archived and hash-verified before removing these active directories:

- `/www/wwwroot/googol.work`
- `/var/lib/googol-astro`
- `/opt/googol-astro`

The previous `googol-astro-publish.timer` and its service were disabled and removed. The archive is kept under `/var/backups/googol-blog-cutover/`, accessible only to root. `/opt/googol-blog/cutover-backup-path` records the exact archive directory.

No other site's vhost was changed. The pre/post-cutover hashes and HTTP response codes for the other five sites are stored with the archive.

## Verified

- Container images built on the actual Linux amd64 host.
- Three containers running; admin health check passed.
- Public homepage, article, guestbook and login return HTTP 200.
- Installation endpoint returns HTTP 404 and the one-time setup token is removed.
- HTTPS session cookies use Secure and HttpOnly where applicable.
- Chrome checks cover article reading, guestbook submission and mobile navigation.
- A real test guestbook message entered pending review and was subsequently rejected, remaining invisible to visitors.
- Static publication runs as `www-data`; lock permissions were repaired after command-line setup.
- Other site configurations are unchanged and their origin homepage status remains HTTP 200.

## Media Acceptance

- Gallery: three PNG images were selected together through the real Filament uploader (1600x900, 900x1600 and 1200x1200). Saving and reopening retained all three. Frontend thumbnails were square with cover cropping; lightbox navigation, ArrowRight, Escape, focus return and a 390px mobile viewport passed.
- Bilibili: `BV1vBUBzrERT` played through the official iframe on the public detail page. The underlying player decoded 640x360 video, reported an 84-second duration and advanced beyond 11 seconds while playing. Mobile layout had no horizontal overflow. No third-party video was downloaded.
- Large local video: the original single-request upload failed before reaching the origin upload endpoint. The exact edge error was not captured; an HTTP 413 is not asserted. The replacement uploader sent 8 MiB chunks successfully through the same public domain.
- A generated silent H.264 MP4 of exactly 126,441,954 bytes (120.6 MiB), 1280x720 and 12 seconds was uploaded through the browser. Pause, incomplete-save blocking, resume and same-tab refresh recovery were exercised. SHA-256 matched before and after upload: `4b26bc3aa4307c7c70e6e7dff946f305c18726a62836c4c58e6d2bd5e0b263de`.
- The published local video decoded correctly, playback time advanced, clicking the native timeline sought to about 9 seconds, and the 390px mobile check had no horizontal overflow. A frontend range request returned HTTP 206 with `Content-Range: bytes 0-1023/126441954`.
- Backend previews now use file responses with range support. Local tests verify 206 for valid ranges, 416 for unsatisfiable ranges and 403 for unauthenticated requests. The authenticated production preview decoded the saved video after reopening the editor.
- All three test records were returned to private drafts. Their public detail pages return 404; the active release's media directory is empty; the test MP4 public URL returns 404 and its authenticated-only source returns 403 to an unauthenticated request. Private originals and drafts were retained for administrator inspection, not deleted.
- Automated checks: 18 Laravel tests (74 assertions), 3 publisher tests and JavaScript syntax check passed.

The stress-test MP4 has deliberately high bitrate and can buffer on a slow connection. This test does not certify audio playback (the fixture is silent), upload of the full 500 MiB limit, every video codec, or every browser. Use browser-compatible compressed video for normal publishing.

## Remaining Release Validation

ARM64 builds, prebuilt registry images and MariaDB runtime integration have not been certified by this deployment. Do not interpret the acceptance checks above as comprehensive testing of every module or every upload boundary.

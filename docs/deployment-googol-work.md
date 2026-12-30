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

## Remaining Release Validation

ARM64 builds, prebuilt registry images, MariaDB runtime integration, and large-video/multiple-image uploads have not been certified by this deployment. Do not interpret the basic deployment smoke tests as comprehensive acceptance of every module.

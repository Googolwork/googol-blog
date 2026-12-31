# GOOGOL Blog

A self-hosted journal and portfolio with a Chinese-language Filament 5 admin, Laravel 12 and a static AstroPaper frontend. Write in your browser, publish photo collections and video, or keep individual notes private.

[Live demo](https://googol.work/) · [24-second tour](https://googol.work/videos/studio-tour/) · [Screenshot gallery](docs/showcase.md) · [Create from template](https://github.com/Googolwork/googol-blog/generate) · [简体中文](README.md)

[![GOOGOL Blog in dark mode](docs/screenshots/night.webp)](https://googol.work/)

## V1 release candidate

Download the pre-release tarball and SHA256SUMS from [Releases](https://github.com/Googolwork/googol-blog/releases), not the automatic source archive. If no candidate asset is listed yet, verification is still running. See the [install guide](docs/install.md), [compatibility table](docs/compatibility.md) and [trial worksheet](docs/trial.md). On a fresh Linux amd64 or arm64 host with Compose 2.24+, verify the checksum, unpack, configure a private .env and run `bash ops/blogctl.sh install`. The wizard is at /setup. Never run install on an existing site: use the [staged upgrade guide](docs/upgrade.md) after a verified backup.

The first site is empty. The optional starter journal can be previewed, imported and removed. The dashboard can transfer the five content types as Markdown + JSON + original files; it excludes unpublished content by default. [Backup and restore](docs/recovery.md) are separate from content export and static rollback. See [security reporting](SECURITY.md) and [third-party notices](THIRD_PARTY_NOTICES.md).

## Build from source

Install Git and Docker with Compose v2. This is a source build, not a prebuilt image.

```sh
git clone --branch feature/v1-release https://github.com/Googolwork/googol-blog.git
cd googol-blog
cp .env.example .env
docker compose up -d --build --wait
bash ops/blogctl.sh token
```

Use the one-time token printed in your private terminal at [localhost:8080/setup](http://localhost:8080/setup). Set your site URL, time zone and first administrator. There is no default password. The first static build starts after setup. Open [the dashboard](http://localhost:8080/admin) to track it.

The default configuration binds to loopback and uses SQLite. For public hosting, configure the public HTTPS origin and secure cookies before setup. See the [operations guide](docs/operations.md) for proxy settings, optional MariaDB configuration and backups. The demo runs on Linux amd64 with SQLite. [CI](https://github.com/Googolwork/googol-blog/actions/workflows/ci.yml) tests clean installs and the first static publication with SQLite and MariaDB on native Linux amd64 and ARM64 runners. This source workflow is separate from the [image, upgrade and browser tests](.github/workflows/candidate.yml).

## Publishing

During a withdrawal or privacy change, the static origin temporarily returns 503 until the replacement is authorized. Check CDN caches and shared references separately. A static rollback is not a database restore.

| [Interactive projects](https://googol.work/projects/) | Editorial dashboard |
| :--- | :--- |
| [![Palette extraction demo](docs/screenshots/palette.webp)](https://googol.work/projects/palette-paper/) | [![Dashboard with isolated sample data](docs/screenshots/admin-dashboard.webp)](docs/showcase.md#管理后台) |

- Write Markdown, add cover images and tags, and customize day/night artwork, the guestbook image and a public email address independent of the login account.
- Showcase projects with source and demo links. Try the [palette extractor](https://googol.work/projects/palette-paper/), [two-tone dithering](https://googol.work/projects/pixel-darkroom/) or [typography tool](https://googol.work/projects/type-specimen/). User files are processed in the browser.
- Upload multiple photos with captions, host MP4/WebM via authenticated 8 MiB chunks, or embed the official Bilibili player. Videos are served as uploaded, without transcoding.
- Review guestbook entries before they appear. Approved entries load dynamically without rebuilding.
- Publish only public, published entries whose release time has arrived. Astro builds the pages, sitemap, RSS and Pagefind index. A failed build leaves the previous release active.

The demo content, private data and accounts are not bundled with fresh installs. Running the project requires no image generation API. A static rollback does not restore the database. Check public references, previous releases and caches when withdrawing material.

[Contribution guide](CONTRIBUTING.md) · [Issues](https://github.com/Googolwork/googol-blog/issues) · [hello@googol.work](mailto:hello@googol.work)

## License

[MIT](LICENSE). Built on [AstroPaper](https://github.com/satnaing/astro-paper) by Sat Naing, with its [original license](apps/frontend/LICENSE) preserved.

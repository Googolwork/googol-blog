<h1 align="center">
  <a href="https://googol.work/">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="docs/overview/cover-night.webp">
      <img src="docs/overview/cover.webp" alt="GOOGOL Blog" width="100%">
    </picture>
  </a>
</h1>

<p align="center">
  <strong>A self-hosted blog and portfolio</strong><br>
  Write Markdown in a Chinese-language dashboard. Publish static pages.
</p>

<p align="center">
  <a href="https://googol.work/"><strong>Demo</strong></a> ·
  <a href="docs/v1-preview.en.md"><strong>Try the RC</strong></a> ·
  <a href="#quick-start">Source</a> ·
  <a href="README.md">中文</a>
</p>

<p align="center">
  <a href="https://github.com/Googolwork/googol-blog/actions/workflows/ci.yml"><img alt="CI on main" src="https://github.com/Googolwork/googol-blog/actions/workflows/ci.yml/badge.svg?branch=main"></a>
  <a href="https://github.com/Googolwork/googol-blog/releases/tag/v1.0.0-rc.4"><img alt="Preview v1.0.0-rc.4" src="docs/overview/preview.svg"></a>
  <a href="LICENSE"><img alt="MIT license" src="docs/overview/mit.svg"></a>
</p>

## Explore the demo

<p align="center">
  <a href="https://googol.work/posts/atomic-publishing/"><img src="docs/overview/article.webp" alt="An article on atomic publishing" width="32%"></a>
  <a href="https://googol.work/projects/palette-paper/"><img src="docs/overview/palette.webp" alt="Interactive palette extractor" width="32%"></a>
  <a href="https://googol.work/gallery/coastline/"><img src="docs/overview/album.webp" alt="A four-photo coastal journal" width="32%"></a>
</p>

- Read [how publishing works](https://googol.work/posts/atomic-publishing/) or [search across the site](https://googol.work/search/?q=上传).
- Turn a photo into [CSS colors](https://googol.work/projects/palette-paper/) or a [dithered print](https://googol.work/projects/pixel-darkroom/). The image stays in your browser.
- Swipe through [a coastal album](https://googol.work/gallery/coastline/), watch [a short film](https://googol.work/videos/tide-table/) or browse [journal entries](https://googol.work/diary/).

[24-second tour](https://googol.work/videos/studio-tour/) · [32 screenshots](docs/showcase.md) · [Guestbook](https://googol.work/guestbook/) · [RSS](https://googol.work/rss.xml)

<details>
<summary>Compare the desktop homepage by day and by night</summary>

| [Day](docs/screenshots/home.webp) | [Night](docs/screenshots/night.webp) |
| :--- | :--- |
| [![A seaside desk above the featured posts](docs/screenshots/home.webp)](docs/screenshots/home.webp) | [![A lighthouse at night above the same posts](docs/screenshots/night.webp)](docs/screenshots/night.webp) |

[Full homepage](docs/screenshots/full.webp) · [Customize the artwork](docs/screenshots/admin-site-settings.webp)

</details>

## Try v1.0.0-rc.4

**[Download for Linux](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/googol-blog-1.0.0-rc.4.tar.gz)** · [SHA256SUMS](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/SHA256SUMS) · [Install guide and screenshots](docs/v1-preview.en.md) · [Release notes](https://github.com/Googolwork/googol-blog/releases/tag/v1.0.0-rc.4)

This **pre-release** is for a fresh, isolated test site. Use Linux amd64 or ARM64 with Docker Compose 2.24+. The installer pulls prebuilt images and uses SQLite by default. Choose MariaDB 11.4 before setup if needed.

Start empty or preview a seven-entry sample journal. Edit one article and remove the sample: the edited article stays. Export your own posts, projects, notes, albums and videos as Markdown, metadata and original files.

| RC test | Observed result |
| :--- | :--- |
| Upload | [A 500 MiB MP4](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897946004) resumed, matched the original and supported seeking. |
| Publishing | [20 builds](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945920) shared one physical copy of a 120 MiB public video through hard links. |
| Restore | Restoring 100 entries and a 1 GiB file into fresh volumes, including verification: [SQLite 62 s](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945953), [MariaDB 89 s](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945972). |

[Conditions and limits](docs/v1-preview.en.md#test-results). The demo and the `main` source build below are separate from the RC. Do not install the candidate over a live blog.

## Quick start

Install Git and Docker with Compose v2. This is a source build, not a prebuilt image.

```sh
git clone https://github.com/Googolwork/googol-blog.git
cd googol-blog
cp .env.example .env
docker compose up -d --build
docker compose logs admin
```

Use the one-time token from the admin log at [localhost:8080/setup](http://localhost:8080/setup). Set your site URL, time zone and first administrator. There is no default password. The first static build starts after setup. Open [the dashboard](http://localhost:8080/admin) to track it.

The default configuration binds to loopback and uses SQLite. For public hosting, configure the public HTTPS origin and secure cookies before setup. See the [operations guide](docs/operations.md) for proxy settings, optional MariaDB configuration and backups. The demo runs on Linux amd64 with SQLite. [CI](https://github.com/Googolwork/googol-blog/actions/workflows/ci.yml) tests clean installs and the first static publication with SQLite and MariaDB on native Linux amd64 and ARM64 runners. These are source builds, not prebuilt images or database migrations.

## Publishing

| [Interactive projects](https://googol.work/projects/) | Editorial dashboard |
| :--- | :--- |
| [![Palette extraction demo](docs/screenshots/palette.webp)](https://googol.work/projects/palette-paper/) | [![Dashboard with isolated sample data](docs/screenshots/admin-dashboard.webp)](docs/showcase.md#管理后台) |

Start with the [sample Markdown](examples/first-post.md). Import it as a draft, pick a cover and tags, then publish and check the build in the dashboard. [View the editor](docs/screenshots/admin-create.webp) · [Customize your site](docs/screenshots/admin-site-settings.webp) · [Manage media](docs/screenshots/admin-media.webp).

- Configure day and night artwork, the guestbook image and a public contact email independent of the administrator account.
- Showcase projects with source and demo links. Try the [palette extractor](https://googol.work/projects/palette-paper/), [two-tone dithering](https://googol.work/projects/pixel-darkroom/) or [typography tool](https://googol.work/projects/type-specimen/). User files are processed in the browser.
- Upload multiple photos with captions, host MP4/WebM via authenticated 8 MiB chunks, or embed the official Bilibili player. Videos are served as uploaded, without transcoding.
- Review guestbook entries before they appear. Approved entries load dynamically without rebuilding.
- Publish only public, published entries whose release time has arrived. Astro builds the pages, sitemap, RSS and Pagefind index. A failed build leaves the previous release active.

The demo content, private data and accounts are not bundled with fresh installs. Running the project requires no image generation API. A static rollback does not restore the database. Check public references, previous releases and caches when withdrawing material.

## Get involved

<details>
<summary>Can I host it on GitHub Pages alone?</summary>

No. Using the template copies the source, not the services. Visitors read static pages, but the editor, uploads, build queue and guestbook require a running server. Docker Compose is the supported installation method.

</details>

<details>
<summary>Can I bring existing Markdown and images?</summary>

Import a single Markdown file into the post, project or journal editor. Upload any local images separately. To move between candidate installations, use a [content package](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/content.md) to include the original files.

</details>

[Create from template](https://github.com/Googolwork/googol-blog/generate) · [Contribution guide](CONTRIBUTING.md) · [Issues](https://github.com/Googolwork/googol-blog/issues) · [hello@googol.work](mailto:hello@googol.work)

Include the version, steps, expected result and actual behavior in issues. Report security or privacy concerns by email. Never post tokens, private configuration or backups.

## License

[MIT](LICENSE). Built on [AstroPaper](https://github.com/satnaing/astro-paper) by Sat Naing, with its [original license](apps/frontend/LICENSE) preserved.

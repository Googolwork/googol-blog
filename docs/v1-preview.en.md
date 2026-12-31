# GOOGOL Blog · Try v1.0.0-rc.4

[Back to the project](../README.en.md) · [简体中文](v1-preview.md) · [Install](#install-a-fresh-site) · [First post](#publish-your-first-post) · [Test results](#test-results) · [Release notes](https://github.com/Googolwork/googol-blog/releases/tag/v1.0.0-rc.4)

Use a **fresh, isolated test site**. This is a pre-release, not a stable upgrade. [The public demo](https://googol.work/) still runs the earlier source version. Screenshots below are from Chrome sessions with sample data. The dashboard is in Chinese; this guide includes the button labels.

## Install a fresh site

**[Download the Linux package](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/googol-blog-1.0.0-rc.4.tar.gz)** · **[SHA256SUMS](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/SHA256SUMS)** · [Image digests](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/images.lock) · [Compatibility](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/compatibility.md)

Use one Linux host (amd64 or ARM64) with Docker Engine, the Compose plugin 2.24+, Bash, GNU coreutils, tar, gzip, flock, awk, sed and grep. Start with 2 CPU cores and 4 GiB RAM for testing. You do not need Git, a GitHub account, PHP or Node.js. The small download contains configuration, tools and docs. It pulls pinned container images on first use. Do not use GitHub's automatic source archive.

**1. Verify the package.** Put only the two downloaded files in a new directory. Compare the SHA-256 with the release notes, then run:

```bash
sha256sum -c SHA256SUMS
```

**2. Stop if verification fails.** Otherwise extract it and prepare a private configuration:

```bash
tar -xzf googol-blog-1.0.0-rc.4.tar.gz
cd googol-blog-1.0.0-rc.4
umask 077
cp -n .env.example .env
```

Add an unused project name to `.env`, for example `COMPOSE_PROJECT_NAME=my-blog-trial`. The defaults use SQLite and bind to loopback on port 8080. To use MariaDB 11.4, follow the [versioned configuration instructions](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/install.md) **before first boot**.

**3. Start the services.** Run these in a private terminal in the extracted directory:

```bash
bash ops/blogctl.sh install
bash ops/blogctl.sh token
```

**4. Create the first account.** Enter the one-time token at [localhost:8080/setup](http://localhost:8080/setup). Set the site name, author, URL, time zone and administrator credentials. There is no default password. Open [the dashboard](http://localhost:8080/admin) and wait for the first build under 发布中心 (Publishing) before visiting [the homepage](http://localhost:8080/).

<details>
<summary>Remote host, busy port or image pull failure?</summary>

- From your computer, run `ssh -L 8080:127.0.0.1:8080 user@host` with the correct username and host. Keep it open while visiting the local URLs above. Do not expose setup to the internet.
- If the port is taken, update `APP_PORT`, `APP_URL` and the tunnel together. Use a new project name and fresh volumes.
- Check configuration with `bash ops/blogctl.sh check` and services with `docker compose ps`. Ensure the host can reach GHCR and Docker Hub. Do not replace pinned digests with `latest`.
- Existing site? First [verify a recovery](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/recovery.md) and review the [staged upgrade guide](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/upgrade.md). Never use install over an existing deployment.

</details>

## Publish your first post

### Preview the sample journal

Open 内容迁移 (Transfer) and select 预览示例 (Preview sample). The journal has three articles, one project, one note, one album and one video. The day and night illustrations are optional. Previewing is read-only until you click 确认导入 (Confirm).

[![Seven public entries and twelve files in the sample preview](overview/rc4-preview.webp)](overview/rc4-preview.webp)

Edit and save one of the articles. Return to Transfer, confirm the checkbox and choose 撤销示例 (Remove sample). Unmodified entries disappear. Your edited entry and any files still in use remain. **This undo action only applies to the bundled example**, not arbitrary ZIP imports.

<details>
<summary>Export, address conflicts and removing the sample</summary>

[![Transfer page with public-only export selected by default](overview/rc4-transfers.webp)](overview/rc4-transfers.webp)

A ZIP preview lasts 30 minutes. Skip conflicting addresses or add a number to the new entry's address.

[![Seven conflicting addresses with skip as the default](overview/rc4-conflicts.webp)](overview/rc4-conflicts.webp)

[![Removal complete, with the edited article preserved](overview/rc4-sample-undo.webp)](overview/rc4-sample-undo.webp)

</details>

### Try your own content

1. Import [the Markdown example](../examples/first-post.md) in 文章 (Articles). It explicitly requests draft status. Change the title, check the body and visibility, then select 公开 (Public) and 已发布 (Published). Use a publication time that has already arrived.
2. Wait for the new version in 发布中心 (Publishing). Read the post and find it through search. Save a private test note under 日记 (Journal) and check from a signed-out window that visitors cannot see it.
3. Open 内容迁移 and click 下载 ZIP (Download ZIP). The default export includes only public items. Unzip it to inspect Markdown, JSON and original media. Do not use real private content in a trial.

| Album · drag to reorder | Video · pause a chunked upload |
| :--- | :--- |
| [![Album editor with three photos](overview/rc4-gallery-admin.webp)](overview/rc4-gallery-admin.webp) | [![Local video upload paused](overview/rc4-paused.webp)](overview/rc4-paused.webp) |

### Rollback, transfer or restore?

[![Publishing dashboard with storage, shared media savings, releases and an activity log](overview/rc4-release-history.webp)](overview/rc4-release-history.webp)

[Mobile view](overview/rc4-release-mobile.webp) · [Version and backup status](overview/rc4-operations.webp) · [All 17 original screenshots](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/screenshots.zip)

- **Fix a bad page:** switch to an eligible static release. This does not rewind the database. The next build uses current dashboard content.
- **Withdraw a post or make it private:** the RC pauses static origin access (HTTP 503) until an authorized replacement is ready. The dashboard stays available. Check external caches and other public references separately.
- **Move your writing:** use a [content package](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/content.md). It does not include accounts, guestbook entries or the application key.
- **Recover a site:** use a [private backup](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/recovery.md) on fresh volumes with the same version and database type. Check sign-in, content, originals and privacy.

## Test results

Commit [11139d8](https://github.com/Googolwork/googol-blog/commit/11139d8ab41cd9cab5a5b60f4a457609e7f38dbf) passed [14 release checks](https://github.com/Googolwork/googol-blog/actions/runs/52937745158) and [four source checks](https://github.com/Googolwork/googol-blog/actions/runs/52937745043). These are isolated automated observations, not performance guarantees or independent user feedback.

| Area | What was tested |
| :--- | :--- |
| Install and upgrade | Native amd64 and ARM64, each with SQLite and MariaDB 11.4. All four combinations covered setup, upgrade from the previous source release, failure recovery and safeguards after writes resumed. |
| Browser and media | [Desktop Chrome and 390px touch emulation](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897946004): three-image ordering, keyboard and swipe navigation, a 500 MiB MP4 upload with resume, integrity checks and seeking. This was not a physical phone test. |
| Publishing | [20 builds with title changes](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945920) took a median of 14 seconds. On a volume supporting hard links, one 120 MiB public video occupied 120 MiB across all releases, 2,280 MiB less than copying per release. This excludes originals, pages and backups. |
| Recovery | On amd64 with images already present, 100 entries and a random 1 GiB file restored to fresh volumes, including verification: [SQLite 62 s](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945953), [MariaDB 89 s](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945972). [Cross-architecture recovery](https://github.com/Googolwork/googol-blog/actions/runs/52937745158/job/163897945967) used smaller media. |

[Full report](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/acceptance.md) · [Per-build data](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/evidence.tsv) · [Terminal recording](https://github.com/Googolwork/googol-blog/releases/download/v1.0.0-rc.4/install.cast)

Please include the version, architecture, database and first step that blocked you in a [trial report](https://github.com/Googolwork/googol-blog/blob/v1.0.0-rc.4/docs/trial.md) or [issue](https://github.com/Googolwork/googol-blog/issues). Send privacy or security concerns directly to [hello@googol.work](mailto:hello@googol.work). Never publish tokens, configuration, backups or complete logs.

import { cp, mkdir, readFile, readdir, realpath, rename, rm, symlink, writeFile, stat } from "node:fs/promises";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { spawn } from "node:child_process";
import sharp from "sharp";

// A long-lived builder must not retain handles or stale image data between releases.
sharp.cache(false);

const sourceRoot = path.resolve(fileURLToPath(new URL("..", import.meta.url)));
const defaults = {
  root: sourceRoot,
  exchange: process.env.BLOG_EXCHANGE || path.resolve(sourceRoot, "../../runtime/exchange"),
  releases: process.env.BLOG_RELEASES || path.resolve(sourceRoot, "../../runtime/releases"),
  mediaRoot: process.env.BLOG_MEDIA || path.resolve(sourceRoot, "../admin/storage/app/private"),
};
export const safeId = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
const safeSlug = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
const safeMedia = /^media\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|gif|webp|mp4|webm)$/;
const isImage = name => typeof name === "string" && /^media\/[a-zA-Z0-9_-]+\.(jpe?g|png|gif|webp)$/.test(name);
const artwork = site => [site.hero_image, site.hero_image_dark, site.guestbook_image].filter(Boolean);
const kinds = ["article", "project", "diary", "gallery", "video"];

async function atomicJson(file, value) {
  await writeFile(file + ".tmp", JSON.stringify(value));
  await rename(file + ".tmp", file);
}

export function validateSnapshot(snapshot) {
  if (snapshot.schema_version !== 1 || !safeId.test(snapshot.id) || !Array.isArray(snapshot.contents)) throw new Error("Unsupported snapshot");
  if (!snapshot.site || typeof snapshot.site.title !== "string" || typeof snapshot.site.author !== "string") throw new Error("Missing site settings");
  const url = new URL(snapshot.site.url);
  if (!["http:", "https:"].includes(url.protocol) || url.username || url.password || url.search || url.hash || url.pathname !== "/") throw new Error("Site URL must be an HTTP(S) origin");
  new Intl.DateTimeFormat("zh-CN", { timeZone: snapshot.site.timezone || "Asia/Shanghai" });
  if (!artwork(snapshot.site).every(isImage)) throw new Error("Invalid site artwork");
  const unique = new Set();
  for (const item of snapshot.contents) {
    if (item.status !== "published" || item.visibility !== "public") throw new Error("Nonpublic content in publication");
    if (!safeSlug.test(item.slug) || !kinds.includes(item.kind)) throw new Error("Invalid content path");
    if (unique.has(`${item.kind}/${item.slug}`)) throw new Error("Duplicate content path");
    unique.add(`${item.kind}/${item.slug}`);
    if (typeof item.title !== "string" || typeof item.html !== "string") throw new Error("Missing content fields");
    if (!Number.isFinite(Date.parse(item.published_at)) || Date.parse(item.published_at) > Date.now()) throw new Error("Invalid publication time");
    for (const name of [...(item.media || []), ...(item.metadata?.library_media || []), ...(item.metadata?.video_file ? [item.metadata.video_file] : [])]) {
      if (!safeMedia.test(name)) throw new Error("Invalid media path");
    }
  }
}

export async function exportSnapshot(snapshot, destination = defaults.root, mediaDirectory = defaults.mediaRoot) {
  validateSnapshot(snapshot);
  const contentDir = path.join(destination, "src/content/published");
  const media = new Set(artwork(snapshot.site));
  const publicContents = [];
  await rm(contentDir, { recursive: true, force: true });
  await mkdir(contentDir, { recursive: true });
  await rm(path.join(destination, "public/media"), { recursive: true, force: true });
  await mkdir(path.join(destination, "public/media"), { recursive: true });
  await mkdir(path.join(destination, "public/media/previews"), { recursive: true });
  await mkdir(path.join(destination, "src/data"), { recursive: true });

  for (const item of snapshot.contents) {
    const itemMedia = [...new Set([...(item.metadata?.video_file ? [item.metadata.video_file] : []), ...(item.media || []), ...(item.metadata?.library_media || [])])];
    itemMedia.forEach(name => media.add(name));
    publicContents.push({
      id: item.id, kind: item.kind, slug: item.slug, title: item.title,
      description: item.description || item.title, html: item.html,
      published_at: item.published_at, tags: item.tags || [], featured: !!item.featured,
      media: itemMedia, metadata: item.metadata || {},
    });
    if (item.kind !== "article") continue;
    const cover = itemMedia.find(isImage);
    const meta = {
      title: item.title, description: item.description || item.title,
      author: snapshot.site.author, pubDatetime: item.published_at,
      cover, coverAlt: item.metadata?.image_captions?.split(/\r?\n/)[0] || undefined,
      modDatetime: Date.parse(item.updated_at) > Date.parse(item.published_at) ? item.updated_at : undefined,
      featured: !!item.featured, draft: false, tags: item.tags || [],
      hideEditPost: true, timezone: snapshot.site.timezone || "Asia/Shanghai",
    };
    const frontmatter = ["---", ...Object.entries(meta).filter(([, value]) => value !== undefined).map(([key, value]) => key + ": " + JSON.stringify(value)), "---", "", String(item.body || "")].join("\n");
    await writeFile(path.join(contentDir, item.slug + ".md"), frontmatter);
  }

  for (const name of media) {
    const base = await realpath(mediaDirectory);
    const source = await realpath(path.join(base, name));
    if (!source.startsWith(base + path.sep) || !(await stat(source)).isFile()) throw new Error("Invalid referenced media");
    const target = path.join(destination, "public", name);
    await mkdir(path.dirname(target), { recursive: true });
    await cp(source, target);
    if (isImage(name) && !artwork(snapshot.site).includes(name)) {
      await sharp(source, { limitInputPixels: 64000000 })
        .rotate().resize({ width: 560, height: 560, fit: "inside", withoutEnlargement: true })
        .webp({ quality: 82 }).toFile(path.join(destination, "public/media/previews", path.basename(name) + ".webp"));
    }
  }
  await writeFile(path.join(destination, "src/data/site-settings.json"), JSON.stringify(snapshot.site, null, 2));
  await writeFile(path.join(destination, "src/data/collections.json"), JSON.stringify(publicContents, null, 2));
}

export async function runBuild(root) {
  return new Promise((resolve, reject) => {
    const child = spawn(process.platform === "win32" ? "npm.cmd" : "npm", ["run", "build"], { cwd: root, stdio: "pipe", shell: process.platform === "win32", detached: process.platform !== "win32" });
    let log = "";
    const capture = data => { log = (log + data).slice(-16000); };
    child.stdout.on("data", capture);
    child.stderr.on("data", capture);
    const timer = setTimeout(() => {
      if (process.platform === "win32") child.kill();
      else { try { process.kill(-child.pid, "SIGKILL"); } catch { child.kill("SIGKILL"); } }
    }, 300000);
    child.on("error", error => { clearTimeout(timer); reject(error); });
    child.on("exit", code => { clearTimeout(timer); code === 0 ? resolve(log) : reject(new Error(log || `Build exited with ${code}`)); });
  });
}

export async function activateRelease(releases, id) {
  if (!safeId.test(id)) throw new Error("Invalid release ID");
  await stat(path.join(releases, id, "index.html"));
  await rm(path.join(releases, "current.next"), { force: true });
  await symlink(process.platform === "win32" ? path.join(releases, id) : id, path.join(releases, "current.next"), process.platform === "win32" ? "junction" : "dir");
  if (process.platform === "win32") {
    await rm(path.join(releases, "current"), { recursive: true, force: true });
  }
  await rename(path.join(releases, "current.next"), path.join(releases, "current"));
}

export async function tick(options = {}) {
  const { root, exchange, releases, mediaRoot, build = runBuild } = { ...defaults, ...options };
  for (const directory of [path.join(exchange, "requests"), path.join(exchange, "results"), releases]) await mkdir(directory, { recursive: true });
  await writeFile(path.join(exchange, "builder-heartbeat"), String(Date.now()));
  const files = (await readdir(path.join(exchange, "requests"))).filter(file => file.endsWith(".json") && safeId.test(file.slice(0, -5)));
  if (!files.length) return false;
  const ordered = await Promise.all(files.map(async file => ({ file, mtime: (await stat(path.join(exchange, "requests", file))).mtimeMs })));
  ordered.sort((a, b) => a.mtime - b.mtime);
  const file = ordered[0].file, id = file.slice(0, -5);
  const processing = path.join(exchange, "requests", id + ".processing");
  await rename(path.join(exchange, "requests", file), processing);
  const result = path.join(exchange, "results", file);
  await atomicJson(result, { status: "building", message: "Generating static pages." });
  try {
    const snapshot = JSON.parse(await readFile(processing, "utf8"));
    if (snapshot.id !== id) throw new Error("Request ID mismatch");
    if (snapshot.operation === "rollback") {
      if (!safeId.test(snapshot.target)) throw new Error("Invalid rollback target");
      await stat(path.join(releases, snapshot.target, "release.json"));
      await activateRelease(releases, snapshot.target);
      await atomicJson(result, { status: "published", release_id: snapshot.target, message: `Rolled back to ${snapshot.target}` });
    } else {
      await exportSnapshot(snapshot, root, mediaRoot);
      const log = await build(root);
      for (const required of ["index.html", "pagefind/pagefind.js", "sitemap-index.xml"]) await stat(path.join(root, "dist", required));
      const staged = path.join(releases, id + ".staging");
      await rm(staged, { recursive: true, force: true });
      await cp(path.join(root, "dist"), staged, { recursive: true });
      await writeFile(path.join(staged, "release.json"), JSON.stringify({ id, created_at: new Date().toISOString() }));
      await rm(path.join(releases, id), { recursive: true, force: true });
      await rename(staged, path.join(releases, id));
      await activateRelease(releases, id);
      await atomicJson(result, { status: "published", release_id: id, message: String(log).slice(-10000) });
    }
  } catch (error) {
    await atomicJson(result, { status: "failed", message: String(error.stack || error).slice(-12000) });
  } finally {
    await rm(processing, { force: true });
  }
  return true;
}

export async function recoverRequests(exchange = defaults.exchange) {
  await mkdir(path.join(exchange, "requests"), { recursive: true });
  for (const file of await readdir(path.join(exchange, "requests"))) {
    if (file.endsWith(".processing") && safeId.test(file.slice(0, -11))) await rename(path.join(exchange, "requests", file), path.join(exchange, "requests", file.slice(0, -11) + ".json"));
  }
}

if (process.argv.includes("--once")) await tick();
if (process.argv.includes("--watch")) {
  await recoverRequests();
  for (;;) {
    try { await tick(); } catch (error) { process.stderr.write(String(error.stack || error) + "\n"); }
    await new Promise(resolve => setTimeout(resolve, 3000));
  }
}

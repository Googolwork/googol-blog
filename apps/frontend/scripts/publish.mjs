import { mkdir, readdir, readFile, rename, rm, stat, writeFile, cp } from "node:fs/promises";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { spawn } from "node:child_process";
import { placeMedia } from "./media-store.mjs";
import { activate, activeId, atomicJson, checkPermission, reviewReleases, retainedReferences, safeId } from "./releases.mjs";
export { safeId } from "./releases.mjs";

const sourceRoot = path.resolve(fileURLToPath(new URL("..", import.meta.url)));
const defaults = {
  root: sourceRoot,
  exchange: process.env.BLOG_EXCHANGE || path.resolve(sourceRoot, "../../runtime/exchange"),
  releases: process.env.BLOG_RELEASES || path.resolve(sourceRoot, "../../runtime/releases"),
  mediaRoot: process.env.BLOG_MEDIA || path.resolve(sourceRoot, "../admin/storage/app/private"),
};
const safeSlug = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
const safeMedia = /^media\/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|gif|webp|mp4|webm)$/;
const isImage = name => typeof name === "string" && /^media\/[a-zA-Z0-9_-]+\.(jpe?g|png|gif|webp)$/.test(name);
const artwork = site => [site.hero_image, site.hero_image_dark, site.guestbook_image].filter(Boolean);
const references = item => [...new Set([
  ...(item.metadata?.video_file ? [item.metadata.video_file] : []),
  ...(item.media || []), ...(item.metadata?.library_media || []),
])];
const kinds = ["article", "project", "diary", "gallery", "video"];


export function validateSnapshot(snapshot) {
  if (![1, 2].includes(snapshot.schema_version) || !safeId.test(snapshot.id) || !Array.isArray(snapshot.contents)) throw new Error("Unsupported snapshot");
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
    for (const name of references(item)) {
      if (!safeMedia.test(name)) throw new Error("Invalid media path");
    }
  }
}

export async function exportSnapshot(snapshot, destination = defaults.root, mediaDirectory = defaults.mediaRoot, deferMedia = false) {
  validateSnapshot(snapshot);
  const contentDir = path.join(destination, "src/content/published");
  const media = new Set(artwork(snapshot.site));
  const previews = new Set();
  const publicContents = [];
  await rm(contentDir, { recursive: true, force: true });
  await mkdir(contentDir, { recursive: true });
  await rm(path.join(destination, "public/media"), { recursive: true, force: true });
  await mkdir(path.join(destination, "public/media"), { recursive: true });
  await mkdir(path.join(destination, "public/media/previews"), { recursive: true });
  await mkdir(path.join(destination, "src/data"), { recursive: true });

  for (const item of snapshot.contents) {
    const itemMedia = references(item);
    itemMedia.forEach(name => {
      media.add(name);
      if (isImage(name)) previews.add(name);
    });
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

  await writeFile(path.join(destination, "src/data/site-settings.json"), JSON.stringify(snapshot.site, null, 2));
  await writeFile(path.join(destination, "src/data/collections.json"), JSON.stringify(publicContents, null, 2));

  const plan = [...media].map(name => ({ name, preview: previews.has(name) }));
  if (!deferMedia) await placeMedia(plan, mediaDirectory, path.join(destination, "public"));
  return plan;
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

async function publish({ root, mediaRoot, releases, exchange, build }, snapshot) {
  const { id, scope, generation } = snapshot;
  // A retried job may already have committed its pointer before losing power.
  if (await activeId(releases) === id) return "Recovered already active release";
  await checkPermission(exchange, snapshot);
  const final = path.join(releases, id);
  const exists = await stat(final).catch(error => {
    if (error.code !== "ENOENT") throw error;
    return null;
  });
  if (exists) {
    await activate(exchange, releases, snapshot, id);
    return "Recovered staged release";
  }
  const plan = await exportSnapshot(snapshot, root, mediaRoot, true);
  const log = await build(root);
  const staged = path.join(releases, id + ".staging");
  await rm(staged, { recursive: true, force: true });
  try {
    await cp(path.join(root, "dist"), staged, { recursive: true });
    const files = await placeMedia(plan, mediaRoot, staged, releases);
    const contents = snapshot.contents.map(item => ({ kind:item.kind, slug:item.slug, media:references(item) }));
    const art = artwork(snapshot.site);
    await atomicJson(path.join(staged, "release.json"), {
      version: 2, id, scope, generation, created_at: new Date().toISOString(), files,
      contents, artwork:art, shared_after_removal:await retainedReferences(releases, contents, art),
    });
    await rename(staged, final);
    await activate(exchange, releases, snapshot, id);
    return String(log).slice(-10000);
  } finally {
    await rm(staged, { recursive: true, force: true });
  }
}

async function refresh(exchange, releases) {
  try {
    return await reviewReleases(exchange, releases);
  } catch (error) {
    // An index error must not relabel an already switched version as a failed build.
    process.stderr.write("Release inventory failed: " + error.message + "\n");
  }
}

export async function tick(options = {}) {
  const env = { ...defaults, build: runBuild, ...options };
  const { exchange, releases } = env;
  const requests = path.join(exchange, "requests");
  for (const directory of [requests, path.join(exchange, "results"), releases]) await mkdir(directory, { recursive: true });
  await writeFile(path.join(exchange, "builder-heartbeat"), String(Date.now()));
  const files = (await readdir(requests)).filter(file => file.endsWith(".json") && safeId.test(file.slice(0, -5)));
  if (!files.length) return false;
  const ordered = await Promise.all(files.map(async file => ({ file, mtime: (await stat(path.join(requests, file))).mtimeMs })));
  ordered.sort((a, b) => a.mtime - b.mtime);
  const file = ordered[0].file, id = file.slice(0, -5);
  const processing = path.join(requests, id + ".processing");
  const result = path.join(exchange, "results", file);
  await rename(path.join(requests, file), processing);
  await atomicJson(result, { status: "building", message: "Generating static pages." });
  let outcome;
  try {
    const snapshot = JSON.parse(await readFile(processing, "utf8"));
    if (snapshot.id !== id) throw new Error("Request ID mismatch");
    if (snapshot.operation === "rollback") {
      await activate(exchange, releases, snapshot, snapshot.target);
      outcome = { status: "published", release_id: snapshot.target, message: "Restored an authorized release" };
    } else if (["pin", "unpin", "prune", "preview"].includes(snapshot.operation)) {
      await reviewReleases(exchange, releases, { action: snapshot.operation, target: snapshot.target });
      outcome = { status: "completed", message: "Release operation: " + snapshot.operation };
    } else if (!snapshot.operation) {
      const message = await publish(env, snapshot);
      outcome = { status: "published", release_id: id, message };
    } else {
      throw new Error("Unsupported release operation");
    }
  } catch (error) {
    outcome = { status: "failed", message: String(error.stack || error).slice(-12000) };
  }
  await refresh(exchange, releases);
  await atomicJson(result, outcome);
  await rm(processing, { force: true });
  return true;
}

export async function recoverRequests(exchange = defaults.exchange) {
  const root = path.join(exchange, "requests");
  await mkdir(root, { recursive: true });
  for (const file of await readdir(root)) {
    if (!file.endsWith(".processing") || !safeId.test(file.slice(0, -11))) continue;
    const request = file.slice(0, -11) + ".json";
    const result = await readFile(path.join(exchange, "results", request), "utf8").catch(error => {
      if (error.code !== "ENOENT") throw error;
    });
    if (result && ["completed", "published", "failed"].includes(JSON.parse(result).status)) {
      await rm(path.join(root, file));
    } else {
      await rename(path.join(root, file), path.join(root, request));
    }
  }
}

if (process.argv.includes("--once")) await tick();
if (process.argv.includes("--watch")) {
  await recoverRequests();
  await mkdir(defaults.releases, {recursive: true});
  await refresh(defaults.exchange, defaults.releases);
  for (;;) {
    try { await tick(); } catch (error) {
      process.stderr.write(String(error.stack || error) + "\n");
      await recoverRequests();
    }
    await new Promise(resolve => setTimeout(resolve, 3000));
  }
}

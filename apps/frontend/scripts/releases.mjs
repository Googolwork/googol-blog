import { spawn } from "node:child_process";
import { randomUUID } from "node:crypto";
import { lstat, mkdir, readFile, readdir, readlink, rename, rm, statfs, symlink, writeFile } from "node:fs/promises";
import path from "node:path";
import { digest, objectKey, publicFile } from "./media-store.mjs";

export const safeId = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;
const day = 24 * 60 * 60 * 1000;
const absent = error => {
  if (error.code === "ENOENT") return null;
  throw error;
};

export async function atomicJson(file, value) {
  const tmp = file + "." + randomUUID() + ".tmp";
  try {
    await writeFile(tmp, JSON.stringify(value));
    await rename(tmp, file);
  } finally {
    await rm(tmp, { force: true });
  }
}

async function json(file) {
  const raw = await readFile(file, "utf8").catch(absent);
  return raw === null ? null : JSON.parse(raw);
}

// A damaged history record must never be activated or automatically removed.
// Keep live authorization and queued requests strict, including parse failures.
async function historyJson(file) {
  if (!(await lstat(file).catch(absent))?.isFile()) return null;
  try {
    return await json(file);
  } catch (error) {
    if (error instanceof SyntaxError) return null;
    throw error;
  }
}

export async function activeId(releases) {
  const link = await readlink(path.join(releases, "current")).catch(absent);
  if (link === null) return null;
  const id = path.basename(link);
  if (!safeId.test(id) || path.resolve(releases, link) !== path.resolve(releases, id)) {
    throw new Error("Unrecognized current release; cleanup blocked");
  }
  return id;
}

// PHP also locks activation.lock. Only serialize the pointer change and mutations,
// never an Astro build. Windows is limited to single-process development tests.
async function locked(exchange, apply) {
  if (process.platform === "win32") return apply();
  const child = spawn("flock", ["-w", "20", path.join(exchange, "activation.lock"), "sh", "-c", "printf 1; cat >/dev/null"]);
  child.stdin.on("error", () => {});
  const closed = new Promise(resolve => child.once("close", resolve));
  try {
    await new Promise((resolve, reject) => {
      child.once("error", reject);
      child.stdout.once("data", resolve);
      child.once("close", () => reject(new Error("Could not acquire the shared activation lock")));
    });
    return await apply();
  } finally {
    child.stdin.end();
    await closed;
  }
}

async function policy(exchange) {
  const state = await json(path.join(exchange, "policy.json"));
  if (state && (!safeId.test(state.scope) || !safeId.test(state.generation))) throw new Error("Invalid publication policy");
  return state;
}

export async function checkPermission(exchange, snapshot) {
  const state = await policy(exchange);
  if (!state || snapshot.scope !== state.scope || snapshot.generation !== state.generation) {
    throw new Error("Superseded request: publish the latest snapshot");
  }
  if (snapshot.operation === "rollback") {
    const age = Date.now() - Date.parse(snapshot.created_at);
    if (!Number.isFinite(age) || age < -60000 || age > 900000) throw new Error("Rollback authorization expired");
  }
}

async function manifest(root, id) {
  if (!safeId.test(id)) return null;
  const dir = path.join(root, id);
  if (!(await lstat(dir).catch(absent))?.isDirectory()) return null;
  const info = await historyJson(path.join(dir, "release.json"));
  if (!info || info.version !== 2 || info.id !== id || !safeId.test(info.scope) ||
      !safeId.test(info.generation) || !Array.isArray(info.files) || !Number.isFinite(Date.parse(info.created_at))) return null;
  if (!Array.isArray(info.contents) || info.contents.some(item => typeof item?.slug !== "string" ||
      typeof item.kind !== "string" || (item.media !== undefined && !Array.isArray(item.media))) ||
      (info.artwork !== undefined && !Array.isArray(info.artwork))) return null;
  for (const file of info.files) {
    if (!file || typeof file.key !== "string" || !objectKey.test(file.key) ||
        typeof file.name !== "string" || !publicFile.test(file.name) || !Number.isSafeInteger(file.bytes) ||
        file.bytes <= 0 || !/^[a-f0-9]{64}$/.test(file.sha256)) return null;
  }
  return info;
}

// A path removed from one entry can still be legitimately served by another.
// Only the count reaches the admin report; the manifest is never public.
export async function retainedReferences(root, contents, artwork) {
  const old = await manifest(root, await activeId(root));
  if (!old?.contents) return 0;
  const links = new Map(contents.map(c => [c.kind + "/" + c.slug, new Set(c.media)]));
  const publicNames = new Set([...artwork, ...contents.flatMap(c => c.media)]);
  const retained = new Set();
  for (const before of old.contents) {
    const after = links.get(before.kind + "/" + before.slug);
    for (const name of before.media || []) {
      if (!after?.has(name) && publicNames.has(name)) retained.add(name);
    }
  }
  for (const name of old.artwork || []) {
    if (!artwork.includes(name) && publicNames.has(name)) retained.add(name);
  }
  return retained.size;
}

export async function validateRelease(root, info) {
  if (!info) throw new Error("Not a managed release");
  const dir = path.join(root, info.id);
  for (const name of ["index.html", "pagefind/pagefind.js", "sitemap-index.xml"]) {
    const f = await lstat(path.join(dir, name));
    if (!f.isFile() || f.size === 0) throw new Error("Incomplete release");
  }
  for (const file of info.files) {
    const f = path.join(dir, file.name);
    const attrs = await lstat(f);
    if (!attrs.isFile() || attrs.size !== file.bytes || await digest(f) !== file.sha256) throw new Error("Missing or damaged media");
  }
}

export async function activate(exchange, releases, snapshot, target) {
  const info = await manifest(releases, target);
  if (!info || info.scope !== snapshot.scope) throw new Error("Missing release or outdated privacy scope");
  if (snapshot.operation === "rollback" && !(await lstat(path.join(releases, target, ".activated")).catch(absent))?.isFile()) {
    throw new Error("Cannot restore a version that never went live");
  }
  await validateRelease(releases, info);
  await locked(exchange, async () => {
    await checkPermission(exchange, snapshot);
    const next = path.join(releases, "current.next");
    const current = path.join(releases, "current");
    await rm(next, { force: true });
    await symlink(process.platform === "win32" ? path.join(releases, target) : target,
      next, process.platform === "win32" ? "junction" : "dir");
    if (process.platform === "win32" && await activeId(releases)) await rm(current);
    await rename(next, current);
    // Marker loss only removes rollback eligibility; the current pointer wins.
    await atomicJson(path.join(releases, target, ".activated"), { time: Date.now() })
      .catch(error => process.stderr.write("Activation history unavailable: " + error.code + "\n"));
  });
}

// Only valid v2 manifests are managed. Existing unversioned trees and unrecognized
// directories remain untouched. Include queued rollback/pin targets in protection.
async function inventory(exchange, releases, now) {
  const current = await activeId(releases);
  const state = await policy(exchange);
  const protectedIds = new Set();
  const requests = path.join(exchange, "requests");
  for (const file of await readdir(requests)) {
    if (!/\.(json|processing)$/.test(file)) continue;
    const job = await json(path.join(requests, file));
    if (job?.target) protectedIds.add(job.target);
  }
  const entries = [];
  const quarantine = path.join(releases, "_retired");
  let legacy = 0;
  for (const root of [releases, quarantine]) {
    const retired = root === quarantine;
    const list = await readdir(root).catch(absent) || [];
    for (const id of list.filter(id => safeId.test(id))) {
      const record = await manifest(root, id);
      if (!record) { legacy++; continue; }
      const dir = path.join(root, id);
      const pinned = Boolean(await lstat(path.join(dir, ".pin")).catch(absent));
      const marker = retired ? await historyJson(path.join(dir, ".retired.json")) : null;
      const isCurrent = id === current;
      const activated = isCurrent || !!(await lstat(path.join(dir, ".activated")).catch(absent))?.isFile();
      const compatible = record.scope === state?.scope;
      entries.push({
        id, record, pinned, activated, retired, current: isCurrent, protected: isCurrent || pinned || protectedIds.has(id),
        eligible: activated && compatible && !retired && !isCurrent,
        expired: retired && Number.isSafeInteger(marker?.time) && marker.time > 0 && marker.time <= now - day,
        created_at: record.created_at, location: dir,
      });
    }
  }
  entries.sort((a, b) => Date.parse(b.created_at) - Date.parse(a.created_at) || b.id.localeCompare(a.id));
  const retained = new Set(entries.filter(e => e.activated && !e.current && !e.retired).slice(0, 4).map(e => e.id));
  for (const e of entries) e.candidate = !e.retired && !e.protected && !retained.has(e.id);
  return { current, state, entries, legacy };
}

async function summarize(exchange, releases, now) {
  const { current, state, entries, legacy } = await inventory(exchange, releases, now);
  const pool = path.join(releases, "_objects");
  const refs = new Map();
  let bytes = 0, logical = 0, copied = 0, reclaimable = 0;
  for (const e of entries) {
    for (const f of e.record.files) {
      logical += f.bytes;
      if (!f.shared) {
        copied++;
        bytes += f.bytes;
        if (e.retired || e.candidate) reclaimable += f.bytes;
      }
      if (!e.retired && !e.candidate) refs.set(f.key, true);
    }
  }
  for (const key of await readdir(pool).catch(absent) || []) {
    if (!objectKey.test(key)) continue;
    const info = await lstat(path.join(pool, key));
    if (!info.isFile()) continue;
    bytes += info.size;
    if (!refs.has(key)) reclaimable += info.size;
  }
  const stats = await statfs(releases);
  const active = entries.find(e => e.current)?.record;
  const report = {
    generated_at: new Date(now).toISOString(), current, legacy, bytes, logical, copied, reclaimable,
    free: stats.bavail * stats.bsize, scope: state?.scope ?? null,
    active_generation: active?.generation ?? null,
    active_scope: active?.scope ?? null, shared_after_removal: active?.shared_after_removal ?? 0,
    entries: entries.map(({ id, pinned, retired, current, activated, eligible, protected: keep, candidate, created_at }) =>
      ({ id, pinned, retired, current, activated, eligible, protected: keep, candidate, created_at })),
  };
  await atomicJson(path.join(exchange, "catalog.json"), report);
  return report;
}

export async function reviewReleases(exchange, releases, { action = "preview", target, now = Date.now() } = {}) {
  if (action === "preview") return summarize(exchange, releases, now);
  await locked(exchange, async () => {
    const { entries, current, state } = await inventory(exchange, releases, now);
    if (["pin","unpin"].includes(action)) {
      const entry = entries.find(e => e.id === target && !e.retired);
      if (!entry) throw new Error("Unknown release");
      const marker = path.join(entry.location, ".pin");
      if (action === "pin") await atomicJson(marker, { time: now });
      else await rm(marker, { force: true });
      return;
    }
    if (action !== "prune" || !state || !entries.some(e => e.current && e.record.scope === state.scope)) {
      throw new Error("Cleanup requires a current verified release");
    }
    const trash = path.join(releases, "_retired");
    await mkdir(trash, { recursive: true });
    if (!(await lstat(trash)).isDirectory()) throw new Error("Invalid quarantine");
    const live = new Set();
    for (const e of entries) {
      if (e.id !== current && !e.protected && e.expired) {
        await rm(e.location, { recursive: true });
        continue;
      }
      for (const f of e.record.files) live.add(f.key);
      if (e.candidate) {
        await atomicJson(path.join(e.location, ".retired.json"), { time: now });
        await rename(e.location, path.join(trash, e.id));
      }
    }
    const pool = path.join(releases, "_objects");
    const info = await lstat(pool).catch(absent);
    if (!info?.isDirectory()) return;
    for (const key of await readdir(pool)) {
      if (live.has(key) || (!objectKey.test(key) && !/^\.tmp-[0-9a-f-]{36}$/.test(key))) continue;
      const file = path.join(pool, key);
      const obj = await lstat(file);
      if (obj.isFile() && obj.nlink === 1 && obj.mtimeMs <= now - day) await rm(file);
    }
  });
  return summarize(exchange, releases, now);
}

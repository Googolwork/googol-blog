import { createHash, randomUUID } from "node:crypto";
import { createReadStream } from "node:fs";
import { chmod, copyFile, link, lstat, mkdir, open, realpath, rename, rm, statfs } from "node:fs/promises";
import path from "node:path";
import sharp from "sharp";

// Cache keys describe the input and exact transform. Never mutate a linked object.
const thumbnail = "webp-560-82-v1";
const copyErrors = new Set(["EXDEV", "ENOTSUP", "EOPNOTSUPP", "EPERM", "EMLINK", "ENOSYS", "EINVAL"]);
export const objectKey = /^(?:raw|webp-560-82-v1)-[a-f0-9]{64}$/;
export const publicFile = /^media\/(?:[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png|gif|webp|mp4|webm)|previews\/[a-zA-Z0-9_-]+\.(?:jpg|jpeg|png|gif|webp)\.webp)$/;
sharp.cache(false);

async function checkType(file) {
  const extension = path.extname(file).slice(1);
  if (["mp4", "webm"].includes(extension)) {
    const stream = await open(file, "r");
    try {
      const data = Buffer.alloc(4096);
      const {bytesRead} = await stream.read(data);
      if (extension === "mp4" && bytesRead >= 12 && data.toString("ascii", 4, 8) === "ftyp") return;
      if (extension === "webm" && data.readUInt32BE() === 0x1a45dfa3 && data.includes("webm")) return;
    } finally {
      await stream.close();
    }
  } else {
    const info = await sharp(file, {limitInputPixels:64000000}).metadata();
    if (info.format === (extension === "jpg" ? "jpeg" : extension)) return;
  }
  throw new Error("Referenced file does not match its media type");
}

export async function digest(file) {
  const hash = createHash("sha256");
  for await (const chunk of createReadStream(file)) hash.update(chunk);
  return hash.digest("hex");
}

export async function available(file, bytes) {
  const fs = await statfs(file);
  if (fs.bavail * fs.bsize < bytes + 8 * 1024 * 1024) {
    throw new Error("Insufficient disk space for this publication; current release retained");
  }
}

async function store(pool, key, bytes, make) {
  const dest = path.join(pool, key);
  try {
    const prior = await lstat(dest);
    if (!prior.isFile() || !prior.size || (bytes && prior.size !== bytes)) throw new Error("Damaged public object");
    return dest;
  } catch (error) {
    if (error.code !== "ENOENT") throw error;
  }
  await available(pool, bytes);
  const tmp = path.join(pool, ".tmp-" + randomUUID());
  try {
    await make(tmp);
    if (bytes && await digest(tmp) !== key.slice(4)) throw new Error("Media changed during publication");
    if (process.platform !== "win32") await chmod(tmp, 0o444);
    await rename(tmp, dest);
    return dest;
  } finally {
    await rm(tmp, { force: true });
  }
}

export async function placeMedia(plan, from, dest, releases, linkFile = link) {
  const files = [];
  if (!plan.length) return files;
  const root = await realpath(from);
  const pool = releases && path.join(releases, "_objects");
  if (pool) {
    await mkdir(pool, { recursive: true });
    if (!(await lstat(pool)).isDirectory()) throw new Error("Invalid object directory");
  }
  const put = async (name, key, bytes, make) => {
    if (!publicFile.test(name)) throw new Error("Invalid public media destination");
    const target = path.join(dest, name);
    await mkdir(path.dirname(target), { recursive: true });
    if (!pool) return make(target);
    const object = await store(pool, key, bytes, make);
    let shared = true;
    try {
      await linkFile(object, target);
    } catch (error) {
      if (!copyErrors.has(error.code)) throw error;
      await available(dest, (await lstat(object)).size);
      await copyFile(object, target);
      shared = false;
    }
    const info = await lstat(target);
    files.push({ name, key, bytes: info.size, shared, sha256: bytes ? key.slice(4) : await digest(target) });
  };
  for (const { name, preview } of plan) {
    const file = path.join(root, name);
    const source = await realpath(file);
    const info = await lstat(file);
    if (!source.startsWith(root + path.sep) || !info.isFile() || !info.size) throw new Error("Invalid referenced media");
    await checkType(file);
    const hash = await digest(source);
    await put(name, "raw-" + hash, info.size, target => copyFile(source, target));
    if (preview) {
      const raw = pool ? path.join(pool, "raw-" + hash) : source;
      await put("media/previews/" + path.basename(name) + ".webp", thumbnail + "-" + hash, 0, target =>
        sharp(raw, { limitInputPixels: 64000000 }).rotate()
          .resize({ width: 560, height: 560, fit: "inside", withoutEnlargement: true })
          .webp({ quality: 82 }).toFile(target));
    }
  }
  return files;
}

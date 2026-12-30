import test from "node:test";
import assert from "node:assert/strict";
import { mkdtemp, mkdir, readFile, rm, writeFile, symlink } from "node:fs/promises";
import os from "node:os";
import path from "node:path";
import { validateSnapshot, exportSnapshot, tick } from "./publish.mjs";

const valid = () => ({ schema_version: 1, id: "11111111-1111-4111-8111-111111111111", site: { title: "GOOGOL", author: "Max", url: "https://example.com/", timezone: "Asia/Shanghai" }, contents: [] });

test("rejects non-public or unsafe snapshots", () => {
  const snapshot = valid();
  snapshot.contents = [{ kind: "article", slug: "ok", status: "draft", visibility: "public", html: "", published_at: new Date().toISOString() }];
  assert.throws(() => validateSnapshot(snapshot), /Nonpublic/);
  snapshot.contents[0].status = "published";
  snapshot.contents[0].slug = "../escape";
  assert.throws(() => validateSnapshot(snapshot), /Invalid content path/);
});

test("video metadata is validated and exported ahead of legacy media", async () => {
  const root = await mkdtemp(path.join(os.tmpdir(), "googol-video-export-"));
  const mediaRoot = path.join(root, "private");
  const snapshot = valid();
  snapshot.contents = [{ kind: "video", slug: "video", title: "Video", status: "published", visibility: "public", html: "", published_at: new Date().toISOString(), media: ["media/old.mp4"], metadata: { video_file: "../secret.mp4" } }];
  try {
    assert.throws(() => validateSnapshot(snapshot), /Invalid media path/);
    snapshot.contents[0].metadata.video_file = "media/new.mp4";
    await mkdir(path.join(mediaRoot, "media"), { recursive: true });
    await writeFile(path.join(mediaRoot, "media/new.mp4"), "new video");
    await writeFile(path.join(mediaRoot, "media/old.mp4"), "old video");
    await exportSnapshot(snapshot, path.join(root, "frontend"), mediaRoot);
    const items = JSON.parse(await readFile(path.join(root, "frontend/src/data/collections.json"), "utf8"));
    assert.deepEqual(items[0].media, ["media/new.mp4", "media/old.mp4"]);
    assert.equal(await readFile(path.join(root, "frontend/public/media/new.mp4"), "utf8"), "new video");
  } finally {
    await rm(root, { recursive: true, force: true });
  }
});

test("failed build leaves the current release active", async () => {
  const root = await mkdtemp(path.join(os.tmpdir(), "googol-publish-root-"));
  const exchange = await mkdtemp(path.join(os.tmpdir(), "googol-publish-exchange-"));
  const releases = await mkdtemp(path.join(os.tmpdir(), "googol-publish-releases-"));
  try {
    await mkdir(path.join(exchange, "requests"));
    const oldRelease = path.join(releases, "aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa");
    await mkdir(oldRelease);
    await writeFile(path.join(oldRelease, "index.html"), "old");
    await symlink(oldRelease, path.join(releases, "current"), process.platform === "win32" ? "junction" : "dir");
    const snapshot = valid(); snapshot.id = "22222222-2222-4222-8222-222222222222";
    await writeFile(path.join(exchange, "requests", snapshot.id + ".json"), JSON.stringify(snapshot));
    await tick({ root, exchange, releases, mediaRoot: root, build: async () => { throw new Error("intentional build failure"); } });
    assert.equal(await readFile(path.join(releases, "current", "index.html"), "utf8"), "old");
    const result = JSON.parse(await readFile(path.join(exchange, "results", snapshot.id + ".json"), "utf8"));
    assert.equal(result.status, "failed");
  } finally {
    await Promise.all([rm(root, { recursive: true, force: true }), rm(exchange, { recursive: true, force: true }), rm(releases, { recursive: true, force: true })]);
  }
});

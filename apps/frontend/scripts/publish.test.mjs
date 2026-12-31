import test from "node:test";
import assert from "node:assert/strict";
import { mkdtemp, mkdir, readFile, rm, writeFile, symlink, stat, readdir, rename, open } from "node:fs/promises";
import { randomUUID } from "node:crypto";
import os from "node:os";
import path from "node:path";
import { validateSnapshot, exportSnapshot, tick, recoverRequests } from "./publish.mjs";
import { reviewReleases, activeId } from "./releases.mjs";
import { placeMedia } from "./media-store.mjs";
import sharp from "sharp";

const testVideo = Buffer.from("000000186674797069736f6d0000020069736f6d69736f32","hex");

const valid = () => ({ schema_version: 1, id: "11111111-1111-4111-8111-111111111111", site: { title: "GOOGOL", author: "Max", url: "https://example.com/", timezone: "Asia/Shanghai" }, contents: [] });

test("only referenced artwork and covers reach public pages and previews", async () => {
  const root = await mkdtemp(path.join(os.tmpdir(), "googol-covers-"));
  const source = path.join(root, "private");
  const snapshot = valid();
  const destination = path.join(root, "site");
  try {
    snapshot.site.hero_image = "../secret.png";
    assert.throws(() => validateSnapshot(snapshot), /Invalid site artwork/);
    delete snapshot.site.hero_image;
    snapshot.site.guestbook_image = "media/not-an-image.mp4";
    assert.throws(() => validateSnapshot(snapshot), /Invalid site artwork/);
    snapshot.site.guestbook_image = "media/letter.png";
    snapshot.site.hero_image = "media/hero.png";
    snapshot.site.hero_image_dark = "media/night.png";
    snapshot.contents.push({
      kind: "article", title: "Hello", slug: "hello", published_at: new Date().toISOString(),
      status: "published", visibility: "public", html: "", media: ["media/cover.png","media/hero.png"],
      metadata: { image_captions: "Morning\nEvening" },
    });
    await mkdir(path.join(source, "media"), { recursive: true });
    for (const file of ["hero", "night", "cover", "private", "letter"]) {
      await sharp({create: {width: 800, height: 400, channels: 3, background: "red"}})
        .png().toFile(path.join(source, "media", file + ".png"));
    }
    await exportSnapshot(snapshot, destination, source);
    const media = path.join(destination, "public/media");
    const article = await readFile(path.join(destination, "src/content/published/hello.md"), "utf8");
    assert.match(article, /cover: "media\/cover.png"/);
    assert.match(article, /coverAlt: "Morning"/);
    assert.equal((await sharp(await readFile(path.join(media, "previews/cover.png.webp"))).metadata()).width, 560);
    assert.equal((await sharp(await readFile(path.join(media, "previews/hero.png.webp"))).metadata()).width, 560);
    await assert.rejects(readFile(path.join(media,"previews/night.png.webp")), {code:"ENOENT"});
    assert.ok((await readFile(path.join(media,"night.png"))).length > 0);
    assert.ok((await readFile(path.join(media,"letter.png"))).length > 0);
    await assert.rejects(readFile(path.join(media, "private.png")), { code:"ENOENT" });
    await exportSnapshot(valid(), destination, source);
    await assert.rejects(readFile(path.join(media,"hero.png")), { code:"ENOENT" });
    await assert.rejects(readFile(path.join(media,"previews/cover.png.webp")), { code:"ENOENT" });
  } finally {
    await rm(root, { recursive: true, force: true });
  }
});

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
    await writeFile(path.join(mediaRoot, "media/new.mp4"), testVideo);
    await writeFile(path.join(mediaRoot, "media/old.mp4"), Buffer.concat([testVideo,testVideo]));
    await exportSnapshot(snapshot, path.join(root, "frontend"), mediaRoot);
    const items = JSON.parse(await readFile(path.join(root, "frontend/src/data/collections.json"), "utf8"));
    assert.deepEqual(items[0].media, ["media/new.mp4", "media/old.mp4"]);
    assert.deepEqual(await readFile(path.join(root, "frontend/public/media/new.mp4")), testVideo);
    await writeFile(path.join(mediaRoot, "media/new.mp4"), "not really video");
    await assert.rejects(exportSnapshot(snapshot, path.join(root, "frontend"), mediaRoot), /media type/);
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
    const policy = { scope: randomUUID(), generation: randomUUID() };
    Object.assign(snapshot, policy);
    await writeFile(path.join(exchange, "policy.json"), JSON.stringify(policy));
    await writeFile(path.join(exchange, "requests", snapshot.id + ".json"), JSON.stringify(snapshot));
    await tick({ root, exchange, releases, mediaRoot: root, build: async () => { throw new Error("intentional build failure"); } });
    assert.equal(await readFile(path.join(releases, "current", "index.html"), "utf8"), "old");
    const result = JSON.parse(await readFile(path.join(exchange, "results", snapshot.id + ".json"), "utf8"));
    assert.equal(result.status, "failed");
    assert.match(result.message, /intentional build failure/);
  } finally {
    await Promise.all([rm(root, { recursive: true, force: true }), rm(exchange, { recursive: true, force: true }), rm(releases, { recursive: true, force: true })]);
  }
});

async function fixture(t) {
  const root = await mkdtemp(path.join(os.tmpdir(), "googol-release-"));
  t.after(() => rm(root, { recursive: true, force: true }));
  const exchange = path.join(root, "exchange");
  const releases = path.join(root, "versions");
  const mediaRoot = path.join(root, "private");
  const requests = path.join(exchange, "requests");
  const policy = { scope: randomUUID(), generation: randomUUID() };
  const update = () => writeFile(path.join(exchange, "policy.json"), JSON.stringify(policy));
  for (const dir of [requests, releases, path.join(mediaRoot, "media"), path.join(root, "dist/pagefind")]) {
    await mkdir(dir, { recursive: true });
  }
  await update();
  const build = async () => {
    for (const file of ["index.html", "pagefind/pagefind.js", "sitemap-index.xml"]) {
      await writeFile(path.join(root, "dist", file), "fixture");
    }
    return "built";
  };
  const request = async (attrs = {}, action = build) => {
    const payload = { ...valid(), schema_version: 2, ...policy, id: randomUUID(), created_at:new Date().toISOString(), ...attrs };
    const file = payload.id + ".json";
    await writeFile(path.join(requests, file), JSON.stringify(payload));
    await tick({ root, exchange, releases, mediaRoot, build: action });
    return JSON.parse(await readFile(path.join(exchange, "results", file), "utf8"));
  };
  return { root, mediaRoot, exchange, releases, requests, policy, update, request, build };
}

test("twenty releases share public bytes without linking a private original", async t => {
  const { mediaRoot, exchange, releases, request } = await fixture(t);
  const source = path.join(mediaRoot,"media/film.mp4");
  const film = await open(source, "wx");
  const size = process.env.LARGE_MEDIA_TEST === "1" ? 120 * 1024 * 1024 : 65536;
  const chunk = Buffer.alloc(65536, 0x53);
  testVideo.copy(chunk);
  for (let i=0;i<size;i+=chunk.length) await film.write(chunk);
  await film.close();
  const ids = [];
  const physical = new Set();
  for (let i = 0; i < 20; i++) {
    const start = performance.now();
    const result = await request({ contents: [{ kind: "video", slug:"movie", title:"Film "+i,
      status:"published", visibility:"public", html:"", media:["media/film.mp4"], published_at:new Date().toISOString() }] });
    assert.equal(result.status, "published", result.message);
    ids.push(result.release_id);
    const file = await stat(path.join(releases, result.release_id, "media/film.mp4"), {bigint:true});
    physical.add(String(file.dev)+":"+file.ino);
    if (process.env.LARGE_MEDIA_TEST) t.diagnostic("Round "+(i+1)+": "+Math.round(performance.now()-start)+"ms; allocated: "+Number(file.blocks)*512+"B; data files: "+physical.size);
    assert.equal(Number(file.size), size);
    assert.notEqual(file.ino, (await stat(source, {bigint:true})).ino);
  }
  assert.equal(physical.size, 1);
  assert.equal((await readdir(path.join(releases, "_objects"))).length, 1);
  assert.equal(await activeId(releases), ids.at(-1));
  const file = await stat(path.join(releases, "current/media/film.mp4"));
  t.diagnostic("20 versions: "+file.size+" bytes, "+file.nlink+" links, one inode, "+(file.blocks * 512)+" allocated bytes");
  const inspect = opts => reviewReleases(exchange, releases, opts);
  const before = await inspect();
  assert.equal(before.entries.filter(e=>e.candidate).length, 15);
  assert.equal(before.reclaimable, 0);
  assert.equal(before.logical, size * 20);
  assert.equal(before.bytes, size);
  await inspect({action:"pin", target:ids[0]});
  await writeFile(path.join(exchange, "requests", randomUUID()+".json"), JSON.stringify({operation:"rollback", target:ids[1]}));
  const unknown = path.join(releases, randomUUID());
  await mkdir(unknown);
  await writeFile(path.join(unknown,"release.json"), "{}");
  const retired = await inspect({action:"prune"});
  assert.equal(retired.entries.filter(e=>e.retired).length,13);
  assert.equal(retired.legacy,1);
  for (const id of [ids[0], ids[1], ids.at(-1)]) assert.ok(retired.entries.find(e=>e.id===id).protected);
  const after = await inspect({action:"prune",now:Date.now()+86400001});
  assert.equal(after.entries.length,7);
  await stat(unknown);
  await stat(path.join(releases,"current/media/film.mp4"));
});

test("unlinked media stays quarantined for one day, originals and unknown files survive", async t => {
  const { exchange,releases,mediaRoot,request } = await fixture(t);
  const src = path.join(mediaRoot, "media/small.png");
  await sharp({create:{width:16,height:16,channels:3,background:"blue"}}).png().toFile(src);
  const result = await request({contents: [{ kind:"article", title:"sample",slug:"one", body:"test",
    visibility:"public",status:"published",published_at:new Date().toISOString(),html:"",media:["media/small.png"] }]});
  assert.equal(result.status,"published",result.message);
  const pool = path.join(releases, "_objects");
  await writeFile(path.join(pool,"unmanaged"),"protected");
  for (let i=0;i<5;i++) assert.equal((await request()).status,"published");
  const preview = await reviewReleases(exchange,releases);
  assert.ok(preview.reclaimable>0);
  await reviewReleases(exchange,releases,{action:"prune"});
  assert.equal((await readdir(pool)).length,3);
  await reviewReleases(exchange,releases,{action:"prune",now:Date.now()+86401000});
  assert.deepEqual(await readdir(pool),["unmanaged"]);
  await stat(src);
});

test("a late build cannot reactivate withdrawn content, even by rollback to a pin", async t => {
  const { releases, exchange, request, build, policy, update } = await fixture(t);
  const first = await request();
  await reviewReleases(exchange, releases, { action:"pin", target:first.release_id });
  const late = await request({},async () => {
    policy.scope=randomUUID();
    policy.generation=randomUUID();
    await update();
    return build();
  });
  assert.equal(late.status,"failed");
  assert.equal(await activeId(releases),first.release_id);
  const newer = await request();
  assert.equal(newer.status,"published");
  const undo = await request({operation:"rollback",target:first.release_id});
  assert.equal(undo.status,"failed");
  assert.equal(await activeId(releases),newer.release_id);
  const again = await request();
  const expired = await request({operation:"rollback",target:newer.release_id,created_at:"2020-01-01T00:00:00Z"});
  assert.equal(expired.status,"failed");
  assert.equal(await activeId(releases),again.release_id);
  const revert = await request({operation:"rollback", target:newer.release_id});
  assert.equal(again.status,"published");
  assert.equal(revert.status,"published");
  assert.equal(await activeId(releases),newer.release_id);
});

test("an interrupted or incomplete staging directory is not a rollback target", async t => {
  const { root, releases, exchange, request, build } = await fixture(t);
  const current = await request();
  const id = randomUUID();
  const failed = await request({id},async () => {
    await build();
    await rm(path.join(root,"dist/pagefind/pagefind.js"));
  });
  assert.equal(failed.status,"failed");
  const report = await reviewReleases(exchange,releases);
  const staged = report.entries.find(e => e.id===id);
  assert.equal(staged.eligible,false);
  assert.equal(staged.candidate,true);
  assert.equal((await request({operation:"rollback",target:id})).status,"failed");
  assert.equal(await activeId(releases),current.release_id);
});

test("damaged historical metadata is archived without blocking a fresh publication", async t => {
  const { exchange,releases,request } = await fixture(t);
  const first = (await request()).release_id;
  const broken = path.join(releases,first,"release.json");
  await writeFile(broken,'{"version":2,');
  const inspect = options => reviewReleases(exchange,releases,options);
  assert.equal((await inspect()).legacy,1);
  await assert.rejects(inspect({action:"prune"}),/current verified release/);
  const next = await request();
  assert.equal(next.status,"published",next.message);
  assert.equal((await request({operation:"rollback",target:first})).status,"failed");
  assert.equal(await activeId(releases),next.release_id);
  const bad = JSON.parse(await readFile(path.join(releases,next.release_id,"release.json"),"utf8"));
  await writeFile(broken,JSON.stringify({...bad,id:first,files:[null]}));
  assert.equal((await inspect({action:"prune"})).legacy,1);
  assert.ok((await stat(broken)).isFile());
  await writeFile(path.join(exchange,"policy.json"),"{");
  await assert.rejects(inspect(),SyntaxError);
  assert.equal((await request()).status,"failed");
  assert.equal(await activeId(releases),next.release_id);
});

test("missing media and ENOSPC keep the last working pointer", async t => {
  const { releases, request } = await fixture(t);
  const first = await request();
  const missing = await request({site:{...valid().site,hero_image:"media/missing.jpg"}});
  assert.equal(missing.status,"failed");
  const full = await request({},async () => {throw Object.assign(new Error("disk full"),{code:"ENOSPC"});});
  assert.equal(full.status,"failed");
  assert.equal(await activeId(releases), first.release_id);
});

test("recovery after pointer switch never rebuilds the serving directory", async t => {
  const { releases, exchange, request, requests } = await fixture(t);
  const first = await request();
  const file = first.release_id;
  await writeFile(path.join(requests, file+".processing"),JSON.stringify({id:file}));
  await recoverRequests(exchange);
  assert.deepEqual(await readdir(requests),[]);
  await rename(path.join(exchange,"results",file+".json"),path.join(exchange,"initial"));
  const recovered = await request({id:file},()=>{throw new Error("must not run");});
  assert.equal(recovered.status,"published");
  assert.equal(await activeId(releases),file);
  await stat(path.join(releases, "current/index.html"));
});

test("a volume without hard links falls back to a real copy", async t => {
  const { releases,mediaRoot,root } = await fixture(t);
  await writeFile(path.join(mediaRoot, "media/movie.mp4"), testVideo);
  const [file] = await placeMedia([{name:"media/movie.mp4"}],mediaRoot,path.join(root,"backup"),releases,
    async () => { throw Object.assign(new Error("Cannot link"), {code:"EXDEV"}); });
  assert.equal(file.shared,false);
  assert.deepEqual(await readFile(path.join(root,"backup/media/movie.mp4")),testVideo);
});

test("withdrawal reports shared references without serving exclusive media", async t => {
  const { exchange, mediaRoot, releases, request } = await fixture(t);
  for (const photo of ["shared","only"]) {
    await sharp({create:{width:16,height:16,channels:3,background:"blue"}})
      .png().toFile(path.join(mediaRoot, "media/"+photo+".png"));
  }
  const entry = {kind:"article", title:"A", slug:"one", body:"sample", status:"published",
    published_at:new Date().toISOString(),visibility:"public",html:"",media:["media/shared.png","media/only.png"]};
  const second = {...entry,slug:"two",media:[],metadata:{library_media:["media/shared.png"]}};
  assert.equal((await request({contents:[entry,second]})).status,"published");
  assert.equal((await request({contents:[second]})).status,"published");
  assert.equal((await reviewReleases(exchange,releases)).shared_after_removal,1);
  await stat(path.join(releases,"current/media/shared.png"));
  await assert.rejects(stat(path.join(releases,"current/media/only.png")),{code:"ENOENT"});
  assert.equal((await request({contents:[]})).status,"published");
  assert.equal((await reviewReleases(exchange,releases)).shared_after_removal,0);
});

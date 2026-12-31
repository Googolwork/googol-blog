// Always start Chrome with a fresh profile against a disposable loopback instance.
import { createRequire } from "node:module";
import { randomBytes } from "node:crypto";
import { mkdir, stat } from "node:fs/promises";
import assert from "node:assert/strict";
import path from "node:path";

const root = path.resolve(import.meta.dirname, "../..");
const { chromium } = createRequire(path.join(root, ".runtime/check/package.json"))("playwright");
const sample = path.join(root, "apps/admin/resources/sample/media");
const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
const modal = page => page.locator(".fi-modal-window:visible").last();

async function go(page, route) {
  const response = await page.goto(route, { waitUntil: "domcontentloaded" });
  assert(response.ok(), "GET " + route + " HTTP " + response.status());
  await page.waitForLoadState("networkidle");
}
async function shot(page, dir, name) {
  await page.evaluate(() => document.fonts.ready);
  if (new URL(page.url()).pathname.startsWith("/admin/")) {
    await page.waitForFunction(() => {
      const panel = document.querySelector(".fi-main");
      if (!panel || !panel.checkVisibility({checkOpacity:true,checkVisibilityCSS:true})) return false;
      const shade = document.querySelector(".fi-sidebar-close-overlay");
      return innerWidth >= 1024 || !shade?.checkVisibility({checkOpacity:true,checkVisibilityCSS:true});
    });
  }
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
  await page.screenshot({path:path.join(dir,name + ".png"),animations:"disabled"});
  assert(overflow <= 2, name+" overflows horizontally by "+overflow+"px");
}
async function wizard(page, token, shots) {
  const email = "editor@example.test";
  const password = randomBytes(24).toString("hex");
  await go(page,"/setup");
  await shot(page,shots,"install");
  const data = {token,email,password,password_confirmation:password,title:"潮汐笔记",author:"编辑部"};
  for (const [name,value] of Object.entries(data)) {
    await page.locator('input[name="'+name+'"]').fill(value);
  }
  await page.locator('button[type=submit]').click();
  await page.waitForURL("**/admin/login");
  await page.waitForLoadState("networkidle");
  await page.locator('input[type=email]').fill(email);
  await page.locator('input[type=password]').fill(password);
  await page.locator('button[type=submit]').first().click();
  await page.waitForURL("**/admin",{waitUntil:"domcontentloaded"});
  await page.getByText("最近编辑",{exact:true}).first().waitFor();
  assert.equal((await page.request.get("/setup")).status(),404);
  console.log("Wizard, token retirement and browser login passed");
}
async function transfer(page, shots) {
  await page.getByText("导入示例",{exact:true}).first().click();
  await page.getByText("预览示例",{exact:true}).first().click();
  await page.getByText("确认导入",{exact:true}).first().waitFor();
  await shot(page,shots,"preview");
  await page.locator('form[action$="/confirm"] input[name="display"]').check();
  await page.getByText("确认导入",{exact:true}).first().click();
  await page.getByText(/已导入 7 条/).first().waitFor();
  await shot(page,shots,"transfers");
  const download = page.waitForEvent("download");
  await page.getByText("下载 ZIP",{exact:true}).first().click();
  const zip = await download;
  assert((await stat(await zip.path())).size > 500000);
  await page.locator('input[name="archive"]').setInputFiles({
    name:"journal.zip",mimeType:"application/zip",buffer:await (await import("node:fs/promises")).readFile(await zip.path()),
  });
  await page.getByText("journal.zip",{exact:true}).waitFor();
  await page.getByText("检查并预览",{exact:true}).first().click();
  await page.getByText(/7 个地址冲突/).first().waitFor();
  await shot(page,shots,"conflicts");
  await page.getByText("取消预览",{exact:true}).first().click();
  await page.getByText("预览示例",{exact:true}).or(page.getByText("撤销示例",{exact:true})).first().waitFor();
  await go(page,"/admin/maintenance");
  await shot(page,shots,"operations");
  await go(page,"/admin/publishing");
  await shot(page,shots,"publishing");
  await page.setViewportSize({width:390,height:844});
  await go(page,"/admin/transfers");
  await shot(page,shots,"transfer-mobile");
  await page.setViewportSize({width:1440,height:980});
  console.log("Admin import, export, conflicts, cancel and status pages passed");
}
async function editor(page, section, title, slug) {
  await go(page, "/admin/" + section + "?action=create");
  const form = modal(page);
  await form.waitFor();
  await form.locator('input[id$=".title"]').first().fill(title);
  await form.locator('input[id$=".slug"]').first().fill(slug);
  await form.locator('select[id$=".status"]').first().selectOption("published");
  return form;
}
async function save(page, title) {
  await modal(page).locator('button[type="submit"]:visible').first().click();
  await page.getByText(title,{exact:true}).first().waitFor();
  await modal(page).waitFor({state:"hidden"});
}
async function gallery(page, shots) {
  const title="光线练习";
  const form=await editor(page,"galleries",title,"light-test");
  const files = [1,2,3].map(i => path.join(sample,"journal-coast-"+i+".webp"));
  const chooser = page.waitForEvent("filechooser");
  await form.locator(".filepond--label-action").first().click();
  await (await chooser).setFiles(files);
  const rows=form.locator(".filepond--item");
  await page.waitForFunction(()=>document.querySelectorAll('.filepond--item[data-filepond-item-state="processing-complete"]').length === 3);
  await wait(650);
  await rows.nth(1).evaluate(el=>el.scrollIntoView({block:"center"}));
  await wait(450);
  // FilePond sorts visually with transforms, not by reordering DOM nodes.
  const names=()=>rows.evaluateAll(items=>items.sort((a,b)=>a.getBoundingClientRect().top-b.getBoundingClientRect().top)
    .map(el=>el.querySelector(".filepond--file-info-main").textContent));
  const before=await names();
  const a=await rows.nth(0).boundingBox(), b=await rows.nth(1).boundingBox();
  const x=a.x+a.width*.45, y=a.y+a.height*.5;
  await page.mouse.move(x,y);
  await page.mouse.down();
  await wait(300);
  await page.mouse.move(b.x+b.width*.45,b.y+b.height*.8,{steps:22});
  await wait(450);
  await page.mouse.up();
  await wait(800);
  const after=await names();
  await shot(page,shots,"gallery-admin");
  assert.notDeepEqual(after,before,"No change to FilePond image order");
  await save(page,title);
  console.log("Three photos uploaded and reordered:", after.join(","));
  return after;
}
export async function checkAdmin({baseURL,token,shots,small=false}) {
  assert(["http://127.0.0.1:41789","http://localhost:18087"].includes(baseURL));
  await mkdir(shots,{recursive:true});
  const browser = await chromium.launch({channel:"chrome",headless:true});
  const page=await browser.newPage({baseURL,viewport:{width:1440,height:980},locale:"zh-CN",timezoneId:"Asia/Shanghai"});
  page.setDefaultTimeout(small?240000:45000);
  const issues=[];
  page.on("pageerror",e=>issues.push(e.name));
  page.on("response",r=>{
    const route=new URL(r.url()).pathname;
    if (/^\/livewire[-/]/.test(route) && r.status()>=500) issues.push("Editor returned HTTP "+r.status());
    if (r.status()>=400 && r.request().method()!=="GET") console.log("HTTP",r.status(),route.replace(/^\/livewire-[a-z0-9]+/,"/livewire").substring(0,42));
  });
  await page.route("**/*",route=>new URL(route.request().url()).origin===baseURL?route.continue():route.abort());
  try {
    console.log("Google Chrome",browser.version());
    await wizard(page,token,shots);
    await transfer(page,shots);
    await trialDocuments(page,shots,small);
    const order=await gallery(page,shots);
    if (!small) await checkPublic({page,browser,baseURL,shots,order});
    assert.deepEqual(issues,[]);
  } catch (error) {
    if (new URL(page.url()).pathname.startsWith("/admin") && !page.url().includes("/login")) {
      console.log("Stopped at:",new URL(page.url()).pathname);
      await page.screenshot({path:path.join(shots,"failure.png")});
    }
    throw error;
  } finally {
    await browser.close();
  }
}

async function videoUpload(page, shots) {
  const title="十秒校色片";
  const form=await editor(page,"videos",title,"signal-test");
  const input=form.getByLabel("选择本地视频");
  const file=path.join(process.env.RUNNER_TEMP,"sample-500.mp4");
  await input.setInputFiles(path.join(process.env.RUNNER_TEMP,"oversize.mp4"));
  await form.getByText(/请选择不超过 500 MiB/).waitFor();
  const response = await page.evaluate(async () => {
    const resp = await fetch("/api/admin/video-uploads", { method:"POST", credentials:"same-origin",
      headers:{"Content-Type":"application/json","Accept":"application/json",
        "X-CSRF-TOKEN":document.querySelector('meta[name="csrf-token"]').content},
      body:JSON.stringify({ name:"large.mp4",size:524288001 })});
    return resp.status;
  });
  assert.equal(response,422);
  let chunk0=0;
  page.on("request",req=>{if (req.url().endsWith("/chunks/0")) chunk0++;});
  // Simulate a slow network at a known byte offset, and pause using the UI.
  await page.route("**/api/admin/video-uploads/*/chunks/2", async route=>{
    await wait(1200);
    await route.continue().catch(()=>{});
  }, { times:1 });
  const partial=page.waitForRequest("**/api/admin/video-uploads/*/chunks/2");
  await input.setInputFiles(file);
  await partial;
  await form.getByText("暂停",{exact:true}).click();
  await form.getByText("已暂停，可以继续上传。").waitFor();
  await shot(page,shots,"paused");
  await form.getByText("继续 / 重试",{exact:true}).click();
  await form.getByText(/已上传，请保存视频条目/).waitFor({timeout:240000});
  assert.equal(chunk0,1);
  await save(page,title);
  console.log("500 MiB upload, pause/resume, one initial chunk, both 500 MiB+1 rejections passed");
}
async function published(page, url) {
  const deadline=Date.now()+380000;
  while (Date.now()<deadline) {
    const response=await page.request.get(url,{timeout:15000});
    if (response.status()===200) return;
    await wait(3500);
  }
  throw new Error("Publication did not become readable: "+url);
}
async function trialDocuments(page, shots, small) {
  const {execFileSync}=await import("node:child_process");
  const title="潮声测量笔记";
  const slug="tide-notes";
  const body="## Tideworkshop\n\n- Low tide\n- High tide\n\n\x60\x60\x60js\nconst tide = 42;\n\x60\x60\x60";
  async function upload(section, slug, title, visibility, body) {
    const form=await editor(page,section,"临时标题",slug);
    const picker=page.waitForEvent("filechooser");
    await form.locator(".filepond--label-action").first().click();
    const header="---\ntitle: "+title+"\nvisibility: "+visibility+"\ndate: 2025-10-03\n---\n";
    await (await picker).setFiles({name:slug+".md",mimeType:"text/markdown",buffer:Buffer.from(header+body)});
    await page.waitForFunction(expected=>Array.from(document.querySelectorAll('input[id$=".title"]')).some(el=>el.value===expected),title);
    assert.equal(await form.locator('select[id$=".visibility"]').first().inputValue(),visibility);
    assert.equal(await form.locator('select[id$=".status"]').first().inputValue(),"published");
    await save(page,title);
  }
  await upload("articles",slug,title,"public",body);
  await upload("diaries","private-journal","仅自己可见的测试日记","private","Unlisteddiary");
  if (small) return;
  await published(page,"/posts/"+slug+"/");
  await go(page,"/posts/"+slug+"/");
  await page.getByRole("heading",{name:"Tideworkshop"}).first().waitFor();
  assert(await page.getByRole("listitem").filter({hasText:"Low tide"}).count());
  assert((await page.locator("pre code").first().innerText()).includes("const tide = 42;"));
  await shot(page,shots,"trial-article");
  assert.equal((await page.request.get("/diary/private-journal/")).status(),404);
  await go(page,"/search/");
  const counts=await page.evaluate(async()=>{
    const index=await import("/pagefind/pagefind.js");
    return [(await index.search("Tideworkshop")).results.length,(await index.search("Unlisteddiary")).results.length];
  });
  assert(counts[0]>0 && counts[1]===0);
  await go(page,"/admin/transfers");
  const download = page.waitForEvent("download");
  await page.getByText("下载 ZIP",{exact:true}).first().click();
  const file=await (await download).path();
  const list=execFileSync("unzip",["-Z1",file],{encoding:"utf8"}).trim().split("\n");
  assert(!list.some(name=>name.includes("private-journal")));
  const article=execFileSync("unzip",["-p",file,"content/article/tide-notes.md"],{encoding:"utf8"});
  assert(article.includes("Tideworkshop") && article.includes("const tide = 42;"));
  console.log("Trial workflow: Markdown file, code, search and ZIP passed; private diary absent from page, index and export");
}
async function publicationProof(page,browser,baseURL,shots) {
  const title="Journalcanary";
  const slug="scope-check";
  const form=await editor(page,"articles",title,slug);
  await form.locator('textarea[id$=".description"]').first().fill("Journalcanary 测试片段");
  await save(page,title);
  const publicPath="/posts/"+slug+"/";
  await published(page,publicPath);
  const verify=async expected=>{
    // Fresh context on each side: neither cached JS nor a logged-in session
    // may be used as evidence of what an anonymous visitor can read.
    const reader=await browser.newPage({baseURL});
    try {
      assert.equal((await reader.request.get(publicPath)).status(),expected?200:404);
      for (const location of ["/rss.xml","/sitemap-0.xml"]) {
        const response=await reader.request.get(location);
        assert.equal(response.status(),200);
        assert.equal((await response.text()).includes(slug),expected,location);
      }
      await go(reader,"/search/");
      const hits=await reader.evaluate(async query=>{
        const index=await import("/pagefind/pagefind.js");
        return (await index.search(query)).results.length;
      },title);
      assert.equal(hits>0,expected,"Search results inconsistent with current scope");
    } finally {
      await reader.close();
    }
  };
  await verify(true);
  await go(page,"/admin/articles");
  await page.locator("tr").filter({hasText:title}).getByText("编辑",{exact:true}).first().click();
  const edit=modal(page);
  await edit.locator('select[id$=".visibility"]').first().selectOption("private");
  await save(page,title);
  const deadline=Date.now()+380000;
  while(Date.now()<deadline && (await page.request.get(publicPath)).status()!==404) await wait(3000);
  await verify(false);
  await go(page,"/admin/publishing");
  await shot(page,shots,"release-history");
  await page.setViewportSize({width:390,height:844});
  await page.getByText("版本管理",{exact:true}).first().click({trial:true});
  await shot(page,shots,"release-mobile");
  await page.setViewportSize({width:1440,height:980});
  console.log("Withdrawal verified: anonymous article, RSS, sitemap and Pagefind before and after");
}
async function checkUndo(page,shots) {
  const edited="留下一行海风";
  await go(page,"/admin/articles");
  const target=page.locator("tr").filter({hasText:"一行里，放多少个字才舒服？"});
  await target.getByText("编辑",{exact:true}).first().click();
  await modal(page).locator('input[id$=".title"]').first().fill(edited);
  await save(page,edited);
  await go(page,"/admin/transfers");
  const undo=page.locator('form[action$="/undo"]');
  await undo.locator('input[name="confirm"]').check();
  await undo.locator('button[type="submit"]').click();
  await page.getByText(/已移除 6 条示例，保留 1 条已修改内容/).first().waitFor();
  await page.waitForLoadState("networkidle");
  await page.getByText("预览示例",{exact:true}).first().click({trial:true});
  await shot(page,shots,"sample-undo");
  await published(page,"/posts/a-readable-measure/");
  const response = await page.request.get("/posts/a-readable-measure/");
  assert((await response.text()).includes(edited));
  assert.equal((await page.request.get("/gallery/between-tides/")).status(),404);
  assert.equal((await page.request.get("/gallery/light-test/")).status(),200);
  assert.equal((await page.request.get("/posts/tide-notes/")).status(),200);
  console.log("Sample removal verified: 6 removed, 1 edited row and independent uploads preserved");
}
async function checkPublic({page,browser,baseURL,shots,order}) {
  await videoUpload(page,shots);
  await published(page,"/videos/signal-test/");
  await go(page,"/gallery/light-test/");
  const gallery=page.locator("[data-photo]");
  assert.equal(await gallery.count(),3);
  const {createHash}=await import("node:crypto");
  const {readFile}=await import("node:fs/promises");
  const digest=buffer=>createHash("sha256").update(buffer).digest("hex");
  for(let i=0;i<3;i++) {
    const ref=await gallery.nth(i).getAttribute("data-photo");
    const response=await page.request.get(ref);
    assert.equal(response.status(),200);
    assert.equal(digest(await response.body()),digest(await readFile(path.join(sample,order[i]))),"Published order differs from the screen");
  }
  await gallery.first().click();
  const dialog=page.locator(".gallery-dialog[open]");
  await dialog.waitFor();
  await page.keyboard.press("ArrowRight");
  assert.equal(await dialog.locator("[data-photo-count]").innerText(),"2 / 3");
  await page.keyboard.press("ArrowLeft");
  await page.keyboard.press("Escape");
  await dialog.waitFor({state:"hidden"});
  assert(await gallery.first().evaluate(el=>el===document.activeElement));
  const mobile=await browser.newPage({baseURL, viewport:{width:390,height:844},isMobile:true,hasTouch:true,deviceScaleFactor:1});
  await go(mobile,"/gallery/light-test/");
  await mobile.locator("[data-photo]").first().tap();
  const picture=mobile.locator("dialog[open] .gallery-stage img");
  await picture.evaluate(el=>el.decode());
  const box=await picture.boundingBox();
  const touch=await mobile.context().newCDPSession(mobile);
  const point=x=>({x:box.x+box.width*x,y:box.y+box.height*.5});
  await touch.send("Input.dispatchTouchEvent",{type:"touchStart",touchPoints:[point(.85)]});
  for (const pos of [.75,.55,.35,.15]) {
    await touch.send("Input.dispatchTouchEvent",{type:"touchMove",touchPoints:[point(pos)]});
  }
  await touch.send("Input.dispatchTouchEvent",{type:"touchEnd",touchPoints:[]});
  await mobile.getByText("2 / 3",{exact:true}).waitFor();
  await picture.evaluate(el=>el.decode());
  await shot(mobile,shots,"mobile-gallery");
  await mobile.locator("dialog[open] [data-close]").tap();
  await mobile.locator("dialog[open]").waitFor({state:"hidden"});
  await go(mobile,"/");
  await shot(mobile,shots,"mobile-home");
  await mobile.close();
  console.log("Gallery byte-for-byte order, arrows, focus, Esc and native Chrome touch emulation passed");
  await go(page,"/videos/signal-test/");
  const video=page.locator("video.blog-video");
  await video.evaluate(async v=>{
    v.volume=0.2;
    await v.play();
  });
  await page.waitForFunction(()=>document.querySelector("video").currentTime>1);
  const result=await video.evaluate(async v=>{
    v.pause();
    const audio=v.webkitAudioDecodedByteCount;
    await new Promise(resolve=>{v.addEventListener("seeked",resolve,{once:true});v.currentTime=7;});
    return {audio,time:v.currentTime,src:v.currentSrc,width:v.videoWidth};
  });
  assert(result.audio>0 && result.time>=6.95 && result.width===640);
  const response=await page.request.get(result.src,{headers:{Range:"bytes=12345-13368"}});
  assert.equal(response.status(),206);
  assert.equal(response.headers()["content-range"],"bytes 12345-13368/524288000");
  assert.equal((await response.body()).length,1024);
  await shot(page,shots,"video");
  console.log("Decoded audio bytes:",result.audio,"seek:",result.time,"range: HTTP 206");
  await go(page,"/posts/a-readable-measure/");
  assert(await page.locator("pre code").first().isVisible());
  await shot(page,shots,"reading");
  await go(page,"/search/");
  const hits=await page.evaluate(async()=>{
    const index=await import("/pagefind/pagefind.js");
    const results=await index.search("36em");
    return Promise.all(results.results.map(async hit=>(await hit.data()).url));
  });
  assert(hits.some(url=>url.includes("/posts/a-readable-measure")));
  console.log("Rendered Markdown and real Pagefind index passed");
  await publicationProof(page,browser,baseURL,shots);
  await checkUndo(page,shots);
}

if (process.env.GITHUB_ACTIONS==="true" && process.env.BLOG_BROWSER_TEST==="1") {
  const {execFileSync}=await import("node:child_process");
  const token=execFileSync("bash",["ops/blogctl.sh","token"],{encoding:"utf8"}).trim();
  try {
    await checkAdmin({baseURL:"http://localhost:18087",token,shots:path.join(process.env.RUNNER_TEMP,"shots")});
  } catch (error) {
    console.error(error.stack.split("\n").filter(line=>!line.includes("fill(")).join("\n").slice(0,1300));
    process.exitCode=1;
  }
}

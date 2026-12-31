import { open, stat, copyFile } from "node:fs/promises";
import path from "node:path";
import { execFileSync } from "node:child_process";
import assert from "node:assert/strict";

assert.equal(process.env.GITHUB_ACTIONS,"true");
const tmp = process.env.RUNNER_TEMP;
const video = path.join(tmp,"source.mp4");
execFileSync("ffmpeg",["-nostdin","-loglevel","error","-f","lavfi","-i","testsrc2=size=640x360:rate=24",
  "-f","lavfi","-i","sine=frequency=440:sample_rate=44100","-t","10","-c:v","libx264","-pix_fmt","yuv420p",
  "-c:a","aac","-b:a","96k","-movflags","+faststart",video]);
// ISO BMFF 'free' padding gives exact upload boundaries without re-encoding
// a ten-second clip at an unrealistic bitrate. Fill real disk blocks.
for (const size of [120,500]) {
  const dest = path.join(tmp,"sample-"+size+".mp4");
  await copyFile(video,dest);
  const file = await open(dest,"a");
  const free = size*1024**2 - (await stat(dest)).size;
  const header=Buffer.alloc(8);
  header.writeUInt32BE(free);
  header.write("free",4,"ascii");
  await file.write(header);
  const block = Buffer.alloc(1024**2,0x47);
  for(let i=8;i<free;i+=block.length) await file.write(block,0,Math.min(block.length,free-i));
  await file.close();
  assert.equal((await stat(dest)).size,size*1024**2);
  const tracks=execFileSync("ffprobe",["-v","error","-show_entries","stream=codec_type","-of","csv=p=0",dest],{encoding:"utf8"});
  assert(tracks.includes("audio") && tracks.includes("video"));
}
const tooBig=await open(path.join(tmp,"oversize.mp4"),"wx");
await tooBig.truncate(500*1024**2+1);
await tooBig.close();

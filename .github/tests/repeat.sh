#!/usr/bin/env bash
set -Eeuo pipefail
[[ $GITHUB_ACTIONS == true && $COMPOSE_PROJECT_NAME == googol-ci-* ]]
repo=$GITHUB_WORKSPACE
# Constrain only the builder. This is not a 2 GiB whole-host certification.
docker update --cpus 2 --memory 2g --memory-swap 2g "$(docker compose ps -q builder)"
docker compose exec -T --user www-data -e GOOGOL_INSTALL_TEST=1 -e EXPECTED_DATABASE=sqlite admin php < "$repo/.github/tests/first-run.php"
docker compose cp "$RUNNER_TEMP/sample-120.mp4" admin:/var/www/html/storage/app/private/media/fixed.mp4
docker compose exec -T admin chown www-data:www-data storage/app/private/media/fixed.mp4
report=$RUNNER_TEMP/evidence.tsv
printf 'cycle\tseconds\tdevice-inode\tallocated-bytes\tlinks\trelease\n' > "$report"
for i in {1..20}; do
    start=$SECONDS
    docker compose exec -T --user www-data -e GOOGOL_INSTALL_TEST=1 -e ROUND="$i" admin php < "$repo/.github/tests/repeat.php"
    title=$(printf 'Probe cycle %02d end' "$i")
    until curl -fsS http://127.0.0.1:18087/posts/disk-probe/ -o "$RUNNER_TEMP/page.html" && grep -Fq "$title" "$RUNNER_TEMP/page.html"; do
        if ((SECONDS-start>340)); then
            docker compose exec -T builder node -e 'const fs=require("fs");for(const name of fs.readdirSync("/exchange/results")) {let r=JSON.parse(fs.readFileSync("/exchange/results/"+name)); if(r.status==="failed") console.log(r.message.slice(-500))}'
            exit 1
        fi
        sleep 3
    done
    read -r inode blocks bytes size count < <(docker compose exec -T builder stat -c '%d:%i %b %B %s %h' /releases/current/media/fixed.mp4)
    release=$(docker compose exec -T builder readlink /releases/current)
    [[ $size == 125829120 && $count -eq $((i+1)) && $((blocks*bytes)) -le 125833216 ]]
    printf '%d\t%d\t%s\t%d\t%d\t%s\n' "$i" "$((SECONDS-start))" "$inode" "$((blocks*bytes))" "$count" "$release" | tee -a "$report"
done
[[ $(tail -n +2 "$report" | cut -f3 | sort -u | wc -l) == 1 ]]
[[ $(tail -n +2 "$report" | cut -f6 | sort -u | wc -l) == 20 ]]
docker compose exec -T builder node -e '
  const fs=require("fs"), assert=require("assert/strict");
  const pool="/releases/_objects", keys=fs.readdirSync(pool);
  assert.equal(keys.length,1);
  const file=fs.statSync(pool+"/"+keys[0]);
  assert.equal(file.nlink,21);
  assert.equal(file.size,125829120);
  assert.notEqual(file.ino,fs.statSync("/data/app/private/media/fixed.mp4").ino);
'
echo '20 full static builds; one 120 MiB public object plus 20 hard links.' >> "$GITHUB_STEP_SUMMARY"
docker compose exec -T builder node -e '
  const fs = require("fs"), assert = require("assert/strict");
  const read = key => fs.readFileSync("/sys/fs/cgroup/memory."+key,"utf8").trim();
  const cap = Number(read("max")), peak = Number(read("peak"));
  assert.equal(cap, 2147483648);
  assert(peak > 0);
  assert.match(read("events"),/^oom_kill 0$/m);
  console.log("Builder only: 2 CPUs, "+cap+" byte cap, "+peak+" peak bytes, no OOM kill");
' | tee -a "$GITHUB_STEP_SUMMARY"

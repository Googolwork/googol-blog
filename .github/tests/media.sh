#!/usr/bin/env bash
set -Eeuo pipefail
[[ $GITHUB_ACTIONS == true && ${1:-} =~ ^(chrome|repeat)$ ]]
suite=$1
export COMPOSE_PROJECT_NAME=googol-ci-${GITHUB_RUN_ID}-${GITHUB_RUN_ATTEMPT}-$suite
export APP_URL=http://localhost:18087 APP_PORT=18087
export DOCKER_CONFIG=$RUNNER_TEMP/clean-docker
mkdir -p "$DOCKER_CONFIG" "$RUNNER_TEMP/test" "$RUNNER_TEMP/shots"
cd "$RUNNER_TEMP/bundle"
sha256sum -c SHA256SUMS
tar -xzf googol-blog-*.tar.gz --strip-components=1 -C "$RUNNER_TEMP/test"
cd "$RUNNER_TEMP/test"
if [[ $suite == chrome ]]; then
    # Record terminal output only. Never record the token or password.
    TERM=xterm-256color COMPOSE_PROGRESS=plain script -qec \
        'stty cols 120 rows 32 && exec asciinema rec -q -c "bash ops/blogctl.sh install" "$RUNNER_TEMP/startup.cast"' /dev/null
    # Check the complete stream (a line may span frames), including the actual
    # one-time value without exposing it in an argument, artifact or log.
    bash ops/blogctl.sh token | node -e '
        const fs = require("node:fs");
        const secret = fs.readFileSync(0, "utf8").trim();
        const frames = fs.readFileSync(process.argv[1], "utf8").trim().split("\n").map(JSON.parse);
        const header = frames.shift();
        if (header.version !== 2 || frames.some(row => row[1] !== "o")) process.exit(1);
        const text = frames.map(row => row[2]).join("");
        if (!secret || text.includes(secret) || !text.includes("Open http://localhost:18087/setup") ||
            /BEGIN .*KEY|password|[a-f0-9]{48}/i.test(text.replaceAll(/sha256:[a-f0-9]{64}/g, ""))) process.exit(1);
    ' "$RUNNER_TEMP/startup.cast"
    cp "$RUNNER_TEMP/startup.cast" "$RUNNER_TEMP/install.cast"
else
    bash ops/blogctl.sh install
fi
trap 'docker compose down' EXIT
node "$GITHUB_WORKSPACE/.github/tests/film.mjs"
if [[ $suite == chrome ]]; then
    BLOG_BROWSER_TEST=1 node "$GITHUB_WORKSPACE/.github/tests/browser.mjs"
    expected=$(sha256sum "$RUNNER_TEMP/sample-500.mp4" | awk '{print $1}')
    actual=$(docker compose exec -T builder sh -c 'sha256sum /releases/current/media/*.mp4' | awk '!/import-/ { print $1 }')
    [[ $actual == "$expected" ]]
    echo 'Chrome: active wizard, edit, gallery, status, export, 500 MiB media SHA-256 and playback verified.' >> "$GITHUB_STEP_SUMMARY"
else
    bash "$GITHUB_WORKSPACE/.github/tests/repeat.sh"
fi

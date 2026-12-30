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
bash ops/blogctl.sh install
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

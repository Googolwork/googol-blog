#!/usr/bin/env bash
set -Eeuo pipefail
umask 077
[[ ${GITHUB_ACTIONS:-} == true && ${DB_VARIANT:-} =~ ^(sqlite|mariadb)$ && -n $RUNNER_TEMP ]]
repo=$PWD
base=$RUNNER_TEMP/first
bundle=$RUNNER_TEMP/bundle
old=$repo/.runtime/previous
[[ -f $old/compose.yaml && ! -f $old/VERSION ]]
mkdir "$base"
cd "$bundle"
sha256sum -c SHA256SUMS
tar -xzf googol-blog-*.tar.gz -C "$base" --strip-components=1
[[ ! -e $base/.env && ! -e $base/apps && ! -e $base/.git ]]
cd "$base"
export DOCKER_CONFIG=$RUNNER_TEMP/clean-docker
mkdir "$DOCKER_CONFIG"
unset APP_PORT APP_URL COMPOSE_FILE COMPOSE_PROJECT_NAME DB_PASSWORD DB_ROOT_PASSWORD
id=googol-ci-${GITHUB_RUN_ID}-${GITHUB_RUN_ATTEMPT}-$DB_VARIANT
export TEST_PASSWORD
TEST_PASSWORD=$(openssl rand -hex 24)
config() {
    {
        printf 'COMPOSE_PROJECT_NAME=%s\nAPP_URL=http://localhost:18087\nAPP_PORT=%s\nAPP_BIND=127.0.0.1\nSESSION_SECURE_COOKIE=false\n' "$2" "$3"
        if [[ $DB_VARIANT == mariadb ]]; then
            printf 'COMPOSE_FILE=compose.yaml:compose.mariadb.yaml\nDB_PASSWORD=%s\nDB_ROOT_PASSWORD=%s\n' "$(openssl rand -hex 24)" "$(openssl rand -hex 24)"
        fi
    } > "$1/.env"
}
first() {
    docker compose exec -T --user www-data -e GOOGOL_INSTALL_TEST=1 -e EXPECTED_DATABASE="$DB_VARIANT" admin php < "$repo/.github/tests/first-run.php"
}
fixture() {
    docker compose exec -T --user www-data -e GOOGOL_INSTALL_TEST=1 -e TEST_PASSWORD -e EXPECTED_DIGEST \
        -e RECOVERY_MODE="$1" admin php < "$repo/.github/tests/recovery.php"
}
must_fail() {
    if "$@"; then printf 'Expected rejection, got success\n'; exit 1; fi
}
config "$base" "$id-fresh" 18087
docker compose config --quiet
if docker compose config | grep -q '^    build:'; then exit 2; fi
# The hosted runner has compilers. Expose only the Linux host tools in the
# published instructions, even when PHP, Git or Node is installed elsewhere.
mkdir "$RUNNER_TEMP/host-tools"
for binary in bash docker gzip tar sha256sum flock realpath awk dirname tr sed cut id mkdir chmod grep sort df uname; do
    ln -s "$(type -P "$binary")" "$RUNNER_TEMP/host-tools/$binary"
done
PATH="$RUNNER_TEMP/host-tools" bash ops/blogctl.sh install
token=$(bash ops/blogctl.sh token)
[[ $token =~ ^[a-f0-9]{48}$ ]]
if docker compose logs admin | grep -Fq "$token"; then exit 3; fi
first
must_fail bash ops/blogctl.sh token
must_fail bash ops/blogctl.sh install
printf 'Fresh install from locked anonymous images: OK\n'
docker compose down
cd "$old"
config "$old" "$id-legacy" 18087
docker compose up -d --build --wait --wait-timeout 240
first
[[ ! -e storage ]]
fixture seed
export EXPECTED_DIGEST
EXPECTED_DIGEST=$(fixture digest)
[[ $EXPECTED_DIGEST =~ ^[0-9a-f]{64}$ ]]
tool=$base/ops/blogctl.sh
daily=$RUNNER_TEMP/daily
bash "$tool" backup "$daily"
config "$base" "$id-collision" 18087
must_fail bash "$tool" upgrade "$daily" "$RUNNER_TEMP/collision"
config "$base" "$id-test" 18088
cp -a "$daily" "$RUNNER_TEMP/expired"
date -u -d '2 days ago' '+%FT%TZ' > "$RUNNER_TEMP/expired/COMPLETE"
must_fail bash "$tool" upgrade "$RUNNER_TEMP/expired" "$RUNNER_TEMP/old-backup"
docker compose exec -T admin test ! -e storage/framework/down
start=$SECONDS
bash "$tool" upgrade "$daily" "$RUNNER_TEMP/pre-abort"
[[ $(<"$RUNNER_TEMP/pre-abort/PHASE") == STAGED ]]
# Failure between staging and opening: the second check must catch inventory drift.
cp "$RUNNER_TEMP/pre-abort/INVENTORY" "$RUNNER_TEMP/real-inventory"
printf 'fault\n' > "$RUNNER_TEMP/pre-abort/INVENTORY"
must_fail bash "$tool" finish-upgrade "$RUNNER_TEMP/pre-abort"
cp "$RUNNER_TEMP/real-inventory" "$RUNNER_TEMP/pre-abort/INVENTORY"
bash "$tool" abort-upgrade "$RUNNER_TEMP/pre-abort"
[[ $(fixture digest) == "$EXPECTED_DIGEST" ]]
docker compose exec -T admin test ! -f storage/framework/down
curl -fsSo /dev/null http://127.0.0.1:18087/posts/fixture-0/
echo "Legacy restore after aborted upgrade: OK, $((SECONDS-start)) seconds"
config "$base" "$id-ready" 18089
start=$SECONDS
bash "$tool" upgrade "$daily" "$RUNNER_TEMP/pre-upgrade"
bash "$tool" finish-upgrade "$RUNNER_TEMP/pre-upgrade"
must_fail bash "$tool" abort-upgrade "$RUNNER_TEMP/pre-upgrade"
cd "$base"
[[ $(fixture digest) == "$EXPECTED_DIGEST" ]]
fixture verify
docker compose restart builder
docker compose exec -T --user www-data admin php artisan blog:tick
[[ $(curl -sSo /dev/null -w '%{http_code}' http://127.0.0.1:18089/posts/fixture-0/) == 404 ]]
[[ $(curl -sSo /dev/null -w '%{http_code}' http://127.0.0.1:18089/media/exclusive.png) == 404 ]]
elapsed=$((SECONDS-start))
echo "Verified upgrade + checks ($DB_VARIANT): $elapsed seconds"
printf '### %s / %s\n\nAnonymous images, fresh setup, 100 existing entries, abort and retry, closed wizard, identity, media, privacy and re-publication verified in %ss (second upgrade + verification).\n' \
    "$(dpkg --print-architecture)" "$DB_VARIANT" "$elapsed" >> "$GITHUB_STEP_SUMMARY"
docker compose down

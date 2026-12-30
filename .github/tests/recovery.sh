#!/usr/bin/env bash
set -Eeuo pipefail
[[ ${GITHUB_ACTIONS:-} == true && ${COMPOSE_PROJECT_NAME:-} == googol-ci-* && $APP_URL == http://localhost:18087 ]]
source_project=$COMPOSE_PROJECT_NAME
target=${source_project}-restored
export TEST_PASSWORD
TEST_PASSWORD=$(openssl rand -hex 24)
export LARGE_FIXTURE=${LARGE_FIXTURE:-0}
scratch=$(mktemp -d)
ctl() { bash ops/blogctl.sh "$@"; }
exercise() {
    docker compose exec -T --user www-data -e GOOGOL_INSTALL_TEST=1 -e TEST_PASSWORD \
        -e LARGE_FIXTURE -e EXPECTED_DIGEST -e RECOVERY_MODE="$1" admin php <.github/tests/recovery.php
}
reject() {
    if ctl "$@"; then echo 'Expected operation to be rejected'; exit 1; fi
}
# These project names only exist on the disposable runner.
trap 'COMPOSE_PROJECT_NAME=$target docker compose down' EXIT
exercise seed
export EXPECTED_DIGEST
EXPECTED_DIGEST=$(exercise digest)
[[ $EXPECTED_DIGEST =~ ^[a-f0-9]{64}$ ]]
ctl backup "$scratch/valid"
ctl verify "$scratch/valid"
reject restore "$scratch/valid"
cp -al "$scratch/valid" "$scratch/broken"
unlink "$scratch/broken/storage.tgz"
truncate -s 10 "$scratch/broken/storage.tgz"
reject verify "$scratch/broken"
cp -al "$scratch/valid" "$scratch/wrong"
unlink "$scratch/wrong/version"
printf 'unrelated-version\n' > "$scratch/wrong/version"
reject verify "$scratch/wrong"
# A forced failure after stopping the services must release the maintenance lock.
if (sha256sum() { return 47; }; export -f sha256sum; ctl backup "$scratch/faulted"); then exit 1; fi
docker compose exec -T admin test ! -f storage/framework/down
docker compose exec -T builder node --version
docker compose stop gateway
export COMPOSE_PROJECT_NAME=$target APP_PORT=18088
if [[ ${FROM_IMAGES:-0} != 1 ]]; then
    for service in admin gateway builder; do
        docker tag "$source_project-$service" "$target-$service"
    done
fi
start=$SECONDS
ctl restore "$scratch/valid"
exercise verify
elapsed=$((SECONDS-start))
((elapsed<1800))
echo "Restore + check: $elapsed seconds; 100 entries; large fixture: $LARGE_FIXTURE"
printf '### %s / %s\n\n100 entries, large fixture: %s, restored and verified in %ss. Negative tests passed.\n' \
    "$(dpkg --print-architecture)" "$source_project" "$LARGE_FIXTURE" "$elapsed" >>"$GITHUB_STEP_SUMMARY"

#!/usr/bin/env bash
# Only ever run from a freshly unpacked fixture bundle on hosted CI runners.
set -Eeuo pipefail
umask 077
[[ $GITHUB_ACTIONS == true && $GITHUB_REPOSITORY == Googolwork/googol-blog ]]
[[ $GITHUB_REF == refs/heads/feature/v1-release && $RUNNER_ENVIRONMENT == github-hosted ]]
[[ $PWD == "$RUNNER_TEMP/test" && $1 =~ ^(backup|restore)$ ]]
export APP_URL=http://localhost:18087 APP_PORT=18087 DOCKER_CONFIG="$RUNNER_TEMP/anonymous"
export TEST_PASSWORD EXPECTED_DIGEST
mkdir -p "$DOCKER_CONFIG"
fixture() {
    docker compose exec -T --user www-data -e GOOGOL_INSTALL_TEST=1 -e TEST_PASSWORD -e EXPECTED_DIGEST \
        -e RECOVERY_MODE="$1" admin php < "$GITHUB_WORKSPACE/.github/tests/recovery.php"
}
for db in sqlite mariadb; do
    export COMPOSE_PROJECT_NAME="googol-ci-$GITHUB_RUN_ID-$GITHUB_RUN_ATTEMPT-$db-$1" COMPOSE_FILE=compose.yaml
    if [[ $db == mariadb ]]; then
        export COMPOSE_FILE=compose.yaml:compose.mariadb.yaml
        export DB_PASSWORD DB_ROOT_PASSWORD
        DB_PASSWORD=$(openssl rand -hex 24)
        DB_ROOT_PASSWORD=$(openssl rand -hex 24)
    fi
    trap 'docker compose down' EXIT
    if [[ $1 == backup ]]; then
        TEST_PASSWORD=$(openssl rand -hex 24)
        bash ops/blogctl.sh install
        docker compose exec -T --user www-data -e GOOGOL_INSTALL_TEST=1 -e EXPECTED_DATABASE="$db" admin php < "$GITHUB_WORKSPACE/.github/tests/first-run.php"
        fixture seed
        EXPECTED_DIGEST=$(fixture digest)
        bash ops/blogctl.sh backup "$RUNNER_TEMP/$db"
        printf '%s\n' "$TEST_PASSWORD" > "$RUNNER_TEMP/$db/auth-fixture"
        printf '%s\n' "$EXPECTED_DIGEST" > "$RUNNER_TEMP/$db/control"
    else
        src="$RUNNER_TEMP/import/$db"
        TEST_PASSWORD=$(<"$src/auth-fixture")
        EXPECTED_DIGEST=$(<"$src/control")
        [[ $EXPECTED_DIGEST =~ ^[0-9a-f]{64}$ ]]
        bash ops/blogctl.sh check
        start=$SECONDS
        bash ops/blogctl.sh restore "$src"
        fixture verify
        elapsed=$((SECONDS-start))
        ((elapsed < 1800))
        printf 'Cross-host amd64 to ARM64: %s, 100 entries, zero row/media differences, login, re-publication and withdrawal in %ss\n' "$db" "$elapsed" | tee -a "$GITHUB_STEP_SUMMARY"
    fi
    docker compose down
    trap - EXIT
done

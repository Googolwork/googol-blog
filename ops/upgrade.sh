#!/usr/bin/env bash
# Invoked inside the OLD deployment using a NEW distribution's blogctl.
# Never source either .env, and never attach the old volumes to the new images.
next_dc() {
    local files=(-f "$DIST/compose.yaml")
    if [[ $engine == mariadb ]]; then files+=(-f "$DIST/compose.mariadb.yaml"); fi
    env -u APP_URL -u APP_PORT -u APP_BIND -u DB_PASSWORD -u DB_ROOT_PASSWORD \
        -u SESSION_SECURE_COOKIE -u COMPOSE_PROJECT_NAME -u COMPOSE_FILE -u COMPOSE_PROFILES \
        docker compose --project-directory "$DIST" --env-file "$DIST/.env" "${files[@]}" "$@"
}
next_stage() (
    # Subshells never run the source's EXIT trap.
    trap - EXIT
    dc() { next_dc "$@"; }
    project=$next
    export COMPOSE_PROJECT_NAME=$next
    "$@"
)
assert_legacy() {
    if [[ $VERSION == git-06132ca ]]; then
        local digest
        digest=$(admin sha256sum app/Services/Publisher.php | awk '{print $1}')
        [[ $digest == 808d7375206165bc291680b5c081bfc6ef159681a4f72dfcc09c377b2353b8b3 ]] ||
            fail 'The old container does not match the supported source baseline'
    else
        [[ $VERSION =~ ^1\.0\.0-(beta|rc)\.[0-9]+$ &&
           $(admin php -r 'echo trim(file_get_contents("/etc/googol-version"));') == "$VERSION" ]] ||
            fail 'Unsupported upgrade source'
        [[ $VERSION != "$TARGET_VERSION" && $(printf '%s\n' "$VERSION" "$TARGET_VERSION" | sort -V | tail -1) == "$TARGET_VERSION" ]] ||
            fail 'Refusing a downgrade or a same-version upgrade'
    fi
    local service mount expected actual
    for service in admin gateway builder; do
        [[ -n $(dc ps --status running -q "$service") ]] || fail 'Source stack not running'
        case $service in
            admin) mount=/var/www/html/storage; expected=${project}_data ;;
            gateway) mount=/releases; expected=${project}_releases ;;
            builder) mount=/exchange; expected=${project}_exchange ;;
        esac
        actual=$(docker inspect --format "{{range .Mounts}}{{if eq .Destination \"$mount\"}}{{.Name}}{{end}}{{end}}" "$(dc ps -q "$service")")
        [[ $actual == "$expected" ]] || fail "Unexpected $service volume"
    done
    check_target
}
stage_upgrade() {
    local daily=$1 before=$2 current_time recorded old_usage database_usage=0 source_url target_cfg
    [[ -f $daily/COMPLETE && -f $daily/project && $(<"$daily/project") == "$project" ]] || fail 'Need a verified backup from this project'
    verify "$daily"
    current_time=$(date +%s)
    recorded=$(date -d "$(<"$daily/COMPLETE")" +%s)
    ((current_time >= recorded && current_time - recorded < 86400)) || fail 'Backup is older than 24 hours or dated in the future'
    assert_legacy
    next_stage distribution prepare
    target_cfg=$(next_stage resolved_environment)
    source_url=$(admin php -r 'echo getenv("APP_URL");')
    [[ $source_url == "${target_cfg#* }" ]] || fail 'APP_URL differs from the current site'
    old_usage=$(admin du -sk storage | awk '{print $1}')
    if [[ $engine == mariadb ]]; then database_usage=$(dc exec -T database du -sk /var/lib/mysql | awk '{print $1}'); fi
    check_space "$(dirname "$before")" "$(( (old_usage+database_usage)*13/10 + 131072 ))"
    check_space "$(docker info --format '{{.DockerRootDir}}')" "$(( (old_usage+database_usage)*4 + 2097152 ))"
    backup "$before"
    printf '%s\n' "$next" > "$before/NEXT"
    printf '%s\n' "$(<"$DIST/REVISION")" > "$before/TARGET"
    printf 'FROZEN\n' > "$before/PHASE"
    # Past this boundary, failures must not silently re-open writes.
    resume=0
    maintenance=0
    once php < "$BASE/inventory.php" > "$before/INVENTORY"
    [[ $(<"$before/INVENTORY") =~ ^[a-f0-9]{64}$ ]] || fail 'Could not record baseline'
    next_stage restore "$before" upgrade
    verify_staged "$before"
    printf 'STAGED\n' > "$before/PHASE"
    printf 'Both sites are write-frozen. Inspect %s, then route traffic and finish-upgrade, or abort-upgrade with %s.\n' "$next" "$before"
}
verify_staged() {
    local result
    next_dc exec -T admin test -f storage/app/upgrade-hold
    next_dc exec -T --user www-data admin php artisan blog:health
    next_dc exec -T gateway nginx -t
    next_dc exec -T gateway nginx -s reload
    next_dc exec -T gateway test -s /releases/current/release.json
    next_dc exec -T gateway test -s /releases/current/pagefind/pagefind.js
    next_dc exec -T gateway test -s /releases/current/sitemap-index.xml
    next_dc exec -T --user www-data admin php -r '
        require "vendor/autoload.php";
        $http = new GuzzleHttp\Client(["base_uri"=>"http://gateway/","timeout"=>10,"http_errors"=>false,"allow_redirects"=>false]);
        foreach(["/","/admin/login","/rss.xml"] as $p) if($http->get($p)->getStatusCode()!==200) exit(1);
        if($http->get("/setup")->getStatusCode()!==404 || $http->post("/api/v1/guestbook")->getStatusCode()!==503) exit(1);
    '
    result=$(next_dc exec -T --user www-data admin php < "$BASE/inventory.php")
    [[ $result == "$(<"$1/INVENTORY")" ]] || fail 'Source rows or media differ from the restored candidate'
}
upgrade_flow() {
    local action=$1 next before phase
    [[ $DIST != "$(pwd -P)" && -f $DIST/.env && -f $DIST/images.lock && -f $DIST/REVISION ]] ||
        fail 'Run the new release tool from the old site, with a separate configured new directory'
    next=$(next_dc config | sed -n 's/^name: //p')
    [[ $next =~ ^[a-z0-9][a-z0-9_-]*$ && $project != "$next" ]] || fail 'A separate target project name is required'
    exec 8>"$lockdir/$next.lock"
    flock -n 8 || fail 'Target is being maintained'
    if [[ $action == upgrade ]]; then
        [[ $# == 3 ]] || fail 'Specify the daily backup and a NEW directory for the final snapshot'
        stage_upgrade "$(realpath -e -- "$2")" "$(realpath -m -- "$3")"
        return
    fi
    [[ $# == 2 ]] || fail 'Specify the pre-upgrade backup directory'
    before=$(realpath -e -- "$2")
    [[ -f $before/PHASE && $(<"$before/project") == "$project" && $(<"$before/NEXT") == "$next" &&
        $(<"$before/TARGET") == "$(<"$DIST/REVISION")" ]] || fail 'Wrong transition'
    phase=$(<"$before/PHASE")
    [[ $phase == STAGED || $phase == FROZEN ]] || fail 'Transition closed. Never overwrite a site after allowing writes.'
    if running admin || running builder; then fail 'Source was restarted outside the maintenance procedure'; fi
    case "$action" in
        abort-upgrade)
            if [[ -n $(next_dc ps -aq) ]]; then next_dc stop -t 60; fi
            resume=1
            maintenance=1
            restart_source
            printf 'ABORTED\n' > "$before/PHASE"
            echo 'Original services resumed; preserve the stopped candidate and all backups.' ;;
        finish-upgrade)
            [[ $phase == STAGED ]] || fail 'Upgrade not verified'
            verify "$before"
            verify_staged "$before"
            printf 'OPENING\n' > "$before/PHASE"
            next_dc exec -T --user www-data admin php -r 'if (!unlink("storage/app/upgrade-hold")) exit(1);'
            printf 'ACCEPTED\n' > "$before/PHASE"
            echo 'Candidate accepts writes. Old data stays offline. Automatic rollback is disabled.' ;;
    esac
}

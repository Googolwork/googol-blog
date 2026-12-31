#!/usr/bin/env bash
# Run from the chosen site's Compose directory. Do not source a user's .env in the shell.
set -Eeuo pipefail
umask 077
BASE=$(cd -- "$(dirname -- "$0")" && pwd)
DIST=$(realpath "$BASE/..")
TARGET_VERSION=$(<"$DIST/VERSION")
if [[ -f VERSION ]]; then
    VERSION=$(<VERSION)
elif [[ -f apps/admin/app/Services/Publisher.php && $(sha256sum <apps/admin/app/Services/Publisher.php | cut -d' ' -f1) == 808d7375206165bc291680b5c081bfc6ef159681a4f72dfcc09c377b2353b8b3 ]]; then
    VERSION=git-06132ca
else
    printf 'Use a supported deployment directory, not a different working directory.\n' >&2
    exit 1
fi
dc() { docker compose "$@"; }
fail() { printf '%s\n' "$*" >&2; exit 1; }
require_tools() {
    for bin in docker tar gzip sha256sum flock realpath awk; do
        command -v "$bin" >/dev/null || fail "Required: $bin"
    done
    dc config --quiet
    case " $(dc config --services | tr '\n' ' ')" in
        *" database "*) engine=mariadb ;;
        *) engine=sqlite ;;
    esac
}
project_name() { dc config | sed -n 's/^name: //p'; }
project_lock() {
    project=$(project_name)
    [[ $project =~ ^[a-z0-9][a-z0-9_-]*$ ]] || fail 'Cannot determine Compose project'
    lockdir=${XDG_RUNTIME_DIR:-/tmp}/googol-$(id -u)
    mkdir -p -- "$lockdir"
    [[ -O $lockdir && ! -L $lockdir ]] || fail 'Unsafe lock directory'
    chmod 700 "$lockdir"
    exec 9>"$lockdir/$project.lock"
    flock -n 9 || fail 'Another maintenance command is active'
}
once() { dc run --rm -T --no-deps --entrypoint "$1" admin "${@:2}"; }
database() { dc exec -T database sh -ec 'export MYSQL_PWD="$MARIADB_PASSWORD"; exec "$@" --user="$MARIADB_USER" "$MARIADB_DATABASE"' sh "$@"; }
admin() { dc exec -T --user www-data admin "$@"; }
running() { dc ps --status running --services | grep -Fxq "$1"; }
resume=0
maintenance=0
restart_source() {
    if ((resume)); then
        dc start admin builder || return 1
        resume=0
    fi
    if ((maintenance)); then
        admin php artisan up || return 1
        if running gateway; then dc exec -T gateway nginx -s reload || return 1; fi
        maintenance=0
    fi
}
finish() {
    local status=$?
    trap - EXIT
    if ! restart_source; then
        printf 'Manual recovery required: docker compose start admin builder; docker compose exec --user www-data admin php artisan up\n' >&2
        exit 1
    fi
    exit "$status"
}
trap finish EXIT
trap 'exit 130' INT TERM HUP
idle() {
    admin php -r '
        $root = "/exchange";
        foreach (["/dirty", "/dirty.processing", "/requests/*.json", "/requests/*.processing"] as $pat)
            if (glob($root.$pat)) exit(1);
        foreach (glob("storage/app/private/upload-sessions/*.json") as $f)
            if (filemtime($f) > time()-86400 && empty(json_decode(file_get_contents($f), true)["path"])) exit(1);
    '
}
freeze() {
    running admin && running builder || fail 'Both admin and builder must be running'
    admin test ! -e storage/framework/down || fail 'Already in maintenance'
    admin test ! -e storage/app/setup-token || fail 'Finish the setup wizard first'
    maintenance=1
    admin php artisan down --retry=60
    admin php artisan blog:tick
    local n=0
    until idle; do
        ((n+=1))
        ((n<60)) || fail 'Upload or publication still active; backup cancelled'
        sleep 3
    done
    resume=1
    dc stop -t 60 admin builder
    once sh -ec 'test ! -e /exchange/dirty && test ! -e /exchange/dirty.processing && ! find /exchange/requests -type f | grep -q .' ||
        fail 'Requests appeared while stopping; retry later'
}
# Only fixed files from a trusted, private host backup are accepted. The manifest
# is never passed to sha256sum as a list of arbitrary paths.
checksums() {
    local names=(format version driver storage.tgz)
    if [[ -f $1/project ]]; then names+=(project); fi
    if [[ $engine == mariadb ]]; then names+=(database.sql.gz); fi
    (cd -- "$1" && sha256sum -- "${names[@]}")
}
verify_payload() {
    local dir=$1
    [[ -d $dir && ! -L $dir && -f $dir/SHA256SUMS ]] || fail 'Incomplete backup'
    [[ $(<"$dir/format") == googol-blog-1 && $(<"$dir/driver") == "$engine" ]] || fail 'Wrong format or database'
    [[ $(<"$dir/version") == "$VERSION" ]] || fail 'Restore with the matching release first'
    local actual
    actual=$(checksums "$dir")
    [[ $actual == "$(<"$dir/SHA256SUMS")" ]] || fail 'Backup checksum mismatch'
    tar -tzf "$dir/storage.tgz" >/dev/null
    if [[ $engine == mariadb ]]; then gzip -t "$dir/database.sql.gz"; fi
}
verify() {
    [[ -f $1/COMPLETE && ! -L $1/COMPLETE &&
        $(<"$1/COMPLETE") =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z$ ]] || fail 'Incomplete backup'
    verify_payload "$1"
}
backup() {
    local out=$1
    [[ ! -e $out && ! -L $out ]] || fail 'Choose a new backup directory'
    mkdir -m 700 -- "$out"
    printf '%s\n' googol-blog-1 >"$out/format"
    printf '%s\n' "$VERSION" >"$out/version"
    printf '%s\n' "$engine" >"$out/driver"
    printf '%s\n' "$project" >"$out/project"
    freeze
    local files=(app/app-key app/private/media)
    if [[ $engine == sqlite ]]; then
        once php -r '
            if (!is_file("storage/database.sqlite")) exit(1);
            $pdo=new PDO("sqlite:storage/database.sqlite");
            if ($pdo->query("PRAGMA wal_checkpoint(TRUNCATE)")->fetchColumn()!=0 ||
                $pdo->query("PRAGMA integrity_check")->fetchColumn()!=="ok" ||
                !$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn()) exit(1);
        '
        files+=(database.sqlite)
    else
        database mariadb-dump --single-transaction --quick --skip-lock-tables --hex-blob --no-tablespaces | gzip -1 >"$out/database.sql.gz"
    fi
    once sh -ec 'cd storage; test -s app/app-key; test ! -L app/app-key; test -d app/private/media; test -z "$(find app/private/media ! -type f ! -type d -print -quit)"'
    once tar -czf - -C storage "${files[@]}" >"$out/storage.tgz"
    checksums "$out" >"$out/SHA256SUMS"
    verify_payload "$out"
    date -u '+%FT%TZ' >"$out/COMPLETE"
    once php -r 'file_put_contents("storage/app/last-backup",gmdate("c").PHP_EOL);'
    printf 'Verified %s backup: %s\n' "$engine" "$out"
}
check_target() {
    # Parse the resolved Compose config *without* creating the target volumes or
    # mounting them. No database passwords are written to disk or to the logs.
    local image
    image=$(dc config --images admin | grep -vE '(^|/)mariadb[:@]')
    [[ -n $image && $image != *$'\n'* ]] || fail 'Cannot resolve the admin image'
    dc config --format json | docker run -i --rm --pull never --network none --entrypoint php "$image" -r '
        $config=json_decode(stream_get_contents(STDIN), true, 64, JSON_THROW_ON_ERROR);
        $expected=["data","exchange","admin-public","releases"];
        $env=$config["services"]["admin"]["environment"];
        if($env["DB_CONNECTION"]!==$argv[2] || !empty($env["DB_URL"])) exit(1);
        if ($argv[2]==="mariadb") {
            $expected[]="database";
            if ($env["DB_HOST"]!=="database" || $env["DB_DATABASE"]!=="blog") exit(1);
        } elseif($env["DB_DATABASE"]!=="/var/www/html/storage/database.sqlite") exit(1);
        foreach ($expected as $key) {
            $v=$config["volumes"][$key]??[];
            if (($v["name"]??null)!==$argv[1]."_".$key || !empty($v["external"]) ||
                !empty($v["driver_opts"]) || ($v["driver"]??"local")!=="local") exit(1);
        }
        foreach ($config["services"] as $service) {
            foreach ($service["volumes"]??[] as $v)
                if ($v["type"]!=="volume" || !in_array($v["source"],$expected,true)) exit(1);
        }
    ' "$project" "$engine" || fail 'Use the supplied Compose layout, fresh volumes and matching images'
}
fresh_target() {
    [[ -z $(dc ps -aq) && -z $(docker volume ls -q --filter "label=com.docker.compose.project=$project") ]] ||
        fail 'Restore refuses existing projects or volumes'
    # Use only the stock named-volume layout; never write through external mounts.
    [[ -z $(docker volume ls -q --filter "name=^${project}_") ]] || fail 'Volume name already in use'
    check_target
}
restore() {
    local dir=$1 mode=${2:-restore}
    [[ -n ${COMPOSE_PROJECT_NAME:-} && $project == "$COMPOSE_PROJECT_NAME" ]] || fail 'Set COMPOSE_PROJECT_NAME to a NEW project'
    verify "$dir"
    fresh_target
    once sh -ec 'cd storage; test ! -e app/app-key; test ! -e database.sqlite; test ! -e app/private/media'
    once tar --no-same-owner --no-same-permissions -xzf - -C storage <"$dir/storage.tgz"
    if [[ $engine == mariadb ]]; then
        dc up -d --wait --wait-timeout 180 database
        [[ -z $(database mariadb -N -e 'SHOW TABLES') ]] || fail 'Expected an empty database'
        gzip -dc "$dir/database.sql.gz" | database mariadb
    fi
    if [[ $mode == upgrade ]]; then
        once sh -ec 'touch storage/app/upgrade-hold && php artisan migrate --force --no-interaction'
    fi
    once php -r '
        if (!is_file("storage/app/app-key")) exit(1);
        require "vendor/autoload.php";
        $app=require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        if (!App\Models\User::exists() || (getenv("DB_CONNECTION")==="sqlite" &&
            DB::selectOne("PRAGMA integrity_check")->integrity_check!=="ok")) exit(1);
        App\Models\Publication::whereIn("status", ["pending","building"])->update(["status"=>"failed","message"=>"Interrupted before backup"]);
        app(App\Services\Publisher::class)->request();
    '
    dc up -d --no-build --wait --wait-timeout 180
    wait_site
    admin php -r 'file_put_contents("storage/app/last-backup",$argv[1]);' "$(<"$dir/COMPLETE")"
    printf 'Restored %s into %s. Check the public origin before routing visitors.\n' "$engine" "$project"
}
wait_site() {
    local n=0
    until dc exec -T gateway test -s /releases/current/index.html; do
        ((n+=1))
        ((n<120)) || fail 'No static site activated; check the builder'
        sleep 3
    done
    admin php artisan blog:health
}
source "$BASE/distribution.sh"
source "$BASE/upgrade.sh"
require_tools
project_lock
case "${1:-}" in
    check|install)
        [[ $DIST == "$(pwd -P)" ]] || fail 'Run this command from the release directory'
        distribution "$1" ;;
    upgrade|abort-upgrade|finish-upgrade)
        shift_action=$1
        shift
        upgrade_flow "$shift_action" "$@" ;;
    token)
        admin php -r 'if (!is_file("storage/app/setup-token")) {fwrite(STDERR, "Setup is closed.\n"); exit(1);} echo trim(file_get_contents("storage/app/setup-token")).PHP_EOL;' ;;
    backup|restore|verify)
        [[ $# == 2 && -n $2 ]] || fail 'Specify a private host directory'
        "$1" "$(realpath -m -- "$2")" ;;
    *) fail 'Usage: bash ops/blogctl.sh check|install|token | backup|verify|restore DIR | upgrade DAILY PRE_UPGRADE | abort-upgrade|finish-upgrade PRE_UPGRADE' ;;
esac

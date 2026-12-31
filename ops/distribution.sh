#!/usr/bin/env bash
# Sourced by blogctl. No package manager, Git checkout or compiler on the host.
image_ref() {
    awk -v name="$1" '$1==name && NF==2 {print $2}' "$DIST/images.lock"
}
check_space() {
    local mount=$1 need=$2 free
    free=$(df -Pk -- "$mount" | awk 'END {print $4}')
    [[ $free =~ ^[0-9]+$ && $free -gt $need ]] ||
        fail "Need at least $need KiB free on the filesystem containing $mount"
}
port_free() {
    local port=$1 hex
    [[ $port =~ ^[1-9][0-9]{0,4}$ && $port -le 65535 ]] || fail 'Invalid published port'
    printf -v hex '%04X' "$port"
    if awk -v port=":$hex" '$4=="0A" && substr($2,length($2)-4)==port {used=1} END {exit !used}' /proc/net/tcp /proc/net/tcp6 2>/dev/null ||
        docker ps --format '{{.Ports}}' | grep -Eq ":$port->"; then
        fail "Port $port is already in use. Choose another APP_PORT."
    fi
}
require_distribution() {
    [[ $(uname -s) == Linux && -f $DIST/images.lock && -f $DIST/REVISION ]] ||
        fail 'Use the official Linux release package, not the source build'
    [[ $(docker info --format '{{.OSType}}') == linux ]] || fail 'A Linux Docker engine is required'
    local host
    host=${DOCKER_HOST:-$(docker context inspect --format '{{.Endpoints.docker.Host}}')}
    [[ $host == unix://* ]] || fail 'Run on the Docker host, using a local Unix socket'
    case $(uname -m) in
        x86_64) architecture=amd64 ;;
        aarch64|arm64) architecture=arm64 ;;
        *) fail 'Supported hosts: Linux amd64 and arm64' ;;
    esac
    local compose_version
    compose_version=$(dc version --short)
    [[ $compose_version =~ ^v?([0-9]+)\.([0-9]+) && ( ${BASH_REMATCH[1]} -gt 2 ||
        ( ${BASH_REMATCH[1]} == 2 && ${BASH_REMATCH[2]} -ge 24 ) ) ]] || fail 'Docker Compose plugin 2.24 or newer is required'
    revision=$(<"$DIST/REVISION")
    [[ $revision =~ ^[0-9a-f]{40}$ ]] || fail 'Missing image revision'
    local service ref expected actual
    local services=(admin builder gateway)
    if [[ $engine == mariadb ]]; then services+=(database); fi
    expected=
    for service in "${services[@]}"; do
        ref=$(image_ref "$service")
        if [[ $service == database ]]; then
            [[ $ref =~ ^mariadb:11\.4@sha256:[a-f0-9]{64}$ ]] || fail 'Invalid MariaDB image lock'
        else
            [[ $ref =~ ^ghcr\.io/googolwork/googol-blog-$service@sha256:[a-f0-9]{64}$ ]] || fail 'Invalid official image lock'
        fi
        expected+="$ref"$'\n'
    done
    actual=$(dc config --images | sort)
    [[ $actual == "$(printf '%s' "$expected" | sort)" ]] || fail 'Compose and image lock differ'
    docker_root=$(docker info --format '{{.DockerRootDir}}')
    check_space "$docker_root" 2097152
}
verify_images() {
    local service ref identity
    for service in admin builder gateway; do
        ref=$(image_ref "$service")
        identity=$(docker image inspect --format '{{.Os}}/{{.Architecture}} {{index .Config.Labels "org.opencontainers.image.version"}} {{index .Config.Labels "org.opencontainers.image.revision"}}' "$ref")
        [[ $identity == "linux/$architecture $TARGET_VERSION $revision" ]] || fail "Unexpected $service image"
    done
}
resolved_environment() {
    dc config --format json | docker run --rm -i --pull never --network none --entrypoint php "$(image_ref admin)" -r '
        $cfg = json_decode(stream_get_contents(STDIN),true,64,JSON_THROW_ON_ERROR);
        $env = $cfg["services"]["admin"]["environment"];
        $ports = $cfg["services"]["gateway"]["ports"] ?? [];
        if (count($ports)!==1 || $ports[0]["target"]!=80 || $ports[0]["host_ip"]!=="127.0.0.1") exit(1);
        $url = $env["APP_URL"];
        if (!preg_match("~^https?://[^/?#@]+/?$~iD",$url) || !filter_var($url,FILTER_VALIDATE_URL)) exit(2);
        if (str_starts_with($url,"https://") !== filter_var($env["SESSION_SECURE_COOKIE"],FILTER_VALIDATE_BOOLEAN)) exit(3);
        if (isset($env["DB_PASSWORD"])) {
            $root=$cfg["services"]["database"]["environment"]["MARIADB_ROOT_PASSWORD"]??"";
            if (min(strlen($env["DB_PASSWORD"]),strlen($root))<16 || $env["DB_PASSWORD"]===$root) exit(4);
        }
        echo $ports[0]["published"]," ",$url;
    '
}
distribution() {
    local action=$1 config
    require_distribution
    dc pull --quiet
    verify_images
    config=$(resolved_environment) || fail 'Check APP_URL, secure cookies, loopback binding and independent database passwords (min 16 characters)'
    if [[ $action != check || -z $(dc ps -aq) ]]; then
        port_free "${config%% *}"
        fresh_target
    else
        check_target
    fi
    printf 'Validated %s, linux/%s, %s, project %s on 127.0.0.1:%s\n' "$TARGET_VERSION" "$architecture" "$engine" "$project" "${config%% *}"
    if [[ $action == install ]]; then
        dc up -d --no-build --pull never --wait --wait-timeout 240
        admin test -s storage/app/setup-token || fail 'Wizard not available; check the database'
        printf 'Open %s/setup. In a private terminal: bash ops/blogctl.sh token\n' "${config#* }"
    fi
}

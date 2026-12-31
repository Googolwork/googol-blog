#!/usr/bin/env bash
# Store private age archives in a site-specific directory on a mounted backup disk.
set -Eeuo pipefail
umask 077
base=$(cd -- "$(dirname -- "$0")" && pwd)
fail() { printf '%s\n' "$*" >&2; exit 1; }
[[ $# -ge 2 ]] || fail 'Usage: bash ops/vault.sh daily|upgrade|plan|prune|check VAULT [RECIPIENTS]'
mode=$1
[[ -d $2 && -O $2 && ! -L $2 ]] || fail 'Choose a trusted, existing, site-specific backup directory'
vault=$(realpath "$2")
[[ $vault != / && -f $vault/.googol-vault && ! -L $vault/.googol-vault ]] || fail 'Missing site vault marker'
project=$(docker compose config | sed -n 's/^name: //p')
[[ -n $project && $(<"$vault/.googol-vault") == "$project" ]] || fail 'Vault is for a different project'
exec 9>"$vault/.busy"
flock -n 9 || fail 'Backup operation already active'
ctl() { bash "$base/blogctl.sh" "$@"; }
valid() {
    local path=$1 got
    [[ -s $path && -f $path.sha256 && ! -L $path && ! -L $path.sha256 ]] || return 1
    got=$(sha256sum <"$path") || return 1
    [[ ${got%% *} == "$(<"$path.sha256")" ]]
}
candidates() {
    local category=$1 keep=$2 file index
    local files=("$vault"/"$category"-????????T??????Z-????????.age)
    local verified=0
    for ((index=${#files[@]}-1; index>=0; index--)); do
        file=${files[index]}
        [[ ${file##*/} =~ ^(daily|upgrade)-[0-9]{8}T[0-9]{6}Z-[a-zA-Z0-9]{8}\.age$ ]] || continue
        valid "$file" || fail 'Incomplete or damaged archive: pruning blocked'
        if ((verified>=keep)); then printf '%s\n' "$file"; fi
        ((verified+=1))
    done
}
latest() {
    local archives=("$vault"/daily-????????T??????Z-????????.age)
    local archive=${archives[-1]} elapsed
    valid "$archive" || fail 'No verified daily archive'
    elapsed=$(( $(date +%s) - $(stat -c %Y "$archive") ))
    (( elapsed >= 0 && elapsed < 86400 )) || fail 'Daily backup older than 24 hours or dated in the future'
}
case $mode in
    daily|upgrade)
        command -v age >/dev/null || fail 'Install age and configure a recipient file first'
        [[ $# == 3 && -s $3 ]] || fail 'Provide an age recipient file, not a private key'
        work=$(mktemp -d)
        trap 'rm -rf -- "$work"' EXIT
        suffix=${work##*.}
        path="$vault/$mode-$(date -u +%Y%m%dT%H%M%SZ)-${suffix:0:8}.age"
        [[ ! -e $path && ! -e $path.tmp && ! -e $path.sha256 ]] || fail 'Archive path already in use'
        ctl backup "$work/site"
        tar -cf - -C "$work/site" . | age -R "$3" -o "$path.tmp"
        sum=$(sha256sum <"$path.tmp")
        printf '%s\n' "${sum%% *}" >"$path.sha256"
        mv -T "$path.tmp" "$path"
        valid "$path" || fail 'Cannot verify encrypted archive'
        printf 'Stored: %s\n' "$path" ;;
    check) latest ;;
    plan|prune)
        latest
        list=$(candidates daily 7 && candidates upgrade 2) || fail 'Cannot verify all backups'
        if [[ -n $list ]]; then
            while IFS= read -r file; do
                [[ $file == "$vault/"* && -f $file ]] || fail 'Invalid candidate'
                printf '%s: %s\n' "$mode" "$file"
                if [[ $mode == prune ]]; then
                    valid "$file" || fail 'Archive changed during review'
                    rm -- "$file" "$file.sha256"
                fi
            done <<<"$list"
        fi ;;
    *) fail 'Expected daily, upgrade, plan, prune or check' ;;
esac

#!/usr/bin/env bash
set -Eeuo pipefail
[[ $GITHUB_ACTIONS == true && $GITHUB_REPOSITORY == Googolwork/googol-blog && $1 =~ ^(public-key|sealed-fixture)$ ]]
# Sibling jobs run concurrently. Scope the handshake to this run and attempt.
name=$1-$GITHUB_RUN_ATTEMPT
for attempt in {1..70}; do
    if gh api "repos/$GITHUB_REPOSITORY/actions/runs/$GITHUB_RUN_ID/artifacts?per_page=50" \
        --jq '.artifacts[] | select(.expired==false) | .name' | grep -Fx "$name"; then
        exit 0
    fi
    sleep 15
done
echo "Timed out waiting for sibling job: $name"
exit 1

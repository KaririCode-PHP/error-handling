#!/bin/sh
set -eu
cd "$(dirname "$0")"
if [ -z "${KARIRI_SOURCES:-}" ]; then
    KARIRI_SOURCES=$(mktemp -d)
    trap 'rm -rf "$KARIRI_SOURCES"' EXIT
    export KARIRI_SOURCES
    while read -r repo sha; do
        dir="$KARIRI_SOURCES/${repo##*/}"
        git init -q "$dir"
        git -C "$dir" fetch -q --depth=1 "https://github.com/$repo.git" "$sha"
        git -C "$dir" checkout -q --detach "$sha"
    done < sources.lock
fi
while read -r repo sha; do
    dir="$KARIRI_SOURCES/${repo##*/}"
    if [ "$(git -C "$dir" rev-parse HEAD)" != "$sha" ] || [ -n "$(git -C "$dir" status --porcelain)" ]; then
        echo "Dirty or unexpected revision for $repo" >&2
        exit 1
    fi
done < sources.lock
php policy.php ../.. "$KARIRI_SOURCES/http" "$KARIRI_SOURCES/console" "$KARIRI_SOURCES/grpc"
php run.php

#!/bin/sh
set -eu
cd "$(dirname "$0")"
downloaded=no
if [ -z "${KARIRI_SOURCES:-}" ]; then
    KARIRI_SOURCES=$(mktemp -d)
    downloaded=yes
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
php policy.php ../.. "$KARIRI_SOURCES/http" "$KARIRI_SOURCES/console" "$KARIRI_SOURCES/grpc" "$KARIRI_SOURCES/runtime" "$KARIRI_SOURCES/dependency-injection" "$KARIRI_SOURCES/idempotency"
php run.php

if [ -n "${COMPOSER_PHAR:-}" ]; then
    graph=$(mktemp -d)
    trap 'rm -rf "$graph"; if [ "$downloaded" = yes ]; then rm -rf "$KARIRI_SOURCES"; fi' EXIT
    php graph.php > "$graph/composer.json"
    COMPOSER_DISABLE_NETWORK=1 php "$COMPOSER_PHAR" update --working-dir="$graph" --no-plugins --no-scripts --no-interaction --no-progress
    php policy.php "$graph"
    php boundaries.php "$graph/vendor/autoload.php"
    for mode in conventional sysexits; do
        expected=1
        if [ "$mode" = sysexits ]; then expected=70; fi
        status=0
        rm -f "$graph/id"
        php boundaries.php "$graph/vendor/autoload.php" "$mode" "$graph/id" >"$graph/out" 2>"$graph/err" || status=$?
        test "$status" -eq "$expected" && test ! -s "$graph/out" && test -s "$graph/id" || {
            echo "Unexpected $mode output or status $status" >&2
            exit 1
        }
        printf 'Command failed [%s]\n' "$(cat "$graph/id")" | cmp - "$graph/err"
        echo "PASS CLI $mode exit $status, stderr matches incident"
    done
    for scenario in optional failed rethrow buffered committed; do
        php -d output_buffering=0 runtime.php "$graph/vendor/autoload.php" "$scenario" >"$graph/body" 2>"$graph/events" || {
            cat "$graph/events" >&2
            exit 1
        }
        record=request-17
        if [ "$scenario" = optional ]; then record=runtime-only; fi
        if [ "$scenario" = committed ]; then
            printf 'event: started\n\n' | cmp - "$graph/body"
            status=200
        else
            printf '{"error":"Internal Server Error"}' | cmp - "$graph/body"
            status=500
        fi
        printf '%s\nfailed=1 status=%s\n' "$record" "$status" | cmp - "$graph/events"
        echo "PASS Runtime $scenario"
    done
    status=0
    php recovery.php "$graph/vendor/autoload.php" "$graph" submit 2>"$graph/report" || status=$?
    if [ "$status" -ne 75 ]; then
        cat "$graph/report" >&2
        exit 1
    fi
    printf 'DEADLINE_EXCEEDED batch-17\n' | cmp - "$graph/report"
    for phase in pending recover replay; do
        php recovery.php "$graph/vendor/autoload.php" "$graph" "$phase"
    done
fi

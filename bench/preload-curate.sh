#!/usr/bin/env bash
# How close can a curated preload get Laravel, and what does each slice cost?
#
# The opcache run left Laravel with the worst cold request of the seven
# (76.31 ms), no preload file of its own, and a blanket classmap preload that
# reached 13.98 ms while adding 2.3 seconds to php-fpm's start-up. Symfony's own
# curated file gets to 2.50 ms for free. The gap between those two numbers is the
# question: is Laravel's problem that nobody wrote the file, or that the file
# would be expensive whatever anyone wrote?
#
# The variants are path filters over Composer's classmap, applied by
# bench/preload/curated.php. A filter is reproducible in a way a hand-picked list
# is not — anyone can regenerate the same set — and sweeping across them turns
# "curate it" into a curve: how much of the tree has to be preloaded before the
# cold request stops improving, and what each slice costs at start-up.
#
# Written to results/<stamp>/preload-curate.json
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
STAMP="${STAMP:-$(date -u +%Y-%m-%d)}"
OUT="$ROOT/results/$STAMP"
RAW="$OUT/raw"
mkdir -p "$RAW"
NET=pfbnet
FW="${FW:-laravel}"
REPEATS="${REPEATS:-3}"
READY_TIMEOUT_MS="${READY_TIMEOUT_MS:-90000}"

log() { printf '[%s] %s\n' "$(date -u +%H:%M:%S)" "$*" >&2; }
now_ms() { python3 -c 'import time;print(int(time.time()*1000))'; }

docker network create "$NET" >/dev/null 2>&1 || true
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"; docker rm -f pfb-app pfb-nginx >/dev/null 2>&1 || true' EXIT

# Each variant is a name and the regex that selects its slice of the classmap.
# They nest deliberately — framework ⊂ framework+symfony ⊂ vendor — so the curve
# reads as "add this much more" rather than as four unrelated points.
VARIANTS=(
  "none|"
  "framework|#/vendor/laravel/framework/#"
  "framework-symfony|#/vendor/(laravel/framework|symfony)/#"
  "framework-symfony-psr|#/vendor/(laravel/framework|symfony|psr|nesbot|carbon)/#"
  "vendor|"
)

measure() {
  local variant="$1" filter="$2"
  docker rm -f pfb-app pfb-nginx >/dev/null 2>&1 || true

  local args=(-d --name pfb-app --network "$NET" --network-alias app
              -e DB_HOST=db -e DB_NAME=bench -e DB_USER=root -e DB_PASS=bench)
  if [ "$variant" != none ]; then
    printf 'opcache.preload=/bench-preload-wrap.php\nopcache.preload_user=www-data\n' > "$TMP/$variant.ini"
    args+=(-e "BENCH_PRELOAD_TARGET=/bench-preload-curated.php"
           -e "BENCH_PRELOAD_FILTER=$filter"
           -v "$TMP/$variant.ini:/usr/local/etc/php/conf.d/02-bench-preload.ini:ro"
           -v "$ROOT/bench/preload/wrap.php:/bench-preload-wrap.php:ro"
           -v "$ROOT/bench/preload/curated.php:/bench-preload-curated.php:ro")
  fi

  local t0 t1 ready=-1 cold=null body code
  t0=$(now_ms)
  docker run "${args[@]}" "pfb/app:$FW" >/dev/null
  docker run -d --name pfb-nginx --network "$NET" --network-alias nginx pfb/nginx >/dev/null

  # The poll is the measurement — see bench/preload.sh for why a separate
  # readiness check hands back a warm request instead of a cold one.
  while :; do
    body=$(docker run --rm --network "$NET" --entrypoint curl pfb/load \
             -s -w '\n%{http_code}' --max-time 60 http://nginx/introspect 2>/dev/null || true)
    code=$(printf '%s' "$body" | tail -n1)
    if [ "$code" = 200 ]; then
      t1=$(now_ms); ready=$(( t1 - t0 )); cold=$(printf '%s' "$body" | sed '$d'); break
    fi
    t1=$(now_ms)
    if [ $(( t1 - t0 )) -gt "$READY_TIMEOUT_MS" ]; then
      log "  !! $variant never became ready"
      docker logs pfb-app 2>&1 | tail -4 >&2 || true
      echo '{"ready":false}'; return 0
    fi
    sleep 1
  done

  local stats
  stats=$(docker exec pfb-app cat /tmp/bench-preload.json 2>/dev/null || echo 'null')
  [ -n "$stats" ] || stats=null
  jq -n --argjson cold "$cold" --argjson stats "$stats" --argjson ready "$ready" \
    '{ready:true, readyMs:$ready, coldRequest:$cold, preload:$stats}'
}

median() { printf '%s\n' "$@" | sort -n | awk '{a[NR]=$1} END{print a[int((NR+1)/2)]}'; }

rows='[]'
for entry in "${VARIANTS[@]}"; do
  variant="${entry%%|*}"; filter="${entry#*|}"
  log "$FW / $variant"
  colds=(); readys=(); last='null'
  for i in $(seq 1 "$REPEATS"); do
    out="$(measure "$variant" "$filter")"
    [ "$(jq -r '.ready' <<<"$out")" = true ] || { last="$out"; break; }
    colds+=("$(jq -r '.coldRequest.bootMs * 1000 | round' <<<"$out")")
    readys+=("$(jq -r '.readyMs' <<<"$out")")
    last="$out"
    log "  run $i — cold $(jq -r '.coldRequest.bootMs' <<<"$out") ms, ready $(jq -r '.readyMs' <<<"$out") ms"
  done

  if [ "${#colds[@]}" -eq 0 ]; then
    row=$(jq -n --arg v "$variant" --arg f "$filter" '{variant:$v, filter:$f, ready:false}')
  else
    row=$(jq -n --arg v "$variant" --arg f "$filter" \
      --argjson coldUs "$(median "${colds[@]}")" --argjson readyMs "$(median "${readys[@]}")" \
      --argjson last "$last" \
      '{variant:$v, filter:$f, ready:true,
        coldBootMs:($coldUs/1000), fpmReadyMs:$readyMs,
        includedFiles:$last.coldRequest.includedFiles,
        compiled:($last.preload.ok // 0), skipped:($last.preload.skipped // 0),
        preloadMs:($last.preload.preloadMs // null)}')
  fi
  rows=$(jq --argjson r "$row" '. + [$r]' <<<"$rows")
done

jq -n --argjson rows "$rows" --arg stamp "$STAMP" --arg fw "$FW" \
  '{stamp:$stamp, framework:$fw, rows:$rows}' > "$OUT/preload-curate.json"
docker rm -f pfb-app pfb-nginx >/dev/null 2>&1 || true
log "wrote $OUT/preload-curate.json"

printf 'variant\tcompiled\tcold ms\tfpm ready ms\tincluded\n'
jq -r '.rows[] | [.variant, (.compiled//"-"|tostring), (.coldBootMs//"-"|tostring),
                  (.fpmReadyMs//"-"|tostring), (.includedFiles//"-"|tostring)] | @tsv' \
  "$OUT/preload-curate.json" | column -t -s $'\t'

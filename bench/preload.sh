#!/usr/bin/env bash
# What does opcache.preload actually buy, and who is it available to?
#
# The static-metrics run measured the cold first request every candidate serves
# after a deploy — 2.2 ms for Phalcon, 72.2 ms for Laravel — with preload off,
# and said so in its environment record. This is the other half: the same
# containers, the same route, the same measurement, with preload on.
#
# Three variants per candidate:
#   none      the published baseline, repeated here so the comparison is
#             within-run rather than against an older report
#   official  the framework's own preload file, where it ships one. Only
#             Symfony and CodeIgniter do; that absence is a result, not a gap
#             in this script
#   classmap  every class in Composer's classmap, compiled uniformly. The
#             ceiling, so the five candidates without an official file are not
#             simply blank rows
#
# Nothing is rebuilt: opcache reads /usr/local/etc/php/conf.d in order, so a
# mounted 02-*.ini overrides the baked-in 00-bench-opcache.ini. Phalcon's
# ten-minute compile does not have to happen again to answer this question.
#
# Written to results/<stamp>/preload.json.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
STAMP="${STAMP:-$(date -u +%Y-%m-%d)}"
OUT="$ROOT/results/$STAMP"
mkdir -p "$OUT"
NET=pfbnet
REPEATS="${REPEATS:-3}"
READY_TIMEOUT_MS="${READY_TIMEOUT_MS:-60000}"

FRAMEWORKS=($(jq -r '.frameworks[]' bench/scenarios.json))
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"; docker rm -f pfb-app pfb-nginx >/dev/null 2>&1 || true' EXIT

log() { printf '[%s] %s\n' "$(date -u +%H:%M:%S)" "$*" >&2; }

# macOS date has no %N, and the timing has to happen on the host because what is
# being measured is how long the container takes to answer at all.
now_ms() { python3 -c 'import time;print(int(time.time()*1000))'; }

docker network create "$NET" >/dev/null 2>&1 || true

# Where each framework keeps its own preload file, if it has one. Probed rather
# than hard-coded: the path is a framework decision and moves between versions,
# and a stale constant here would silently downgrade a candidate to "no official
# preload" — which is exactly the finding this run is testing.
official_path() {
  docker run --rm --entrypoint sh "pfb/app:$1" -c '
    for p in /app/preload.php /app/var/cache/prod/*.preload.php; do
      [ -f "$p" ] && { echo "$p"; exit 0; }
    done
    exit 0' 2>/dev/null | head -n1
}

# One measurement: fresh container, wait until it answers, take the first
# request it ever serves.
#
# The app has to start before nginx, not after: nginx resolves `app:9000` while
# parsing its config and exits with "host not found in upstream" if the alias is
# not there yet. Starting nginx first therefore measures nothing — it was the
# first version of this function and it timed out on every variant while fpm sat
# there, ready. So nginx's own start-up (~1 s) falls inside the measured window.
# It is the same for every variant, so differences between them still mean what
# they say; the absolute `fpmReadyMs` carries that constant and the report has
# to say so rather than read it as boot time.
measure() {
  local fw="$1" variant="$2" ini="$3" target="$4"
  docker rm -f pfb-app pfb-nginx >/dev/null 2>&1 || true

  local args=(-d --name pfb-app --network "$NET" --network-alias app
              -e DB_HOST=db -e DB_NAME=bench -e DB_USER=root -e DB_PASS=bench)
  if [ -n "$ini" ]; then
    args+=(-e "BENCH_PRELOAD_TARGET=$target"
           -v "$ini:/usr/local/etc/php/conf.d/02-bench-preload.ini:ro"
           -v "$ROOT/bench/preload/wrap.php:/bench-preload-wrap.php:ro"
           -v "$ROOT/bench/preload/classmap.php:/bench-preload-classmap.php:ro")
  fi
  local t0 t1 ready=-1 cold=null
  t0=$(now_ms)
  docker run "${args[@]}" "pfb/app:$fw" >/dev/null
  docker run -d --name pfb-nginx --network "$NET" --network-alias nginx pfb/nginx >/dev/null

  # The poll IS the measurement. A separate "wait until ready, then measure"
  # loop spends the container's first request on the readiness check and hands
  # back a warm one: slim came out at 0.26 ms that way against the 7.9 ms its
  # published cold figure says. So the first 200 this loop ever sees is kept as
  # the cold request. `--max-time` is generous on purpose — abandoning a slow
  # boot mid-flight would also burn the first request, just less visibly.
  local body code
  while :; do
    body=$(docker run --rm --network "$NET" --entrypoint curl pfb/load \
             -s -w '\n%{http_code}' --max-time 30 http://nginx/introspect 2>/dev/null || true)
    code=$(printf '%s' "$body" | tail -n1)
    if [ "$code" = 200 ]; then
      t1=$(now_ms); ready=$(( t1 - t0 ))
      cold=$(printf '%s' "$body" | sed '$d')
      break
    fi
    t1=$(now_ms)
    if [ $(( t1 - t0 )) -gt "$READY_TIMEOUT_MS" ]; then
      # A preload that dies takes fpm's start-up with it. That is a result:
      # record it and move on rather than aborting the whole run.
      log "  !! $fw/$variant never became ready"
      docker logs pfb-app 2>&1 | tail -5 >&2 || true
      echo '{"ready":false}'
      return 0
    fi
    sleep 1
  done

  local stats
  stats=$(docker exec pfb-app cat /tmp/bench-preload.json 2>/dev/null || echo 'null')
  [ -n "$stats" ] || stats=null

  jq -n --argjson cold "$cold" --argjson stats "$stats" --argjson ready "$ready" \
    '{ready: true, readyMs: $ready, coldRequest: $cold, preload: $stats}'
}

median() { printf '%s\n' "$@" | sort -n | awk '{a[NR]=$1} END{print (NR%2)?a[(NR+1)/2]:int((a[NR/2]+a[NR/2+1])/2)}'; }

results='[]'
for fw in "${FRAMEWORKS[@]}"; do
  official="$(official_path "$fw")"
  log "$fw — official preload: ${official:-none}"

  for variant in none official classmap; do
    ini=""; target=""
    case "$variant" in
      none) ;;
      official)
        [ -n "$official" ] || { log "  skip official (none shipped)"; continue; }
        target="$official" ;;
      classmap)
        target="/bench-preload-classmap.php" ;;
    esac

    if [ "$variant" != none ]; then
      ini="$TMP/$fw-$variant.ini"
      # preload runs in the fpm master, which starts as root; PHP refuses to
      # preload as root unless a user is named.
      printf 'opcache.preload=/bench-preload-wrap.php\nopcache.preload_user=www-data\n' > "$ini"
    fi

    runs=(); readys=(); last='null'
    for i in $(seq 1 "$REPEATS"); do
      out="$(measure "$fw" "$variant" "$ini" "$target")"
      if [ "$(jq -r '.ready' <<<"$out")" != true ]; then last="$out"; break; fi
      ready_ms="$(jq -r '.readyMs' <<<"$out")"
      runs+=("$(jq -r '.coldRequest.bootMs * 1000 | round' <<<"$out")")
      readys+=("$ready_ms")
      last="$out"
      # No ${arr[-1]}: macOS still ships bash 3.2 and negative indices are 4.3+.
      log "  $variant run $i — cold $(jq -r '.coldRequest.bootMs' <<<"$out") ms, ready ${ready_ms} ms"
    done

    if [ "${#runs[@]}" -eq 0 ]; then
      row=$(jq -n --arg fw "$fw" --arg v "$variant" --arg t "$target" \
        '{framework:$fw, variant:$v, target:$t, ready:false}')
    else
      row=$(jq -n --arg fw "$fw" --arg v "$variant" --arg t "$target" \
        --argjson coldUs "$(median "${runs[@]}")" \
        --argjson readyMs "$(median "${readys[@]}")" \
        --argjson repeats "${#runs[@]}" \
        --argjson last "$last" \
        '{framework:$fw, variant:$v, target:$t, ready:true, repeats:$repeats,
          coldBootMs: ($coldUs/1000), fpmReadyMs:$readyMs,
          includedFiles: $last.coldRequest.includedFiles,
          peakMemoryBytes: $last.coldRequest.peakMemoryBytes,
          preload: $last.preload}')
    fi
    results=$(jq --argjson row "$row" '. + [$row]' <<<"$results")
  done
done

jq -n --argjson rows "$results" --arg stamp "$STAMP" \
  '{stamp:$stamp, rows:$rows}' > "$OUT/preload.json"
docker rm -f pfb-app pfb-nginx >/dev/null 2>&1 || true
log "wrote $OUT/preload.json"

printf 'framework\tvariant\tcold ms\tready ms\tincluded\tcompiled\topcache MB\n'
jq -r '.rows[] | [.framework, .variant, (.coldBootMs//"-"|tostring), (.fpmReadyMs//"-"|tostring),
                  (.includedFiles//"-"|tostring), (.preload.ok//"-"|tostring),
                  (if .preload.opcacheUsedBytes then ((.preload.opcacheUsedBytes/104857.6|round)/10|tostring) else "-" end)] | @tsv' \
  "$OUT/preload.json" | column -t -s $'\t'

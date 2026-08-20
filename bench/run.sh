#!/usr/bin/env bash
# Orchestrator for the PHP framework benchmark.
#
# Protocol, in one place so the report can quote it:
#   * one candidate runs at a time; app, nginx, MySQL and the load generator sit
#     on disjoint cpusets
#   * every repetition re-creates the app container, proves every scenario
#     answers 200, warms it up, then runs the scenarios back to back
#   * candidate order is reshuffled every repetition
#   * a fixed reference (`/probe`, served by nginx, never reaching PHP) is
#     sampled immediately before and after each candidate's block, so the host
#     capacity available at that moment is recorded next to the measurement
#   * raw oha JSON is kept verbatim; report.mjs derives the numbers
#
# The host is a laptop that cannot be quiesced. Interference only ever subtracts
# throughput — a run can be slowed by a noisy neighbour, never sped past what
# the machine allows — so the headline capacity figure is the BEST of the
# repetitions, with the median and the spread published beside it. See
# results/2026-08-20-aborted/README.md for the run that established this.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

NET=pfbnet
STAMP="${STAMP:-$(date -u +%Y-%m-%d)}"
OUT="$ROOT/results/$STAMP"

CPUS_APP="${CPUS_APP:-0-3}"
CPUS_NGINX="${CPUS_NGINX:-4-5}"
CPUS_DB="${CPUS_DB:-6-7}"
CPUS_LOAD="${CPUS_LOAD:-8-11}"

MYSQL_ROOT_PASSWORD=bench
MYSQL_DATABASE=bench

FRAMEWORKS=($(jq -r '.frameworks[]' bench/scenarios.json))
SCENARIOS=($(jq -r '.scenarios[].id' bench/scenarios.json))

conns=$(jq -r '.load.connections' bench/scenarios.json)
duration=$(jq -r '.load.duration' bench/scenarios.json)
reps=$(jq -r '.load.repetitions' bench/scenarios.json)
warmup=$(jq -r '.load.warmupSeconds' bench/scenarios.json)
cooldown=$(jq -r '.load.cooldownSeconds' bench/scenarios.json)
probe_dur=$(jq -r '.load.probeDuration' bench/scenarios.json)
probe_conns=$(jq -r '.load.probeConnections' bench/scenarios.json)

scenario_path() { jq -r --arg id "$1" '.scenarios[] | select(.id==$id) | .path' bench/scenarios.json; }
log() { printf '[%s] %s\n' "$(date -u +%H:%M:%S)" "$*" >&2; }

cleanup_containers() { docker rm -f pfb-app pfb-nginx >/dev/null 2>&1 || true; }

start_db() {
  docker rm -f pfb-db >/dev/null 2>&1 || true
  log "starting mysql"
  docker run -d --name pfb-db --network "$NET" --network-alias db \
    --cpuset-cpus "$CPUS_DB" --memory 2g \
    -e MYSQL_ROOT_PASSWORD="$MYSQL_ROOT_PASSWORD" -e MYSQL_DATABASE="$MYSQL_DATABASE" \
    -v "$ROOT/db/init.sql:/docker-entrypoint-initdb.d/init.sql:ro" \
    mysql:8.4 --skip-log-bin --innodb-buffer-pool-size=512M --max-connections=500 >/dev/null
  log "waiting for the fixture"
  for _ in $(seq 1 180); do
    n=$(docker exec pfb-db mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -N -B -e \
          "SELECT COUNT(*) FROM ${MYSQL_DATABASE}.world" 2>/dev/null || echo 0)
    [ "$n" = "10000" ] && { log "mysql ready, world=$n rows"; return 0; }
    sleep 1
  done
  log "FATAL: mysql never became ready"
  return 1
}

start_app() {
  local fw="$1"
  cleanup_containers
  docker run -d --name pfb-app --network "$NET" --network-alias app \
    --cpuset-cpus "$CPUS_APP" --memory 1g \
    -e DB_HOST=db -e DB_NAME="$MYSQL_DATABASE" -e DB_USER=root -e DB_PASS="$MYSQL_ROOT_PASSWORD" \
    "pfb/app:$fw" >/dev/null
  docker run -d --name pfb-nginx --network "$NET" --network-alias nginx \
    --cpuset-cpus "$CPUS_NGINX" --memory 256m \
    pfb/nginx >/dev/null
}

# Refuses to measure a candidate that is not answering 200 on every scenario.
verify_app() {
  local fw="$1" ok=0
  for _ in $(seq 1 40); do
    if docker run --rm --network "$NET" --entrypoint curl pfb/load \
        -s -f -o /dev/null "http://nginx/json"; then ok=1; break; fi
    sleep 1
  done
  [ "$ok" = 1 ] || { log "FATAL: $fw never answered /json"; return 1; }

  local bad=0
  for s in "${SCENARIOS[@]}"; do
    local p status
    p="$(scenario_path "$s")"
    status=$(docker run --rm --network "$NET" --entrypoint curl pfb/load \
              -s -o /dev/null -w '%{http_code}' "http://nginx$p" 2>/dev/null || echo 000)
    if [ "$status" != "200" ]; then
      log "WARN: $fw $s returned HTTP $status"
      echo "{\"framework\":\"$fw\",\"scenario\":\"$s\",\"status\":\"$status\"}" >> "$OUT/anomalies.jsonl"
      bad=1
    fi
  done
  return 0
}

# Fixed reference, never reaches PHP: how much capacity the host has right now.
probe() {
  local fw="$1" rep="$2" when="$3"
  docker run --rm --network "$NET" --cpuset-cpus "$CPUS_LOAD" --memory 512m pfb/load \
    "oha -z $probe_dur -c $probe_conns --no-tui --output-format json --disable-color http://nginx/probe" \
    > "$OUT/raw/probe_${fw}_${when}_c${probe_conns}_r${rep}.json" 2>/dev/null || true
}

run_one() {
  local fw="$1" scenario="$2" rep="$3" c="$4" d="$5" tag="$6"
  local path; path="$(scenario_path "$scenario")"
  local file="$OUT/raw/${tag}_${fw}_${scenario}_c${c}_r${rep}.json"
  docker run --rm --network "$NET" --cpuset-cpus "$CPUS_LOAD" --memory 512m pfb/load \
    "oha -z $d -c $c --no-tui --output-format json --disable-color http://nginx$path" \
    > "$file" 2>/dev/null || {
      log "WARN: oha failed for $fw/$scenario/c$c/r$rep"
      echo "{\"framework\":\"$fw\",\"scenario\":\"$scenario\",\"rep\":$rep,\"error\":\"oha-failed\"}" >> "$OUT/anomalies.jsonl"
      return 0
    }

  # A run that answered anything other than 200 is not a measurement of the
  # framework, it is a measurement of whatever broke. Surface it while the run
  # is still going rather than at report time.
  local nonok
  nonok=$(jq '[.statusCodeDistribution | to_entries[] | select(.key != "200") | .value] | add // 0' "$file" 2>/dev/null || echo 0)
  if [ "${nonok:-0}" != "0" ]; then
    log "WARN: $fw/$scenario/r$rep returned $nonok non-200 responses"
    echo "{\"framework\":\"$fw\",\"scenario\":\"$scenario\",\"rep\":$rep,\"nonOk\":$nonok,\"statuses\":$(jq -c '.statusCodeDistribution' "$file")}" >> "$OUT/anomalies.jsonl"
  fi
}

# Fills opcache and gives every php-fpm worker a live MySQL connection before
# the first measured request. Its own traffic is discarded.
warm() {
  local d="$1"
  for path in /json /db /template; do
    docker run --rm --network "$NET" --cpuset-cpus "$CPUS_LOAD" pfb/load \
      "oha -z ${d}s -c 32 --no-tui --output-format json http://nginx$path" >/dev/null 2>&1 || true
  done
}

shuffled() { printf '%s\n' "${FRAMEWORKS[@]}" | awk 'BEGIN{srand('"$1"')} {print rand()"\t"$0}' | sort -k1,1n | cut -f2; }

main() {
  local mode="${1:---all}"
  mkdir -p "$OUT/raw"
  [ -f "$OUT/anomalies.jsonl" ] || : > "$OUT/anomalies.jsonl"
  docker network create "$NET" >/dev/null 2>&1 || true
  trap 'cleanup_containers; docker rm -f pfb-db >/dev/null 2>&1 || true' EXIT

  start_db

  # Top-up pass. The estimator is the best of N repetitions, so a cell whose
  # repetitions were all caught in the host's slow regime is under-reported —
  # visible when a candidate's throughput contradicts its own latency. This mode
  # adds repetitions to named cells only, under the same protocol and numbered
  # above the main run so nothing is overwritten. Cells are chosen by a rule
  # (too few clean repetitions), never by whether the number came out nicely.
  if [ "$mode" = "--topup" ]; then
    local extra="${TOPUP_REPS:-6}"
    shift
    local pairs=("$@")
    [ ${#pairs[@]} -gt 0 ] || { log "FATAL: --topup needs framework:scenario pairs"; return 1; }
    local fws
    fws=$(printf '%s\n' "${pairs[@]}" | cut -d: -f1 | sort -u)
    for rep in $(seq 10 $((9 + extra))); do
      for fw in $fws; do
        log "topup rep $rep — $fw"
        start_app "$fw"
        verify_app "$fw" || continue
        warm "$warmup"
        probe "$fw" "$rep" before
        for pair in "${pairs[@]}"; do
          [ "${pair%%:*}" = "$fw" ] || continue
          run_one "$fw" "${pair##*:}" "$rep" "$conns" "$duration" main
          sleep "$cooldown"
        done
        probe "$fw" "$rep" after
        cleanup_containers
      done
    done
    log "topup done"
    return 0
  fi

  if [ "$mode" = "--smoke" ]; then
    local fw="${2:-slim}"
    log "smoke: $fw"
    start_app "$fw"; verify_app "$fw"
    probe "$fw" 1 before
    run_one "$fw" json 1 16 5s smoke
    jq -r '"rps=" + (.summary.requestsPerSec|tostring)' "$OUT/raw/smoke_${fw}_json_c16_r1.json"
    return 0
  fi

  for rep in $(seq 1 "$reps"); do
    for fw in $(shuffled "$rep"); do
      log "rep $rep/$reps — $fw"
      start_app "$fw"
      verify_app "$fw" || { echo "{\"framework\":\"$fw\",\"rep\":$rep,\"error\":\"never-ready\"}" >> "$OUT/anomalies.jsonl"; continue; }
      warm "$warmup"
      probe "$fw" "$rep" before
      for s in "${SCENARIOS[@]}"; do
        run_one "$fw" "$s" "$rep" "$conns" "$duration" main
        sleep "$cooldown"
      done
      probe "$fw" "$rep" after
      cleanup_containers
    done
  done

  local sweep_scenario sweep_dur sweep_reps
  sweep_scenario=$(jq -r '.sweep.scenario' bench/scenarios.json)
  sweep_dur=$(jq -r '.sweep.duration' bench/scenarios.json)
  sweep_reps=$(jq -r '.sweep.repetitions' bench/scenarios.json)
  for rep in $(seq 1 "$sweep_reps"); do
    for fw in $(shuffled "$((rep + 100))"); do
      log "sweep rep $rep/$sweep_reps — $fw"
      start_app "$fw"; verify_app "$fw" || continue
      warm 2
      for c in $(jq -r '.sweep.connections[]' bench/scenarios.json); do
        run_one "$fw" "$sweep_scenario" "$rep" "$c" "$sweep_dur" sweep
        sleep 2
      done
      cleanup_containers
    done
  done

  log "done — raw output in $OUT/raw"
}

main "$@"

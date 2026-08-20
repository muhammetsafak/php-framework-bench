#!/usr/bin/env bash
# Everything that can be measured without load: install footprint, per-request
# introspection, image size. Written to results/<stamp>/static.json.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
STAMP="${STAMP:-$(date -u +%Y-%m-%d)}"
OUT="$ROOT/results/$STAMP"
mkdir -p "$OUT"
NET=pfbnet

FRAMEWORKS=($(jq -r '.frameworks[]' bench/scenarios.json))

log() { printf '[%s] %s\n' "$(date -u +%H:%M:%S)" "$*" >&2; }

# Composer's package cache is warmed once so the timing measures install work,
# not the speed of this machine's internet connection.
CACHE_VOL=pfb-composer-cache
docker volume create "$CACHE_VOL" >/dev/null

install_time() {
  local fw="$1" base="pfb/base:8.4"
  [ "$fw" = phalcon ] && base="pfb/base-phalcon:8.4"
  local times=()
  for _ in 1 2 3; do
    local t
    t=$(docker run --rm --cpuset-cpus 0-3 \
          -v "$ROOT/apps/$fw:/src:ro" -v "$CACHE_VOL:/composer-cache" \
          -e COMPOSER_HOME=/composer-cache -e COMPOSER_ALLOW_SUPERUSER=1 -e COMPOSER_NO_INTERACTION=1 \
          "$base" sh -c '
            cp -r /src /build && cd /build && rm -rf vendor
            start=$(date +%s%N)
            composer install --no-dev --optimize-autoloader --classmap-authoritative \
              --no-progress --no-scripts --ignore-platform-req=php >/dev/null 2>&1
            end=$(date +%s%N)
            echo $(( (end - start) / 1000000 ))
          ')
    times+=("$t")
  done
  printf '%s\n' "${times[@]}" | sort -n | sed -n 2p
}

echo '[' > "$OUT/static.json.tmp"
first=1
for fw in "${FRAMEWORKS[@]}"; do
  log "static metrics — $fw"

  docker rm -f pfb-app pfb-nginx >/dev/null 2>&1 || true
  docker run -d --name pfb-app --network "$NET" --network-alias app \
    -e DB_HOST=db -e DB_NAME=bench -e DB_USER=root -e DB_PASS=bench "pfb/app:$fw" >/dev/null
  docker run -d --name pfb-nginx --network "$NET" --network-alias nginx pfb/nginx >/dev/null
  sleep 4

  # Two different questions, two measurements.
  #   cold: the very first request a fresh container serves, with an empty
  #         opcache — what a deploy costs the unlucky first visitor.
  #   warm: the same request once opcache is filled — what every later visitor
  #         pays. The gap between them is the framework's compile bill.
  cold=$(docker run --rm --network "$NET" --entrypoint curl pfb/load -s http://nginx/introspect)
  docker run --rm --network "$NET" pfb/load \
    "oha -z 5s -c 16 --no-tui --output-format json http://nginx/introspect" >/dev/null 2>&1 || true
  introspect=$(docker run --rm --network "$NET" --entrypoint curl pfb/load -s http://nginx/introspect)
  vendor_bytes=$(docker exec pfb-app sh -c 'du -sb /app/vendor 2>/dev/null | cut -f1' || echo 0)
  vendor_files=$(docker exec pfb-app sh -c 'find /app/vendor -type f 2>/dev/null | wc -l' || echo 0)
  app_bytes=$(docker exec pfb-app sh -c 'du -sb /app 2>/dev/null | cut -f1' || echo 0)
  image_bytes=$(docker image inspect "pfb/app:$fw" --format '{{.Size}}')
  packages=$(jq '.packages | length' "apps/$fw/composer.lock" 2>/dev/null || echo 0)
  install_ms=$(install_time "$fw")

  [ $first -eq 1 ] || echo ',' >> "$OUT/static.json.tmp"
  first=0
  jq -n \
    --arg fw "$fw" \
    --argjson introspect "$introspect" \
    --argjson cold "$cold" \
    --argjson vendorBytes "${vendor_bytes:-0}" \
    --argjson vendorFiles "${vendor_files:-0}" \
    --argjson appBytes "${app_bytes:-0}" \
    --argjson imageBytes "$image_bytes" \
    --argjson packages "$packages" \
    --argjson installMs "$install_ms" \
    '{framework: $fw, vendorBytes: $vendorBytes, vendorFiles: $vendorFiles, appBytes: $appBytes,
      imageBytes: $imageBytes, composerPackages: $packages, composerInstallMs: $installMs,
      request: $introspect, coldRequest: $cold}' >> "$OUT/static.json.tmp"
done
echo ']' >> "$OUT/static.json.tmp"
jq -s '.[0]' "$OUT/static.json.tmp" > "$OUT/static.json" 2>/dev/null || mv "$OUT/static.json.tmp" "$OUT/static.json"
rm -f "$OUT/static.json.tmp"
docker rm -f pfb-app pfb-nginx >/dev/null 2>&1 || true
log "wrote $OUT/static.json"
jq -r '.[] | "\(.framework)\t\(.composerPackages) pkgs\t\((.vendorBytes/104857.6|round)/10) MB\t\(.vendorFiles) files\t\(.request.includedFiles) included\twarm \(.request.bootMs) ms\tcold \(.coldRequest.bootMs) ms"' "$OUT/static.json"

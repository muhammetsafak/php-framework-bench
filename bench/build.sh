#!/usr/bin/env bash
# Build every image the benchmark needs, in dependency order.
set -euo pipefail
cd "$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

docker build -f docker/base.Dockerfile    -t pfb/base:8.4         .
docker build -f docker/phalcon.Dockerfile -t pfb/base-phalcon:8.4 .
docker build -f docker/nginx.Dockerfile   -t pfb/nginx            .
docker build -f docker/load.Dockerfile    -t pfb/load             .

for fw in laravel symfony codeigniter yii2 laminas slim; do
  echo "==> $fw"
  docker build -f docker/app.Dockerfile --build-arg FW="$fw" -t "pfb/app:$fw" .
done

# Phalcon is the one candidate on a different runtime image; see
# docker/base.Dockerfile for why the extension set has to fork.
echo "==> phalcon"
docker build -f docker/app.Dockerfile --build-arg FW=phalcon --build-arg BASE=pfb/base-phalcon:8.4 -t pfb/app:phalcon .

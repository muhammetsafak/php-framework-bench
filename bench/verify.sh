#!/usr/bin/env bash
# Swap in one candidate and print the HTTP status of every scenario.
set -u
FW="$1"
docker rm -f pfb-app pfb-nginx >/dev/null 2>&1
docker run -d --name pfb-app --network pfbnet --network-alias app \
  -e DB_HOST=db -e DB_NAME=bench -e DB_USER=root -e DB_PASS=bench "pfb/app:$FW" >/dev/null
docker run -d --name pfb-nginx --network pfbnet --network-alias nginx pfb/nginx >/dev/null
sleep 4
for p in /plaintext /json /route/4242 /db "/db/list?n=20" /template /pipeline /introspect; do
  printf '%-18s ' "$p"
  docker run --rm --network pfbnet --entrypoint curl pfb/load -s -o /dev/null -w '%{http_code}\n' "http://nginx$p"
done
echo -n "introspect: "; docker run --rm --network pfbnet --entrypoint curl pfb/load -s http://nginx/introspect; echo
echo -n "pipeline headers: "; docker run --rm --network pfbnet --entrypoint curl pfb/load -s -i http://nginx/pipeline | grep -ci "x-layer"
echo -n "template rows: "; docker run --rm --network pfbnet --entrypoint curl pfb/load -s http://nginx/template | grep -c "<tr>"
echo -n "escaping ok: "; docker run --rm --network pfbnet --entrypoint curl pfb/load -s http://nginx/template | grep -c "&lt;#1&gt; &amp;"

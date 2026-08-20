# Load generator: oha (Rust). Reports p50/p90/p95/p99 and RPS as JSON, which is
# what the report script consumes — no log parsing, no averaged-away tail.
# curl stays in the image: the harness uses it to prove every scenario answers
# HTTP 200 before it is allowed to be measured.
FROM debian:bookworm-slim
ARG OHA_VERSION=v1.15.0
ARG TARGET=oha-linux-arm64
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates curl jq \
 && curl -fsSL "https://github.com/hatoo/oha/releases/download/${OHA_VERSION}/${TARGET}" -o /usr/local/bin/oha \
 && chmod +x /usr/local/bin/oha \
 && rm -rf /var/lib/apt/lists/*
ENTRYPOINT ["/bin/sh", "-c"]

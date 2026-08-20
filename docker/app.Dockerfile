# One image per candidate: the app's own source, its own vendor tree installed
# with production flags, and its own documented production warm-up.
ARG BASE=pfb/base:8.4
FROM ${BASE}
ARG FW
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1 COMPOSER_MEMORY_LIMIT=-1
COPY apps/${FW} /app
RUN sh /app/bench-build.sh && rm -rf /root/.composer /tmp/*

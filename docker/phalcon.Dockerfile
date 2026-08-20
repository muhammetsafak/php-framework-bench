# Phalcon's runtime: the shared base plus the two extensions only it needs.
# ext-psr comes first because ext-phalcon links against it.
FROM pfb/base:8.4
RUN install-php-extensions psr phalcon-5.19.0 && rm -rf /tmp/*

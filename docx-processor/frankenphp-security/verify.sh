#!/bin/sh
set -eu

binary=/usr/local/bin/frankenphp
build_info=/frankenphp-build-info.txt

php -r 'exit(PHP_VERSION === "8.6.1" ? 0 : 1);'
"$binary" version | grep -F 'FrankenPHP v1.14.2 PHP 8.6.1 Caddy'
go version -m "$binary" > "$build_info"
grep -Fx '/usr/local/bin/frankenphp: go1.27.5' "$build_info"
grep -E '^[[:space:]]+dep[[:space:]]+github\.com/go-jose/go-jose/v4[[:space:]]+v4\.1\.9[[:space:]]' "$build_info"
grep -E '^[[:space:]]+dep[[:space:]]+github\.com/getkin/kin-openapi[[:space:]]+v0\.154\.0[[:space:]]' "$build_info"
grep -E '^[[:space:]]+dep[[:space:]]+golang\.org/x/crypto[[:space:]]+v0\.62\.0[[:space:]]' "$build_info"
grep -E '^[[:space:]]+dep[[:space:]]+golang\.org/x/net[[:space:]]+v0\.65\.0[[:space:]]' "$build_info"
grep -E '^[[:space:]]+dep[[:space:]]+google\.golang\.org/grpc[[:space:]]+v1\.86\.0[[:space:]]' "$build_info"
if grep -E 'github\.com/go-jose/go-jose/v3([[:space:]]|$)' "$build_info"; then
    echo 'FrankenPHP still embeds go-jose/v3.' >&2
    exit 1
fi

sh /opt/artifactflow-frankenphp-security/smoke-tls.sh "$binary"

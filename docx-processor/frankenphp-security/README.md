# FrankenPHP binary verification

The app and DOCX images share a digest-pinned FrankenPHP 1.14.2 image with PHP
8.6.1. The upstream binary includes Go 1.27.5, go-jose/v4.1.9, and the patched
kin-openapi, gRPC, x/crypto and x/net versions checked by `verify.sh`.
The binary check rejects any embedded go-jose/v3 dependency. The upstream
dependency upgrades replace the temporary Smallstep source patches used with
FrankenPHP 1.13.2.

Each image build runs the shared checks with network access disabled. The TLS
probe uses a generated internal CA and verifies an HTTPS response over loopback.
The runtime images retain the binary build information at
`/usr/local/share/licenses/artifactflow-frankenphp/build-info.txt`.

[FrankenPHP 1.14.2 release](https://github.com/php/frankenphp/releases/tag/v1.14.2)
[go-jose advisory](https://github.com/go-jose/go-jose/security/advisories/GHSA-mgcc-cww5-fp2q)

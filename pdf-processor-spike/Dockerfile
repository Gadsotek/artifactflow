# Disabled, non-production PDF extraction candidate. This separate build
# context is used only by `make pdf-processor-spike-test`.
FROM php:8.6.1-cli-alpine3.24@sha256:0c19c9d866d8e69bb4c5190bf48bea651487fba8bb0366d0b493a7e338e532f9 AS pdf-processor-spike-builder

ARG PDFBOX_VERSION=3.0.8
ARG PDFBOX_SHA512=768847238f683568507bf73570a2b6fedcbe58b25c7b4f97fba536ba110b290fe96ba065aed58629d41fb94857d76bc1978c2f31d294b553c69f287f71ee9600

RUN apk add --no-cache \
        build-base=0.5-r4 \
        ca-certificates=20261020-r0 \
        libseccomp-dev=2.6.2-r0 \
        openjdk21-jdk=21.0.13.1_p2-r0 \
    && wget -q "https://downloads.apache.org/pdfbox/${PDFBOX_VERSION}/pdfbox-app-${PDFBOX_VERSION}.jar" -O /opt/pdfbox-app.jar \
    && echo "${PDFBOX_SHA512}  /opt/pdfbox-app.jar" | sha512sum -c -

COPY network-deny-exec.c /src/network-deny-exec.c
COPY process-deny-exec.c /src/process-deny-exec.c
COPY src/main/java /src/main/java

RUN mkdir -p /opt/pdf-spike-classes \
    && javac --release 21 -cp /opt/pdfbox-app.jar -d /opt/pdf-spike-classes \
        /src/main/java/app/artifactflow/pdfspike/*.java \
    && cc -std=c17 -O2 -Wall -Wextra -Werror \
        -fstack-protector-strong -Wl,-z,relro,-z,now \
        -o /opt/artifactflow-network-deny /src/network-deny-exec.c -lseccomp \
    && cc -std=c17 -O2 -Wall -Wextra -Werror \
        -fstack-protector-strong -Wl,-z,relro,-z,now \
        -o /opt/artifactflow-process-deny /src/process-deny-exec.c -lseccomp

FROM php:8.6.1-cli-alpine3.24@sha256:0c19c9d866d8e69bb4c5190bf48bea651487fba8bb0366d0b493a7e338e532f9 AS pdf-processor-spike

ARG PDFBOX_VERSION=3.0.8
ARG PDFBOX_SHA512=768847238f683568507bf73570a2b6fedcbe58b25c7b4f97fba536ba110b290fe96ba065aed58629d41fb94857d76bc1978c2f31d294b553c69f287f71ee9600

# Patch the pinned base's Alpine packages with targeted minimums. Use the same
# OpenSSL, BusyBox, libxml2, and SQLite security floors as the production app.
RUN apk add --no-cache \
        "brotli-libs>=1.2.1-r0" \
        "busybox>=1.37.0-r35" \
        ca-certificates=20261020-r0 \
        "curl>=8.23.0-r0" \
        "libcrypto3>=3.5.10-r0" \
        "libcurl>=8.23.0-r0" \
        "libssl3>=3.5.10-r0" \
        "libxml2>=2.13.9-r5" \
        "musl>=1.2.6-r3" \
        "musl-utils>=1.2.6-r3" \
        openjdk21-jre-headless=21.0.13.1_p2-r0 \
        "openssl>=3.5.10-r0" \
        "sqlite-libs>=3.54.1-r1" \
        "ssl_client>=1.37.0-r35" \
        "zlib>=1.4-r0" \
    && addgroup -S -g 10002 pdf-spike \
    && adduser -S -D -H -u 10002 -G pdf-spike -s /sbin/nologin pdf-spike

COPY --from=pdf-processor-spike-builder /opt/pdfbox-app.jar /opt/pdfbox-app.jar
COPY --from=pdf-processor-spike-builder /opt/pdf-spike-classes /srv/pdf-processor-spike/classes
COPY README.md /srv/pdf-processor-spike/README.md

WORKDIR /srv/pdf-processor-spike

USER pdf-spike

ENTRYPOINT ["java", "-Xms32m", "-Xmx384m", "-XX:MaxMetaspaceSize=96m", "-cp", "/opt/pdfbox-app.jar:/srv/pdf-processor-spike/classes", "app.artifactflow.pdfspike.Main"]

CMD ["self-test"]

# Authenticated service shell. Compose wires it only into the isolated e2e
# profile until the production hostile-corpus and deployment gates are accepted.
FROM pdf-processor-spike AS pdf-processor-service

USER root

RUN apk add --no-cache \
        libseccomp=2.6.2-r0 \
        socat=1.8.1.3-r0 \
    && mkdir -p /run/artifactflow/pdf-processor \
    && chown pdf-spike:pdf-spike /run/artifactflow/pdf-processor \
    && chmod 0755 /run/artifactflow/pdf-processor

COPY src/PdfProcessor.php /srv/pdf-processor-spike/src/PdfProcessor.php
COPY public /srv/pdf-processor-spike/public
COPY start.sh healthcheck.php /srv/pdf-processor-spike/
COPY --from=pdf-processor-spike-builder /opt/artifactflow-process-deny /usr/local/bin/artifactflow-process-deny

RUN chmod 0555 /usr/local/bin/artifactflow-process-deny \
    && chmod 0444 /srv/pdf-processor-spike/src/PdfProcessor.php /srv/pdf-processor-spike/public/index.php \
    && chmod 0555 /srv/pdf-processor-spike/start.sh /srv/pdf-processor-spike/healthcheck.php

USER pdf-spike

ENTRYPOINT []

HEALTHCHECK --interval=30s --timeout=15s --start-period=10s --retries=3 \
    CMD ["php", "/srv/pdf-processor-spike/healthcheck.php"]

CMD ["/srv/pdf-processor-spike/start.sh"]

# Private-network service for orchestrators that cannot provide a Unix socket
# or an egress-denying network policy. The listening PHP process and every
# native-engine child inherit a fail-closed seccomp filter that permits inbound
# responses but rejects new outbound connections and destination-bearing sends.
FROM pdf-processor-spike AS pdf-processor-private-service

USER root

RUN apk add --no-cache libseccomp=2.6.2-r0

COPY --from=pdf-processor-spike-builder /opt/artifactflow-network-deny /usr/local/bin/artifactflow-network-deny
COPY --from=pdf-processor-spike-builder /opt/artifactflow-process-deny /usr/local/bin/artifactflow-process-deny
COPY src/PdfProcessor.php /srv/pdf-processor-spike/src/PdfProcessor.php
COPY public /srv/pdf-processor-spike/public
COPY start-private.sh healthcheck-private.php /srv/pdf-processor-spike/

RUN chmod 0555 /usr/local/bin/artifactflow-network-deny /usr/local/bin/artifactflow-process-deny \
    && chmod 0444 /srv/pdf-processor-spike/src/PdfProcessor.php /srv/pdf-processor-spike/public/index.php \
    && chmod 0555 /srv/pdf-processor-spike/start-private.sh /srv/pdf-processor-spike/healthcheck-private.php

USER pdf-spike

ENTRYPOINT ["/usr/local/bin/artifactflow-network-deny"]

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=15s --start-period=10s --retries=3 \
    CMD ["php", "/srv/pdf-processor-spike/healthcheck-private.php"]

CMD ["/srv/pdf-processor-spike/start-private.sh"]

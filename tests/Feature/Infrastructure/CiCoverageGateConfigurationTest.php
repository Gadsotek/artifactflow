<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use Tests\TestCase;

final class CiCoverageGateConfigurationTest extends TestCase
{
    public function test_phpstan_parallelism_is_bounded_for_ci_memory(): void
    {
        $configuration = $this->readProjectFile('phpstan.neon');

        $this->assertStringContainsString(
            "  parallel:\n    maximumNumberOfProcesses: 4",
            $configuration,
        );
    }

    public function test_makefile_exposes_type_and_line_coverage_through_the_isolated_test_wrapper(): void
    {
        $makefile = $this->readProjectFile('Makefile');
        $testMemoryConfiguration = $this->readProjectFile('docker/php/test-conf.d/99-memory.ini');

        $this->assertStringContainsString('COVERAGE_MIN ?= 95', $makefile);
        $this->assertStringContainsString('type-coverage:', $makefile);
        $this->assertStringContainsString('$(MAKE) test TYPE_COVERAGE=1', $makefile);
        $this->assertStringContainsString('coverage:', $makefile);
        $this->assertStringContainsString('$(MAKE) test COVERAGE=1 COVERAGE_MIN=$(COVERAGE_MIN)', $makefile);
        $this->assertStringContainsString('TYPE_COVERAGE_MIN ?= 100', $makefile);
        $this->assertStringContainsString('TYPE_COVERAGE_REPORT ?= storage/framework/testing/type-coverage.json', $makefile);
        $this->assertStringContainsString('--type-coverage --min=$(TYPE_COVERAGE_MIN)', $makefile);
        $this->assertStringContainsString('--type-coverage-json=$(TYPE_COVERAGE_JSON)', $makefile);
        $this->assertStringContainsString("run-test-app-cmd APP_CMD='php scripts/type-coverage-guard.php", $makefile);
        $this->assertStringContainsString('PCOV is required for line coverage.', $makefile);
        $this->assertStringContainsString('pcov.enabled=$(if $(COVERAGE),1,0)', $makefile);
        $this->assertStringContainsString(
            'TEST_PHP_INI_SCAN_DIR ?= /usr/local/etc/php/conf.d:/var/www/html/docker/php/test-conf.d',
            $makefile,
        );
        $this->assertStringContainsString('PHP_INI_SCAN_DIR=$(TEST_PHP_INI_SCAN_DIR)', $makefile);
        $this->assertStringContainsString('memory_limit=1024M', $testMemoryConfiguration);
        $this->assertStringContainsString('XDEBUG_MODE=off', $makefile);
        $this->assertStringNotContainsString('XDEBUG_MODE=$(if $(COVERAGE),coverage,off)', $makefile);
    }

    public function test_make_up_runs_the_artifact_signing_key_provisioner_script_directly(): void
    {
        $makefile = $this->readProjectFile('Makefile');

        $this->assertStringContainsString(
            "ensure-artifact-signing-key: ensure-env\n\t@if command -v php >/dev/null 2>&1 && php -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);'; then",
            $makefile,
        );
        $this->assertStringContainsString('php scripts/ensure-artifact-signing-key.php', $makefile);
        $this->assertStringContainsString('sh scripts/ensure-artifact-signing-key.sh', $makefile);
        $this->assertStringNotContainsString('$(MAKE) scripts/ensure-artifact-signing-key.php', $makefile);
        $this->assertStringNotContainsString('generate-singing-key:', $makefile);
    }

    public function test_dev_image_installs_pcov_without_leaking_it_into_production_build_stages(): void
    {
        $dockerfile = $this->readProjectFile('Dockerfile');
        $pcovIni = $this->readProjectFile('docker/php/conf.d/95-pcov.ini');
        $compose = $this->readProjectFile('docker-compose.yml');
        $workflow = $this->readProjectFile('.github/workflows/ci.yml');

        $this->assertStringContainsString('ARG INSTALL_PCOV=0', $dockerfile);
        $this->assertStringContainsString('pecl install pcov', $dockerfile);
        $this->assertStringContainsString('95-pcov.ini', $dockerfile);
        $this->assertStringContainsString('INSTALL_PCOV: ${INSTALL_PCOV:-1}', $compose);
        $this->assertStringContainsString('INSTALL_PCOV=1', $workflow);
        $this->assertStringContainsString('php -m | grep -qi pcov', $workflow);
        $this->assertStringContainsString('! php -m | grep -qi pcov', $workflow);

        $productionStage = $this->afterNeedle($dockerfile, 'FROM dunglas/frankenphp:1-php8.5-alpine@sha256:');
        $this->assertStringNotContainsString('pcov', strtolower($productionStage));

        $this->assertStringContainsString('pcov.enabled=1', $pcovIni);
        $this->assertStringContainsString('pcov.directory=/var/www/html/app', $pcovIni);
    }

    public function test_js_lint_and_format_tooling_is_configured(): void
    {
        $packageJson = $this->readProjectFile('package.json');
        $eslintConfig = $this->readProjectFile('eslint.config.js');
        $prettierrc = $this->readProjectFile('.prettierrc.json');

        // npm scripts and dev dependencies that back `make lint-js`.
        $this->assertStringContainsString('"lint:js"', $packageJson);
        $this->assertStringContainsString('"format:check"', $packageJson);
        $this->assertStringContainsString('"eslint"', $packageJson);
        $this->assertStringContainsString('"prettier"', $packageJson);

        // ESLint lints the browser modules and defers formatting to Prettier.
        $this->assertStringContainsString('resources/js', $eslintConfig);
        $this->assertStringContainsString('eslint-config-prettier', $eslintConfig);

        // Prettier is pinned to the repo's existing style (2-space, single quote).
        $this->assertStringContainsString('"singleQuote": true', $prettierrc);
        $this->assertStringContainsString('"tabWidth": 2', $prettierrc);
    }

    public function test_dompurify_security_pin_is_consistent_across_the_override_lock_and_verifier(): void
    {
        $packageJson = $this->readProjectFile('package.json');
        $packageLock = $this->readProjectFile('package-lock.json');
        $verifier = $this->readProjectFile('scripts/verify-dompurify.mjs');
        $licenseVerifier = $this->readProjectFile('scripts/license-audit/verify-dependency-licenses.mjs');
        $licensePolicy = $this->readProjectFile('security/dependency-license-policy.json');
        $notices = $this->readProjectFile('THIRD_PARTY_NOTICES.md');

        $this->assertStringContainsString('"dompurify": "3.5.1"', $packageJson);
        $this->assertStringContainsString("\"node_modules/dompurify\": {\n      \"version\": \"3.5.1\"", $packageLock);
        $this->assertStringContainsString("const EXPECTED = '3.5.1';", $verifier);
        $this->assertStringContainsString('auditRepositoryLicenses', $verifier);
        $this->assertStringContainsString('composer.lock', $licenseVerifier);
        $this->assertStringContainsString('xlsx-processor-spike/package-lock.json', $licenseVerifier);
        $this->assertStringContainsString('scripts/mcp-remote-bridge/package-lock.json', $licenseVerifier);
        $this->assertStringContainsString('npmMetadataOverrides', $licensePolicy);
        $this->assertStringContainsString('"khroma@2.1.0"', $licensePolicy);
        $this->assertStringContainsString('Khrôma 2.1.0', $notices);
        $this->assertStringContainsString('Copyright (c) 2019-present Fabio Spampinato, Andrew Maney', $notices);
    }

    public function test_ci_avoids_a_redundant_plain_suite_and_required_docs_list_both_coverage_targets(): void
    {
        $workflow = $this->readProjectFile('.github/workflows/ci.yml');
        $agents = $this->readProjectFile('AGENTS.md');
        $readme = $this->readProjectFile('README.md');

        $this->assertStringContainsString('name: PHP test and coverage gates', $workflow);
        $this->assertStringContainsString('make type-coverage', $workflow);
        $this->assertStringContainsString('make coverage', $workflow);
        $this->assertStringNotContainsString('name: Test suite', $workflow);
        $this->assertStringNotContainsString('name: Type coverage', $workflow);
        $this->assertStringNotContainsString('name: Line coverage', $workflow);

        $this->assertStringContainsString('make type-coverage', $agents);
        $this->assertStringContainsString('make coverage', $agents);
        $this->assertStringContainsString('100% type coverage', $agents);
        $this->assertStringContainsString('PCOV', $readme);
        $this->assertStringContainsString('make type-coverage', $readme);
        $this->assertStringContainsString('make coverage', $readme);
    }

    public function test_ci_runs_browser_coverage_in_parallel_with_php_quality(): void
    {
        $workflow = $this->readProjectFile('.github/workflows/ci.yml');

        $this->assertStringContainsString("  browser:\n", $workflow);
        $this->assertStringContainsString('name: Build frontend assets', $workflow);
        $this->assertStringContainsString('name: E2E browser suite', $workflow);
        $this->assertStringContainsString("      - browser\n", $workflow);
        $browserJob = $this->afterNeedle($workflow, "  browser:\n");
        $this->assertStringContainsString('name: Install Composer dependencies', $browserJob);
        $this->assertStringContainsString('npm audit --audit-level=moderate', $browserJob);
    }

    public function test_reusable_dev_build_cache_has_one_writer_and_read_only_consumers(): void
    {
        $workflow = $this->readProjectFile('.github/workflows/ci.yml');
        $nightly = $this->readProjectFile('.github/workflows/nightly-audit.yml');

        $this->assertSame(2, substr_count($workflow, '--cache-from type=gha,scope=dev'));
        $this->assertSame(1, substr_count($workflow, '--cache-to type=gha,scope=dev,mode=max'));
        $this->assertSame(1, substr_count($nightly, '--cache-from type=gha,scope=dev'));
        $this->assertStringNotContainsString('scope=dev-browser', $workflow);
        $this->assertStringNotContainsString('scope=dev-nightly', $nightly);
    }

    public function test_nightly_finishes_every_audit_and_uploads_outputs_before_reporting_failure(): void
    {
        $nightly = $this->readProjectFile('.github/workflows/nightly-audit.yml');

        $this->assertStringContainsString("  dependency-audit:\n", $nightly);
        $this->assertStringContainsString("  container-audit:\n", $nightly);
        $this->assertStringContainsString('GITLEAKS_ENABLE_UPLOAD_ARTIFACT: "true"', $nightly);
        $this->assertStringContainsString('continue-on-error: true', $nightly);
        $this->assertGreaterThanOrEqual(8, substr_count($nightly, 'set -o pipefail'));
        $this->assertGreaterThanOrEqual(6, substr_count($nightly, '|| status=1'));
        $this->assertStringContainsString('NIGHTLY_FAILED_TASK=Install npm dependencies', $nightly);
        $this->assertStringContainsString('NIGHTLY_FAILED_TASK=Composer audit', $nightly);
        $this->assertStringContainsString('NIGHTLY_FAILED_TASK=npm audit', $nightly);
        $this->assertStringContainsString(
            'NIGHTLY_FAILED_TASK=Locked MCP bridge install and direct-entrypoint smoke',
            $nightly,
        );
        $this->assertStringContainsString('NIGHTLY_FAILED_TASK=Scan production images (Trivy)', $nightly);
        $this->assertStringContainsString('nightly-audit-results-', $nightly);
        $this->assertStringContainsString('uses: actions/upload-artifact@cf430e030ddbb5b0abf93d22962f4752f3646cd9', $nightly);
        $this->assertStringContainsString("    if: always()\n", $this->afterNeedle($nightly, "  notify:\n"));
    }

    public function test_capability_verifier_fuzz_corpus_has_a_focused_target_without_duplicate_ci_execution(): void
    {
        $makefile = $this->readProjectFile('Makefile');
        $workflow = $this->readProjectFile('.github/workflows/ci.yml');

        $this->assertStringContainsString('fuzz-capabilities:', $makefile);
        $this->assertStringContainsString(
            '$(MAKE) test TEST_FILTER=ArtifactDraftPreviewCapabilitiesFuzzTest',
            $makefile,
        );
        $this->assertStringNotContainsString('name: Capability verifier fuzz corpus', $workflow);
        $this->assertStringNotContainsString('run: make fuzz-capabilities', $workflow);
    }

    public function test_artifact_parser_differential_fuzzer_runs_cross_engine_in_ci(): void
    {
        $workflow = $this->readProjectFile('.github/workflows/ci.yml');
        $spec = $this->readProjectFile('tests/e2e/artifact-parser-differential-fuzz.spec.ts');
        $generator = $this->readProjectFile(
            'tests/e2e/support/artifact-parser-differential-corpus.php',
        );

        $this->assertStringContainsString('run: make e2e', $workflow);
        $this->assertStringContainsString(
            'artifact parser differential fuzz corpus @artifact-security',
            $spec,
        );
        $this->assertStringContainsString('window.frames.length', $spec);
        $this->assertStringContainsString('rewriteDangerousMarkup', $generator);
    }

    public function test_release_security_gates_include_general_sast_trivy_secret_misconfig_and_moderate_npm_audit(): void
    {
        $makefile = $this->readProjectFile('Makefile');
        $workflow = $this->readProjectFile('.github/workflows/ci.yml');
        $nightly = $this->readProjectFile('.github/workflows/nightly-audit.yml');
        $dockerfile = $this->readProjectFile('Dockerfile');
        $pdfDockerfile = $this->readProjectFile('pdf-processor-spike/Dockerfile');
        $healthcheck = $this->readProjectFile('docker/healthcheck-app.sh');

        $this->assertStringContainsString('--config p/php', $makefile);
        $this->assertStringContainsString('--config p/security-audit', $makefile);
        $this->assertStringContainsString('--scanners vuln,secret,misconfig', $makefile);
        $this->assertStringContainsString('IMAGE_PARSER_IMAGE ?= artifactflow-image-parser:production', $makefile);
        $this->assertStringContainsString('PDF_PROCESSOR_SERVICE_IMAGE ?= artifactflow-pdf-processor-service:local', $makefile);
        $this->assertStringContainsString('XLSX_PROCESSOR_SERVICE_IMAGE ?= artifactflow-xlsx-processor-service:production', $makefile);
        $this->assertStringContainsString('DOCX_PROCESSOR_IMAGE ?= artifactflow-docx-processor:production', $makefile);
        $this->assertStringContainsString('--target image-parser --tag $(IMAGE_PARSER_IMAGE)', $makefile);
        $this->assertStringContainsString('--target pdf-processor-service', $makefile);
        $this->assertStringContainsString('--target xlsx-processor-spike-service', $makefile);
        $this->assertStringContainsString('--tag $(DOCX_PROCESSOR_IMAGE)', $makefile);
        $this->assertStringContainsString('$(TRIVY_IMAGE) image --scanners vuln,secret,misconfig --severity HIGH,CRITICAL --exit-code 1 $(IMAGE_PARSER_IMAGE)', $makefile);
        $this->assertStringContainsString('$(TRIVY_IMAGE) image --scanners vuln,secret,misconfig --severity HIGH,CRITICAL --exit-code 1 $(PDF_PROCESSOR_SERVICE_IMAGE)', $makefile);
        $this->assertStringContainsString('$(TRIVY_IMAGE) image --scanners vuln,secret,misconfig --severity HIGH,CRITICAL --exit-code 1 $(XLSX_PROCESSOR_SERVICE_IMAGE)', $makefile);
        $this->assertStringContainsString('$(TRIVY_IMAGE) image --scanners vuln,secret,misconfig --severity HIGH,CRITICAL --exit-code 1 $(DOCX_PROCESSOR_IMAGE)', $makefile);
        $this->assertStringContainsString('fs $(TRIVY_REPO_SCAN_SKIP_DIRS) --scanners secret,misconfig --severity MEDIUM,HIGH,CRITICAL --exit-code 1 /src', $makefile);
        $this->assertStringContainsString("--skip-dirs '/src/.codex-*'", $makefile);
        $this->assertStringContainsString('--skip-dirs /src/.tmp/podman-documents', $makefile);
        $this->assertStringNotContainsString('--skip-dirs /src/.tmp ', $makefile);
        $this->assertStringNotContainsString('trivy" config $(TRIVY_REPO_SCAN_SKIP_DIRS)', $makefile);
        $this->assertStringContainsString('--skip-dirs /src/vendor', $makefile);
        $this->assertStringContainsString('--skip-dirs /src/node_modules', $makefile);
        $this->assertStringContainsString('npm audit --audit-level=moderate', $makefile);
        $this->assertStringContainsString('npm audit --audit-level=moderate', $workflow);
        $this->assertStringContainsString('npm audit --audit-level=moderate', $nightly);
        $this->assertStringContainsString('TRIVY_IMAGE ?= $(shell cat docker/trivy-image.txt)', $makefile);
        $release = $this->readProjectFile('.github/workflows/release.yml');
        $this->assertStringContainsString('trivy_image="$(cat docker/trivy-image.txt)"', $release);
        $this->assertSame(4, substr_count($release, '"$trivy_image"'));
        $this->assertStringContainsString('FROM php:8.5.12-cli-trixie@sha256:', $dockerfile);
        $this->assertStringContainsString(
            'FROM php:8.5.12-cli-alpine3.24@sha256:eef5baa8671b37f2909d4b2f1849ea663df6ff4fe8936f102208ce54f1e32e01 AS image-parser',
            $dockerfile,
        );
        $this->assertSame(
            2,
            substr_count($pdfDockerfile, 'FROM php:8.5.12-cli-alpine3.24@sha256:eef5baa8671b37f2909d4b2f1849ea663df6ff4fe8936f102208ce54f1e32e01 AS '),
            'Both PDF builder and runtime stages must use the patched PHP base.',
        );
        $this->assertStringContainsString('FROM node:26-alpine@sha256:', $dockerfile);
        $this->assertStringContainsString(
            'FROM dunglas/frankenphp:1-php8.5-alpine@sha256:f4947926b4c5070176be7c72b03939e045f7ae9d249a3219cf9708bd5e6d0ff2 AS production',
            $dockerfile,
        );
        $this->assertStringContainsString('COPY --from=composer:2.9@sha256:', $dockerfile);
        $this->assertStringNotContainsString('apk upgrade --no-cache', $dockerfile);
        $this->assertStringContainsString('"libpq>=18.5-r0"', $dockerfile);
        $this->assertStringContainsString('"libecpg>=18.5-r0"', $dockerfile);
        $productionStagePosition = strpos($dockerfile, " AS production\n");
        $this->assertNotFalse($productionStagePosition);
        $productionStage = substr($dockerfile, $productionStagePosition);
        $this->assertStringContainsString('"brotli-libs>=1.2.1-r0"', $productionStage);
        $this->assertStringContainsString('"busybox>=1.37.0-r32"', $productionStage);
        $this->assertStringContainsString('"curl>=8.23.0-r0"', $productionStage);
        $this->assertStringContainsString('"libcurl>=8.23.0-r0"', $productionStage);
        $this->assertStringContainsString('"libxml2>=2.13.9-r5"', $productionStage);
        $this->assertStringContainsString('"libcrypto3>=3.5.10-r0"', $productionStage);
        $this->assertStringContainsString('"libssl3>=3.5.10-r0"', $productionStage);
        $this->assertStringContainsString('"openssl>=3.5.10-r0"', $productionStage);
        $this->assertStringContainsString('"sqlite-libs>=3.54.1-r0"', $productionStage);
        $this->assertStringContainsString('/var/www/html/docker/healthcheck-app.sh', $dockerfile);
        $this->assertStringContainsString('worker|scheduler', $healthcheck);
        $workerHealthcheckPosition = strpos($healthcheck, 'worker|scheduler');
        $phpProbePosition = strpos($healthcheck, 'php -v >/dev/null');
        $this->assertNotFalse($workerHealthcheckPosition);
        $this->assertNotFalse($phpProbePosition);
        $this->assertLessThan(
            $phpProbePosition,
            $workerHealthcheckPosition,
            'worker and scheduler healthchecks must exit before running PHP bootstrap probes.',
        );

        // The worker/scheduler branch must do a real storage write probe, not a bare
        // exit 0, and that probe must live above the PHP bootstrap line.
        $this->assertStringContainsString('ARTIFACT_STORAGE_ROOT', $healthcheck);
        $this->assertStringContainsString('.healthcheck-${role}', $healthcheck);
        $probePosition = strpos($healthcheck, '.healthcheck-${role}');
        $this->assertNotFalse($probePosition);
        $this->assertLessThan(
            $phpProbePosition,
            $probePosition,
            'worker and scheduler storage write probe must run before the PHP bootstrap probes.',
        );

        // Compose must actually attach that script as the worker and scheduler
        // healthcheck; without a healthcheck stanza the probe never runs.
        $compose = $this->readProjectFile('docker-compose.yml');
        $workerBlock = substr($this->afterNeedle($compose, "\n  worker:"), 0, (int) strpos($this->afterNeedle($compose, "\n  worker:"), "\n  scheduler:"));
        $schedulerBlock = substr($this->afterNeedle($compose, "\n  scheduler:"), 0, (int) strpos($this->afterNeedle($compose, "\n  scheduler:"), "\n  reverb:"));
        $this->assertStringContainsString('healthcheck:', $workerBlock);
        $this->assertStringContainsString('/var/www/html/docker/healthcheck-app.sh', $workerBlock);
        $this->assertStringContainsString('healthcheck:', $schedulerBlock);
        $this->assertStringContainsString('/var/www/html/docker/healthcheck-app.sh', $schedulerBlock);
    }

    public function test_pinned_alpine_runtime_stages_require_patched_musl_packages(): void
    {
        foreach (['Dockerfile' => 2, 'docx-processor/Dockerfile' => 1, 'pdf-processor-spike/Dockerfile' => 1] as $path => $stages) {
            $dockerfile = $this->readProjectFile($path);
            $this->assertSame(
                $stages,
                substr_count($dockerfile, '"musl>=1.2.6-r3"'),
                'Pinned Alpine runtime must require patched musl: ' . $path,
            );
            $this->assertSame(
                $stages,
                substr_count($dockerfile, '"musl-utils>=1.2.6-r3"'),
                'Pinned Alpine runtime must require patched musl-utils: ' . $path,
            );
        }
    }

    public function test_production_frankenphp_rebuild_pins_scanner_required_go_security_updates(): void
    {
        $dockerfile = $this->readProjectFile('Dockerfile');
        $prepare = $this->readProjectFile('docx-processor/frankenphp-security/prepare.sh');
        $this->assertStringContainsString('go mod edit -require=golang.org/x/net@v0.62.0', $prepare);
        $this->assertStringContainsString('go mod edit -require=golang.org/x/crypto@v0.59.0', $prepare);

        $this->assertStringContainsString(
            'COPY docx-processor/frankenphp-security /opt/artifactflow-frankenphp-security',
            $dockerfile,
        );
        $this->assertStringContainsString(
            'sh /opt/artifactflow-frankenphp-security/prepare.sh',
            $dockerfile,
        );
        $this->assertStringContainsString(
            'sh /opt/artifactflow-frankenphp-security/verify.sh /usr/local/bin/frankenphp',
            $dockerfile,
        );
        $this->assertStringContainsString(
            'FROM dunglas/frankenphp:builder-php8.5-alpine@sha256:3b672209c1201d4c980d4aa76b962171fdb063b47e0108c50d61331488d23d5f AS frankenphp-security-builder',
            $dockerfile,
        );
        $this->assertStringContainsString(
            'CustomVersion=FrankenPHP v1.13.2 PHP $PHP_VERSION Caddy',
            $dockerfile,
        );
        $this->assertStringContainsString(
            "go version | grep -E '^go version go1\\.27\\.4[[:space:]]'",
            $dockerfile,
        );
        $this->assertMatchesRegularExpression(
            '/FROM golang:1\\.27\\.4-alpine3\\.24@sha256:[a-f0-9]{64} AS go-toolchain/',
            $dockerfile,
        );
        $this->assertStringContainsString('COPY --from=go-toolchain /usr/local/go /opt/go', $dockerfile);
        $this->assertStringContainsString('GOROOT=/opt/go', $dockerfile);
        $this->assertStringContainsString('GOTOOLCHAIN=local', $dockerfile);
        $this->assertStringContainsString('PATH="/opt/go/bin:${PATH}"', $dockerfile);
        $this->assertStringContainsString(
            "grep -E '^/usr/local/bin/frankenphp: go1\\.27\\.4$'",
            $dockerfile,
        );
        $this->assertStringNotContainsString('go get ', $dockerfile);
        $this->assertStringContainsString(
            "grep -E 'golang\\.org/x/net[[:space:]]+v0\\.62\\.0'",
            $dockerfile,
        );
        $this->assertStringContainsString(
            "grep -E 'golang\\.org/x/crypto[[:space:]]+v0\\.59\\.0'",
            $dockerfile,
        );
        $this->assertStringContainsString(
            "grep -E 'google\\.golang\\.org/grpc[[:space:]]+v1\\.84\\.0'",
            $dockerfile,
        );
        $this->assertStringContainsString(
            "grep -E 'github\\.com/getkin/kin-openapi[[:space:]]+v0\\.151\\.0'",
            $dockerfile,
        );
    }

    public function test_release_waits_for_the_reusable_ci_gate_on_the_exact_tag_commit(): void
    {
        $ciWorkflow = $this->readProjectFile('.github/workflows/ci.yml');
        $releaseWorkflow = $this->readProjectFile('.github/workflows/release.yml');

        $this->assertStringContainsString("  workflow_call:\n", $ciWorkflow);
        $this->assertStringContainsString(
            "  quality:\n    permissions:\n      contents: read\n      pull-requests: read\n    uses: ./.github/workflows/ci.yml\n",
            $releaseWorkflow,
            'The reusable CI caller must allow every permission its nested jobs request.',
        );
        $this->assertStringContainsString("    needs: quality\n", $releaseWorkflow);
        $this->assertLessThan(
            strpos($releaseWorkflow, '      - name: Push image'),
            strpos($releaseWorkflow, '    needs: quality'),
            'The exact release SHA must pass CI before any image is pushed.',
        );
    }

    public function test_release_publishes_and_attests_the_dedicated_pdf_processor_image(): void
    {
        $releaseWorkflow = $this->readProjectFile('.github/workflows/release.yml');

        $this->assertStringContainsString('PDF_PROCESSOR_IMAGE: ghcr.io/gadsotek/artifactflow-pdf-processor', $releaseWorkflow);
        $this->assertStringContainsString('artifactflow-pdf-processor-service:production', $releaseWorkflow);
        $this->assertStringContainsString('sbom.pdf-processor.cdx.json', $releaseWorkflow);
        $this->assertStringContainsString('id: push-pdf-processor', $releaseWorkflow);
        $this->assertStringContainsString('steps.push-pdf-processor.outputs.digest_only', $releaseWorkflow);
        $this->assertStringContainsString('subject-name: ${{ env.PDF_PROCESSOR_IMAGE }}', $releaseWorkflow);
    }

    public function test_office_processor_images_are_tested_and_published_with_independent_attestations(): void
    {
        $makefile = $this->readProjectFile('Makefile');
        $releaseWorkflow = $this->readProjectFile('.github/workflows/release.yml');

        foreach ([
            'xlsx-processor-service-runtime-test:',
            'docx-processor-runtime-test:',
            'docx-pdf-chain-test:',
            '$(MAKE) xlsx-processor-service-runtime-test',
            '$(MAKE) docx-processor-runtime-test',
            '$(MAKE) docx-pdf-chain-test',
            'ArtifactFlow searchable Word preview',
            'inspect-docx-preview /proof/preview.pdf',
            '"truncated":false',
        ] as $requiredMakeContract) {
            $this->assertStringContainsString($requiredMakeContract, $makefile);
        }

        foreach ([
            'XLSX_PROCESSOR_IMAGE: ghcr.io/gadsotek/artifactflow-xlsx-processor',
            'DOCX_PROCESSOR_REGISTRY_IMAGE: ghcr.io/gadsotek/artifactflow-docx-processor',
            'artifactflow-xlsx-processor-service:production',
            'artifactflow-docx-processor:production',
            'id: push-xlsx-processor',
            'id: push-docx-processor',
            'sbom.xlsx-processor.cdx.json',
            'sbom.docx-processor.cdx.json',
            'steps.push-xlsx-processor.outputs.digest_only',
            'steps.push-docx-processor.outputs.digest_only',
            'subject-name: ${{ env.XLSX_PROCESSOR_IMAGE }}',
            'subject-name: ${{ env.DOCX_PROCESSOR_REGISTRY_IMAGE }}',
            'docker tag artifactflow-docx-processor:production "$DOCX_PROCESSOR_REGISTRY_IMAGE:$VERSION"',
        ] as $requiredReleaseContract) {
            $this->assertStringContainsString($requiredReleaseContract, $releaseWorkflow);
        }

        $this->assertStringNotContainsString(
            'DOCX_PROCESSOR_IMAGE',
            $releaseWorkflow,
            'The registry destination must not reuse or reference Make\'s local DOCX_PROCESSOR_IMAGE build variable.',
        );

        $latestStep = '      - name: Publish final-release latest tags';
        $releaseStep = '      - name: Create GitHub Release';

        $this->assertStringContainsString($latestStep, $releaseWorkflow);
        $this->assertGreaterThan(
            strpos($releaseWorkflow, $releaseStep),
            strpos($releaseWorkflow, $latestStep),
            'Mutable latest tags must move only after the immutable release and attestations exist.',
        );
        $this->assertStringContainsString(
            'docker buildx imagetools create --tag "$DOCX_PROCESSOR_REGISTRY_IMAGE:latest" "${{ steps.push-docx-processor.outputs.digest }}"',
            $releaseWorkflow,
        );

        $immutablePushSection = substr(
            $releaseWorkflow,
            (int) strpos($releaseWorkflow, '      - name: Push image'),
            (int) strpos($releaseWorkflow, '      - name: Generate SBOM (CycloneDX)')
                - (int) strpos($releaseWorkflow, '      - name: Push image'),
        );

        $this->assertStringNotContainsString(':latest', $immutablePushSection);
    }

    public function test_production_image_keeps_runtime_storage_out_of_the_build_context(): void
    {
        $dockerignore = $this->readProjectFile('.dockerignore');
        $dockerfile = $this->readProjectFile('Dockerfile');
        $filesystems = $this->readProjectFile('config/filesystems.php');
        $caddyfile = $this->readProjectFile('docker/Caddyfile');
        $makefile = $this->readProjectFile('Makefile');

        $this->assertStringContainsString('/storage/app/', $dockerignore);
        $this->assertStringNotContainsString('COPY storage ./storage', $dockerfile);
        $this->assertStringContainsString('COPY resources/js/artifact-preview-guard.js ./resources/js/artifact-preview-guard.js', $dockerfile);
        $this->assertStringContainsString('VOLUME ["/var/www/html/storage/app"]', $dockerfile);
        $this->assertStringContainsString('assert-prod-storage-empty:', $makefile);
        $this->assertStringContainsString('find /var/www/html/storage/app -type f -print -quit', $makefile);
        $this->assertStringContainsString('$(MAKE) assert-prod-storage-empty', $makefile);
        $this->assertStringContainsString("'serve' => false", $filesystems);
        $this->assertStringContainsString('@storage path /storage/* /storage', $caddyfile);
        $this->assertStringContainsString('respond 404', $caddyfile);
    }

    public function test_reverb_origin_handshake_probe_is_a_release_gate(): void
    {
        $makefile = $this->readProjectFile('Makefile');
        $compose = $this->readProjectFile('docker-compose.yml');
        $script = $this->readProjectFile('scripts/verify-reverb-origin-handshake.mjs');
        $operations = $this->readProjectFile('docs/operations/production.md');

        $this->assertStringContainsString('verify-reverb-origin:', $makefile);
        $this->assertStringContainsString('$(COMPOSE) build app', $makefile);
        $this->assertStringContainsString('node scripts/verify-reverb-origin-handshake.mjs', $makefile);
        $this->assertStringContainsString(
            'probe_container="artifactflow-reverb-origin-probe-$$(openssl rand -hex 6)"',
            $this->afterNeedle($makefile, 'verify-reverb-origin:'),
        );
        $this->assertStringContainsString(
            'cleanup() { docker rm -f "$$probe_container"',
            $this->afterNeedle($makefile, 'verify-reverb-origin:'),
        );
        $this->assertStringContainsString(
            '$(COMPOSE) --profile realtime run -d --service-ports --name "$$probe_container" --no-deps reverb',
            $this->afterNeedle($makefile, 'verify-reverb-origin:'),
        );
        $this->assertStringNotContainsString(
            '$(COMPOSE) --profile realtime up -d $(UP_BUILD) --force-recreate --no-deps reverb',
            $this->afterNeedle($makefile, 'verify-reverb-origin:'),
        );
        // The smoke target boots the worker in production mode, where the boot
        // gate rejects non-deliverable mail transports. The compose anchor
        // interpolates MAIL_MAILER from the developer's .env (log by default),
        // so the target must export a deliverable mailer itself or the worker
        // dies before the origin handshake is ever probed.
        $this->assertStringContainsString(
            'export MAIL_MAILER=smtp',
            $this->afterNeedle($makefile, 'verify-reverb-origin:'),
        );
        $this->assertStringContainsString(
            'export REVERB_CACHE_STORE=array',
            $this->afterNeedle($makefile, 'verify-reverb-origin:'),
        );
        $this->assertStringContainsString(
            'export CACHE_LIMITER=database_limiter',
            $this->afterNeedle($makefile, 'verify-reverb-origin:'),
        );
        $this->assertStringContainsString(
            'CACHE_STORE: ${REVERB_CACHE_STORE:-${CACHE_STORE:-file}}',
            $this->afterNeedle($compose, 'reverb:'),
        );
        $this->assertStringContainsString(
            'CACHE_LIMITER: ${CACHE_LIMITER:-}',
            $this->afterNeedle($compose, 'reverb:'),
        );
        $this->assertStringContainsString('$(MAKE) verify-reverb-origin', $makefile);
        $this->assertStringContainsString('healthcheck:', $this->afterNeedle($compose, 'reverb:'));
        $this->assertStringContainsString('new WebSocket(websocketUrl(), { headers: { Origin: origin } })', $script);
        $this->assertStringContainsString('attempt <= 60', $script);
        $this->assertStringContainsString("message.event !== 'pusher:connection_established'", $script);
        $this->assertStringContainsString('data.code !== 4009', $script);
        $this->assertStringNotContainsString('readFrame(', $script);
        $this->assertStringContainsString('make verify-reverb-origin', $operations);
        $this->assertStringContainsString('Pusher error `4009`', $operations);
        $this->assertStringNotContainsString('foreign origin must receive `403 Forbidden`', $operations);
    }

    public function test_normal_local_startup_includes_reverb_and_cleans_up_its_profile(): void
    {
        $makefile = $this->readProjectFile('Makefile');

        $this->assertStringContainsString(
            'COMPOSE_ALL ?= $(COMPOSE) --profile frontend --profile edge --profile adminer --profile mail --profile realtime --profile test',
            $makefile,
        );
        $this->assertStringContainsString(
            '$(COMPOSE) --profile realtime up -d $(UP_BUILD) app artifact-host artifact-gateway worker scheduler reverb',
            $makefile,
        );
        $this->assertStringContainsString(
            "$(MAKE) wait APP_SERVICE=reverb WAIT_COMPOSE_PROFILES='--profile realtime'",
            $makefile,
        );
    }

    public function test_type_coverage_plugin_is_locked_as_a_dev_dependency(): void
    {
        $composerJson = json_decode($this->readProjectFile('composer.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($composerJson);

        $requireDev = $composerJson['require-dev'] ?? null;
        if (!is_array($requireDev)) {
            $this->fail('composer.json must define require-dev dependencies.');
        }

        $this->assertSame('^4.0.6', $requireDev['pestphp/pest-plugin-type-coverage'] ?? null);

        $composerLock = $this->readProjectFile('composer.lock');
        $this->assertStringContainsString('"name": "pestphp/pest-plugin-type-coverage"', $composerLock);
    }

    public function test_type_coverage_guard_fails_when_the_json_report_is_below_the_floor(): void
    {
        $belowFloorReport = $this->writeTypeCoverageReport(98.8);
        $passingReport = $this->writeTypeCoverageReport(100.0);

        try {
            $failed = $this->runTypeCoverageGuard($belowFloorReport, 100);
            $this->assertSame(1, $failed['exitCode']);
            $this->assertStringContainsString('below required 100.0%', $failed['output']);

            $passed = $this->runTypeCoverageGuard($passingReport, 100);
            $this->assertSame(0, $passed['exitCode']);
            $this->assertStringContainsString('meets required 100.0%', $passed['output']);
        } finally {
            @unlink($belowFloorReport);
            @unlink($passingReport);
        }
    }

    private function readProjectFile(string $path): string
    {
        $contents = file_get_contents(base_path($path));
        $this->assertIsString($contents);

        return $contents;
    }

    private function afterNeedle(string $contents, string $needle): string
    {
        $offset = strpos($contents, $needle);
        $this->assertIsInt($offset, sprintf('Expected to find "%s".', $needle));

        return substr($contents, $offset);
    }

    private function writeTypeCoverageReport(float $total): string
    {
        $path = tempnam(sys_get_temp_dir(), 'type-coverage-');
        $this->assertIsString($path);

        file_put_contents($path, json_encode(['total' => $total], JSON_THROW_ON_ERROR));

        return $path;
    }

    /**
     * @return array{exitCode: int, output: string}
     */
    private function runTypeCoverageGuard(string $reportPath, int $minimum): array
    {
        $command = sprintf(
            '%s %s %s %s 2>&1',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(base_path('scripts/type-coverage-guard.php')),
            escapeshellarg($reportPath),
            escapeshellarg((string) $minimum),
        );

        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);

        return [
            'exitCode' => $exitCode,
            'output' => implode("\n", $output),
        ];
    }
}

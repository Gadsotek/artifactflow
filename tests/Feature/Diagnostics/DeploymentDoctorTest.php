<?php

declare(strict_types=1);

namespace Tests\Feature\Diagnostics;

use App\Application\Diagnostics\DeploymentDoctor;
use App\Application\Diagnostics\DoctorCheck;
use App\Application\Diagnostics\DoctorCheckStatus;
use App\Application\Diagnostics\ProcessorHealthProbe;
use App\Application\Diagnostics\ProcessorHealthProbeResult;
use App\Application\Diagnostics\ProcessorHealthTarget;
use App\Application\Identity\TurnstileConfiguration;
use App\Application\PageCatalog\ImageNormalizationConfiguration;
use App\Infrastructure\Security\ProductionSecurityConfiguration;
use Illuminate\Config\Repository;
use Illuminate\Support\Arr;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

final class DeploymentDoctorTest extends TestCase
{
    public function test_local_environment_passes_universal_checks_and_skips_production_hardening(): void
    {
        $report = (new DeploymentDoctor($this->config('local', [])))->run();

        $this->assertFalse($report->production);
        $this->assertTrue($report->passed());
        $this->assertSame(DoctorCheckStatus::Pass, $this->check($report->checks, 'origins_distinct')->status);
        $this->assertSame(DoctorCheckStatus::Pass, $this->check($report->checks, 'app_key')->status);
        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($report->checks, 'https_origins')->status);
        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($report->checks, 'secure_sessions')->status);
        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($report->checks, 'bootstrap_passwords')->status);
    }

    public function test_local_environment_still_fails_universal_invariants(): void
    {
        $report = (new DeploymentDoctor($this->config('local', [
            'app.artifact_url' => 'http://localhost:18080',
            'app.key' => 'base64:' . base64_encode('short'),
        ])))->run();

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'origins_distinct')->status);
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'app_key')->status);
    }

    public function test_production_environment_grades_hardening_checks_as_failures(): void
    {
        $report = (new DeploymentDoctor($this->config('production', [
            'app.url' => 'http://app.example.test',
            'session.secure' => false,
            'trustedproxy.raw' => '*',
            'app.bootstrap_admin_password' => 'left-in-place',
        ])))->run();

        $this->assertTrue($report->production);
        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'https_origins')->status);
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'secure_sessions')->status);
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'trusted_proxies')->status);
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'bootstrap_passwords')->status);
    }

    public function test_well_configured_production_passes_every_check(): void
    {
        $report = (new DeploymentDoctor($this->config('production', $this->hardenedProductionConfig())))->run();

        $this->assertTrue($report->passed(), $this->describeFailures($report->checks));
    }

    public function test_doctor_reports_optional_and_hardened_turnstile_configuration(): void
    {
        $disabledConfig = $this->config(
            'production',
            $this->hardenedProductionConfig(),
        );
        $disabled = (new DeploymentDoctor($disabledConfig))->run();
        $this->assertSame(
            DoctorCheckStatus::Skipped,
            $this->check($disabled->checks, 'turnstile')->status,
        );

        $enabledConfig = $this->config('production', array_merge(
            $this->hardenedProductionConfig(),
            [
                'turnstile.site_key' => 'production-site-key',
                'turnstile.secret_key' => 'production-secret-key',
                'turnstile.expected_hostname' => 'app.example.test',
                'turnstile.connect_timeout_seconds' => 2,
                'turnstile.timeout_seconds' => 5,
            ],
        ));
        $enabled = (new DeploymentDoctor($enabledConfig))->run();
        $this->assertSame(
            DoctorCheckStatus::Pass,
            $this->check($enabled->checks, 'turnstile')->status,
        );

        foreach ([
            ['turnstile.site_key' => 'production-site-key'],
            [
                'turnstile.site_key' => TurnstileConfiguration::TEST_SITE_KEY,
                'turnstile.secret_key' => TurnstileConfiguration::TEST_SECRET_KEY,
                'turnstile.expected_hostname' => 'app.example.test',
            ],
            [
                'turnstile.site_key' => 'production-site-key',
                'turnstile.secret_key' => 'production-secret-key',
                'turnstile.expected_hostname' => 'other.example.test',
            ],
        ] as $unsafe) {
            $unsafeConfig = $this->config('production', array_merge(
                $this->hardenedProductionConfig(),
                $unsafe,
            ));
            $report = (new DeploymentDoctor($unsafeConfig))->run();

            $this->assertSame(
                DoctorCheckStatus::Fail,
                $this->check($report->checks, 'turnstile')->status,
            );
        }
    }

    public function test_production_fails_when_the_image_parser_origin_or_secret_is_not_isolated(): void
    {
        foreach ([
            ['image_parser.url' => 'http://image-parser.internal:8080/path'],
            ['image_parser.shared_secret' => 'artifact-preview-test-signing-key'],
            ['image_parser.shared_secret' => 'base64:' . base64_encode('artifact-preview-test-signing-key')],
            ['image_parser.shared_secret' => 'base64:' . base64_encode(str_repeat('a', 32))],
            [
                'app.previous_keys' => ['base64:' . base64_encode(str_repeat('p', 32))],
                'image_parser.shared_secret' => 'base64:' . base64_encode(str_repeat('p', 32)),
            ],
        ] as $unsafe) {
            $report = (new DeploymentDoctor($this->config('production', array_merge(
                $this->hardenedProductionConfig(),
                $unsafe,
            ))))->run();

            $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'image_parser')->status);
        }
    }

    public function test_image_parser_transport_requires_https_or_a_unix_socket_in_production(): void
    {
        foreach ([
            ['http://image-parser.internal:8080', null, DoctorCheckStatus::Fail],
            ['http://image-parser.internal:8080', '/run/artifactflow/image-parser/parser.sock', DoctorCheckStatus::Pass],
            ['https://image-parser.internal', null, DoctorCheckStatus::Pass],
        ] as [$url, $socketPath, $status]) {
            $report = (new DeploymentDoctor($this->config('production', array_merge(
                $this->hardenedProductionConfig(),
                ['image_parser.url' => $url, 'image_parser.socket_path' => $socketPath],
            ))))->run();
            $this->assertSame($status, $this->check($report->checks, 'image_parser')->status);
        }
    }

    public function test_production_rejects_malformed_previous_application_keys_instead_of_discarding_them(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge(
            $this->hardenedProductionConfig(),
            ['app.previous_keys' => ['base64:not-valid%%%']],
        ))))->run();

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'app_key')->status);
        $this->assertStringContainsString(
            'APP_PREVIOUS_KEYS',
            $this->check($report->checks, 'app_key')->detail,
        );
    }

    public function test_production_rejects_the_published_signing_fixture_in_other_secret_roles(): void
    {
        foreach ([
            [['app.key' => 'artifact-preview-test-signing-key'], 'app_key'],
            [['app.previous_keys' => ['artifact-preview-test-signing-key']], 'app_key'],
            [[
                'broadcasting.default' => 'reverb',
                'broadcasting.connections.reverb.secret' => 'artifact-preview-test-signing-key',
                'app.reverb_url' => 'https://app.example.test',
                'reverb.apps.apps.0.allowed_origins' => ['app.example.test'],
                'reverb.apps.apps.0.rate_limiting.enabled' => true,
                'reverb.apps.apps.0.max_connections' => 1000,
            ], 'reverb'],
        ] as [$unsafe, $checkId]) {
            $report = (new DeploymentDoctor($this->config('production', array_merge(
                $this->hardenedProductionConfig(),
                $unsafe,
            ))))->run();

            $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, $checkId)->status);
        }
    }

    public function test_production_rejects_non_positive_image_parser_timeouts(): void
    {
        foreach ([
            ['image_parser.connect_timeout_seconds' => 0],
            ['image_parser.timeout_seconds' => 0],
        ] as $unsafe) {
            $report = (new DeploymentDoctor($this->config('production', array_merge(
                $this->hardenedProductionConfig(),
                $unsafe,
            ))))->run();

            $this->assertFalse($report->passed());
            $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'image_parser')->status);
        }
    }

    public function test_doctor_rejects_invalid_enabled_processor_socket_paths(): void
    {
        $imageReport = (new DeploymentDoctor($this->config('production', array_merge(
            $this->hardenedProductionConfig(),
            ['image_parser.socket_path' => 'relative/parser.sock'],
        ))))->run();
        $imageCheck = $this->check($imageReport->checks, 'image_parser');

        $this->assertSame(DoctorCheckStatus::Fail, $imageCheck->status);
        $this->assertStringContainsString('IMAGE_PARSER_SOCKET_PATH', $imageCheck->detail);

        $imageNulReport = (new DeploymentDoctor($this->config('production', array_merge(
            $this->hardenedProductionConfig(),
            ['image_parser.socket_path' => "/run/artifactflow/parser.sock\0"],
        ))))->run();
        $imageNulCheck = $this->check($imageNulReport->checks, 'image_parser');

        $this->assertSame(DoctorCheckStatus::Fail, $imageNulCheck->status);
        $this->assertStringContainsString('IMAGE_PARSER_SOCKET_PATH', $imageNulCheck->detail);

        $pdfReport = (new DeploymentDoctor($this->config('local', [
            'pdf_processor.enabled' => true,
            'pdf_processor.socket_path' => 'relative/processor.sock',
        ])))->run();
        $pdfCheck = $this->check($pdfReport->checks, 'pdf_release_gate');

        $this->assertSame(DoctorCheckStatus::Fail, $pdfCheck->status);
        $this->assertStringContainsString('PDF_PROCESSOR_SOCKET_PATH', $pdfCheck->detail);
    }

    public function test_production_fails_when_image_normalization_work_budgets_are_unsafe(): void
    {
        $minimumWorkBudget = ImageNormalizationConfiguration::maximumWorkUnitsForInputBytes(1_000_000);

        foreach ([
            ['image_parser.user_pixel_budget_per_minute' => 16 * 1024 * 1024 - 1],
            ['image_parser.user_pixel_budget_per_minute' => 64 * 1024 * 1024 + 1],
            ['image_parser.installation_pixel_budget_per_minute' => 64 * 1024 * 1024 - 1],
            ['image_parser.installation_pixel_budget_per_minute' => 256 * 1024 * 1024 + 1],
            ['image_parser.user_work_budget_per_minute' => $minimumWorkBudget - 1],
            ['image_parser.user_work_budget_per_minute' => 64 * 1024 * 1024 + 1],
            ['image_parser.installation_work_budget_per_minute' => $minimumWorkBudget - 1],
            ['image_parser.installation_work_budget_per_minute' => 256 * 1024 * 1024 + 1],
        ] as $unsafe) {
            $report = (new DeploymentDoctor($this->config('production', array_merge(
                $this->hardenedProductionConfig(),
                $unsafe,
            ))))->run();

            $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'image_parser')->status);
        }
    }

    public function test_non_app_runtime_roles_skip_image_parser_configuration(): void
    {
        foreach (['artifact-host', 'worker', 'scheduler'] as $runtimeRole) {
            $report = (new DeploymentDoctor($this->config('production', array_merge(
                $this->hardenedProductionConfig(),
                [
                    'app.runtime_role' => $runtimeRole,
                    'cache.limiter' => $runtimeRole === 'artifact-host'
                        ? 'database_artifact_limiter'
                        : 'database_limiter',
                    'image_parser.url' => '',
                    'image_parser.shared_secret' => '',
                    'pdf_processor.url' => '',
                    'pdf_processor.socket_path' => null,
                    'pdf_processor.shared_secret' => '',
                ],
            ))))->run();

            $this->assertSame(
                DoctorCheckStatus::Skipped,
                $this->check($report->checks, 'image_parser')->status,
                $runtimeRole,
            );
            $this->assertTrue($report->passed(), $this->describeFailures($report->checks));
        }
    }

    public function test_app_runtime_can_disable_image_artifacts_without_parser_credentials(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge(
            $this->hardenedProductionConfig(),
            [
                'image_parser.enabled' => false,
                'image_parser.url' => '',
                'image_parser.shared_secret' => '',
            ],
        ))))->run();

        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($report->checks, 'image_parser')->status);
        $this->assertTrue($report->passed(), $this->describeFailures($report->checks));
    }

    public function test_non_app_runtime_roles_fail_when_the_parser_secret_is_present(): void
    {
        foreach (['artifact-host', 'worker', 'scheduler'] as $runtimeRole) {
            $report = (new DeploymentDoctor($this->config('production', array_merge(
                $this->hardenedProductionConfig(),
                ['app.runtime_role' => $runtimeRole],
            ))))->run();

            $this->assertSame(
                DoctorCheckStatus::Fail,
                $this->check($report->checks, 'image_parser')->status,
                $runtimeRole,
            );
        }
    }

    public function test_production_fails_when_artifact_storage_is_inside_the_public_web_root(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'filesystems.disks.artifacts.root' => public_path('artifacts'),
        ]))))->run();

        $check = $this->check($report->checks, 'artifact_storage');

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('outside the public web root', $check->detail);
    }

    public function test_production_fails_when_the_cache_store_cannot_share_rate_limits(): void
    {
        foreach (['array', 'null', 'file'] as $store) {
            $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
                'cache.default' => $store,
                'cache.limiter' => null,
                'cache.app_limiter' => null,
            ]))))->run();

            $check = $this->check($report->checks, 'cache_store');

            $this->assertFalse($report->passed());
            $this->assertSame(DoctorCheckStatus::Fail, $check->status);
            $this->assertStringContainsString('unsupported for production security counters', $check->detail);
            $this->assertStringContainsString('CACHE_LIMITER=database_limiter', $check->detail);
            $this->assertStringContainsString('ARTIFACT_CACHE_LIMITER=database_artifact_limiter', $check->detail);
        }
    }

    public function test_local_skips_the_cache_store_check(): void
    {
        $report = (new DeploymentDoctor($this->config('local', ['cache.default' => 'array'])))->run();

        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($report->checks, 'cache_store')->status);
    }

    public function test_production_fails_when_the_limiter_store_alias_is_backed_by_the_array_driver(): void
    {
        // cache.limiter selects the store, and its driver is what matters: a custom
        // alias backed by array defeats throttling even though its name looks bespoke.
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'cache.stores.throttle.driver' => 'array',
            'cache.limiter' => 'throttle',
        ]))))->run();

        $check = $this->check($report->checks, 'cache_store');

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('unsupported for production security counters', $check->detail);
        $this->assertStringContainsString('CACHE_LIMITER=database_limiter', $check->detail);
        $this->assertStringContainsString('ARTIFACT_CACHE_LIMITER=database_artifact_limiter', $check->detail);
    }

    public function test_production_fails_when_artifact_and_application_limiters_share_a_database_table(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'cache.limiter' => 'database_limiter',
            'cache.app_limiter' => 'database_limiter',
            'cache.artifact_limiter' => 'database_artifact_limiter',
            'cache.stores.database_limiter' => [
                'driver' => 'database',
                'connection' => 'application_connection',
                'table' => 'rate_limit_cache',
            ],
            'cache.stores.database_artifact_limiter' => [
                'driver' => 'database',
                'connection' => 'artifact_connection',
                'table' => 'rate_limit_cache',
            ],
        ]))))->run();

        $check = $this->check($report->checks, 'cache_store');

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('isolated from application security counters', $check->detail);
    }

    public function test_production_fails_closed_for_unproven_artifact_limiter_aliases(): void
    {
        foreach (['redis', 'memcached', 'dynamodb'] as $driver) {
            $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
                'cache.limiter' => 'application_limiter',
                'cache.app_limiter' => 'application_limiter',
                'cache.artifact_limiter' => 'artifact_limiter',
                'cache.stores.application_limiter' => [
                    'driver' => $driver,
                    'connection' => 'shared',
                    'prefix' => 'shared:',
                    'table' => 'shared_rate_limits',
                ],
                'cache.stores.artifact_limiter' => [
                    'driver' => $driver,
                    'connection' => 'shared',
                    'prefix' => 'shared:',
                    'table' => 'shared_rate_limits',
                ],
            ]))))->run();

            $check = $this->check($report->checks, 'cache_store');

            $this->assertFalse($report->passed(), $driver);
            $this->assertSame(DoctorCheckStatus::Fail, $check->status, $driver);
            $this->assertStringContainsString('isolated from application security counters', $check->detail);
        }
    }

    public function test_production_warns_but_still_passes_when_trusting_the_immediate_peer(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'trustedproxy.raw' => 'REMOTE_ADDR',
        ]))))->run();

        // REMOTE_ADDR is valid (not a wildcard), so the doctor passes overall, but it
        // warns because the safety of trusting the immediate peer hinges on the app
        // port being reachable only through the edge proxy.
        $this->assertTrue($report->passed(), $this->describeFailures($report->checks));
        $this->assertSame(DoctorCheckStatus::Warn, $this->check($report->checks, 'trusted_proxies')->status);
    }

    public function test_production_fails_on_a_non_ascii_session_domain_a_browser_would_canonicalise(): void
    {
        // Mirror the boot gate: a raw-unicode SESSION_DOMAIN is IDNA-canonicalised by browsers
        // to a punycode host that can cover the artifact origin, so grading it byte-wise hands
        // a false pass. Routing it through the single origin parser (which rejects non-ASCII)
        // fails the check, so the doctor cannot bless a config the next production boot rejects.
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'session.domain' => 'münchen.de',
        ]))))->run();

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'session_domain')->status);
    }

    public function test_production_grades_the_boot_gate_invariants_the_doctor_previously_missed(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'app.debug' => true,
            'auth.dummy_password_hash' => '',
            'session.domain' => 'example.test',
            'app.artifact_url' => 'https://artifacts.example.test',
            'app.bootstrap_admin_command' => '',
        ]))))->run();

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'debug_disabled')->status);
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'dummy_password_hash')->status);
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'session_domain')->status);
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'bootstrap_command')->status);
    }

    public function test_local_fails_when_app_and_artifact_share_a_host_across_ports(): void
    {
        // The shipped local defaults keep the hosts apart (localhost vs 127.0.0.1)
        // because cookies ignore the port: on a shared host the app session cookie
        // rides along on every artifact request, in every environment. The doctor
        // must never bless a configuration that breaks that invariant, so a shared
        // host is a failure locally too, not a warning.
        $report = (new DeploymentDoctor($this->config('local', [
            'app.artifact_url' => 'http://localhost:18081',
        ])))->run();

        $this->assertFalse($report->passed());
        $check = $this->check($report->checks, 'origins_distinct');
        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('cookies ignore the port', $check->detail);
    }

    public function test_production_fails_when_app_and_artifact_share_a_host_across_distinct_origins(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            // Same host, different port: the origins are distinct, but cookies
            // ignore the port, so the app session cookie would still reach the
            // artifact origin. The preflight must catch this like the boot gate.
            'app.artifact_url' => 'https://app.example.test:8443',
        ]))))->run();

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'origins_distinct')->status);
    }

    public function test_production_fails_on_a_non_canonical_ipv4_alias_origin(): void
    {
        // The doctor must reject IPv4 shorthand/integer/hex/octal spellings the same
        // way the boot gate does: a browser canonicalizes them to a dotted-quad, so
        // grading them green would let one origin alias the other's address unseen.
        foreach (['https://127.1', 'https://2130706433', 'https://0x7f.0.0.1', 'https://0177.0.0.1'] as $aliasUrl) {
            $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
                'app.artifact_url' => $aliasUrl,
            ]))))->run();

            $this->assertFalse($report->passed(), sprintf('IPv4 alias [%s] must fail the doctor.', $aliasUrl));
            $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'origins_distinct')->status);
        }
    }

    public function test_production_fails_on_an_impure_origin_carrying_userinfo_path_query_or_fragment(): void
    {
        // A production origin must be a bare origin. parse_url() silently drops a userinfo,
        // path, query, fragment, backslash, or percent-escape and keeps only scheme://host:port,
        // but a browser resolves several of them elsewhere. Grade the same invariant the boot
        // gate enforces so the doctor cannot bless a config the next production boot would refuse.
        foreach ([
            'https://evil@artifacts.example.test',
            'https://artifacts.example.test/pages',
            'https://artifacts.example.test?next=/x',
            'https://artifacts.example.test#frag',
            'https://artifacts.example.test\\@evil.example',
            'https://%61rtifacts.example.test',
        ] as $impureUrl) {
            $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
                'app.artifact_url' => $impureUrl,
            ]))))->run();

            $this->assertFalse($report->passed(), sprintf('Impure origin [%s] must fail the doctor.', $impureUrl));
            $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'origins_pure')->status);
        }
    }

    public function test_local_skips_the_production_origin_purity_check(): void
    {
        // Origin purity is enforced only for production origins; locally the check is
        // skipped so a dev APP_URL carrying a path does not fail the diagnostic.
        $report = (new DeploymentDoctor($this->config('local', [])))->run();

        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($report->checks, 'origins_pure')->status);
    }

    public function test_production_fails_when_ipv6_origins_spell_the_same_address_two_ways(): void
    {
        // Compressed vs fully expanded IPv6 denote one browser origin. The normalizer
        // collapses both to the canonical form so the doctor grades them as the same
        // origin and fails, mirroring the boot gate rather than passing on an alias.
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'app.url' => 'https://[::1]',
            'app.artifact_frame_ancestors' => 'https://[::1]',
            'app.artifact_url' => 'https://[0:0:0:0:0:0:0:1]',
        ]))))->run();

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'origins_distinct')->status);
    }

    public function test_production_grades_database_driver_and_password(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'database.default' => 'sqlite',
            'database.connections.pgsql.password' => 'replace-with-a-strong-password',
        ]))))->run();

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'database_driver')->status);
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'database_password')->status);
    }

    public function test_production_fails_when_database_password_is_a_repository_published_default(): void
    {
        // The boot gate (ProductionSecurityConfiguration::ensureDatabasePassword) rejects
        // the compose/example defaults even though they are non-placeholder 32+ byte
        // strings; the doctor must fail them too, or it grades green on a config the
        // production boot then aborts on -- the exact drift SecurityInvariants forbids.
        foreach (['postgres', 'app_local_password', 'postgres_test_password', 'reverb-origin-smoke-secret'] as $published) {
            $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
                'database.connections.pgsql.password' => $published,
            ]))))->run();

            $this->assertFalse(
                $report->passed(),
                sprintf('Published development password [%s] must fail the doctor.', $published),
            );
            $this->assertSame(
                DoctorCheckStatus::Fail,
                $this->check($report->checks, 'database_password')->status,
                sprintf('Published development password [%s] must fail the database_password check.', $published),
            );
        }
    }

    public function test_local_warns_on_non_postgres_driver_without_failing(): void
    {
        $report = (new DeploymentDoctor($this->config('local', [
            'database.default' => 'sqlite',
        ])))->run();

        $this->assertSame(DoctorCheckStatus::Warn, $this->check($report->checks, 'database_driver')->status);
        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($report->checks, 'database_password')->status);
    }

    public function test_production_dummy_hash_cost_must_match_configured_bcrypt_rounds(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'hashing.bcrypt.rounds' => 13,
        ]))))->run();

        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'dummy_password_hash')->status);
    }

    public function test_production_fails_when_bcrypt_rounds_is_present_but_not_an_integer(): void
    {
        // The boot gate (configuredBcryptRounds) aborts when BCRYPT_ROUNDS is present
        // but not an integer. The doctor must fail too rather than silently fall back
        // to the default of 12 and then grade the dummy-hash cost (also 12) as a match
        // -- passing a config the production boot never gets past. Non-integer here,
        // not merely a different integer, is the drift SecurityInvariants forbids.
        foreach (['twelve', '12.5', '', '0x0c'] as $rounds) {
            $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
                'hashing.bcrypt.rounds' => $rounds,
            ]))))->run();

            $this->assertFalse($report->passed(), sprintf('Non-integer bcrypt rounds [%s] must fail the doctor.', $rounds));
            $this->assertSame(
                DoctorCheckStatus::Fail,
                $this->check($report->checks, 'dummy_password_hash')->status,
                sprintf('Non-integer bcrypt rounds [%s] must fail the dummy_password_hash check.', $rounds),
            );
        }
    }

    public function test_production_rejects_even_an_app_only_cookie_domain(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'session.domain' => 'app.example.test',
        ]))))->run();

        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'session_domain')->status);
        $this->assertStringContainsString('__Host-', $this->check($report->checks, 'session_domain')->detail);
    }

    public function test_production_doctor_requires_a_host_prefix_and_root_cookie_path(): void
    {
        foreach ([
            ['session.cookie' => 'artifactflow_session'],
            ['session.cookie' => '__host-artifactflow_session'],
            ['session.path' => '/login'],
        ] as $override) {
            $report = (new DeploymentDoctor($this->config('production', array_merge(
                $this->hardenedProductionConfig(),
                $override,
            ))))->run();

            $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'secure_sessions')->status);
            $this->assertStringContainsString('__Host-', $this->check($report->checks, 'secure_sessions')->detail);
        }
    }

    public function test_production_reverb_misconfiguration_fails_and_non_reverb_is_skipped(): void
    {
        $misconfigured = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.secret' => 'change-me-please',
            'app.reverb_url' => 'https://elsewhere.example.test',
            'reverb.apps.apps.0.allowed_origins' => ['*'],
            'reverb.apps.apps.0.rate_limiting.enabled' => false,
            'reverb.apps.apps.0.max_connections' => null,
        ]))))->run();

        $this->assertSame(DoctorCheckStatus::Fail, $this->check($misconfigured->checks, 'reverb')->status);

        $withoutReverb = (new DeploymentDoctor($this->config('production', $this->hardenedProductionConfig())))->run();

        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($withoutReverb->checks, 'reverb')->status);

        $hardenedReverb = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.secret' => 'base64:' . base64_encode(str_repeat('r', 32)),
            'app.reverb_url' => 'https://app.example.test',
            'reverb.apps.apps.0.allowed_origins' => ['app.example.test'],
            'reverb.apps.apps.0.rate_limiting.enabled' => true,
            'reverb.apps.apps.0.max_connections' => 1000,
        ]))))->run();

        $this->assertSame(DoctorCheckStatus::Pass, $this->check($hardenedReverb->checks, 'reverb')->status);
        $this->assertTrue($hardenedReverb->passed(), $this->describeFailures($hardenedReverb->checks));
    }

    public function test_production_reverb_secret_must_be_dedicated_from_application_signing_keys(): void
    {
        foreach ([
            'base64:' . base64_encode(str_repeat('a', 32)),
            'base64:' . base64_encode(str_repeat('b', 32)),
        ] as $reusedSecret) {
            $configuration = $this->hardenedProductionConfig();
            $configuration = array_merge($configuration, [
                'broadcasting.default' => 'reverb',
                'broadcasting.connections.reverb.secret' => $reusedSecret,
                'app.reverb_url' => 'https://app.example.test',
                'reverb.apps.apps.0.allowed_origins' => ['app.example.test'],
                'reverb.apps.apps.0.rate_limiting.enabled' => true,
                'reverb.apps.apps.0.max_connections' => 1000,
            ]);
            $report = (new DeploymentDoctor($this->config('production', $configuration)))->run();

            $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'reverb')->status);
        }
    }

    public function test_production_fails_when_the_signing_key_is_a_repository_published_fixture(): void
    {
        // The boot gate (ensureDedicatedSigningKey) rejects the published e2e signing
        // key even though it is a valid 32-byte non-placeholder string that isStrong()
        // blesses. The doctor must fail it too, or it grades green on a signing key the
        // production boot then aborts on -- the exact drift SecurityInvariants forbids.
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'app.artifact_url_signing_key' => 'artifact-preview-test-signing-key',
        ]))))->run();

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'signing_key')->status);
    }

    public function test_production_fails_when_a_configured_reverb_origin_scheme_mismatches_the_app_origin(): void
    {
        // A configured_allowed_origins entry that carries a scheme must match the app
        // origin in full (scheme and port), not just the host. An http:// entry against
        // an https app origin shares the host but is a different browser origin; the
        // boot gate rejects it, so the doctor must fail rather than pass on the host.
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.secret' => 'base64:' . base64_encode(str_repeat('r', 32)),
            'app.reverb_url' => 'https://app.example.test',
            'reverb.apps.apps.0.allowed_origins' => ['app.example.test'],
            'reverb.apps.apps.0.configured_allowed_origins' => ['http://app.example.test'],
            'reverb.apps.apps.0.rate_limiting.enabled' => true,
            'reverb.apps.apps.0.max_connections' => 1000,
        ]))))->run();

        $this->assertFalse($report->passed());
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'reverb')->status);
    }

    public function test_doctor_rejects_an_oversized_read_ceiling_even_with_a_small_html_limit(): void
    {
        $config = $this->config('production', array_merge($this->hardenedProductionConfig(), [
            'pages.artifact_max_bytes' => 67108865,
        ]));
        $check = $this->check((new DeploymentDoctor($config))->run()->checks, 'artifact_limits');
        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('ARTIFACT_MAX_BYTES', $check->detail);
    }

    public function test_doctor_checks_the_configured_html_limit_against_both_edge_limits(): void
    {
        $config = $this->config('production', array_merge($this->hardenedProductionConfig(), [
            'pages.max_html_bytes' => 6 * 1024 * 1024,
            'pages.artifact_max_bytes' => 10 * 1024 * 1024,
        ]));
        $doctor = new DeploymentDoctor($config);

        $check = $this->check($doctor->run()->checks, 'artifact_limits');
        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('ARTIFACT_DRAFT_PREVIEW_MAX_BODY', $check->detail);

        $config->set('pages.draft_preview_max_body', '7MB');
        $this->assertSame(DoctorCheckStatus::Pass, $this->check($doctor->run()->checks, 'artifact_limits')->status);

        $config->set('pages.caddy_max_body', '6MiB');
        $check = $this->check($doctor->run()->checks, 'artifact_limits');
        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('CADDY_MAX_BODY', $check->detail);

        $config->set('pages.max_html_bytes', '6MiB');
        $check = $this->check($doctor->run()->checks, 'artifact_limits');
        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('PAGE_HTML_MAX_BYTES', $check->detail);
    }

    public function test_doctor_checks_shared_limits_independently_of_the_html_limit(): void
    {
        $mib = 1024 * 1024;
        $config = $this->config('production', array_merge($this->hardenedProductionConfig(), [
            'pages.max_html_bytes' => $mib,
            'pages.max_markdown_bytes' => 5 * $mib,
            'pages.max_image_bytes' => 5 * $mib,
            'pages.artifact_max_bytes' => 10 * $mib,
            'pages.caddy_max_body' => '2MiB',
            'pages.draft_preview_max_body' => '2MiB',
        ]));
        $doctor = new DeploymentDoctor($config);
        $check = $this->check($doctor->run()->checks, 'artifact_limits');
        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('CADDY_MAX_BODY', $check->detail);
        $config->set('pages.caddy_max_body', '7MiB');
        $this->assertSame(DoctorCheckStatus::Pass, $this->check($doctor->run()->checks, 'artifact_limits')->status);

        foreach (['pdf_processor.enabled', 'xlsx_processor.enabled', 'docx_processor.enabled'] as $setting) {
            $config->set($setting, true);
            $this->assertSame(DoctorCheckStatus::Fail, $this->check($doctor->run()->checks, 'artifact_limits')->status);
            $config->set('pages.caddy_max_body', '14MiB');
            $this->assertSame(DoctorCheckStatus::Pass, $this->check($doctor->run()->checks, 'artifact_limits')->status);
            $config->set($setting, false);
            $config->set('pages.caddy_max_body', '7MiB');
        }
    }

    public function test_doctor_fails_when_image_writes_exceed_the_production_http_request_envelope(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'pages.max_image_bytes' => 5 * 1024 * 1024 + 1,
        ]))))->run();

        $check = $this->check($report->checks, 'artifact_limits');
        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('Image write limit', $check->detail);
    }

    public function test_doctor_fails_when_artifact_reads_cannot_serve_markdown_writes(): void
    {
        $report = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'pages.max_markdown_bytes' => 2048,
            'pages.max_html_bytes' => 32,
            'pages.artifact_max_bytes' => 1024,
        ]))))->run();

        $check = $this->check($report->checks, 'artifact_limits');
        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('every content write limit', $check->detail);
    }

    /**
     * Keep the doctor's punch list in correspondence with the invariants
     * ProductionSecurityConfiguration::ensureSafe() enforces at boot. Checked in
     * both directions: every listed id must be reported by the doctor, and every
     * ensure* invariant on the boot gate must be accounted for below (reflection),
     * so a new boot-gate invariant fails this test until a matching doctor check is
     * added. The doctor must never silently under-report.
     */
    public function test_doctor_covers_every_boot_gate_invariant(): void
    {
        $report = (new DeploymentDoctor($this->config('local', [])))->run();
        $ids = array_map(static fn (DoctorCheck $check): string => $check->id, $report->checks);

        $expected = [
            'runtime_role',        // ensureRuntimeRole
            'origins_distinct',    // distinct app/artifact origins
            'origins_pure',        // production origins must be bare origins
            'app_key',             // ensureApplicationKey
            'signing_key',         // ensureDedicatedSigningKey
            'image_parser',        // ensureImageParserConfiguration
            'image_parser',        // ensureImageNormalizationBudgets
            'pdf_release_gate',     // ensurePdfProcessorConfiguration
            'frame_ancestors',     // ensureArtifactFrameAncestors
            'artifact_limits',     // ensureArtifactReadLimitCanServeHtmlWrites
            'https_origins',       // productionOrigin HTTPS requirement
            'database_driver',     // ensureDatabaseDriver
            'database_tls',        // ensureDatabaseTls
            'database_password',   // ensureDatabasePassword
            'mail_transport',      // ensureMailTransportDoesNotLogSecrets
            'invitation_queue',    // ensureTransactionalInvitationQueue
            'secure_sessions',     // ensureSecureSessions
            'trusted_proxies',     // ensureTrustedProxies
            'artifact_storage',    // artifacts disk private
            'cache_store',         // ensureSharedRateLimiterCacheStore
            'bootstrap_passwords', // no persistent bootstrap passwords
            'debug_disabled',      // ensureDebugDisabled
            'dummy_password_hash', // ensureDummyPasswordHashCost
            'session_domain',      // ensureSessionDomainDoesNotCoverArtifactHost
            'turnstile',           // ensureTurnstileConfiguration
            'reverb',              // ensureReverbConfiguration
            'bootstrap_command',   // bootstrap admin path required
        ];

        foreach ($expected as $id) {
            $this->assertContains($id, $ids, sprintf('Doctor no longer reports the [%s] check.', $id));
        }

        // Reverse direction: pin the boot gate's private ensure* invariant methods
        // so adding a new one fails here. The id list above is hand-maintained, so a
        // one-way subset check would let a new boot-gate invariant ship with no
        // doctor check. (The public ensureSafe() orchestrator is excluded by the
        // IS_PRIVATE filter.)
        $ensureMethods = array_values(array_filter(
            array_map(
                static fn (ReflectionMethod $method): string => $method->getName(),
                (new ReflectionClass(ProductionSecurityConfiguration::class))->getMethods(ReflectionMethod::IS_PRIVATE),
            ),
            static fn (string $name): bool => str_starts_with($name, 'ensure'),
        ));
        sort($ensureMethods);

        $this->assertSame(
            [
                'ensureApplicationKey',
                'ensureArtifactFrameAncestors',
                'ensureArtifactReadLimitCanServeHtmlWrites',
                'ensureDatabaseDriver',
                'ensureDatabasePassword',
                'ensureDatabaseTls',
                'ensureDebugDisabled',
                'ensureDedicatedSigningKey',
                'ensureDocxProcessorConfiguration',
                'ensureDummyPasswordHashCost',
                'ensureImageNormalizationBudgets',
                'ensureImageParserConfiguration',
                'ensureMailTransportIsDeliverable',
                'ensurePdfProcessorConfiguration',
                'ensureReverbConfiguration',
                'ensureReverbMaxConnectionsBounded',
                'ensureRuntimeRole',
                'ensureSecureSessions',
                'ensureSessionDomainDoesNotCoverArtifactHost',
                'ensureSharedRateLimiterCacheStore',
                'ensureTransactionalInvitationQueue',
                'ensureTrustedProxies',
                'ensureTurnstileConfiguration',
                'ensureXlsxProcessorConfiguration',
            ],
            $ensureMethods,
            'ProductionSecurityConfiguration gained or lost an ensure* invariant. Add or remove the matching DeploymentDoctor check and update both lists so doctor/boot-gate parity stays enforced.',
        );
    }

    public function test_pdf_release_gate_reports_default_off_and_valid_enabled_production_states(): void
    {
        $local = (new DeploymentDoctor($this->config('local', [
            'pdf_processor.enabled' => true,
        ])))->run();
        $this->assertSame(
            DoctorCheckStatus::Skipped,
            $this->check($local->checks, 'pdf_release_gate')->status,
        );

        $productionEnabled = (new DeploymentDoctor(
            $this->config('production', [
                'pdf_processor.enabled' => true,
                'pdf_processor.url' => 'https://pdf-processor.internal:8443',
                'pdf_processor.socket_path' => null,
                'pdf_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('q', 32)),
                'pdf_processor.connect_timeout_seconds' => 2,
                'pdf_processor.timeout_seconds' => 15,
            ]),
            processorHealthProbe: $this->healthyProcessorHealthProbe(),
        ))->run();
        $this->assertSame(
            DoctorCheckStatus::Pass,
            $this->check($productionEnabled->checks, 'pdf_release_gate')->status,
        );

        $productionPlaintextNetwork = (new DeploymentDoctor($this->config('production', [
            'pdf_processor.enabled' => true,
            'pdf_processor.url' => 'http://pdf-processor.internal:8080',
            'pdf_processor.socket_path' => null,
            'pdf_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('q', 32)),
            'pdf_processor.connect_timeout_seconds' => 2,
            'pdf_processor.timeout_seconds' => 15,
        ])))->run();
        $plaintextCheck = $this->check($productionPlaintextNetwork->checks, 'pdf_release_gate');
        $this->assertSame(DoctorCheckStatus::Fail, $plaintextCheck->status);
        $this->assertStringContainsString('HTTPS', $plaintextCheck->detail);

        $productionUnixSocket = (new DeploymentDoctor(
            $this->config('production', [
                'pdf_processor.enabled' => true,
                'pdf_processor.url' => 'http://localhost',
                'pdf_processor.socket_path' => '/run/artifactflow/pdf-processor/processor.sock',
                'pdf_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('q', 32)),
                'pdf_processor.connect_timeout_seconds' => 2,
                'pdf_processor.timeout_seconds' => 15,
            ]),
            processorHealthProbe: $this->healthyProcessorHealthProbe(),
        ))->run();
        $this->assertSame(
            DoctorCheckStatus::Pass,
            $this->check($productionUnixSocket->checks, 'pdf_release_gate')->status,
        );

        $productionReusedParserSecret = (new DeploymentDoctor($this->config('production', [
            'image_parser.shared_secret' => 'base64:' . base64_encode(str_repeat('q', 32)),
            'pdf_processor.enabled' => true,
            'pdf_processor.url' => 'https://pdf-processor.internal:8443',
            'pdf_processor.socket_path' => null,
            'pdf_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('q', 32)),
            'pdf_processor.connect_timeout_seconds' => 2,
            'pdf_processor.timeout_seconds' => 15,
        ])))->run();
        $this->assertSame(
            DoctorCheckStatus::Fail,
            $this->check($productionReusedParserSecret->checks, 'pdf_release_gate')->status,
        );

        $productionDisabled = (new DeploymentDoctor($this->config('production', [
            'pdf_processor.enabled' => false,
        ])))->run();
        $this->assertSame(
            DoctorCheckStatus::Pass,
            $this->check($productionDisabled->checks, 'pdf_release_gate')->status,
        );

        $productionCredentialLeak = (new DeploymentDoctor($this->config('production', [
            'app.runtime_role' => 'worker',
            'pdf_processor.enabled' => false,
            'pdf_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('q', 32)),
        ])))->run();
        $this->assertSame(
            DoctorCheckStatus::Fail,
            $this->check($productionCredentialLeak->checks, 'pdf_release_gate')->status,
        );

        $productionWorkerEnabled = (new DeploymentDoctor($this->config('production', [
            'app.runtime_role' => 'worker',
            'pdf_processor.enabled' => true,
        ])))->run();
        $this->assertSame(
            DoctorCheckStatus::Fail,
            $this->check($productionWorkerEnabled->checks, 'pdf_release_gate')->status,
        );
    }

    public function test_pdf_release_gate_rejects_connection_configuration_on_every_non_app_runtime_role(): void
    {
        foreach (['artifact-host', 'worker', 'scheduler'] as $runtimeRole) {
            foreach ([
                ['pdf_processor.url' => 'https://pdf-processor.internal:8443'],
                ['pdf_processor.socket_path' => '/run/artifactflow/pdf-processor/processor.sock'],
                ['pdf_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('q', 32))],
            ] as $connectionConfiguration) {
                $report = (new DeploymentDoctor($this->config('production', [
                    'app.runtime_role' => $runtimeRole,
                    'pdf_processor.enabled' => false,
                    'pdf_processor.url' => '',
                    'pdf_processor.socket_path' => null,
                    'pdf_processor.shared_secret' => '',
                    ...$connectionConfiguration,
                ])))->run();
                $check = $this->check($report->checks, 'pdf_release_gate');

                $this->assertSame(DoctorCheckStatus::Fail, $check->status, $runtimeRole);
                $this->assertStringContainsString(
                    'PDF_PROCESSOR_URL, PDF_PROCESSOR_SOCKET_PATH, and PDF_PROCESSOR_SHARED_SECRET',
                    $check->detail,
                );
            }
        }
    }

    public function test_pdf_release_gate_fails_when_the_authenticated_live_probe_fails(): void
    {
        $report = (new DeploymentDoctor(
            $this->config('production', [
                'pdf_processor.enabled' => true,
                'pdf_processor.url' => 'https://pdf-processor.internal:8443',
                'pdf_processor.socket_path' => null,
                'pdf_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('q', 32)),
                'pdf_processor.connect_timeout_seconds' => 2,
                'pdf_processor.timeout_seconds' => 15,
            ]),
            processorHealthProbe: $this->processorHealthProbeFailing('pdf'),
        ))->run();
        $check = $this->check($report->checks, 'pdf_release_gate');

        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('Authenticated PDF health challenge failed', $check->detail);
        $this->assertStringContainsString('test PDF failure', $check->detail);
    }

    public function test_xlsx_release_gate_reports_enabled_and_fail_closed_production_states(): void
    {
        $enabled = (new DeploymentDoctor($this->config('production', [
            'xlsx_processor.enabled' => true,
            'xlsx_processor.url' => 'https://xlsx-processor.internal:8443',
            'xlsx_processor.socket_path' => null,
            'xlsx_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('x', 32)),
            'xlsx_processor.connect_timeout_seconds' => 2,
            'xlsx_processor.timeout_seconds' => 15,
        ]), processorHealthProbe: $this->healthyProcessorHealthProbe()))->run();
        $this->assertSame(DoctorCheckStatus::Pass, $this->check($enabled->checks, 'xlsx_release_gate')->status);

        $plaintext = (new DeploymentDoctor($this->config('production', [
            'xlsx_processor.enabled' => true,
            'xlsx_processor.url' => 'http://xlsx-processor.internal:8080',
            'xlsx_processor.socket_path' => null,
            'xlsx_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('x', 32)),
            'xlsx_processor.connect_timeout_seconds' => 2,
            'xlsx_processor.timeout_seconds' => 15,
        ])))->run();
        $this->assertSame(DoctorCheckStatus::Fail, $this->check($plaintext->checks, 'xlsx_release_gate')->status);

        $credentialLeak = (new DeploymentDoctor($this->config('production', [
            'app.runtime_role' => 'artifact-host',
            'xlsx_processor.enabled' => true,
            'xlsx_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('x', 32)),
        ])))->run();
        $this->assertSame(
            DoctorCheckStatus::Fail,
            $this->check($credentialLeak->checks, 'xlsx_release_gate')->status,
        );
    }

    public function test_local_xlsx_doctor_runs_the_authenticated_live_profile_check_when_enabled(): void
    {
        $configuration = [
            'xlsx_processor.enabled' => true,
            'xlsx_processor.url' => 'http://localhost',
            'xlsx_processor.socket_path' => '/run/artifactflow/xlsx-processor/processor.sock',
            'xlsx_processor.shared_secret' => 'artifactflow-local-xlsx-processor-secret-not-for-production',
            'xlsx_processor.connect_timeout_seconds' => 2,
            'xlsx_processor.timeout_seconds' => 15,
        ];

        $healthy = (new DeploymentDoctor(
            $this->config('local', $configuration),
            processorHealthProbe: $this->healthyProcessorHealthProbe(),
        ))->run();
        $healthyCheck = $this->check($healthy->checks, 'xlsx_release_gate');
        $this->assertSame(DoctorCheckStatus::Pass, $healthyCheck->status);
        $this->assertStringContainsString('passing live profile/containment check', $healthyCheck->detail);

        $unhealthy = (new DeploymentDoctor(
            $this->config('local', $configuration),
            processorHealthProbe: $this->processorHealthProbeFailing('xlsx'),
        ))->run();
        $unhealthyCheck = $this->check($unhealthy->checks, 'xlsx_release_gate');
        $this->assertSame(DoctorCheckStatus::Fail, $unhealthyCheck->status);
        $this->assertStringContainsString('Authenticated XLSX health challenge failed', $unhealthyCheck->detail);
    }

    public function test_local_docx_doctor_verifies_the_converter_and_downstream_pdf_chain(): void
    {
        $configuration = [
            'pdf_processor.enabled' => true,
            'pdf_processor.url' => 'http://localhost',
            'pdf_processor.socket_path' => '/run/artifactflow/pdf-processor/processor.sock',
            'pdf_processor.shared_secret' => 'artifactflow-local-pdf-processor-secret-not-for-production',
            'pdf_processor.connect_timeout_seconds' => 2,
            'pdf_processor.timeout_seconds' => 15,
            'docx_processor.enabled' => true,
            'docx_processor.url' => 'http://localhost',
            'docx_processor.socket_path' => '/run/artifactflow/docx-processor/processor.sock',
            'docx_processor.shared_secret' => 'artifactflow-local-docx-processor-secret-not-for-production',
            'docx_processor.connect_timeout_seconds' => 2,
            'docx_processor.timeout_seconds' => 35,
        ];

        $healthy = (new DeploymentDoctor(
            $this->config('local', $configuration),
            processorHealthProbe: $this->healthyProcessorHealthProbe(),
        ))->run();
        $healthyCheck = $this->check($healthy->checks, 'docx_release_gate');
        $this->assertSame(DoctorCheckStatus::Pass, $healthyCheck->status);
        $this->assertStringContainsString('passing live DOCX/PDF health checks', $healthyCheck->detail);

        $unhealthy = (new DeploymentDoctor(
            $this->config('local', $configuration),
            processorHealthProbe: $this->processorHealthProbeFailing('pdf'),
        ))->run();
        $unhealthyCheck = $this->check($unhealthy->checks, 'docx_release_gate');
        $this->assertSame(DoctorCheckStatus::Fail, $unhealthyCheck->status);
        $this->assertStringContainsString('Authenticated downstream PDF health challenge failed', $unhealthyCheck->detail);
    }

    public function test_docx_release_gate_requires_both_dedicated_processor_boundaries_on_every_runtime(): void
    {
        $enabled = (new DeploymentDoctor($this->config('production', [
            'pdf_processor.enabled' => true,
            'pdf_processor.url' => 'https://pdf-processor.internal:8443',
            'pdf_processor.socket_path' => null,
            'pdf_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('q', 32)),
            'docx_processor.enabled' => true,
            'docx_processor.url' => 'https://docx-processor.internal:8443',
            'docx_processor.socket_path' => null,
            'docx_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('d', 32)),
            'docx_processor.connect_timeout_seconds' => 2,
            'docx_processor.timeout_seconds' => 35,
        ]), processorHealthProbe: $this->healthyProcessorHealthProbe()))->run();
        $this->assertSame(DoctorCheckStatus::Pass, $this->check($enabled->checks, 'docx_release_gate')->status);

        foreach (['app', 'artifact-host'] as $runtimeRole) {
            $withoutPdf = (new DeploymentDoctor($this->config('production', [
                'app.runtime_role' => $runtimeRole,
                'pdf_processor.enabled' => false,
                'docx_processor.enabled' => true,
                'docx_processor.url' => $runtimeRole === 'app' ? 'https://docx-processor.internal:8443' : '',
                'docx_processor.socket_path' => null,
                'docx_processor.shared_secret' => $runtimeRole === 'app'
                    ? 'base64:' . base64_encode(str_repeat('d', 32))
                    : '',
                'docx_processor.connect_timeout_seconds' => 2,
                'docx_processor.timeout_seconds' => 35,
            ])))->run();
            $check = $this->check($withoutPdf->checks, 'docx_release_gate');

            $this->assertSame(DoctorCheckStatus::Fail, $check->status, $runtimeRole);
            $this->assertStringContainsString('PDF_PROCESSOR_ENABLED=true', $check->detail);
        }
    }

    public function test_xlsx_release_gate_fails_when_the_authenticated_live_probe_fails(): void
    {
        $report = (new DeploymentDoctor($this->config('production', [
            'xlsx_processor.enabled' => true,
            'xlsx_processor.url' => 'https://xlsx-processor.internal:8443',
            'xlsx_processor.socket_path' => null,
            'xlsx_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('x', 32)),
            'xlsx_processor.connect_timeout_seconds' => 2,
            'xlsx_processor.timeout_seconds' => 15,
        ]), processorHealthProbe: $this->processorHealthProbeFailing('xlsx')))->run();
        $check = $this->check($report->checks, 'xlsx_release_gate');

        $this->assertSame(DoctorCheckStatus::Fail, $check->status);
        $this->assertStringContainsString('Authenticated XLSX health challenge failed', $check->detail);
        $this->assertStringContainsString('test XLSX failure', $check->detail);
    }

    public function test_docx_release_gate_distinguishes_converter_and_downstream_pdf_probe_failures(): void
    {
        $configuration = [
            'pdf_processor.enabled' => true,
            'pdf_processor.url' => 'https://pdf-processor.internal:8443',
            'pdf_processor.socket_path' => null,
            'pdf_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('q', 32)),
            'docx_processor.enabled' => true,
            'docx_processor.url' => 'https://docx-processor.internal:8443',
            'docx_processor.socket_path' => null,
            'docx_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('d', 32)),
            'docx_processor.connect_timeout_seconds' => 2,
            'docx_processor.timeout_seconds' => 35,
        ];

        $converterReport = (new DeploymentDoctor(
            $this->config('production', $configuration),
            processorHealthProbe: $this->processorHealthProbeFailing('docx'),
        ))->run();
        $converterCheck = $this->check($converterReport->checks, 'docx_release_gate');
        $this->assertSame(DoctorCheckStatus::Fail, $converterCheck->status);
        $this->assertStringContainsString('Authenticated DOCX health challenge failed', $converterCheck->detail);
        $this->assertStringContainsString('test DOCX failure', $converterCheck->detail);

        $pdfReport = (new DeploymentDoctor(
            $this->config('production', $configuration),
            processorHealthProbe: $this->processorHealthProbeFailing('pdf'),
        ))->run();
        $pdfCheck = $this->check($pdfReport->checks, 'docx_release_gate');
        $this->assertSame(DoctorCheckStatus::Fail, $pdfCheck->status);
        $this->assertStringContainsString('Authenticated downstream PDF health challenge failed', $pdfCheck->detail);
        $this->assertStringContainsString('test PDF failure', $pdfCheck->detail);
    }

    public function test_office_release_gates_grade_invalid_local_and_production_boundaries(): void
    {
        $localXlsx = [
            'xlsx_processor.enabled' => true,
            'xlsx_processor.url' => 'http://localhost',
            'xlsx_processor.socket_path' => '/run/artifactflow/xlsx-processor/processor.sock',
            'xlsx_processor.shared_secret' => 'artifactflow-local-xlsx-processor-secret-not-for-production',
            'xlsx_processor.connect_timeout_seconds' => 2,
            'xlsx_processor.timeout_seconds' => 15,
        ];
        foreach ([
            [['xlsx_processor.enabled' => 'yes'], DoctorCheckStatus::Fail, 'must be true or false'],
            [['xlsx_processor.socket_path' => 'relative.sock'], DoctorCheckStatus::Fail, 'absolute filesystem path'],
            [['app.runtime_role' => 'worker'], DoctorCheckStatus::Skipped, 'app runtime'],
            [['xlsx_processor.url' => 'not-an-origin'], DoctorCheckStatus::Fail, 'pure HTTP or HTTPS origin'],
            [['xlsx_processor.shared_secret' => ''], DoctorCheckStatus::Fail, 'shared secret is missing'],
            [['xlsx_processor.connect_timeout_seconds' => 0], DoctorCheckStatus::Fail, 'between 1 and 60'],
        ] as [$override, $status, $detail]) {
            $report = (new DeploymentDoctor(
                $this->config('local', array_merge($localXlsx, $override)),
                processorHealthProbe: $this->healthyProcessorHealthProbe(),
            ))->run();
            $check = $this->check($report->checks, 'xlsx_release_gate');
            $this->assertSame($status, $check->status);
            $this->assertStringContainsString($detail, $check->detail);
        }

        $localDocx = [
            'pdf_processor.enabled' => true,
            'pdf_processor.url' => 'http://localhost',
            'pdf_processor.socket_path' => '/run/artifactflow/pdf-processor/processor.sock',
            'pdf_processor.shared_secret' => 'artifactflow-local-pdf-processor-secret-not-for-production',
            'pdf_processor.connect_timeout_seconds' => 2,
            'pdf_processor.timeout_seconds' => 15,
            'docx_processor.enabled' => true,
            'docx_processor.url' => 'http://localhost',
            'docx_processor.socket_path' => '/run/artifactflow/docx-processor/processor.sock',
            'docx_processor.shared_secret' => 'artifactflow-local-docx-processor-secret-not-for-production',
            'docx_processor.connect_timeout_seconds' => 2,
            'docx_processor.timeout_seconds' => 35,
        ];
        foreach ([
            [['docx_processor.enabled' => 'yes'], DoctorCheckStatus::Fail, 'must be true or false'],
            [['docx_processor.socket_path' => 'relative.sock'], DoctorCheckStatus::Fail, 'absolute filesystem path'],
            [['app.runtime_role' => 'scheduler'], DoctorCheckStatus::Skipped, 'app runtime'],
            [['pdf_processor.enabled' => false], DoctorCheckStatus::Fail, 'PDF_PROCESSOR_ENABLED=true'],
            [['pdf_processor.socket_path' => 'relative.sock'], DoctorCheckStatus::Fail, 'PDF_PROCESSOR_SOCKET_PATH'],
            [['docx_processor.url' => 'not-an-origin'], DoctorCheckStatus::Fail, 'pure HTTP or HTTPS origin'],
            [['docx_processor.shared_secret' => ''], DoctorCheckStatus::Fail, 'shared secret is missing'],
            [['docx_processor.timeout_seconds' => 0], DoctorCheckStatus::Fail, 'between 1 and 60'],
            [['pdf_processor.url' => 'not-an-origin'], DoctorCheckStatus::Fail, 'pure HTTP or HTTPS origin'],
            [['pdf_processor.shared_secret' => ''], DoctorCheckStatus::Fail, 'shared secret is missing'],
            [['pdf_processor.timeout_seconds' => 0], DoctorCheckStatus::Fail, 'between 1 and 60'],
        ] as [$override, $status, $detail]) {
            $report = (new DeploymentDoctor(
                $this->config('local', array_merge($localDocx, $override)),
                processorHealthProbe: $this->healthyProcessorHealthProbe(),
            ))->run();
            $check = $this->check($report->checks, 'docx_release_gate');
            $this->assertSame($status, $check->status);
            $this->assertStringContainsString($detail, $check->detail);
        }

        $productionXlsx = array_merge($this->hardenedProductionConfig(), [
            'xlsx_processor.enabled' => true,
            'xlsx_processor.url' => 'https://xlsx-processor.internal:8443',
            'xlsx_processor.socket_path' => null,
            'xlsx_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('x', 32)),
            'xlsx_processor.connect_timeout_seconds' => 2,
            'xlsx_processor.timeout_seconds' => 15,
        ]);
        foreach ([
            [[
                'app.runtime_role' => 'worker',
                'xlsx_processor.url' => '',
                'xlsx_processor.shared_secret' => '',
            ], DoctorCheckStatus::Fail, 'worker and scheduler'],
            [[
                'app.runtime_role' => 'artifact-host',
                'xlsx_processor.url' => '',
                'xlsx_processor.shared_secret' => '',
            ], DoctorCheckStatus::Pass, 'presentation is enabled'],
            [['xlsx_processor.url' => 'not-an-origin'], DoctorCheckStatus::Fail, 'pure HTTP or HTTPS origin'],
            [['app.previous_keys' => ['base64:not-valid%%%']], DoctorCheckStatus::Fail, 'APP_PREVIOUS_KEYS'],
            [['xlsx_processor.shared_secret' => 'short'], DoctorCheckStatus::Fail, 'strong dedicated secret'],
            [['xlsx_processor.timeout_seconds' => 0], DoctorCheckStatus::Fail, 'between 1 and 60'],
        ] as [$override, $status, $detail]) {
            $report = (new DeploymentDoctor(
                $this->config('production', array_merge($productionXlsx, $override)),
                processorHealthProbe: $this->healthyProcessorHealthProbe(),
            ))->run();
            $check = $this->check($report->checks, 'xlsx_release_gate');
            $this->assertSame($status, $check->status);
            $this->assertStringContainsString($detail, $check->detail);
        }

        $productionDocx = array_merge($this->hardenedProductionConfig(), [
            'pdf_processor.enabled' => true,
            'pdf_processor.url' => 'https://pdf-processor.internal:8443',
            'pdf_processor.socket_path' => null,
            'pdf_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('q', 32)),
            'pdf_processor.connect_timeout_seconds' => 2,
            'pdf_processor.timeout_seconds' => 15,
            'docx_processor.enabled' => true,
            'docx_processor.url' => 'https://docx-processor.internal:8443',
            'docx_processor.socket_path' => null,
            'docx_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('d', 32)),
            'docx_processor.connect_timeout_seconds' => 2,
            'docx_processor.timeout_seconds' => 35,
        ]);
        foreach ([
            [[
                'app.runtime_role' => 'worker',
                'docx_processor.url' => '',
                'docx_processor.shared_secret' => '',
                'pdf_processor.url' => '',
                'pdf_processor.shared_secret' => '',
            ], DoctorCheckStatus::Fail, 'worker and scheduler'],
            [[
                'app.runtime_role' => 'worker',
                'docx_processor.shared_secret' => 'base64:' . base64_encode(str_repeat('d', 32)),
            ], DoctorCheckStatus::Fail, 'Remove DOCX_PROCESSOR_URL'],
            [[
                'app.runtime_role' => 'artifact-host',
                'docx_processor.url' => '',
                'docx_processor.shared_secret' => '',
                'pdf_processor.url' => '',
                'pdf_processor.shared_secret' => '',
            ], DoctorCheckStatus::Pass, 'presentation is enabled'],
            [[
                'app.runtime_role' => 'artifact-host',
                'docx_processor.url' => '',
                'docx_processor.shared_secret' => '',
                'pdf_processor.enabled' => false,
                'pdf_processor.url' => '',
                'pdf_processor.shared_secret' => '',
            ], DoctorCheckStatus::Fail, 'PDF_PROCESSOR_ENABLED=true'],
            [['docx_processor.url' => 'not-an-origin'], DoctorCheckStatus::Fail, 'pure HTTP or HTTPS origin'],
            [['docx_processor.url' => 'http://docx-processor.internal'], DoctorCheckStatus::Fail, 'must use HTTPS'],
            [['app.previous_keys' => ['base64:not-valid%%%']], DoctorCheckStatus::Fail, 'APP_PREVIOUS_KEYS'],
            [['docx_processor.shared_secret' => 'short'], DoctorCheckStatus::Fail, 'strong dedicated secret'],
            [['docx_processor.timeout_seconds' => 0], DoctorCheckStatus::Fail, 'between 1 and 60'],
            [['pdf_processor.url' => 'not-an-origin'], DoctorCheckStatus::Fail, 'downstream PDF processor configuration'],
            [['pdf_processor.shared_secret' => ''], DoctorCheckStatus::Fail, 'downstream PDF processor configuration'],
            [['pdf_processor.timeout_seconds' => 0], DoctorCheckStatus::Fail, 'downstream PDF processor configuration'],
        ] as [$override, $status, $detail]) {
            $report = (new DeploymentDoctor(
                $this->config('production', array_merge($productionDocx, $override)),
                processorHealthProbe: $this->healthyProcessorHealthProbe(),
            ))->run();
            $check = $this->check($report->checks, 'docx_release_gate');
            $this->assertSame($status, $check->status);
            $this->assertStringContainsString($detail, $check->detail);
        }
    }

    public function test_non_delivering_or_unknown_mail_transport_fails_in_production_and_is_skipped_locally(): void
    {
        // 'log' leaks token URLs, 'array' silently drops mail, 'stmp' is a typo that is
        // not a configured mailer -- the doctor must fail each just like the boot gate,
        // not pass anything that is not a real, deliverable transport.
        foreach (['log', 'array', 'stmp'] as $mailer) {
            $report = (new DeploymentDoctor($this->config('production', ['mail.default' => $mailer])))->run();
            $this->assertSame(
                DoctorCheckStatus::Fail,
                $this->check($report->checks, 'mail_transport')->status,
                sprintf('Mailer [%s] must fail the doctor in production.', $mailer),
            );
        }

        $productionReal = (new DeploymentDoctor($this->config('production', ['mail.default' => 'smtp'])))->run();
        $this->assertSame(DoctorCheckStatus::Pass, $this->check($productionReal->checks, 'mail_transport')->status);

        $local = (new DeploymentDoctor($this->config('local', ['mail.default' => 'log'])))->run();
        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($local->checks, 'mail_transport')->status);
    }

    public function test_invitation_queue_must_share_the_primary_database_transaction_in_production(): void
    {
        foreach ([
            ['queue.default' => 'sync'],
            ['queue.connections.database.connection' => 'queue_database'],
            ['queue.connections.database.after_commit' => true],
        ] as $override) {
            $report = (new DeploymentDoctor($this->config('production', array_merge(
                $this->hardenedProductionConfig(),
                $override,
            ))))->run();

            $this->assertSame(DoctorCheckStatus::Fail, $this->check($report->checks, 'invitation_queue')->status);
        }

        $local = (new DeploymentDoctor($this->config('local', ['queue.default' => 'sync'])))->run();

        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($local->checks, 'invitation_queue')->status);
    }

    public function test_host_ports_pass_when_docker_mappings_match_the_origin_urls(): void
    {
        $report = (new DeploymentDoctor($this->config('local', [
            'app.host_port' => '18080',
            'app.artifact_host_port' => '18081',
        ])))->run();

        $this->assertSame(DoctorCheckStatus::Pass, $this->check($report->checks, 'host_ports')->status);
        $this->assertTrue($report->passed(), $this->describeFailures($report->checks));
    }

    public function test_host_ports_warn_without_failing_when_a_mapping_and_its_url_disagree(): void
    {
        $appMismatch = (new DeploymentDoctor($this->config('local', [
            'app.host_port' => '28080',
        ])))->run();

        $check = $this->check($appMismatch->checks, 'host_ports');
        $this->assertSame(DoctorCheckStatus::Warn, $check->status);
        $this->assertStringContainsString('APP_URL', $check->detail);
        $this->assertTrue($appMismatch->passed(), 'A host-port mismatch is a usability warning, never a boot-gate failure.');

        $artifactMismatch = (new DeploymentDoctor($this->config('local', [
            'app.artifact_host_port' => '28081',
        ])))->run();

        $this->assertSame(DoctorCheckStatus::Warn, $this->check($artifactMismatch->checks, 'host_ports')->status);
    }

    public function test_host_ports_warn_on_values_that_are_not_valid_ports(): void
    {
        $report = (new DeploymentDoctor($this->config('local', [
            'app.host_port' => 'not-a-port',
        ])))->run();

        $this->assertSame(DoctorCheckStatus::Warn, $this->check($report->checks, 'host_ports')->status);

        $outOfRange = (new DeploymentDoctor($this->config('local', [
            'app.host_port' => '70000',
        ])))->run();

        $this->assertSame(DoctorCheckStatus::Warn, $this->check($outOfRange->checks, 'host_ports')->status);
    }

    public function test_host_ports_are_skipped_without_a_visible_mapping_and_in_production(): void
    {
        $unset = (new DeploymentDoctor($this->config('local', [])))->run();

        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($unset->checks, 'host_ports')->status);

        $production = (new DeploymentDoctor($this->config('production', array_merge($this->hardenedProductionConfig(), [
            'app.host_port' => '18080',
        ]))))->run();

        $this->assertSame(DoctorCheckStatus::Skipped, $this->check($production->checks, 'host_ports')->status);
        $this->assertTrue($production->passed(), $this->describeFailures($production->checks));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function config(string $environment, array $overrides): Repository
    {
        $base = [
            'app.env' => $environment,
            'app.runtime_role' => 'app',
            'app.url' => 'http://localhost:18080',
            'app.artifact_url' => 'http://127.0.0.1:18081',
            'app.artifact_frame_ancestors' => 'http://localhost:18080',
            'app.key' => 'base64:' . base64_encode(str_repeat('a', 32)),
            'app.artifact_url_signing_key' => 'base64:' . base64_encode(str_repeat('b', 32)),
            'app.bootstrap_admin_password' => '',
            'app.create_user_password' => '',
            'app.reset_user_password' => '',
            'cache.default' => 'database',
            'cache.app_limiter' => 'database_limiter',
            'cache.artifact_limiter' => 'database_artifact_limiter',
            'cache.limiter' => 'database_limiter',
            'cache.stores.array.driver' => 'array',
            'cache.stores.database.driver' => 'database',
            'cache.stores.database_limiter' => [
                'driver' => 'database',
                'connection' => null,
                'table' => 'rate_limit_cache',
            ],
            'cache.stores.database_artifact_limiter' => [
                'driver' => 'database',
                'connection' => null,
                'table' => 'artifact_rate_limit_cache',
            ],
            'mail.default' => 'smtp',
            'mail.mailers' => [
                'smtp' => ['transport' => 'smtp'],
                'ses' => ['transport' => 'ses'],
                'log' => ['transport' => 'log'],
                'array' => ['transport' => 'array'],
            ],
            'queue.default' => 'database',
            'queue.connections.database.driver' => 'database',
            'queue.connections.database.connection' => null,
            'queue.connections.database.after_commit' => false,
            'pages.artifact_max_bytes' => 2_000_000,
            'pages.max_html_bytes' => 1_000_000,
            'pages.max_image_bytes' => 1_000_000,
            'pages.max_image_pixels' => 16 * 1024 * 1024,
            'pages.max_markdown_bytes' => 1_000_000,
            'image_parser.url' => 'http://image-parser:8080',
            'image_parser.shared_secret' => 'artifactflow-local-parser-secret-not-for-production',
            'image_parser.connect_timeout_seconds' => 2,
            'image_parser.timeout_seconds' => 12,
            'image_parser.user_pixel_budget_per_minute' => 64 * 1024 * 1024,
            'image_parser.installation_pixel_budget_per_minute' => 256 * 1024 * 1024,
            'image_parser.user_work_budget_per_minute' => 64 * 1024 * 1024,
            'image_parser.installation_work_budget_per_minute' => 256 * 1024 * 1024,
            'pdf_processor.enabled' => false,
            'pdf_processor.url' => '',
            'pdf_processor.socket_path' => null,
            'pdf_processor.shared_secret' => '',
            'pdf_processor.connect_timeout_seconds' => 2,
            'pdf_processor.timeout_seconds' => 15,
            'database.default' => 'pgsql',
            'database.connections.pgsql.sslmode' => 'prefer',
            'database.connections.pgsql.sslrootcert' => '',
            'session.driver' => 'array',
            'session.secure' => false,
            'session.encrypt' => false,
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'session.domain' => '',
            'trustedproxy.raw' => '172.16.0.0/12',
            'filesystems.disks.artifacts.visibility' => 'private',
            'filesystems.disks.artifacts.root' => storage_path('app/private_artifacts'),
            'app.debug' => true,
            'app.bootstrap_admin_command' => 'php artisan artifactflow:bootstrap-admin',
            'auth.dummy_password_hash' => '',
            'hashing.bcrypt.rounds' => 12,
            'broadcasting.default' => 'log',
        ];

        return new Repository(Arr::undot(array_merge($base, $overrides)));
    }

    /**
     * @return array<string, mixed>
     */
    private function hardenedProductionConfig(): array
    {
        return [
            'app.url' => 'https://app.example.test',
            'app.artifact_url' => 'https://artifacts.example.test',
            'app.artifact_frame_ancestors' => 'https://app.example.test',
            'database.connections.pgsql.password' => 'app-local-strong-password',
            'database.connections.pgsql.sslmode' => 'verify-full',
            'database.connections.pgsql.sslrootcert' => '/etc/ssl/certs/ca-certificates.crt',
            'image_parser.url' => 'https://image-parser.internal',
            'image_parser.shared_secret' => 'base64:' . base64_encode(str_repeat('p', 32)),
            'session.driver' => 'database',
            'session.cookie' => '__Host-artifactflow_session',
            'session.path' => '/',
            'session.secure' => true,
            'session.encrypt' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'trustedproxy.raw' => '10.0.0.1',
            'app.debug' => false,
            'auth.dummy_password_hash' => '$2y$12$xm0UA0D2OPiZ6/nnQh8xgejBhHl4A5jjwewkvxe9iCf7uZYBYxgBe',
        ];
    }

    /**
     * @param list<DoctorCheck> $checks
     */
    private function check(array $checks, string $id): DoctorCheck
    {
        foreach ($checks as $check) {
            if ($check->id === $id) {
                return $check;
            }
        }

        $this->fail(sprintf('Doctor check [%s] was not produced.', $id));
    }

    private function healthyProcessorHealthProbe(): ProcessorHealthProbe
    {
        return new class() implements ProcessorHealthProbe {
            public function xlsx(ProcessorHealthTarget $target): ProcessorHealthProbeResult
            {
                return ProcessorHealthProbeResult::healthy('XLSX authenticated health challenge passed.');
            }

            public function docx(ProcessorHealthTarget $target): ProcessorHealthProbeResult
            {
                return ProcessorHealthProbeResult::healthy('DOCX authenticated health challenge passed.');
            }

            public function pdf(ProcessorHealthTarget $target): ProcessorHealthProbeResult
            {
                return ProcessorHealthProbeResult::healthy('PDF authenticated health challenge passed.');
            }
        };
    }

    private function processorHealthProbeFailing(string $processor): ProcessorHealthProbe
    {
        return new class($processor) implements ProcessorHealthProbe {
            public function __construct(private readonly string $processor)
            {
            }

            public function xlsx(ProcessorHealthTarget $target): ProcessorHealthProbeResult
            {
                return $this->processor === 'xlsx'
                    ? ProcessorHealthProbeResult::unhealthy('test XLSX failure')
                    : ProcessorHealthProbeResult::healthy('XLSX authenticated health challenge passed.');
            }

            public function docx(ProcessorHealthTarget $target): ProcessorHealthProbeResult
            {
                return $this->processor === 'docx'
                    ? ProcessorHealthProbeResult::unhealthy('test DOCX failure')
                    : ProcessorHealthProbeResult::healthy('DOCX authenticated health challenge passed.');
            }

            public function pdf(ProcessorHealthTarget $target): ProcessorHealthProbeResult
            {
                return $this->processor === 'pdf'
                    ? ProcessorHealthProbeResult::unhealthy('test PDF failure')
                    : ProcessorHealthProbeResult::healthy('PDF authenticated health challenge passed.');
            }
        };
    }

    /**
     * @param list<DoctorCheck> $checks
     */
    private function describeFailures(array $checks): string
    {
        $failed = array_filter($checks, static fn (DoctorCheck $check): bool => $check->isFailure());

        return implode('; ', array_map(
            static fn (DoctorCheck $check): string => sprintf('%s: %s', $check->id, $check->detail),
            $failed,
        ));
    }
}

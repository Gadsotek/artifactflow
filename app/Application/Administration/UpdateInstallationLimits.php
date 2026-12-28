<?php

declare(strict_types=1);

namespace App\Application\Administration;

use App\Application\Audit\AuditLogger;
use App\Application\Events\DomainEventRecorder;
use App\Domain\Administration\IncompatibleArtifactLimits;
use App\Domain\DomainRuleViolation;
use App\Domain\Events\DomainEventType;
use App\Infrastructure\Security\ArtifactRequestLimits;
use App\Models\InstallationSettings;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

final readonly class UpdateInstallationLimits
{
    public function __construct(
        private DomainEventRecorder $events,
        private AuditLogger $audit,
        private InstallationLimitSettings $limits,
        private RealtimeConfiguration $realtime,
        private InstallationSettingsWriter $writer,
    ) {
    }

    /**
     * @throws AuthorizationException
     */
    public function handle(User $actor, InstallationLimitValues $values): InstallationSettings
    {
        if (!$actor->is_system_admin) {
            throw new AuthorizationException('Only system admins can update installation limits.');
        }

        $htmlCeiling = $this->limits->htmlCeiling();
        if ($values->maxHtmlBytes > $htmlCeiling) {
            throw new IncompatibleArtifactLimits('HTML write limit must not exceed PAGE_HTML_MAX_BYTES.');
        }

        $problem = ArtifactRequestLimits::configurationProblem(config(), $values);
        if ($problem !== null) {
            throw new IncompatibleArtifactLimits($problem);
        }

        if ($values->realtimeEnabled && !$this->realtime->configured()) {
            throw new DomainRuleViolation('Realtime can only be enabled when Reverb is configured.');
        }

        $settings = DB::transaction(function () use ($actor, $values, $htmlCeiling): InstallationSettings {
            $settings = $this->writer->locked() ?? new InstallationSettings();
            $payload = $values->toPersistenceArray() + [
                'updated_by_user_uid' => $actor->uid,
            ];

            // The form shows the effective limit. Preserve a higher preference
            // when that field is unchanged, subject to the submitted read limit.
            if ($settings->exists && $settings->max_html_bytes > $htmlCeiling && $values->maxHtmlBytes === $htmlCeiling) {
                $payload['max_html_bytes'] = min($settings->max_html_bytes, $values->artifactMaxBytes);
            }

            $settings->forceFill($payload + ['scope' => InstallationSettings::SCOPE_INSTALLATION])->save();
            $event = $this->events->record(
                eventType: DomainEventType::InstallationLimitsUpdated,
                aggregateType: 'installation_settings',
                aggregateUid: $settings->uid,
                payload: $payload,
            );

            $this->audit->record(
                event: $event,
                actorUserUid: $actor->uid,
                auditableType: 'installation_settings',
                auditableUid: $settings->uid,
                action: DomainEventType::InstallationLimitsUpdated,
                summary: 'Installation limits updated.',
                metadata: $payload,
            );

            return $settings;
        });

        $this->limits->forgetCachedValues();

        return $settings;
    }
}

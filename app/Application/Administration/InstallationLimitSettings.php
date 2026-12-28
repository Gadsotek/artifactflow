<?php

declare(strict_types=1);

namespace App\Application\Administration;

use App\Models\InstallationSettings;
use LogicException;

final class InstallationLimitSettings
{
    private ?InstallationLimitValues $cachedValues = null;

    private ?string $cachedConfigSignature = null;

    public function current(): InstallationLimitValues
    {
        $signature = $this->configSignature();
        if ($this->cachedValues instanceof InstallationLimitValues && $this->cachedConfigSignature === $signature) {
            return $this->cachedValues;
        }

        $settings = InstallationSettings::query()
            ->where('scope', InstallationSettings::SCOPE_INSTALLATION)
            ->orderBy('created_at')
            ->first();

        if ($settings instanceof InstallationSettings) {
            $this->cachedValues = new InstallationLimitValues(
                maxMarkdownBytes: $settings->max_markdown_bytes,
                // A lower deployment ceiling applies immediately without rewriting
                // the saved preference or reducing access to retained versions.
                maxHtmlBytes: min($settings->max_html_bytes, $this->htmlCeiling()),
                artifactMaxBytes: min($settings->artifact_max_bytes, InstallationLimitCeilings::ARTIFACT_READ_BYTES),
                maxWorkspaceStorageBytes: $settings->max_workspace_storage_bytes,
                maxPageStorageBytes: $settings->max_page_storage_bytes,
                maxPageVersions: $settings->max_page_versions,
                maxTagsPerPage: $settings->max_tags_per_page,
                twoFactorRequiredForSystemAdmins: $settings->two_factor_required_for_system_admins,
                twoFactorRequiredForAllUsers: $settings->two_factor_required_for_all_users,
                realtimeEnabled: $settings->realtime_enabled,
                externalSharingEnabled: $settings->external_sharing_enabled,
                externalShareAcknowledgementRequired: $settings->external_share_acknowledgement_required,
                externalShareMaxExpiryHours: $settings->external_share_max_expiry_hours,
                mcpReadTokenMaxTtlDays: $settings->mcp_read_token_max_ttl_days,
                mcpWriteTokenMaxTtlDays: $settings->mcp_write_token_max_ttl_days,
            );
            $this->cachedConfigSignature = $signature;

            return $this->cachedValues;
        }

        $this->cachedValues = new InstallationLimitValues(
            maxMarkdownBytes: $this->configPositiveInt('pages.max_markdown_bytes'),
            maxHtmlBytes: $this->configPositiveInt('pages.max_html_bytes'),
            artifactMaxBytes: min($this->configPositiveInt('pages.artifact_max_bytes'), InstallationLimitCeilings::ARTIFACT_READ_BYTES),
            maxWorkspaceStorageBytes: $this->configPositiveInt('pages.max_workspace_storage_bytes'),
            maxPageStorageBytes: $this->configPositiveInt('pages.max_page_storage_bytes'),
            maxPageVersions: $this->configPositiveInt('pages.max_page_versions'),
            maxTagsPerPage: $this->configPositiveInt('pages.max_tags_per_page'),
            twoFactorRequiredForSystemAdmins: true,
            twoFactorRequiredForAllUsers: false,
            realtimeEnabled: false,
            externalSharingEnabled: false,
            externalShareAcknowledgementRequired: true,
            externalShareMaxExpiryHours: 168,
        );
        $this->cachedConfigSignature = $signature;

        return $this->cachedValues;
    }

    public function htmlCeiling(): int
    {
        return min($this->configPositiveInt('pages.max_html_bytes'), InstallationLimitCeilings::ARTIFACT_READ_BYTES);
    }

    public function integer(string $configKey): int
    {
        return $this->current()->valueForConfigKey($configKey);
    }

    public function forgetCachedValues(): void
    {
        $this->cachedValues = null;
        $this->cachedConfigSignature = null;
    }

    private function configPositiveInt(string $key): int
    {
        $value = config($key);

        if (is_int($value)) {
            $limit = $value;
        } elseif (is_string($value) && ctype_digit($value)) {
            $limit = (int) $value;
        } else {
            throw new LogicException(sprintf('Configured installation limit [%s] must be an integer.', $key));
        }

        if ($limit < 1) {
            throw new LogicException(sprintf('Configured installation limit [%s] must be positive.', $key));
        }

        return $limit;
    }

    private function configSignature(): string
    {
        return implode('|', array_map(
            static fn (string $key): string => $key . '=' . var_export(config($key), true),
            [
                'pages.max_markdown_bytes',
                'pages.max_html_bytes',
                'pages.artifact_max_bytes',
                'pages.max_workspace_storage_bytes',
                'pages.max_page_storage_bytes',
                'pages.max_page_versions',
                'pages.max_tags_per_page',
            ],
        ));
    }
}

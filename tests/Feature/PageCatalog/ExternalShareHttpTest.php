<?php

declare(strict_types=1);

namespace Tests\Feature\PageCatalog;

use App\Application\Administration\InstallationLimitSettings;
use App\Application\ExternalSharing\CreateExternalShare;
use App\Application\ExternalSharing\CreateExternalShareCommand;
use App\Application\ExternalSharing\RevokeExternalShare;
use App\Application\ExternalSharing\RevokeExternalShareCommand;
use App\Application\Identity\CreateSharedWorkspace;
use App\Application\Identity\CreateUser;
use App\Application\PageCatalog\CreatePage;
use App\Application\PageCatalog\CreatePageCommand;
use App\Application\PageCatalog\UpdatePageContent;
use App\Application\PageCatalog\UpdatePageContentCommand;
use App\Domain\ExternalSharing\ExternalShareMode;
use App\Domain\ExternalSharing\ExternalShareSessionKind;
use App\Domain\Identity\WorkspaceRole;
use App\Domain\PageCatalog\PageType;
use App\Models\ExternalShare;
use App\Models\ExternalShareSession;
use App\Models\InstallationSettings;
use App\Models\Page;
use App\Models\PageVersion;
use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class ExternalShareHttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_access_manager_sees_the_external_share_action_and_creation_dialog(): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: true, maxExpiryHours: 48);

        $this->actingAs($owner)
            ->get("/pages/{$page->uid}")
            ->assertOk()
            ->assertSee('Share externally')
            ->assertSee('data-open-editor-dialog="page-external-share-dialog"', false)
            ->assertSee('id="page-external-share-dialog"', false)
            ->assertSee('name="version_uid"', false)
            ->assertSee('Follow latest version')
            ->assertSee('Pin version 1')
            ->assertSee('name="mode"', false)
            ->assertSee('value="expires_at"', false)
            ->assertSee('value="one_time"', false)
            ->assertSee('name="expires_at"', false)
            ->assertSee('data-external-share-max-expiry-hours="48"', false)
            ->assertSee('Create external link')
            ->assertSee('48 hours');
    }

    public function test_access_manager_can_open_external_sharing_for_a_pdf(): void
    {
        [$owner, $page] = $this->pageFixture();
        $page->forceFill(['type' => PageType::Pdf])->save();
        config(['pdf_processor.enabled' => true]);
        $this->configureExternalSharing(enabled: true);

        $this->actingAs($owner)
            ->get("/pages/{$page->uid}")
            ->assertOk()
            ->assertSee('Share externally')
            ->assertSee('data-open-editor-dialog="page-external-share-dialog"', false)
            ->assertSee('id="page-external-share-dialog"', false)
            ->assertSee('PDF viewing is download-equivalent.');
    }

    public function test_reader_does_not_receive_the_external_share_action_or_inventory(): void
    {
        [$owner, $page] = $this->pageFixture();
        $reader = app(CreateUser::class)->handle(
            'External Share Reader',
            'external-share-http-reader@example.test',
            'correct horse battery staple',
        );
        WorkspaceMembership::query()->forceCreate([
            'workspace_uid' => $page->workspace_uid,
            'user_uid' => $reader->uid,
            'role' => WorkspaceRole::Reader,
            'accepted_at' => now(),
        ]);
        $this->configureExternalSharing(enabled: true);

        $this->actingAs($reader)
            ->get("/pages/{$page->uid}")
            ->assertOk()
            ->assertDontSee('Share externally')
            ->assertDontSee('page-external-share-dialog', false);
        $this->get("/pages/{$page->uid}?external_share_view=past")
            ->assertOk()
            ->assertDontSee('page-external-share-dialog', false);
    }

    public function test_disabled_installation_keeps_the_manager_action_visible_but_disabled(): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: false);

        $this->actingAs($owner)
            ->get("/pages/{$page->uid}")
            ->assertOk()
            ->assertSee('Share externally')
            ->assertSee('data-external-sharing-disabled', false)
            ->assertSee('External sharing is disabled for this installation.');
    }

    public function test_access_manager_can_create_a_one_time_link_returned_only_in_the_json_response(): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: true);

        $response = $this->actingAs($owner)
            ->postJson("/pages/{$page->uid}/external-shares", [
                'mode' => ExternalShareMode::OneTime->value,
            ])
            ->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('share.mode', ExternalShareMode::OneTime->value)
            ->assertJsonPath('share.status', 'active')
            ->assertJsonPath('share.expires_at', null);

        $share = ExternalShare::query()->sole();
        $this->assertNull($share->pinned_version_uid);
        $url = $response->json('url');

        $this->assertIsString($url);
        $this->assertMatchesRegularExpression(
            '#^' . preg_quote(route('external-shares.bootstrap', ['externalShareUid' => $share->uid]), '#')
                . '\#secret=[A-Za-z0-9_-]{43}$#',
            $url,
        );
        $this->assertStringNotContainsString($share->secret_hash, $url);
        $this->assertDatabaseMissing('external_shares', ['secret_hash' => substr($url, -43)]);

        $this->actingAs($owner)
            ->get("/pages/{$page->uid}")
            ->assertOk()
            ->assertSee($share->uid)
            ->assertSee('One time')
            ->assertSee('Active')
            ->assertSeeText('Follows latest version')
            ->assertDontSee($url, false)
            ->assertDontSee(substr($url, -43), false);
    }

    public function test_both_link_modes_can_pin_a_retained_version_and_inventory_marks_pruned_pins(): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: true);
        $first = $page->current_version_uid;
        $this->assertNotNull($first);
        app(UpdatePageContent::class)->handle($owner, new UpdatePageContentCommand(
            pageUid: $page->uid,
            content: '# Updated runbook',
            baseVersionUid: $first,
        ));

        $this->actingAs($owner)
            ->get("/pages/{$page->uid}")
            ->assertOk()
            ->assertSeeInOrder(['Follow latest version', 'Pin version 2', 'Pin version 1']);

        foreach ([
            ['mode' => ExternalShareMode::OneTime->value],
            ['mode' => ExternalShareMode::ExpiresAt->value, 'expires_at' => now()->addHour()->toISOString()],
        ] as $payload) {
            $this->postJson("/pages/{$page->uid}/external-shares", $payload + ['version_uid' => $first])
                ->assertCreated()
                ->assertJsonPath('share.pinned_version_uid', $first);
        }

        $this->assertSame(2, ExternalShare::query()->where('pinned_version_uid', $first)->count());
        $this->get("/pages/{$page->uid}")->assertOk()->assertSeeText('Pinned to version 1');

        PageVersion::query()->whereKey($first)->delete();
        $this->get("/pages/{$page->uid}")
            ->assertOk()
            ->assertSee('Pin version 2')
            ->assertDontSee('Pin version 1')
            ->assertSee('No links currently grant access');
        $this->get("/pages/{$page->uid}?external_share_view=past")
            ->assertOk()
            ->assertSee('Invalidated')
            ->assertSee('Pinned version unavailable');
        $this->postJson("/pages/{$page->uid}/external-shares", [
            'mode' => ExternalShareMode::OneTime->value,
            'version_uid' => $first,
        ])->assertUnprocessable()->assertJsonValidationErrors('version_uid');
        $this->assertDatabaseCount('external_shares', 2);
    }

    public function test_invalid_or_foreign_version_pins_never_fall_back_to_a_live_link(): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: true);
        $other = app(CreatePage::class)->handle($owner, new CreatePageCommand(
            workspaceUid: $page->workspace_uid,
            type: PageType::Markdown,
            title: 'Other page',
            description: null,
            content: '# Private content',
        ));

        foreach (['bad-uid', null, '', [$page->current_version_uid], $other->current_version_uid] as $pin) {
            $this->actingAs($owner)
                ->postJson("/pages/{$page->uid}/external-shares", [
                    'mode' => ExternalShareMode::OneTime->value,
                    'version_uid' => $pin,
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('version_uid');
        }
        $this->assertDatabaseCount('external_shares', 0);
    }

    public function test_external_share_creation_rejects_invalid_mode_and_expiry_shapes(): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: true, maxExpiryHours: 48);

        foreach ([
            [[], ['mode']],
            [['mode' => 'forever'], ['mode']],
            [['mode' => ExternalShareMode::ExpiresAt->value], ['expires_at']],
            [[
                'mode' => ExternalShareMode::OneTime->value,
                'expires_at' => now()->addHour()->toISOString(),
            ], ['expires_at']],
            [[
                'mode' => ExternalShareMode::ExpiresAt->value,
                'expires_at' => 'not-a-date',
            ], ['expires_at']],
            [[
                'mode' => ExternalShareMode::ExpiresAt->value,
                'expires_at' => now()->subMinute()->toISOString(),
            ], ['expires_at']],
            [[
                'mode' => ExternalShareMode::ExpiresAt->value,
                'expires_at' => now()->addHours(49)->toISOString(),
            ], ['expires_at']],
        ] as [$payload, $errorFields]) {
            $this->actingAs($owner)
                ->postJson("/pages/{$page->uid}/external-shares", $payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($errorFields);
        }

        $this->assertDatabaseCount('external_shares', 0);
    }

    public function test_non_manager_cannot_create_or_revoke_an_external_share_over_http(): void
    {
        [$owner, $page] = $this->pageFixture();
        $outsider = app(CreateUser::class)->handle(
            'External Share Outsider',
            'external-share-http-outsider@example.test',
            'correct horse battery staple',
        );
        $this->configureExternalSharing(enabled: true);
        $share = app(CreateExternalShare::class)->handle(
            $owner,
            new CreateExternalShareCommand($page->uid, ExternalShareMode::OneTime, null),
        )->share;

        $this->actingAs($outsider)
            ->postJson("/pages/{$page->uid}/external-shares", [
                'mode' => ExternalShareMode::OneTime->value,
            ])
            ->assertNotFound();
        $this->actingAs($outsider)
            ->postJson("/pages/{$page->uid}/external-shares", [
                'mode' => ExternalShareMode::OneTime->value,
                'version_uid' => $page->current_version_uid,
            ])
            ->assertNotFound();
        $this->actingAs($outsider)
            ->delete("/pages/{$page->uid}/external-shares/{$share->uid}")
            ->assertNotFound();

        $this->assertNull($share->refresh()->revoked_at);
    }

    public function test_access_manager_can_revoke_an_active_share_from_the_inventory(): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: true);
        $share = app(CreateExternalShare::class)->handle(
            $owner,
            new CreateExternalShareCommand($page->uid, ExternalShareMode::OneTime, null),
        )->share;

        $this->actingAs($owner)
            ->delete("/pages/{$page->uid}/external-shares/{$share->uid}")
            ->assertRedirect("/pages/{$page->uid}")
            ->assertSessionHas('status', 'External share revoked.');

        $this->assertNotNull($share->refresh()->revoked_at);
    }

    public function test_redeemed_one_time_share_keeps_its_revoke_action_in_the_inventory(): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: true);
        $share = app(CreateExternalShare::class)->handle(
            $owner,
            new CreateExternalShareCommand($page->uid, ExternalShareMode::OneTime, null),
        )->share;
        $share->forceFill(['redeemed_at' => now()])->save();
        ExternalShareSession::query()->forceCreate([
            'external_share_uid' => $share->uid,
            'credential_hash' => hash('sha256', 'open-view-session'),
            'kind' => ExternalShareSessionKind::View->value,
            'expires_at' => null,
        ]);

        $this->actingAs($owner)
            ->get("/pages/{$page->uid}")
            ->assertOk()
            ->assertSee('Redeemed')
            ->assertSee('Session still open')
            ->assertSee(
                route('pages.external-shares.destroy', [$page, $share->uid]),
                false,
            )
            ->assertSee('Revoke');

        InstallationSettings::query()->update(['external_sharing_enabled' => false]);
        $this->get("/pages/{$page->uid}")->assertOk()->assertDontSee($share->uid);
        $this->get("/pages/{$page->uid}?external_share_view=past")
            ->assertOk()
            ->assertSee($share->uid)
            ->assertSee('Temporarily unavailable')
            ->assertDontSee('Session still open');

        InstallationSettings::query()->update(['external_sharing_enabled' => true]);
        $this->get("/pages/{$page->uid}")->assertOk()->assertSee($share->uid)->assertSee('Session still open');
    }

    /** @return array<string, array{PageType, string}> */
    public static function disabledPreviewFormats(): array
    {
        return [
            'PDF' => [PageType::Pdf, 'pdf_processor.enabled'],
            'XLSX' => [PageType::Xlsx, 'xlsx_processor.enabled'],
            'DOCX' => [PageType::Docx, 'docx_processor.enabled'],
            'DOCX requires PDF' => [PageType::Docx, 'pdf_processor.enabled'],
        ];
    }

    #[DataProvider('disabledPreviewFormats')]
    public function test_disabled_format_moves_existing_links_out_of_current_access(PageType $type, string $setting): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: true);
        $page->forceFill(['type' => $type])->save();
        config(['pdf_processor.enabled' => true, 'xlsx_processor.enabled' => true, 'docx_processor.enabled' => true]);
        $share = app(CreateExternalShare::class)->handle(
            $owner,
            new CreateExternalShareCommand($page->uid, ExternalShareMode::OneTime, null),
        )->share;

        config([$setting => false]);
        $this->actingAs($owner)->get("/pages/{$page->uid}")
            ->assertOk()
            ->assertSee('No links currently grant access')
            ->assertDontSee($share->uid);
        $this->get("/pages/{$page->uid}?external_share_view=past")
            ->assertOk()
            ->assertSee($share->uid)
            ->assertSee('Temporarily unavailable')
            ->assertSee(route('pages.external-shares.destroy', [$page, $share->uid]), false);
        $this->get("/pages/{$page->uid}?external_share_view=current&external_share_cursor={$share->uid}")
            ->assertNotFound();
    }

    public function test_invalidated_redeemed_link_does_not_claim_its_retained_session_is_open(): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: true);
        $share = app(CreateExternalShare::class)->handle(
            $owner,
            new CreateExternalShareCommand($page->uid, ExternalShareMode::OneTime, null),
        )->share;
        $share->forceFill(['redeemed_at' => now()])->save();
        ExternalShareSession::query()->forceCreate([
            'external_share_uid' => $share->uid,
            'credential_hash' => hash('sha256', 'invalidated-view-session'),
            'kind' => ExternalShareSessionKind::View->value,
        ]);
        $page->forceFill(['preview_access_revision' => $page->preview_access_revision + 1])->save();

        $this->actingAs($owner)->get("/pages/{$page->uid}")->assertOk()->assertDontSee($share->uid);
        $this->get("/pages/{$page->uid}?external_share_view=past")
            ->assertOk()
            ->assertSee($share->uid)
            ->assertSee('Invalidated')
            ->assertDontSee('Session still open')
            ->assertSee(route('pages.external-shares.destroy', [$page, $share->uid]), false);
    }

    public function test_current_access_keeps_an_old_redeemed_session_visible_above_fifty_newer_revoked_links(): void
    {
        [$owner, $page] = $this->pageFixture();
        $manager = app(CreateUser::class)->handle(
            'External Share HTTP Manager',
            'external-share-http-manager@example.test',
            'correct horse battery staple',
        );
        WorkspaceMembership::query()->forceCreate([
            'workspace_uid' => $page->workspace_uid,
            'user_uid' => $manager->uid,
            'role' => WorkspaceRole::Admin,
            'accepted_at' => now(),
        ]);
        $this->configureExternalSharing(enabled: true);
        config(['external_sharing.max_active_per_page' => 1]);

        $live = app(CreateExternalShare::class)->handle(
            $owner,
            new CreateExternalShareCommand($page->uid, ExternalShareMode::OneTime, null),
        )->share;
        $live->forceFill(['redeemed_at' => now()])->save();
        ExternalShareSession::query()->forceCreate([
            'external_share_uid' => $live->uid,
            'credential_hash' => hash('sha256', 'older-live-view-session'),
            'kind' => ExternalShareSessionKind::View->value,
            'expires_at' => null,
        ]);

        $revoked = [];
        for ($index = 0; $index < 51; ++$index) {
            $this->travel(1)->seconds();
            $share = app(CreateExternalShare::class)->handle(
                $owner,
                new CreateExternalShareCommand($page->uid, ExternalShareMode::OneTime, null),
            )->share;
            app(RevokeExternalShare::class)->handle(
                $owner,
                new RevokeExternalShareCommand($page->uid, $share->uid),
            );
            $revoked[] = $share;
        }

        $this->actingAs($manager)
            ->get("/pages/{$page->uid}")
            ->assertOk()
            ->assertSee('Current access')
            ->assertSee('Past links')
            ->assertSee($live->uid)
            ->assertSee('Session still open')
            ->assertSee(route('pages.external-shares.destroy', [$page, $live->uid]), false)
            ->assertDontSee($revoked[50]->uid);

        $this->get("/pages/{$page->uid}?external_share_view=past")
            ->assertOk()
            ->assertSee($revoked[50]->uid)
            ->assertDontSee($live->uid)
            ->assertDontSee($revoked[0]->uid)
            ->assertSee('Older links')
            ->assertSee(route('pages.show', [
                'page' => $page,
                'external_share_view' => 'past',
                'external_share_cursor' => $revoked[1]->uid,
            ]));

        $this->get("/pages/{$page->uid}?external_share_view=past&external_share_cursor={$revoked[1]->uid}")
            ->assertOk()
            ->assertSee($revoked[0]->uid)
            ->assertDontSee($revoked[1]->uid);

        $this->delete("/pages/{$page->uid}/external-shares/{$live->uid}")
            ->assertRedirect("/pages/{$page->uid}");
        $this->assertNotNull($live->refresh()->revoked_at);
    }

    public function test_current_access_excludes_expired_and_redeemed_links_without_open_view_sessions(): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: true);
        $active = app(CreateExternalShare::class)->handle(
            $owner,
            new CreateExternalShareCommand($page->uid, ExternalShareMode::OneTime, null),
        )->share;
        $redeemed = app(CreateExternalShare::class)->handle(
            $owner,
            new CreateExternalShareCommand($page->uid, ExternalShareMode::OneTime, null),
        )->share;
        $redeemed->forceFill(['redeemed_at' => now()])->save();
        $expired = app(CreateExternalShare::class)->handle(
            $owner,
            new CreateExternalShareCommand($page->uid, ExternalShareMode::ExpiresAt, now()->addHour()->toImmutable()),
        )->share;
        $expired->forceFill(['expires_at' => now()->subSecond()])->save();

        $this->actingAs($owner)
            ->get("/pages/{$page->uid}")
            ->assertOk()
            ->assertSee($active->uid)
            ->assertDontSee($redeemed->uid)
            ->assertDontSee($expired->uid);

        $this->get("/pages/{$page->uid}?external_share_view=past")
            ->assertOk()
            ->assertSee($redeemed->uid)
            ->assertSee($expired->uid)
            ->assertDontSee($active->uid);
    }

    public function test_external_share_inventory_rejects_foreign_and_cross_view_cursors(): void
    {
        [$owner, $page] = $this->pageFixture();
        $this->configureExternalSharing(enabled: true);
        $active = app(CreateExternalShare::class)->handle(
            $owner,
            new CreateExternalShareCommand($page->uid, ExternalShareMode::OneTime, null),
        )->share;
        $other = app(CreatePage::class)->handle($owner, new CreatePageCommand(
            workspaceUid: $page->workspace_uid,
            type: PageType::Markdown,
            title: 'Other share cursor page',
            description: null,
            content: '# Other share cursor page',
        ));
        $foreign = app(CreateExternalShare::class)->handle(
            $owner,
            new CreateExternalShareCommand($other->uid, ExternalShareMode::OneTime, null),
        )->share;

        $this->actingAs($owner)
            ->get("/pages/{$page->uid}?external_share_view=past&external_share_cursor={$active->uid}")
            ->assertNotFound();
        $this->get("/pages/{$page->uid}?external_share_view=current&external_share_cursor={$foreign->uid}")
            ->assertNotFound();
        $this->get("/pages/{$page->uid}?external_share_view=current&external_share_cursor=invalid")
            ->assertNotFound();
        $this->assertDatabaseMissing('personal_page_states', [
            'user_uid' => $owner->uid,
            'page_uid' => $page->uid,
        ]);
    }

    /**
     * @return array{User, Page}
     */
    private function pageFixture(): array
    {
        Storage::fake('artifacts');
        $owner = app(CreateUser::class)->handle(
            'External Share HTTP Owner',
            'external-share-http-owner@example.test',
            'correct horse battery staple',
        );
        $workspace = app(CreateSharedWorkspace::class)->handle($owner, 'External Sharing HTTP Team');
        $page = app(CreatePage::class)->handle($owner, new CreatePageCommand(
            workspaceUid: $workspace->uid,
            type: PageType::Markdown,
            title: 'Externally shareable runbook',
            description: null,
            content: '# Externally shareable runbook',
        ));

        return [$owner, $page];
    }

    private function configureExternalSharing(bool $enabled, int $maxExpiryHours = 168): void
    {
        $values = app(InstallationLimitSettings::class)->current();

        InstallationSettings::query()->forceCreate(array_merge($values->toPersistenceArray(), [
            'scope' => InstallationSettings::SCOPE_INSTALLATION,
            'external_sharing_enabled' => $enabled,
            'external_share_acknowledgement_required' => true,
            'external_share_max_expiry_hours' => $maxExpiryHours,
        ]));
    }
}

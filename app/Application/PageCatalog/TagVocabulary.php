<?php

declare(strict_types=1);

namespace App\Application\PageCatalog;

use App\Application\Identity\ActorId;
use App\Domain\DomainRuleViolation;
use App\Models\Page;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final readonly class TagVocabulary
{
    public function __construct(private PageVisibilityQuery $visibility)
    {
    }

    public function resolve(User $actor, string $workspaceUid, string $name): Tag
    {
        if (strpbrk($name, '/\\') !== false) {
            throw new DomainRuleViolation('Tag names must not contain slash or backslash.');
        }

        $slug = Str::slug($name);
        $identity = [
            'slug' => $slug,
            'authority_workspace_uid' => $workspaceUid,
            'created_by_user_uid' => ActorId::fromUser($actor),
        ];

        // A principal can retry creation in the same workspace. Other tags are
        // reusable only when a currently visible page discloses the identity.
        return Tag::query()->where($identity)->first()
            ?? $this->visibleTo($actor)->where('slug', $slug)->orderBy('uid')->first()
            ?? Tag::query()->firstOrCreate($identity, ['name' => $name]);
    }

    /** @param list<string> $uids */
    public function ensureVisible(User $actor, array $uids): void
    {
        if ($uids !== [] && $this->visibleTo($actor)->whereIn('uid', $uids)->count() !== count($uids)) {
            throw new DomainRuleViolation('Argument [tag_uids] includes an unknown or inaccessible tag.');
        }
    }

    /** @return Builder<Tag> */
    private function visibleTo(User $actor): Builder
    {
        $pages = Page::query()->join('page_tag', 'page_tag.page_uid', '=', 'pages.uid');
        $this->visibility->apply($pages, $actor);

        return Tag::query()->whereIn('uid', $pages->select('page_tag.tag_uid'));
    }
}

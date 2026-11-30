@php($artifactCount = $pageCounts[$workspace->uid] ?? 0)
@php($artifactCountLabel = $artifactCount . ' ' . Str::plural('artifact', $artifactCount))
<li class="af-workspace-item">
    <div class="af-workspace-row" data-workspace-option data-workspace-label="{{ $workspace->name }}">
        @if ($children !== [])
            <button class="af-workspace-marker af-workspace-toggle" type="button" disabled
                    aria-controls="workspace-children-{{ $workspace->uid }}"
                    aria-expanded="{{ isset($expanded[$workspace->uid]) ? 'true' : 'false' }}"
                    aria-label="Child workspaces in {{ $workspace->name }}">
                <svg aria-hidden="true" viewBox="0 0 12 12"><path d="m4.5 2.5 3.5 3.5-3.5 3.5"/></svg>
            </button>
        @else
            <span class="af-workspace-marker af-workspace-spacer" aria-hidden="true"></span>
        @endif
        <span class="af-workspace-page-count" data-workspace-page-count aria-hidden="true" title="{{ $artifactCountLabel }}">{{ $artifactCount }}</span>
        <span class="sr-only" id="workspace-artifact-count-{{ $workspace->uid }}">{{ $artifactCountLabel }}</span>
        @if ($dashboard)
            <form method="POST" action="{{ route('workspaces.switch', $workspace->uid) }}">
                @csrf
                <button class="af-workspace-link" type="submit" @if ($workspace->uid === $currentWorkspaceUid) aria-current="true" @endif aria-describedby="workspace-artifact-count-{{ $workspace->uid }}" data-workspace-depth="{{ $workspace->depth }}">
                    <span class="af-workspace-name" data-workspace-name>{{ $workspace->name }}</span>
                    <span class="af-workspace-role af-membership-role">{{ ucfirst($workspace->role->value) }}</span>
                </button>
            </form>
        @else
            <a class="af-workspace-link" @if ($workspace->uid === $currentWorkspaceUid) aria-current="true" @endif href="{{ route('pages.index', ['workspace_uid' => $workspace->uid]) }}" aria-describedby="workspace-artifact-count-{{ $workspace->uid }}" data-workspace-depth="{{ $workspace->depth }}">
                <span class="af-workspace-name" data-workspace-name>{{ $workspace->name }}</span>
                @if (!$workspace->isMembership && $workspace->accessLabel !== null)<span class="af-workspace-role">{{ $workspace->accessLabel }}</span>@endif
            </a>
        @endif
    </div>
    @if ($children !== [])
        <div class="af-workspace-branch" id="workspace-children-{{ $workspace->uid }}" @if (!isset($expanded[$workspace->uid])) inert @endif>
            <div class="af-workspace-clip">
                <ul class="af-workspace-children">
                    @foreach ($children as $child)
                        @include('components.workspace-navigation-item', ['workspace' => $child, 'children' => $childrenByParent[$child->uid] ?? []])
                    @endforeach
                </ul>
            </div>
        </div>
    @endif
</li>

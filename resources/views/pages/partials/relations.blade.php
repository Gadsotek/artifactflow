@use('App\Domain\PageCatalog\PageRelationState')
<details class="af-filter-panel mb-6">
    <summary class="cursor-pointer font-semibold">Related pages</summary>
    <ul class="mt-3 space-y-3 text-sm">
        @foreach ($pageRelations as $item)
            <li class="flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0 break-words">
                    <span class="text-zinc-600 dark:text-zinc-400">{{ $item['label'] }}</span>
                    <a class="font-medium underline underline-offset-4" href="{{ route('pages.show', $item['related']) }}">{{ $item['related']->title }}</a>
                    @if ($item['relation']->state === PageRelationState::Proposed)
                        <a class="ml-1 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900 dark:bg-amber-950 dark:text-amber-200" href="{{ route('pages.relations.index') }}">Awaiting review</a>
                    @endif
                    @if ($item['relation']->note !== null)
                        <p class="mt-1 text-zinc-600 dark:text-zinc-400">{{ $item['relation']->note }}</p>
                    @endif
                </div>
                @if ($item['canRemove'])
                    <form action="{{ route('pages.relations.update', $item['relation']->uid) }}" method="POST">
                        @csrf
                        <button class="af-secondary-button" name="decision" value="remove" type="submit">Remove relation</button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>
</details>

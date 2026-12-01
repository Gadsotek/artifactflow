<article class="af-filter-panel space-y-4" aria-labelledby="proposal-{{ $item['relation']->uid }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-semibold" id="proposal-{{ $item['relation']->uid }}">Replacement proposal</h2>
        <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-900 dark:bg-amber-950 dark:text-amber-200">Awaiting review</span>
    </div>
    <div class="grid gap-3 sm:grid-cols-2">
        @foreach ([['label' => 'Current page', 'page' => $item['target'], 'grounding' => $item['targetGrounding']], ['label' => 'Proposed replacement', 'page' => $item['source'], 'grounding' => $item['sourceGrounding']]] as $entry)
            <section class="min-w-0 rounded-lg border border-zinc-200 px-3 py-3 dark:border-zinc-800">
                <h3 class="mb-1 text-xs font-semibold text-zinc-600 dark:text-zinc-400">{{ $entry['label'] }}</h3>
                <a class="block break-words font-semibold underline underline-offset-4" href="{{ route('pages.show', $entry['page']) }}">{{ $entry['page']->title }}</a>
                @if ($entry['grounding'] !== null)
                    <details class="mt-2 text-xs text-zinc-600 dark:text-zinc-400">
                        <summary class="cursor-pointer">
                            @if ($entry['grounding']->verifiedAt !== null)
                                Verified {{ $entry['grounding']->verifiedAt->toDateString() }}
                            @else
                                Declared sources
                            @endif
                        </summary>
                        <ul class="mt-2 space-y-1 break-words">
                            @foreach ($entry['grounding']->sources as $source)
                                <li>{{ $source['kind'] }} {{ $source['ref'] ?? '' }} {{ $source['version'] ?? '' }} {{ $source['date'] ?? '' }}</li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>
        @endforeach
    </div>
    @if ($item['relation']->note !== null)
        <p class="break-words border-l-2 border-zinc-300 pl-3 text-sm text-zinc-700 dark:border-zinc-700 dark:text-zinc-300">{{ $item['relation']->note }}</p>
    @endif
    <form action="{{ route('pages.relations.update', $item['relation']->uid) }}" method="POST" class="border-t border-zinc-200 pt-4 dark:border-zinc-800">
        @csrf
        <input type="hidden" name="snapshot" value="{{ $item['snapshot'] }}">
        @foreach (array_filter($filters) as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach
        <div class="flex flex-wrap justify-end gap-2">
            <button class="af-secondary-button" name="decision" value="reject" type="submit">Reject</button>
            <button class="af-primary-button" name="decision" value="accept" type="submit">Accept replacement</button>
        </div>
        <details class="mt-3 text-sm">
            <summary class="cursor-pointer font-medium text-zinc-600 dark:text-zinc-400">More options</summary>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                <button class="af-secondary-button" name="decision" value="complements" type="submit">Mark as complementary</button>
                <button class="af-secondary-button" name="decision" value="conflicts_with" type="submit">Mark as conflicting</button>
                @if ($item['relation']->mcp_access_token_uid !== null)
                    <a class="px-2 py-1 text-xs underline" href="{{ route('pages.relations.index', array_filter(['token_uid' => $item['relation']->mcp_access_token_uid, 'workspace_uid' => $filters['workspace_uid']])) }}">Filter by proposing token</a>
                @endif
            </div>
        </details>
    </form>
</article>

<x-layouts.app title="Review queue">
    <div class="af-app-surface min-h-screen">
        <header class="af-page-header border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-4 px-4 sm:px-6">
                <div>
                    <h1>Review queue</h1>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Decide which proposed replacements should become current.</p>
                </div>
                <a class="af-primary-button" href="{{ route('pages.relations.create') }}">
                    <svg aria-hidden="true" class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                    Add relationship
                </a>
            </div>
        </header>

        <div class="mx-auto max-w-5xl space-y-5 px-4 py-6 sm:px-6 sm:py-8">
            <form action="{{ route('pages.relations.index') }}" method="GET" class="flex flex-wrap items-end gap-3">
                <div class="min-w-0 flex-1 sm:max-w-xs">
                    <label class="mb-1.5 block text-sm font-semibold" for="review-workspace">Current page workspace</label>
                    <select class="w-full" id="review-workspace" name="workspace_uid">
                        <option value="">All workspaces</option>
                        @foreach ($workspaces as $workspace)
                            <option value="{{ $workspace->uid }}" @selected($filters['workspace_uid'] === $workspace->uid)>{{ str_repeat('› ', $workspace->depth) }}{{ $workspace->name }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($filters['token_uid'] !== null)
                    <input type="hidden" name="token_uid" value="{{ $filters['token_uid'] }}">
                @endif
                <button class="af-secondary-button" type="submit">Filter</button>
                @if ($filters['workspace_uid'] !== null || $filters['token_uid'] !== null)
                    <a class="af-secondary-button" href="{{ route('pages.relations.index') }}">Clear filters</a>
                @endif
            </form>
            @if ($filters['token_uid'] !== null)
                <p class="text-sm text-zinc-600 dark:text-zinc-400">Filtered by proposing token.</p>
            @endif
            @if (session()->has('status'))
                <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">{{ session('status') }}</p>
            @endif
            @error('decision')
                <p role="alert" class="rounded-lg border border-red-300 px-4 py-3 text-sm text-red-700 dark:border-red-900 dark:text-red-200">{{ $message }}</p>
            @enderror

            @forelse ($queue->items as $item)
                @include('pages.partials.relation-review-item')
            @empty
                <section class="af-filter-panel text-center">
                    <svg aria-hidden="true" class="mx-auto mb-3 size-8 text-zinc-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="m8 12 2.5 2.5L16 9"/></svg>
                    <h2 class="font-semibold">No proposals to review.</h2>
                    @if ($hasCursor)
                        <a class="mt-3 inline-block text-sm underline" href="{{ route('pages.relations.index', array_filter($filters)) }}">Back to first page</a>
                    @endif
                </section>
            @endforelse
            @if ($queue->before !== null || $queue->after !== null)
                <nav class="flex flex-wrap justify-between gap-2" aria-label="Review queue pagination">
                    @if ($queue->before !== null)
                        <a class="af-secondary-button" rel="prev" href="{{ route('pages.relations.index', array_filter($filters + ['before' => $queue->before])) }}">Previous proposals</a>
                    @endif
                    @if ($queue->after !== null)
                        <a class="af-secondary-button ml-auto" rel="next" href="{{ route('pages.relations.index', array_filter($filters + ['after' => $queue->after])) }}">More proposals</a>
                    @endif
                </nav>
            @endif
        </div>
    </div>
</x-layouts.app>

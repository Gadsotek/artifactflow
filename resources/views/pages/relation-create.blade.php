<x-layouts.app title="Add relationship">
    <div class="af-app-surface min-h-screen">
        <header class="af-page-header border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-950">
            <div class="mx-auto max-w-4xl px-4 sm:px-6">
                <a class="text-sm font-medium underline underline-offset-4" href="{{ route('pages.relations.index') }}">Review queue</a>
                <h1 class="mt-2">Add relationship</h1>
                <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Choose two pages and describe how the first page relates to the second.</p>
            </div>
        </header>
        <div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 sm:py-8">
            @if ($errors->any())
                <ul role="alert" class="mb-5 rounded-xl border border-red-300 px-4 py-3 text-sm text-red-700 dark:border-red-900 dark:text-red-200">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif
            <form method="POST" action="{{ route('pages.relations.store') }}" class="af-filter-panel space-y-6"
                data-relation-form data-search-url="{{ route('navigation.search') }}">
                @csrf
                <div class="grid gap-5 sm:grid-cols-2">
                    @include('pages.partials.relation-page-picker', ['field' => 'source_page_uid', 'label' => 'First page', 'searchLabel' => 'Find the first page', 'selected' => $source, 'editable' => true])
                    @include('pages.partials.relation-page-picker', ['field' => 'target_page_uid', 'label' => 'Related page', 'searchLabel' => 'Find a related page', 'selected' => $target, 'editable' => false])
                </div>
                <div>
                    <label class="mb-2 block text-sm font-semibold" for="relationship-type">Relationship</label>
                    <select class="w-full sm:max-w-xs" id="relationship-type" name="type" aria-describedby="relationship-review-note" required>
                        <option value="">Choose a relationship</option>
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}" @selected(old('type') === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    <p id="relationship-review-note" class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">Proposed replacements go to the review queue for confirmation.</p>
                </div>
                <div>
                    <label class="mb-2 block text-sm font-semibold" for="relationship-note">Note <span class="font-normal text-zinc-500">(optional)</span></label>
                    <textarea class="w-full" id="relationship-note" name="note" maxlength="255" rows="3">{{ old('note') }}</textarea>
                </div>
                <div class="flex flex-wrap justify-end gap-3 border-t border-zinc-200 pt-5 dark:border-zinc-800">
                    <a class="af-secondary-button" href="{{ $source === null ? route('pages.relations.index') : route('pages.show', $source) }}">Cancel</a>
                    <button class="af-primary-button disabled:cursor-not-allowed disabled:opacity-50" type="submit" data-relation-submit disabled>Save relationship</button>
                </div>
                <noscript><p class="text-sm">Enable JavaScript to search for and select pages.</p></noscript>
            </form>
        </div>
    </div>
</x-layouts.app>

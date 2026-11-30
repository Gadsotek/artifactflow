<fieldset class="min-w-0" data-relation-picker @if ($editable) data-relation-editable @endif>
    <legend class="mb-2 text-sm font-semibold">{{ $label }}</legend>
    <input type="hidden" name="{{ $field }}" value="{{ $selected?->uid }}" data-relation-value>
    <div class="flex min-h-11 items-center justify-between gap-3 rounded-lg border border-zinc-300 px-3 py-2 dark:border-zinc-700" data-relation-selection @if ($selected === null) hidden @endif>
        <span class="min-w-0 break-words text-sm font-medium" data-relation-title>{{ $selected?->title }}</span>
        <button type="button" class="shrink-0 text-sm font-medium underline underline-offset-4" aria-label="Change {{ strtolower($label) }}" data-relation-change>Change</button>
    </div>
    <div data-relation-search @if ($selected !== null) hidden @endif>
        <label class="sr-only" for="relationship-{{ $field }}">{{ $searchLabel }}</label>
        <input class="w-full" type="search" id="relationship-{{ $field }}" maxlength="200" placeholder="{{ $searchLabel }}" autocomplete="off" data-relation-query>
        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400" role="status" data-relation-feedback></p>
        <ul class="mt-2 max-h-60 divide-y divide-zinc-200 overflow-y-auto overscroll-contain rounded-lg border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-800"
            aria-label="{{ $searchLabel }} results" data-relation-results hidden></ul>
    </div>
</fieldset>

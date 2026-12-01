<x-layouts.app title="Authorize permanent deletion">
    <section class="mx-auto max-w-2xl space-y-4 px-6 py-8">
        <h1 class="text-2xl font-semibold">Authorize permanent deletion</h1>
        <p>
            {{ $principalName }} requested permanent deletion of <strong>{{ $page->title }}</strong>
            and all of its retained versions using the MCP token <strong>{{ $tokenName }}</strong>.
            If approved, that token can complete the deletion by {{ $expiresAt }}.
        </p>
        <a class="underline" href="{{ route('pages.show', $page) }}">Review the page</a>
        <form method="POST" action="{{ route('pages.deletion-approval.store', ['deletionRequest' => $requestUid]) }}" class="space-y-4">
            @csrf
            <div>
                <label class="block" for="confirmation">Type the page title to authorize permanent deletion</label>
                <input id="confirmation" name="confirmation" type="text" class="af-search-input mt-1 w-full" required>
                @error('confirmation')
                    <p role="alert">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="af-primary-button">Authorize permanent deletion</button>
        </form>
    </section>
</x-layouts.app>

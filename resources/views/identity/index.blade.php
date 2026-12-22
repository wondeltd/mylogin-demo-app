<x-wide-layout title="Sign In with Identity (OpenID Connect)">
    <x-slot name="actions">
        @auth
            <a href="{{ route('dashboard') }}" class="underline">Dashboard</a>
        @endauth
        <a href="{{ route('admin.clients.index') }}" class="underline">Admin</a>
    </x-slot>

    <section aria-labelledby="clients-heading" class="space-y-4">
        <h2 id="clients-heading" class="text-xl font-semibold">Clients</h2>

        @forelse ($clients as $client)
            <article class="rounded-lg bg-white shadow-sm" aria-labelledby="client-{{ $client->id }}">
                <header class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-100 px-4 py-3">
                    <h3 id="client-{{ $client->id }}" class="font-semibold">{{ $client->name }}</h3>
                    <form method="POST" action="{{ route('identity.start', $client) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center rounded-md bg-mylogin-green-dark px-4 py-2 text-sm font-semibold text-white hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-mylogin-green-light focus:ring-offset-2">Sign In with Identity<span class="sr-only"> using {{ $client->name }}</span></button>
                    </form>
                </header>
                <div class="px-4 py-1">
                    <x-client-details :client="$client" />
                </div>
            </article>
        @empty
            <p class="rounded-lg bg-white p-6 text-center text-gray-700 shadow-sm">There are no clients yet. Add one in the <a href="{{ route('admin.clients.index') }}" class="underline">admin area</a>.</p>
        @endforelse
    </section>

    @if ($flow)
        @include('identity.flow', ['flow' => $flow])
    @endif
</x-wide-layout>

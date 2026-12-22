<x-wide-layout title="Admin">
    <x-slot name="actions">
        <a href="{{ route('identity.index') }}" class="underline">Try Sign-In</a>
        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="underline">Sign Out</button>
        </form>
    </x-slot>

    <section aria-labelledby="clients-heading" class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 id="clients-heading" class="text-xl font-semibold">Identity Clients</h2>
                <p class="text-sm text-gray-600">Register each client's redirect URI in elrond, and its launch address in Hub's Single Sign-On tab.</p>
            </div>
            <a href="{{ route('admin.clients.create') }}" class="inline-flex items-center rounded-md bg-mylogin-green-dark px-4 py-2 text-sm font-semibold text-white hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-mylogin-green-light focus:ring-offset-2">Add a Client</a>
        </div>

        @forelse ($clients as $client)
            <article class="rounded-lg bg-white shadow-sm" aria-labelledby="client-{{ $client->id }}">
                <header class="flex flex-wrap items-center justify-between gap-4 border-b border-gray-100 px-4 py-3">
                    <div>
                        <h3 id="client-{{ $client->id }}" class="font-semibold">{{ $client->name }}</h3>
                        <p class="text-xs text-gray-500">Slug <span class="font-mono">{{ $client->slug }}</span> · Updated {{ $client->updated_at->diffForHumans() }}</p>
                    </div>
                    <a href="{{ route('admin.clients.edit', $client) }}" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">Edit<span class="sr-only"> {{ $client->name }}</span></a>
                </header>
                <div class="px-4 py-1">
                    <x-client-details :client="$client" />
                </div>
            </article>
        @empty
            <p class="rounded-lg bg-white p-6 text-center text-gray-700 shadow-sm">No clients yet. Add one to start trying sign-in with identity.</p>
        @endforelse
    </section>

    <section aria-labelledby="admins-heading" class="space-y-4">
        <div>
            <h2 id="admins-heading" class="text-xl font-semibold">Admins</h2>
            <p class="text-sm text-gray-600">To add an admin, run <code class="rounded bg-gray-200 px-1 font-mono">php artisan admin:invite</code> and send them the link it prints.</p>
        </div>
        <ul class="divide-y divide-gray-100 rounded-lg bg-white text-sm shadow-sm">
            @foreach ($admins as $admin)
                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                    <span>{{ $admin->email ?? 'Invited, not set up yet' }}</span>
                    @if ($admin->hasTwoFactor())
                        <span class="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-900">Authenticator set up</span>
                    @else
                        <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-900">No authenticator yet</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </section>
</x-wide-layout>

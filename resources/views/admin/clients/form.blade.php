<x-wide-layout :title="$client->exists ? 'Edit '.$client->name : 'Add a Client'">
    <x-slot name="actions">
        <a href="{{ route('admin.clients.index') }}" class="underline">Back to Clients</a>
    </x-slot>

    <form method="POST" action="{{ $client->exists ? route('admin.clients.update', $client) : route('admin.clients.store') }}" class="bg-white shadow-sm rounded-lg p-6 space-y-4 max-w-2xl">
        @csrf
        @if ($client->exists)
            @method('PUT')
        @endif

        @foreach ([
            'name' => ['Name', 'For example: identity UK production'],
            'slug' => ['Slug', 'Used in this client\'s redirect URI and launch address. Letters, numbers, dashes and underscores.'],
            'issuer' => ['Issuer', 'For example: https://uk.edu.wonde.com'],
            'client_id' => ['Client ID', 'From the app\'s single sign-on settings in elrond.'],
            'scopes' => ['Scopes', 'Separated by spaces. Must include openid.'],
        ] as $field => [$label, $hint])
            <div>
                <x-input-label :for="$field" :value="$label" />
                <x-text-input :id="$field" class="block mt-1 w-full" type="text" :name="$field" :value="old($field, $client->{$field})" required :aria-describedby="$field.'-hint'" />
                <p id="{{ $field }}-hint" class="text-sm text-gray-600 mt-1">{{ $hint }}</p>
                <x-input-error :messages="$errors->get($field)" class="mt-2" />
            </div>
        @endforeach

        <div>
            <x-input-label for="client_secret" value="Client secret" />
            <x-text-input id="client_secret" class="block mt-1 w-full" type="password" name="client_secret" autocomplete="off" :required="! $client->exists" aria-describedby="client_secret-hint" />
            <p id="client_secret-hint" class="text-sm text-gray-600 mt-1">{{ $client->exists ? 'Stored encrypted and never shown. Leave blank to keep the current secret.' : 'Stored encrypted and never shown again.' }}</p>
            <x-input-error :messages="$errors->get('client_secret')" class="mt-2" />
        </div>

        <x-primary-button>Save</x-primary-button>
    </form>

    @if ($client->exists)
        <form method="POST" action="{{ route('admin.clients.destroy', $client) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Delete '.$client->name.'? This also deletes its sign-in history and every demo app user who signed in through it.') }})">
            @csrf
            @method('DELETE')
            <x-danger-button>Delete this client</x-danger-button>
        </form>
    @endif
</x-wide-layout>

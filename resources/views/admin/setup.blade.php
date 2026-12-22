<x-guest-layout>
    <h1 class="text-lg font-semibold mb-2">Set Up Your Admin Account</h1>
    <p class="text-sm text-gray-700 mb-4">Choose the email and password you will sign in with. Next you will set up an authenticator app.</p>
    <form method="POST" action="{{ $action }}" class="space-y-4">
        @csrf
        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="password" value="Password (at least 12 characters)" />
            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="password_confirmation" value="Password again" />
            <x-text-input id="password_confirmation" class="block mt-1 w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
        </div>
        <x-primary-button>Continue</x-primary-button>
    </form>
</x-guest-layout>

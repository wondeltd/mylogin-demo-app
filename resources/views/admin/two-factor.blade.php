<x-guest-layout>
    @if ($qr)
        <h1 class="text-lg font-semibold mb-2">Set Up Your Authenticator App</h1>
        <p class="text-sm text-gray-700 mb-4">Scan this code with an authenticator app, then enter the 6-digit code it shows.</p>
        <div class="flex justify-center mb-2">{!! $qr !!}</div>
        <p class="text-sm text-gray-700 mb-4">Or enter this key by hand: <span class="font-mono break-all">{{ $secret }}</span></p>
    @else
        <h1 class="text-lg font-semibold mb-2">Enter Your Authenticator Code</h1>
        <p class="text-sm text-gray-700 mb-4">Enter the 6-digit code from your authenticator app.</p>
    @endif
    <form method="POST" action="{{ route('admin.two-factor') }}" class="space-y-4">
        @csrf
        <div>
            <x-input-label for="code" value="Code" />
            <x-text-input id="code" class="block mt-1 w-full" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus />
            <x-input-error :messages="$errors->get('code')" class="mt-2" />
        </div>
        <x-primary-button>Sign in</x-primary-button>
    </form>
</x-guest-layout>

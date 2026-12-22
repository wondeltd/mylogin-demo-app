<x-guest-layout>
    <h1 class="text-lg font-semibold mb-4">Admin Sign-In</h1>
    <form method="POST" action="{{ route('admin.login') }}" class="space-y-4">
        @csrf
        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <div>
            <x-input-label for="password" value="Password" />
            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autocomplete="current-password" />
        </div>
        <x-primary-button>Continue</x-primary-button>
    </form>

    <nav aria-labelledby="try-heading" class="mt-6 border-t border-gray-200 pt-4 space-y-2">
        <h2 id="try-heading" class="font-semibold">Here to Try a Sign-In Flow?</h2>
        <p class="text-sm text-gray-600">These open the demo app's test pages, where you sign in as a MyLogin or identity user. They don't sign you in to the admin area.</p>
        <a href="{{ route('login') }}" class="flex items-center gap-3 rounded-xl border-2 border-mylogin-border bg-mylogin-navy px-4 py-2.5 font-semibold text-white hover:bg-mylogin-green-dark focus:outline-none focus:ring-2 focus:ring-mylogin-green-light focus:ring-offset-2">
            <svg class="h-7 w-7 shrink-0" viewBox="30 22 45 44" aria-hidden="true" focusable="false"><path d="M73.1 26.4c0-.6-.2-1.3-.7-1.7-.5-.5-1.1-.8-1.8-.8h-5c-.6 0-1.2.3-1.7.8-.4.4-.7 1-.7 1.7v3.7c0 .4-.1.7-.4 1-.2.1-.5.3-.8.3h-2.5c-.4 0-.7-.2-1-.4-.1-.2-.3-.5-.3-.9v-3.7c0-.6-.2-1.3-.7-1.7-.5-.5-1.1-.8-1.7-.8h-5c-.7 0-1.3.3-1.8.8-.4.4-.7 1-.7 1.7v3.7c0 .4-.1.7-.3 1-.3.1-.6.3-1 .3h-2.4c-.3 0-.6-.2-.9-.4-.2-.2-.3-.5-.3-.9v-3.7c0-.6-.3-1.3-.8-1.7-.4-.5-1-.8-1.7-.8h-5c-.6 0-1.3.3-1.7.8-.5.4-.8 1-.8 1.7v5c0 2.5 2.5 5 2.5 7.4s-2.5 10-2.5 19.9V61c0 .7.3 1.3.8 1.8.4.5 1 .7 1.7.7h7.5a2.4 2.4 0 0 0 2.4-2.5v-5c0-6.1 2.5-9.8 7.5-9.8s7.4 3.7 7.4 9.9v5c0 .6.3 1.2.7 1.7s1.1.7 1.8.7h7.4c.7 0 1.3-.2 1.8-.7s.7-1.1.7-1.8v-2.4c0-10-2.5-17.4-2.5-19.9s2.5-5 2.5-7.4v-5Zm-7.8 14.2-1.8.6-.3.2-.1.2-.6 1.8-.2.3-.4.1-.3-.1a.6.6 0 0 1-.2-.3l-.6-1.8-.2-.2-.2-.2-1.8-.6a.6.6 0 0 1-.3-.2v-.7l.3-.2 1.8-.6.2-.1.2-.3.6-1.8.2-.3h.7l.2.3.6 1.8.1.3.3.1 1.8.6.3.2v.7l-.3.2Z" fill="#00d37f" fill-rule="evenodd"/></svg>
            <span class="flex-1">Try the MyLogin Flow</span><span aria-hidden="true">→</span>
        </a>
        <a href="{{ route('identity.index') }}" class="flex items-center gap-3 rounded-xl border-2 border-identity-blue bg-white px-4 py-2.5 font-semibold text-identity-blue-dark hover:bg-identity-blue hover:text-white focus:outline-none focus:ring-2 focus:ring-identity-blue focus:ring-offset-2 group">
            <svg class="h-7 w-7 shrink-0" viewBox="0 0 40 48" aria-hidden="true" focusable="false"><path class="fill-identity-blue group-hover:fill-white" d="M19.8,43.8c-3.9-1.4-8.1-3.6-11.2-7l11.2-6.9,11.2,6.9c-3,3.4-7.2,5.6-11.2,7M29.6,5v19l-9.8-6-9.8,6V5c2.9-1,9.8-1,9.8-1,0,0,6.9,0,9.8,1M19.8,0C13.2,0,6.4,1,.2,3v22c0,11.5,7.8,19.2,19.6,23,11.8-3.8,19.6-11.5,19.6-23V3C33.2,1,26.4,0,19.8,0"/></svg>
            <span class="flex-1">Try the Identity OIDC Flow</span><span aria-hidden="true">→</span>
        </a>
    </nav>
</x-guest-layout>

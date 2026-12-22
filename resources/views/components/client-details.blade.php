@props(['client'])
@php
    $rows = [
        'Issuer' => [$client->issuer, false],
        'Client ID' => [$client->client_id, true],
        'Scopes asked for' => [$client->scopes, false],
        'Redirect URI' => [$client->redirectUri(), true],
        'Launch address' => [$client->launchUrl(), true],
    ];
@endphp
<dl class="divide-y divide-gray-100 text-sm">
    @foreach ($rows as $label => [$value, $copyable])
        <div class="grid grid-cols-1 sm:grid-cols-[10rem_1fr_4.5rem] items-center gap-x-4 gap-y-1 py-2" x-data="{ copied: false, failed: false, async copy() { try { await navigator.clipboard.writeText(this.$refs.value.textContent.trim()); this.copied = true; this.failed = false; setTimeout(() => this.copied = false, 1500) } catch { this.failed = true } } }">
            <dt class="text-gray-600">{{ $label }}</dt>
            <dd class="min-w-0">
                <code x-ref="value" class="block overflow-x-auto whitespace-nowrap rounded bg-gray-50 px-2 py-1 font-mono text-gray-900">{{ $value }}</code>
            </dd>
            <div class="sm:text-right">
                @if ($copyable)
                    <button type="button"
                        class="rounded-md border border-gray-300 bg-white px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                        x-on:click="copy()">
                        <span x-show="! copied && ! failed">Copy<span class="sr-only"> {{ $label }}</span></span>
                        <span x-show="copied" x-cloak>Copied</span>
                        <span x-show="failed" x-cloak>Select it</span>
                    </button>
                @endif
                <span class="sr-only" aria-live="polite" x-text="copied ? '{{ $label }} copied' : (failed ? 'Could not copy. Select the {{ $label }} and copy it yourself.' : '')"></span>
            </div>
        </div>
    @endforeach
</dl>

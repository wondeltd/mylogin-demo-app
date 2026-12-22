@php
    $badges = [
        'running'   => ['In progress', 'bg-blue-100 text-blue-900'],
        'waiting'   => ['Waiting for you', 'bg-amber-100 text-amber-900'],
        'signed_in' => ['Signed in', 'bg-green-100 text-green-900'],
        'failed'    => ['Stopped', 'bg-red-100 text-red-900'],
    ];
    [$badgeText, $badgeClass] = $badges[$flow->status] ?? [$flow->status, 'bg-gray-100'];
@endphp
<section id="flow" aria-labelledby="flow-heading" class="space-y-4">
    <div class="flex flex-wrap items-baseline gap-3">
        <h2 id="flow-heading" class="text-xl font-semibold">{{ $flow->kind }} with {{ $flow->client?->name ?? 'a deleted client' }}</h2>
        <span class="rounded-full px-3 py-1 text-sm font-medium {{ $badgeClass }}">{{ $badgeText }}</span>
        <span class="text-sm text-gray-600">Started {{ $flow->created_at->format('H:i:s') }}</span>
    </div>

    <ol class="space-y-4">
        @foreach ($flow->steps as $index => $step)
            <li class="bg-white shadow-sm rounded-lg border-l-4 {{ $step['status'] === 'failed' ? 'border-red-500' : 'border-mylogin-green-light' }}">
                <div class="p-4 space-y-3">
                    <div class="flex flex-wrap items-baseline gap-3">
                        <span class="font-mono text-sm text-gray-500">{{ $index + 1 }}</span>
                        <h3 class="font-semibold">
                            <span aria-hidden="true">{{ $step['status'] === 'failed' ? '✗' : '✓' }}</span>
                            <span class="sr-only">{{ $step['status'] === 'failed' ? 'Failed:' : 'Passed:' }}</span>
                            {{ $step['title'] }}
                        </h3>
                        <span class="font-mono text-xs text-gray-500">{{ $step['at'] }}</span>
                    </div>
                    <p class="text-gray-700">{{ $step['summary'] }}</p>

                    @if ($step['rows'] !== [])
                        <dl class="grid grid-cols-1 md:grid-cols-[14rem_1fr] gap-x-4 gap-y-1 text-sm">
                            @foreach ($step['rows'] as $label => $value)
                                <dt class="text-gray-600">{{ $label }}</dt>
                                <dd>@include('identity.value', ['value' => $value])</dd>
                            @endforeach
                        </dl>
                    @endif

                    @if ($step['checks'] !== [])
                        <ul class="text-sm space-y-1">
                            @foreach ($step['checks'] as $check)
                                <li class="flex gap-2">
                                    <span class="{{ $check['passed'] ? 'text-green-700' : 'text-red-700' }} font-semibold whitespace-nowrap">{{ $check['passed'] ? 'Pass' : 'Fail' }}</span>
                                    <span>{{ $check['label'] }} <span class="text-gray-600 break-all">- {{ $check['detail'] }}</span></span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @foreach ($step['exchanges'] as $exchange)
                        <details class="rounded border border-gray-200 text-sm">
                            <summary class="cursor-pointer px-3 py-2 font-mono break-all">
                                {{ $exchange['method'] }} {{ $exchange['url'] }}
                                @isset($exchange['status'])
                                    <span class="{{ $exchange['status'] < 400 ? 'text-green-700' : 'text-red-700' }}">→ {{ $exchange['status'] }}</span>
                                @endisset
                                <span class="text-gray-500">({{ $exchange['ms'] }} ms)</span>
                            </summary>
                            <div class="grid md:grid-cols-2 gap-4 p-3 border-t border-gray-200">
                                <div class="space-y-2">
                                    <h4 class="font-semibold">Request</h4>
                                    @if ($exchange['headers'] !== [])
                                        @include('identity.value', ['value' => $exchange['headers']])
                                    @endif
                                    @if ($exchange['form'] !== [])
                                        @include('identity.value', ['value' => $exchange['form']])
                                    @endif
                                </div>
                                <div class="space-y-2">
                                    <h4 class="font-semibold">Response</h4>
                                    @isset($exchange['error'])
                                        <p class="text-red-700">{{ $exchange['error'] }}</p>
                                    @else
                                        <p class="font-mono text-xs">{{ $exchange['content_type'] }}</p>
                                        @include('identity.value', ['value' => $exchange['body']])
                                    @endisset
                                </div>
                            </div>
                        </details>
                    @endforeach

                    @foreach ($step['blocks'] as $label => $value)
                        <details class="rounded border border-gray-200 text-sm" @if ($label !== 'Raw ID token') open @endif>
                            <summary class="cursor-pointer px-3 py-2 font-semibold">{{ $label }}</summary>
                            <div class="p-3 border-t border-gray-200">@include('identity.value', ['value' => $value])</div>
                        </details>
                    @endforeach
                </div>
            </li>
        @endforeach
    </ol>

    @if ($flow->status === 'waiting' && $flow->next_url)
        <div class="bg-white shadow-sm rounded-lg p-4 flex flex-wrap items-center gap-4">
            <a href="{{ $flow->next_url }}" class="inline-flex items-center rounded-md bg-mylogin-green-dark px-4 py-2 font-semibold text-white hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-mylogin-green-light focus:ring-offset-2">Continue to identity</a>
            <p class="text-sm text-gray-700">This sends you to the authorize URL above. identity sends you back here with a code, and the rest of the steps run straight away.</p>
        </div>
    @endif
</section>

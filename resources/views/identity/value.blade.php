@if (is_string($value) || is_int($value) || is_float($value))
    <span class="font-mono break-all">{{ $value }}</span>
@elseif (is_bool($value))
    <span class="font-mono">{{ $value ? 'true' : 'false' }}</span>
@elseif ($value === null)
    <span class="text-gray-500">nothing</span>
@else
    <pre class="font-mono text-xs whitespace-pre-wrap break-all">{{ json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
@endif

@props(['data', 'what' => 'this'])
@if (! ($data['configured'] ?? true))
    <p class="text-ink-2">No Google OAuth client file found. See <a href="{{ route('settings') }}" class="underline">Settings</a>.</p>
@elseif (! empty($data['missing_scope']))
    <p class="text-ink-2">Google is connected without Gmail access. <a href="{{ route('google.connect') }}" class="text-s1 underline">Reconnect</a> and allow Gmail (read-only).</p>
@else
    <p class="text-ink-2">Connect Google to show {{ $what }} here.</p>
    <a href="{{ route('google.connect') }}" class="mt-3 inline-flex items-center gap-2 rounded-md bg-raised border border-line px-3 py-1.5 hover:border-axis">Connect Google (read-only)</a>
@endif

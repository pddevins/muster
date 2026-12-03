@extends('layouts.app')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight mb-6">Settings</h1>

    @if (session('status'))<div class="mb-4 rounded-md border border-good/40 bg-good/10 px-4 py-2 text-good-text">✓ {{ session('status') }}</div>@endif
    @if (session('error'))<div class="mb-4 rounded-md border border-critical/40 bg-critical/10 px-4 py-2 text-critical-text">⚠ {{ session('error') }}</div>@endif

    <div class="grid gap-4 xl:grid-cols-2">
        @if (in_array('google', $plugins, true))
        <section class="rounded-xl bg-surface border border-line p-4">
            <h2 class="text-xs uppercase tracking-wider text-ink-2 mb-3">Google (read-only)</h2>
            @if (! $google->clientConfigured())
                <p class="text-ink-2">No OAuth client file at <code class="font-mono text-xs">{{ config('muster.google.client_file') }}</code>. Set <code class="font-mono text-xs">GOOGLE_CLIENT_FILE</code> in <code class="font-mono text-xs">.env</code> to a Desktop-app client JSON.</p>
            @elseif ($google->connected())
                <p>Connected as <span class="font-medium">{{ $google->account() ?? 'unknown account' }}</span>.</p>
                <ul class="mt-2 text-xs text-ink-2 space-y-0.5">
                    @foreach ($google->scopes() as $scope)<li class="font-mono">{{ $scope }}</li>@endforeach
                </ul>
                <div class="mt-4 flex gap-2">
                    <a href="{{ route('google.connect') }}" class="rounded-md bg-raised border border-line px-3 py-1.5 hover:border-axis">Reconnect</a>
                    <form method="post" action="{{ route('google.disconnect') }}">@csrf<button class="rounded-md border border-critical/50 text-critical-text px-3 py-1.5 hover:bg-critical/10">Disconnect and revoke</button></form>
                </div>
            @else
                <p class="text-ink-2">Not connected. Muster asks for Calendar and Gmail <span class="text-ink">read-only</span> access. The token is stored encrypted in <code class="font-mono text-xs">storage/app/private</code>.</p>
                <a href="{{ route('google.connect') }}" class="mt-4 inline-block rounded-md bg-raised border border-line px-3 py-1.5 hover:border-axis">Connect Google</a>
            @endif
        </section>
        @endif

        <section class="rounded-xl bg-surface border border-line p-4">
            <h2 class="text-xs uppercase tracking-wider text-ink-2 mb-3">Notifications (ntfy)</h2>
            @if ($ntfy->configured())
                <p class="text-ink-2">Sending to <span class="font-mono text-xs">{{ config('muster.ntfy.server') }}/{{ \Illuminate\Support\Str::mask(config('muster.ntfy.topic'), '•', 3) }}</span>.</p>
                <ul class="mt-2 text-ink-2 space-y-0.5">
                    <li>{{ config('muster.ntfy.alerts') ? '✓' : '○' }} Alerts every 5 minutes: a service down for {{ config('muster.ntfy.down_after') }} checks in a row{{ in_array('proxmox', $plugins, true) ? ', Proxmox problems' : '' }}{{ in_array('google', $plugins, true) ? ', new interview or rejection mail' : '' }}</li>
                    <li>{{ config('muster.ntfy.digest_at') ? '✓ Morning digest at '.config('muster.ntfy.digest_at') : '○ Morning digest off' }}</li>
                </ul>
                <p class="mt-2 text-xs text-ink-3">Change with MUSTER_ALERTS and MUSTER_DIGEST_AT in .env, then bin/deploy.</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <form method="post" action="{{ route('ntfy.test') }}">@csrf<button class="rounded-md bg-raised border border-line px-3 py-1.5 hover:border-axis">Send a test</button></form>
                    <form method="post" action="{{ route('ntfy.digest') }}">@csrf<button class="rounded-md bg-raised border border-line px-3 py-1.5 hover:border-axis">Send today's digest now</button></form>
                </div>
            @else
                <p class="text-ink-2">Set NTFY_TOPIC in .env to turn on alerts and the digest.</p>
            @endif
        </section>

        <section class="rounded-xl bg-surface border border-line p-4">
            <h2 class="text-xs uppercase tracking-wider text-ink-2 mb-3">Caches</h2>
            <p class="text-ink-2">Service checks are cached for a minute and Google data for {{ config('muster.google.cache_minutes') }} minutes. Files and git are read live.</p>
            <form method="post" action="{{ route('refresh') }}" class="mt-4">@csrf<button class="rounded-md bg-raised border border-line px-3 py-1.5 hover:border-axis">Clear caches now</button></form>
        </section>

        <section class="rounded-xl bg-surface border border-line p-4 xl:col-span-2">
            <h2 class="text-xs uppercase tracking-wider text-ink-2 mb-1">Project registry</h2>
            <p class="text-ink-2 mb-3">One YAML file per project in <code class="font-mono text-xs select-all">{{ $registryPath }}</code>. Widget types: {{ implode(', ', $types) }}. Plugins on: {{ $plugins ? implode(', ', $plugins) : 'none' }} (<code class="font-mono text-xs">MUSTER_PLUGINS</code>). Run <code class="font-mono text-xs">php artisan muster:check</code> after editing.</p>
            <table class="w-full text-left">
                <thead class="text-xs text-ink-3"><tr><th class="font-normal pb-1">Project</th><th class="font-normal pb-1">File</th><th class="font-normal pb-1">Status</th><th class="font-normal pb-1">Widgets</th><th class="font-normal pb-1">Problems</th></tr></thead>
                <tbody>
                @foreach ($projects as $p)
                    <tr class="border-t border-line align-top">
                        <td class="py-1.5 pr-3"><span class="inline-block size-2 rounded-full mr-1.5" style="background: {{ $p->color }}"></span>{{ $p->name }}</td>
                        <td class="py-1.5 pr-3 font-mono text-xs text-ink-2">{{ basename($p->file) }}</td>
                        <td class="py-1.5 pr-3 text-ink-2">{{ $p->status }}</td>
                        <td class="py-1.5 pr-3 text-ink-2">{{ implode(', ', array_column($p->widgets, 'type')) ?: 'none' }}</td>
                        <td class="py-1.5 {{ $p->problems ? 'text-warning' : 'text-ink-3' }}">{{ $p->problems ? implode(' ', $p->problems) : 'none' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>
    </div>
@endsection

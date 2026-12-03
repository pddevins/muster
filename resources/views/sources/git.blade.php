<div class="space-y-3">
    @foreach ($data['repos'] as $repo)
        <div class="{{ $loop->first ? '' : 'border-t border-line pt-3' }}">
            @if (! empty($repo['error']))
                <div class="font-medium">{{ $repo['name'] }}</div><div class="text-xs text-ink-2">{{ $repo['error'] }}</div>
            @else
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <span class="font-medium">{{ $repo['name'] }}</span>
                    <span class="font-mono text-xs text-ink-2">⎇ {{ $repo['branch'] }}</span>
                    @if ($repo['dirty'])<span class="text-xs text-warning">● {{ $repo['dirty'] }} uncommitted</span>@else<span class="text-xs text-good-text">✓ clean</span>@endif
                    @if ($repo['ahead'])<span class="text-xs text-s1">↑ {{ $repo['ahead'] }} to push</span>@endif
                    @if ($repo['behind'])<span class="text-xs text-s2">↓ {{ $repo['behind'] }} behind</span>@endif
                    @if (! $repo['has_upstream'] && $mode === 'full')<span class="text-xs text-ink-3">no upstream</span>@endif
                </div>
                <div class="mt-1 text-ink-2 truncate"><span class="font-mono text-xs text-ink-3">{{ $repo['hash'] }}</span> {{ $repo['subject'] }}</div>
                <div class="text-xs text-ink-3">{{ $repo['date'] ? \Carbon\Carbon::parse($repo['date'])->diffForHumans() : 'no commits' }} · {{ $repo['commits_7d'] }} commits this week
                    @if ($mode === 'full' && $repo['remote']) · <span class="font-mono">{{ $repo['remote'] }}</span>@endif</div>
            @endif
        </div>
    @endforeach
</div>

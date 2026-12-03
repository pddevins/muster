<ul class="space-y-1">
    @foreach ($data['files'] as $f)
        <li class="flex justify-between gap-3">
            @if (str_ends_with($f['path'], '.md') && $project->path && str_starts_with($data['root'], $project->path))
                <a href="{{ route('doc', ['slug' => $project->slug, 'f' => ltrim(substr($data['root'], strlen($project->path)).'/'.$f['path'], '/')]) }}" class="font-mono text-xs truncate hover:underline">{{ $f['path'] }}</a>
            @else
                <span class="font-mono text-xs truncate">{{ $f['path'] }}</span>
            @endif
            <span class="text-xs text-ink-3 shrink-0">{{ \Carbon\Carbon::createFromTimestamp($f['mtime'])->diffForHumans(short: true) }}</span>
        </li>
    @endforeach
</ul>

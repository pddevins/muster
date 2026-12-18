<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <title>{{ isset($title) ? $title.' · ' : '' }}Muster</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="manifest" href="/manifest.webmanifest">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen font-sans antialiased text-sm">
<div class="flex min-h-screen">
    {{-- Sidebar (large screens) --}}
    <aside class="hidden lg:flex w-60 shrink-0 flex-col border-r border-line bg-page sticky top-0 h-screen">
        <a href="{{ route('home') }}" wire:navigate class="flex items-center gap-2 px-5 h-14 border-b border-line">
            <img src="/favicon.svg" alt="" class="size-6">
            <span class="font-semibold tracking-tight">Muster</span>
        </a>
        <button type="button" onclick="window.dispatchEvent(new CustomEvent('open-search'))"
                class="mx-3 mt-3 flex items-center gap-2 rounded-md border border-line bg-surface px-2.5 py-1.5 text-ink-3 hover:text-ink-2 hover:border-axis">
            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.45 4.39l3.08 3.08a.75.75 0 11-1.06 1.06l-3.08-3.08A7 7 0 012 9z"/></svg>
            Search <kbd class="ml-auto rounded border border-line px-1 text-[10px]">Ctrl K</kbd>
        </button>
        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5">
            <a href="{{ route('home') }}" wire:navigate
               class="flex items-center gap-2 rounded-md px-2 py-1.5 {{ request()->routeIs('home') ? 'bg-raised text-ink' : 'text-ink-2 hover:text-ink hover:bg-surface' }}">
                <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M3 3h6v6H3zM11 3h6v6h-6zM3 11h6v6H3zM11 11h6v6h-6z"/></svg>
                Overview
            </a>
            @foreach ($nav as $group => $projects)
                <div>
                    <div class="px-2 mb-1 text-[11px] uppercase tracking-wider text-ink-3">{{ $group }}</div>
                    @foreach ($projects as $p)
                        @php $active = request()->routeIs('project') && request()->route('slug') === $p->slug; @endphp
                        <a href="{{ route('project', $p->slug) }}" wire:navigate
                           class="flex items-center gap-2 rounded-md px-2 py-1.5 {{ $active ? 'bg-raised text-ink' : 'text-ink-2 hover:text-ink hover:bg-surface' }}">
                            <span class="size-2 rounded-full shrink-0" style="background: {{ $p->color }}"></span>
                            <span class="truncate">{{ $p->name }}</span>
                            @if ($p->status === 'paused')<span class="ml-auto text-[10px] text-ink-3">paused</span>@endif
                            @if ($p->problems)<span class="ml-auto text-[10px] text-warning" title="{{ implode("\n", $p->problems) }}">!</span>@endif
                        </a>
                        @foreach ($navChildren->get($p->slug, []) as $c)
                            @php $active = request()->routeIs('project') && request()->route('slug') === $c->slug; @endphp
                            <a href="{{ route('project', $c->slug) }}" wire:navigate
                               class="ml-4 flex items-center gap-2 rounded-md border-l border-line px-2 py-1 {{ $active ? 'bg-raised text-ink' : 'text-ink-2 hover:text-ink hover:bg-surface' }}">
                                <span class="truncate">{{ $c->name }}</span>
                                @if ($c->status === 'paused')<span class="ml-auto text-[10px] text-ink-3">paused</span>@endif
                                @if ($c->problems)<span class="ml-auto text-[10px] text-warning" title="{{ implode("\n", $c->problems) }}">!</span>@endif
                            </a>
                        @endforeach
                    @endforeach
                </div>
            @endforeach
        </nav>
        <a href="{{ route('settings') }}" wire:navigate class="flex items-center gap-2 px-5 h-12 border-t border-line text-ink-2 hover:text-ink">
            <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.3 2h3.4l.5 2.3 1.4.8 2.2-.8 1.7 2.9-1.7 1.6v1.6l1.7 1.6-1.7 2.9-2.2-.8-1.4.8-.5 2.3H8.3l-.5-2.3-1.4-.8-2.2.8-1.7-2.9 1.7-1.6V9.2L2.5 7.6l1.7-2.9 2.2.8 1.4-.8zM10 13a3 3 0 100-6 3 3 0 000 6z"/></svg>
            Settings
            @if ($navProblems)<span class="ml-auto rounded bg-warning/15 text-warning px-1.5 text-[11px]">{{ $navProblems }}</span>@endif
        </a>
    </aside>

    <div class="flex-1 min-w-0">
        {{-- Top bar with project selector (small screens) --}}
        <header class="lg:hidden flex items-center gap-3 px-4 h-14 border-b border-line sticky top-0 bg-page z-10">
            <a href="{{ route('home') }}"><img src="/favicon.svg" alt="Muster" class="size-6"></a>
            <select aria-label="Project" class="flex-1 bg-surface border border-line rounded-md px-2 py-1.5"
                    onchange="if (this.value) window.location = this.value">
                <option value="{{ route('home') }}">Overview</option>
                @foreach ($nav as $group => $projects)
                    <optgroup label="{{ $group }}">
                        @foreach ($projects as $p)
                            <option value="{{ route('project', $p->slug) }}" @selected(request()->route('slug') === $p->slug)>{{ $p->name }}</option>
                            @foreach ($navChildren->get($p->slug, []) as $c)
                                <option value="{{ route('project', $c->slug) }}" @selected(request()->route('slug') === $c->slug)>&nbsp;&nbsp;&nbsp;{{ $p->name }} / {{ $c->name }}</option>
                            @endforeach
                        @endforeach
                    </optgroup>
                @endforeach
                <option value="{{ route('settings') }}" @selected(request()->routeIs('settings'))>Settings</option>
            </select>
            <button type="button" onclick="window.dispatchEvent(new CustomEvent('open-search'))" class="rounded-md border border-line p-1.5 text-ink-2" aria-label="Search">
                <svg class="size-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 100 11 5.5 5.5 0 000-11zM2 9a7 7 0 1112.45 4.39l3.08 3.08a.75.75 0 11-1.06 1.06l-3.08-3.08A7 7 0 012 9z"/></svg>
            </button>
        </header>

        <main class="px-4 sm:px-6 lg:px-8 py-6 max-w-[1500px]">
            {{ $slot ?? '' }}
            @yield('content')
        </main>
    </div>
</div>
<livewire:search />
@livewireScripts
</body>
</html>

@extends('layouts.app')

@section('content')
    <div class="mb-4 flex flex-wrap items-center gap-2 text-ink-2">
        <a href="{{ route('project', $project->slug) }}" wire:navigate class="hover:text-ink">{{ $project->name }}</a>
        <span>/</span><span class="font-mono text-xs text-ink">{{ $relative }}</span>
        <span class="ml-auto text-xs">changed {{ \Carbon\Carbon::createFromTimestamp($modified)->diffForHumans() }}</span>
    </div>
    <article id="doc" class="prose-dark max-w-4xl rounded-xl bg-surface border border-line px-6 py-4">{!! $html !!}</article>

    @if (request('q'))
        {{-- Highlight the search term from Ctrl+K and scroll to the first hit. --}}
        <script>
            (() => {
                const q = @json((string) request('q')).toLowerCase();
                const root = document.getElementById('doc');
                const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
                const nodes = [];
                while (walker.nextNode()) if (walker.currentNode.nodeValue.toLowerCase().includes(q)) nodes.push(walker.currentNode);
                for (const node of nodes) {
                    const frag = document.createDocumentFragment();
                    let text = node.nodeValue, i;
                    while ((i = text.toLowerCase().indexOf(q)) !== -1) {
                        frag.append(text.slice(0, i));
                        const m = document.createElement('mark');
                        m.className = 'search-hit';
                        m.textContent = text.slice(i, i + q.length);
                        frag.append(m);
                        text = text.slice(i + q.length);
                    }
                    frag.append(text);
                    node.replaceWith(frag);
                }
                root.querySelector('mark.search-hit')?.scrollIntoView({ block: 'center' });
            })();
        </script>
    @endif
@endsection

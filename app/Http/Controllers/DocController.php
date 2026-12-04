<?php

namespace App\Http\Controllers;

use App\Muster\ProjectRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Renders a markdown file from inside a project's folder (evaluation reports,
 * plans). Refuses anything outside the project path or not ending in .md.
 */
class DocController extends Controller
{
    public function __invoke(Request $request, string $slug, ProjectRegistry $registry)
    {
        $project = $registry->find($slug) ?? abort(404);
        abort_unless($project->pathExists(), 404);

        $root = realpath($project->path);
        $file = realpath($root.'/'.ltrim((string) $request->query('f'), '/'));
        abort_unless($file && str_starts_with($file, $root.'/') && str_ends_with($file, '.md') && is_file($file), 404);

        return view('doc', [
            'project' => $project,
            'relative' => substr($file, strlen($root) + 1),
            'html' => Str::markdown(file_get_contents($file), ['html_input' => 'escape', 'allow_unsafe_links' => false]),
            'modified' => filemtime($file),
            'siblings' => $this->siblings($root, $file),
        ]);
    }

    /**
     * The other markdown files in the same folder, for reading through a folder
     * without going back to the project page.
     *
     * @return list<array{name: string, f: string, current: bool}>
     */
    private function siblings(string $root, string $file): array
    {
        $dir = dirname($file);
        $names = array_map('basename', glob($dir.'/*.md') ?: []);
        natcasesort($names);
        $prefix = $dir === $root ? '' : substr($dir, strlen($root) + 1).'/';

        return count($names) < 2 ? [] : array_values(array_map(fn ($n) => [
            'name' => $n,
            'f' => $prefix.$n,
            'current' => $dir.'/'.$n === $file,
        ], $names));
    }
}

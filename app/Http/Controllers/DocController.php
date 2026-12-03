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
        ]);
    }
}

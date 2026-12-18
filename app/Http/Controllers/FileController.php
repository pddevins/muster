<?php

namespace App\Http\Controllers;

use App\Muster\ProjectFiles;
use App\Muster\ProjectRegistry;
use Illuminate\Http\Request;

/**
 * Serves an image, PDF or text file from inside a project's folder, for the
 * pinned and files widgets. Refuses anything outside the project path and any
 * type not in ProjectFiles::TYPES. `?preview=1` sends a downscaled copy of a
 * large image.
 */
class FileController extends Controller
{
    public function __invoke(Request $request, string $slug, ProjectRegistry $registry)
    {
        $project = $registry->find($slug) ?? abort(404);
        $file = ProjectFiles::resolve($project, (string) $request->query('f')) ?? abort(404);

        $serve = $request->boolean('preview') ? ProjectFiles::preview($file) : $file;
        $mime = $serve === $file ? ProjectFiles::mime($file) : 'image/jpeg';
        $headers = ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-cache'];
        if (str_starts_with($mime, 'text/')) {
            $headers['Content-Security-Policy'] = "default-src 'none'; sandbox";
        }

        return response()->file($serve, $headers);
    }
}

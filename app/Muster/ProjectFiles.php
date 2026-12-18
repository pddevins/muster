<?php

namespace App\Muster;

use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Files inside a project folder that the browser may open directly: images,
 * PDFs and plain text. Shared by the file route and the widgets that link to it.
 */
class ProjectFiles
{
    /** Extension => [kind, MIME type]. SVG is left out: it can carry script. */
    public const TYPES = [
        'jpg' => ['image', 'image/jpeg'],
        'jpeg' => ['image', 'image/jpeg'],
        'png' => ['image', 'image/png'],
        'gif' => ['image', 'image/gif'],
        'webp' => ['image', 'image/webp'],
        'avif' => ['image', 'image/avif'],
        'pdf' => ['pdf', 'application/pdf'],
        'txt' => ['text', 'text/plain; charset=utf-8'],
        'md' => ['markdown', 'text/plain; charset=utf-8'],
        'csv' => ['text', 'text/plain; charset=utf-8'],
        'tsv' => ['text', 'text/plain; charset=utf-8'],
        'json' => ['text', 'text/plain; charset=utf-8'],
    ];

    /** Images bigger than this get a downscaled preview for inline display. */
    public const PREVIEW_OVER_BYTES = 1_500_000;

    public const PREVIEW_MAX_PX = 1800;

    /** image, pdf, text, markdown, or null for anything the browser shouldn't open. */
    public static function kind(string $path): ?string
    {
        return self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))][0] ?? null;
    }

    public static function mime(string $path): ?string
    {
        return self::TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))][1] ?? null;
    }

    /**
     * The real path of a file inside the project folder, or null when it's
     * missing, outside the folder, or not a type the browser may open.
     */
    public static function resolve(Project $project, string $relative): ?string
    {
        if (! $project->pathExists()) {
            return null;
        }
        $root = realpath($project->path);
        $file = realpath($root.'/'.ltrim($relative, '/'));

        return $file && str_starts_with($file, $root.'/') && is_file($file) && self::kind($file) !== null ? $file : null;
    }

    /**
     * A path relative to the project folder, for links, or null when the file
     * sits outside it (the file route won't serve it).
     */
    public static function relative(Project $project, string $file): ?string
    {
        $root = $project->path ? realpath($project->path) : false;
        $real = realpath($file);

        return $root && $real && str_starts_with($real, $root.'/') ? substr($real, strlen($root) + 1) : null;
    }

    /**
     * A smaller JPEG of a large image, made once with ImageMagick and kept in
     * storage. Falls back to the original when the image is small, ImageMagick
     * is missing, or the conversion fails.
     */
    public static function preview(string $file): string
    {
        if (self::kind($file) !== 'image' || filesize($file) <= self::PREVIEW_OVER_BYTES) {
            return $file;
        }
        $dir = storage_path('app/private/previews');
        $out = $dir.'/'.sha1($file.'|'.filemtime($file).'|'.filesize($file)).'.jpg';
        if (is_file($out)) {
            return $out;
        }
        try {
            is_dir($dir) || mkdir($dir, 0700, true);
            $tmp = $out.'.'.getmypid().'.tmp.jpg';
            $max = self::PREVIEW_MAX_PX;
            foreach (['magick', 'convert'] as $bin) {
                $r = Process::timeout(60)->run([$bin, $file.'[0]', '-auto-orient', '-resize', "{$max}x{$max}>", '-strip', '-quality', '85', $tmp]);
                if ($r->successful() && is_file($tmp) && filesize($tmp) > 0) {
                    rename($tmp, $out);

                    return $out;
                }
            }
            @unlink($tmp);
        } catch (Throwable) {
            // No ImageMagick: the original works, just slower.
        }

        return $file;
    }
}

<?php

namespace App\Muster\Sources;

use App\Muster\Project;
use App\Muster\ProjectFiles;
use App\Muster\ProjectRegistry;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * A few named files shown inline, side by side: images as pictures, text and
 * markdown as their contents. For the reference material a project revolves
 * around (a painting and its verse, a floor plan and its spec).
 */
class PinnedSource implements Source
{
    /** Text past this is cut, with a link to the whole file. */
    private const MAX_TEXT_BYTES = 200_000;

    public static function type(): string
    {
        return 'pinned';
    }

    public function title(array $options): string
    {
        return 'Pinned';
    }

    public function snapshot(Project $project, array $options): array
    {
        $names = array_values(array_filter(array_map('strval', (array) ($options['files'] ?? []))));
        if (! $names) {
            throw new RuntimeException('Add a `files:` list of the files to show.');
        }

        $items = [];
        foreach ($names as $name) {
            $file = ProjectRegistry::expandPath($name, $options['path'] ?? $project->path);
            if (! is_file($file)) {
                throw new RuntimeException("File not found: {$name}");
            }
            $kind = ProjectFiles::kind($file);
            if ($kind === null || $kind === 'pdf') {
                throw new RuntimeException("Can't show {$name} inline: use an image, .txt or .md file.");
            }
            $item = [
                'name' => basename($file),
                'kind' => $kind,
                'link' => ProjectFiles::relative($project, $file),
                'mtime' => filemtime($file),
            ];
            if ($kind !== 'image') {
                $text = (string) file_get_contents($file, length: self::MAX_TEXT_BYTES + 1);
                $item['truncated'] = strlen($text) > self::MAX_TEXT_BYTES;
                $text = mb_scrub(substr($text, 0, self::MAX_TEXT_BYTES), 'UTF-8');
                $item['text'] = $kind === 'text' ? $text : null;
                $item['html'] = $kind === 'markdown' ? Str::markdown($text, ['html_input' => 'escape', 'allow_unsafe_links' => false]) : null;
            }
            $items[] = $item;
        }

        return ['items' => $items];
    }
}

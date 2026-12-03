<?php

namespace App\Muster\Sources;

use App\Muster\Project;

/**
 * A snapshot source turns some files, a repo or an API into data for one widget.
 * Each type has a view at resources/views/sources/<type>.blade.php that renders
 * the data in two modes: "card" (overview grid) and "full" (project page).
 */
interface Source
{
    /** The `type:` value used in project YAML. */
    public static function type(): string;

    /** Default widget title when the YAML gives none. */
    public function title(array $options): string;

    /**
     * Build the widget's data. Throw on failure: the caller turns the
     * exception message into an inline error on the widget.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Project $project, array $options): array;
}

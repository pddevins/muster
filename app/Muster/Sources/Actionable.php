<?php

namespace App\Muster\Sources;

use App\Muster\Project;

/**
 * A source whose widget offers buttons that change something. Every action
 * must re-derive what it's allowed to do from fresh server-side data, never
 * from what the browser sends beyond an identifier.
 */
interface Actionable
{
    /**
     * @return string a one-line confirmation for the widget, or '' for none (the widget shows the change itself)
     *
     * @throws \RuntimeException with a message the widget shows as an error
     */
    public function act(Project $project, array $options, string $action, array $payload): string;
}

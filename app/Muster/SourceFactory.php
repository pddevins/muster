<?php

namespace App\Muster;

use App\Muster\Sources;
use App\Plugins\Plugins;
use Illuminate\Support\Facades\Log;
use Throwable;

class SourceFactory
{
    /** Always available. Plugin types are added by App\Plugins\Plugins. */
    public const CORE = [
        Sources\ChecklistSource::class,
        Sources\PhaseTableSource::class,
        Sources\GitSource::class,
        Sources\EndpointsSource::class,
        Sources\RecentFilesSource::class,
        Sources\DocsSource::class,
        Sources\TriageSource::class,
        Sources\PinnedSource::class,
        Sources\FilesSource::class,
    ];

    /** @var array<string, class-string<Sources\Source>> */
    private array $map = [];

    public function __construct()
    {
        $plugins = collect(Plugins::enabled())->flatMap(fn ($p) => Plugins::SOURCES[$p]);
        foreach ([...self::CORE, ...$plugins] as $class) {
            $this->map[$class::type()] = $class;
        }
    }

    public function has(string $type): bool
    {
        return isset($this->map[$type]);
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_keys($this->map);
    }

    public function make(string $type): Sources\Source
    {
        return app($this->map[$type]);
    }

    /**
     * Run one widget. Never throws: failures come back as ['error' => ...].
     *
     * @return array{type: string, title: string, options: array, data: array|null, error: string|null}
     */
    public function run(Project $project, array $widget): array
    {
        $source = $this->make($widget['type']);
        $options = $this->options($project, $widget);

        $result = [
            'type' => $widget['type'],
            'title' => (string) ($widget['title'] ?? $source->title($options)),
            'options' => $options,
            'data' => null,
            'error' => null,
        ];

        try {
            $result['data'] = $source->snapshot($project, $options);
        } catch (Throwable $e) {
            Log::warning("Widget {$widget['type']} on {$project->slug} failed", ['exception' => $e]);
            $result['error'] = $e->getMessage();
        }

        return $result;
    }

    /**
     * Every widget of one type across the registry (archived projects skipped).
     *
     * @return list<array{0: Project, 1: array}>
     */
    public function widgetsOfType(string $type): array
    {
        $out = [];
        foreach (app(ProjectRegistry::class)->visible() as $p) {
            foreach ($p->widgets as $w) {
                if ($w['type'] === $type) {
                    $out[] = [$p, $w];
                }
            }
        }

        return $out;
    }

    /** A widget's YAML with its path resolved: widgets inherit the project path unless they set their own. */
    public function options(Project $project, array $widget): array
    {
        $widget['path'] = isset($widget['path'])
            ? ProjectRegistry::expandPath((string) $widget['path'], $project->path)
            : $project->path;

        return $widget;
    }

    /**
     * The widgets shown on a project's overview card: those marked `card: true`,
     * or the first widget when none are marked.
     *
     * @return list<int> indexes into $project->widgets
     */
    public function cardWidgets(Project $project): array
    {
        $marked = array_keys(array_filter($project->widgets, fn ($w) => ! empty($w['card'])));

        return $marked ?: ($project->widgets ? [0] : []);
    }
}

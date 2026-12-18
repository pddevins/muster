<?php

namespace App\Muster;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads the project registry: one YAML file per project in config('muster.registry').
 * Files whose name starts with "_" are ignored, so templates can live alongside.
 * Read on every request, so a file an agent drops in shows up on the next page load.
 */
class ProjectRegistry
{
    public const STATUSES = ['active', 'paused', 'archived'];

    /** @var Collection<int, Project>|null */
    private ?Collection $cache = null;

    public function __construct(private readonly SourceFactory $sources) {}

    /** @return Collection<int, Project> */
    public function all(): Collection
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $dir = config('muster.registry');
        $files = glob(rtrim($dir, '/').'/*.{yml,yaml}', GLOB_BRACE) ?: [];

        $projects = collect($files)
            ->reject(fn (string $f) => str_starts_with(basename($f), '_'))
            ->map(fn (string $f) => $this->load($f))
            ->sortBy([['order', 'asc'], ['name', 'asc']])
            ->values();

        return $this->cache = $this->checkParents($projects);
    }

    /**
     * Visible projects, sub-projects included. A sub-project whose parent is
     * archived is hidden along with it.
     *
     * @return Collection<int, Project>
     */
    public function visible(): Collection
    {
        $archived = $this->all()->reject->isVisible()->pluck('slug')->all();

        return $this->all()
            ->filter(fn (Project $p) => $p->isVisible() && ! in_array($p->parent, $archived, true))
            ->values();
    }

    /**
     * Visible projects that aren't sub-projects: what the overview and sidebar list.
     *
     * @return Collection<int, Project>
     */
    public function topLevel(): Collection
    {
        return $this->visible()->whereNull('parent')->values();
    }

    /**
     * A project's sub-projects, archived ones left out.
     *
     * @return Collection<int, Project>
     */
    public function children(string $slug): Collection
    {
        return $this->all()->filter(fn (Project $p) => $p->parent === $slug && $p->isVisible())->values();
    }

    /** @return Collection<int, Project> */
    public function archived(): Collection
    {
        return $this->all()->reject->isVisible()->values();
    }

    /** Drop this request's copy, after a registry file changed. */
    public function forget(): void
    {
        $this->cache = null;
    }

    /**
     * Top-level projects by sidebar group. Sub-projects are listed under their parent.
     *
     * @return Collection<string, Collection<int, Project>>
     */
    public function grouped(): Collection
    {
        return $this->topLevel()->groupBy('group');
    }

    public function find(string $slug): ?Project
    {
        return $this->all()->firstWhere('slug', $slug);
    }

    public function load(string $file): Project
    {
        $problems = [];
        $slug = Str::slug(pathinfo($file, PATHINFO_FILENAME));

        try {
            $data = Yaml::parseFile($file);
        } catch (ParseException $e) {
            $data = [];
            $problems[] = 'YAML does not parse: '.$e->getMessage();
        }

        if (! is_array($data)) {
            $data = [];
            $problems[] = 'File is not a YAML mapping.';
        }

        if (empty($data['name'])) {
            $problems[] = 'Missing `name`.';
        }

        $colors = config('muster.colors');
        $colorName = (string) ($data['color'] ?? '');
        if ($colorName !== '' && ! isset($colors[$colorName])) {
            $problems[] = "Unknown color `{$colorName}`. Use one of: ".implode(', ', array_keys($colors)).'.';
        }
        $color = $colors[$colorName] ?? array_values($colors)[abs(crc32($slug)) % count($colors)];

        $status = (string) ($data['status'] ?? 'active');
        if (! in_array($status, self::STATUSES, true)) {
            $problems[] = "Unknown status `{$status}`. Use one of: ".implode(', ', self::STATUSES).'.';
            $status = 'active';
        }

        $path = isset($data['path']) ? self::expandPath((string) $data['path'], base_path()) : null;
        if ($path !== null && ! is_dir($path)) {
            $problems[] = "Path does not exist: {$path}";
        }

        $widgets = [];
        foreach ((array) ($data['widgets'] ?? []) as $i => $widget) {
            if (! is_array($widget) || empty($widget['type'])) {
                $problems[] = "Widget #{$i} has no `type`.";

                continue;
            }
            if (! $this->sources->has($widget['type'])) {
                $plugin = \App\Plugins\Plugins::owning($widget['type']);
                $problems[] = $plugin
                    ? "Widget #{$i} (`{$widget['type']}`) needs the {$plugin} plugin: add it to MUSTER_PLUGINS in .env."
                    : "Widget #{$i} has unknown type `{$widget['type']}`. Known: ".implode(', ', $this->sources->types()).'.';

                continue;
            }
            $widgets[] = $widget;
        }

        // `recent-files` is the fallback for a project with nothing else to show,
        // not a widget to list beside others.
        $others = array_filter($widgets, fn ($w) => $w['type'] !== 'recent-files');
        if ($others && count($others) < count($widgets)) {
            $problems[] = '`recent-files` only shows on a project with no other widgets: remove it.';
            $widgets = array_values($others);
        }
        if (! $widgets && $path !== null && is_dir($path)) {
            $widgets[] = ['type' => 'recent-files'];
        }

        $parent = isset($data['parent']) && (string) $data['parent'] !== '' ? Str::slug((string) $data['parent']) : null;

        $links = collect((array) ($data['links'] ?? []))
            ->filter(fn ($l) => is_array($l) && ! empty($l['url']))
            ->map(fn ($l) => ['label' => (string) ($l['label'] ?? $l['url']), 'url' => (string) $l['url']])
            ->values()
            ->all();

        return new Project(
            slug: $slug,
            name: (string) ($data['name'] ?? $slug),
            group: (string) ($data['group'] ?? 'Other'),
            color: $color,
            order: (int) ($data['order'] ?? 100),
            status: $status,
            description: isset($data['description']) ? (string) $data['description'] : null,
            path: $path,
            links: $links,
            widgets: $widgets,
            file: $file,
            problems: $problems,
            parent: $parent,
        );
    }

    /**
     * A `parent:` must name another top-level project: one level of nesting.
     * A bad one is reported and dropped, so the project shows at the top level.
     *
     * @param  Collection<int, Project>  $projects
     * @return Collection<int, Project>
     */
    private function checkParents(Collection $projects): Collection
    {
        $bySlug = $projects->keyBy('slug');

        return $projects->map(function (Project $p) use ($bySlug) {
            if ($p->parent === null) {
                return $p;
            }
            $parent = $bySlug->get($p->parent);
            $problem = match (true) {
                $p->parent === $p->slug => 'A project can\'t be its own `parent`.',
                $parent === null => "Unknown `parent` `{$p->parent}`: use the slug (file name) of another project.",
                $parent->parent !== null => "`parent` `{$p->parent}` is itself a sub-project. Sub-projects nest one level deep.",
                default => null,
            };

            return $problem === null ? $p : $p->with(['parent' => null, 'problems' => [...$p->problems, $problem]]);
        })->values();
    }

    /**
     * Expand "~/" and resolve a path relative to a base directory.
     */
    /** The user's home folder, for "~" in paths. */
    public static function home(): string
    {
        return rtrim((string) ($_SERVER['HOME'] ?? getenv('HOME') ?: (function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['dir'] ?? '') : '')), '/');
    }

    public static function expandPath(string $path, ?string $base = null): string
    {
        $home = self::home();
        if ($path === '~' || str_starts_with($path, '~/')) {
            $path = $home.substr($path, 1);
        }
        if ($base !== null && ! str_starts_with($path, '/')) {
            $path = rtrim($base, '/').'/'.$path;
        }

        return rtrim($path, '/') ?: '/';
    }
}

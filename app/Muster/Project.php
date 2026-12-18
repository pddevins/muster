<?php

namespace App\Muster;

/**
 * One entry from the project registry (projects/<slug>.yml).
 */
final class Project
{
    /**
     * @param  array<int, array<string, mixed>>  $widgets
     * @param  array<int, array{label: string, url: string}>  $links
     */
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly string $group,
        public readonly string $color,
        public readonly int $order,
        public readonly string $status,
        public readonly ?string $description,
        public readonly ?string $path,
        public readonly array $links,
        public readonly array $widgets,
        public readonly string $file,
        public readonly array $problems = [],
        public readonly ?string $parent = null,
    ) {}

    /** A copy with some fields changed (named like the constructor's arguments). */
    public function with(array $changes): self
    {
        return new self(...array_merge(get_object_vars($this), $changes));
    }

    public function isVisible(): bool
    {
        return $this->status !== 'archived';
    }

    public function pathExists(): bool
    {
        return $this->path !== null && is_dir($this->path);
    }
}

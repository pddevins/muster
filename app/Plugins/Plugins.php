<?php

namespace App\Plugins;

/**
 * Optional integrations. Each is off until it's listed in MUSTER_PLUGINS
 * (comma separated), so a fresh install needs no Google project, no job
 * tracker and no Proxmox host. The core widgets (checklist, phases, git,
 * endpoints, recent-files) are always on.
 */
class Plugins
{
    /** plugin => the widget types it adds */
    public const SOURCES = [
        'google' => [Google\CalendarSource::class, Google\GmailSource::class, Google\ShipmentsSource::class],
        'career-ops' => [CareerOps\CareerOpsSource::class],
        'proxmox' => [Proxmox\ProxmoxSource::class],
    ];

    /** @return list<string> */
    public static function enabled(): array
    {
        return array_values(array_intersect(array_keys(self::SOURCES), (array) config('muster.plugins', [])));
    }

    public static function on(string $plugin): bool
    {
        return in_array($plugin, self::enabled(), true);
    }

    /** The plugin a widget type belongs to, enabled or not. */
    public static function owning(string $type): ?string
    {
        foreach (self::SOURCES as $plugin => $classes) {
            foreach ($classes as $class) {
                if ($class::type() === $type) {
                    return $plugin;
                }
            }
        }

        return null;
    }
}

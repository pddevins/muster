# Muster: instructions for agents

Muster is a local project dashboard at http://localhost:18420 by default (`MUSTER_PORT`; Laravel 13 + Livewire 4, systemd user service `muster`). Read `README.md` for the stack, the widget types and the plugins. Paths below assume the repo is at `~/Muster`; use wherever it's cloned.

## Registering a project (do this when you start one)

When you start a new project for the user, or work in one that has no file in `~/Muster/projects/`, add one:

1. Write `~/Muster/projects/<slug>.yml`. Copy the shape from `projects/_TEMPLATE.yml.example`. Required: `name`. Set `group`, `color`, `description` and `path`.
2. Pick widgets from what the project already keeps. Don't create files just to feed Muster:
   - a git repo: `git`
   - a checklist or next-steps file: `checklist` with `file:` (a glob such as `phases/*.md` works too). The user can tick items from Muster; if a generated file depends on it, add `after:` with the regenerate command, and set `editable: false` if an agent or generator owns the file
   - a phase/tracker table with done/total counts: `phases`
   - a service it runs: `endpoints`
   - a Proxmox host: `proxmox` (needs the proxmox plugin and the host setup in `README.md`, "Proxmox")
   - a career-ops checkout: `career-ops`, plus `gmail` and `calendar` if the google plugin is on
   - a folder of markdown docs (plans, notes, specs): `docs` with `wide: true`, and `exclude:` for code folders
   - otherwise: `recent-files`
3. Run `php artisan muster:check <slug>` from `~/Muster` and fix anything it reports. If a widget needs a plugin that's off, tell the user rather than editing `.env` yourself.
4. Tell the user in one line that the project is on Muster.

Keep the file current: if the project moves, is paused or finished, update `path` or set `status: paused` / `archived`. Never delete another project's file.

## Changing Muster itself

- New data source: follow "Adding a widget type" in `README.md`. Sources are read-only. A widget may change project data only through an `Actionable` button the user clicks: by calling that project's own CLI when it has one (the Gmail widget calls career-ops `set-status.mjs`), or, for plain markdown task lists with no CLI, the way the checklist widget does it: one line, in the file's own convention, atomic, refused if the line changed, logged to `storage/app/private/task-log.jsonl`.
- Anything that needs an outside account or service is a plugin in `app/Plugins/`, off until listed in `MUSTER_PLUGINS`. Core code must work with every plugin off; check `Plugins::on()` before calling into one.
- `projects/` is gitignored except the template: it holds the user's own projects. Shareable examples go in `examples/projects/`, using placeholder names and hosts (`example.com`, `*.home.arpa`), never real ones.
- Alerts and the digest read the same sources, so a new widget type should say whether it belongs in `muster:alerts` or `muster:digest`.
- After code changes run `bin/deploy` (builds assets, caches routes and views, restarts both services, runs the check). Routes are cached, so after adding a route run `bin/deploy` or `php artisan route:clear` before `php artisan test`.
- Dark mode only. Use the theme tokens in `resources/css/app.css` (`bg-surface`, `text-ink-2`, `text-good-text`, ...) and never raw Tailwind palette colors. Status colors (good, warning, critical) always ship with an icon or label.
- Keep the server bound to 127.0.0.1 and keep `LocalHostsOnly` in place: the pages show mail and calendar data.

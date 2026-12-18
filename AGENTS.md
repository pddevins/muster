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
   - a project that waits on deliveries (hardware, a build, a move): `shipments` if the google plugin is on. "Coming up" on the overview already shows every package, so add it only when the project page should list them
   - a folder of markdown docs (plans, notes, specs): `docs` with `wide: true`, and `exclude:` for code folders
   - a spreadsheet or CSV of records to sort through (leads, candidates, bugs, events): `triage` with `wide: true`. See "Triage lists" below
   - reference files the work revolves around (a painting and its verse, a floor plan): `pinned` with `files:`, `wide: true` and `fold: false`; then `files` with `exclude:` naming the pinned ones to list the user's own documents beside them
   - a folder of mixed working files (notes, images, PDFs): `files`
   - a project made of parts that each deserve a page (one folder per city, client or box): register each part as its own file, `<parent>-<part>.yml`, with `parent: <parent slug>`. When the user adds a new part folder to a project that already has sub-projects, register it the same way, copying a sibling's widgets
   - nothing above fits: no widgets. A project with a `path` and no widgets shows `recent-files` on its own; don't list `recent-files` beside other widgets (`muster:check` reports it)
3. Run `php artisan muster:check <slug>` from `~/Muster` and fix anything it reports. If a widget needs a plugin that's off, tell the user rather than editing `.env` yourself.
4. Tell the user in one line that the project is on Muster.

Keep the file current: if the project moves, is paused or finished, update `path` or set `status: paused` / `archived`. Archived projects are hidden and left out of alerts and the digest; the user archives and unarchives from the project page, so don't flip a project back to `active` on your own. Never delete another project's file.

## Triage lists

The `triage` widget handles any table; there's no per-kind module. You make it fit the data by choosing column roles:

1. Import: `php artisan muster:import-table <file> <slug> <path/in/project.csv>`. Put it where the project keeps that topic, with the date or source in the name (`05-growth/prospects/prospects-from-matt-2026-11-19.csv`). Paste the widget it prints.
2. Check the guessed roles against what the user decides on:
   - `key`: a column that's unique on every row and stays the same when the list is re-exported (an ID, a company name, a URL). Flags are saved by key; without one they key on a hash of the row and are lost when the row is edited.
   - `columns`: up to about 6 short columns worth scanning and sorting: the name first, then category, owner, place, date, size.
   - `detail`: the long text needed to decide (why now, notes, description). It shows under the first column.
   - `badge`: small-set categories (tier, stage, priority).
   - Everything else stays searchable and is listed under the table.
3. Run `php artisan muster:check <slug>`.

Reading decisions: flags are in `<file>.triage.json` (`flags.<key>.flag`, `at`). Act on them where the project keeps follow-ups (a pipeline file, a checklist), and don't edit the CSV or the JSON to record that.

## Changing Muster itself

- New data source: follow "Adding a widget type" in `README.md`. Sources are read-only. A widget may change project data only through an `Actionable` button the user clicks: by calling that project's own CLI when it has one (the Gmail widget calls career-ops `set-status.mjs`), or, for plain markdown task lists with no CLI, the way the checklist widget does it: one line, in the file's own convention, atomic, refused if the line changed, logged to `storage/app/private/task-log.jsonl`. A table the user triages is never written: its decisions go in a JSON file beside it, atomically and logged the same way, as the triage widget does.
- Anything that needs an outside account or service is a plugin in `app/Plugins/`, off until listed in `MUSTER_PLUGINS`. Core code must work with every plugin off; check `Plugins::on()` before calling into one.
- `projects/` is gitignored except the template: it holds the user's own projects. Shareable examples go in `examples/projects/`, using placeholder names and hosts (`example.com`, `*.home.arpa`), never real ones.
- Alerts and the digest read the same sources, so a new widget type should say whether it belongs in `muster:alerts` or `muster:digest`.
- After code changes run `bin/deploy` (builds assets, caches routes and views, restarts both services, runs the check). Routes are cached, so after adding a route run `bin/deploy` or `php artisan route:clear` before `php artisan test`.
- Dark mode only. Use the theme tokens in `resources/css/app.css` (`bg-surface`, `text-ink-2`, `text-good-text`, ...) and never raw Tailwind palette colors. Status colors (good, warning, critical) always ship with an icon or label.
- Keep the server bound to 127.0.0.1 and keep `LocalHostsOnly` in place: the pages show mail and calendar data.

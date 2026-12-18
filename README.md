# Muster

Muster is a dark-mode dashboard for every project on your machine. Each project gets a live snapshot read straight from the files it already keeps (checklists, phase files, tracker tables, folders of docs, spreadsheets, git repos, service URLs). You can tick tasks off from the page, with the date written back into the file, and triage a spreadsheet row by row.

It runs on `localhost` as a systemd user service that starts at boot, and opens as its own window from the app launcher. A second service runs the scheduler for optional push alerts and a morning digest. Optional plugins add Google Calendar, read-only Gmail, a [career-ops](https://github.com/santifer/career-ops) job tracker and a Proxmox host.

**Ctrl+K** (or `/`) searches project names and every markdown file in every registered project. Results open in a built-in viewer with the term highlighted.

## Requirements

- Linux with systemd (user services and `loginctl` linger)
- PHP 8.3 or newer with the `pdo_sqlite`, `mbstring` and `posix` extensions, and [Composer](https://getcomposer.org)
- Node 22 or newer (builds the assets; also runs project CLIs from the `after:` option and the career-ops plugin)
- [ripgrep](https://github.com/BurntSushi/ripgrep) (`rg`) for search
- Optional: a browser for the app window. The launcher uses the first Chromium-family browser it finds (`--app` mode), or Firefox with `MUSTER_BROWSER=firefox` (its own profile with the toolbars hidden, in `~/.local/share/muster/firefox-profile`). With neither it opens a normal tab
- Optional: LibreOffice (`soffice`), only for importing `.xlsx`, `.xls` or `.ods` files with `muster:import-table`

Built with [Laravel](https://laravel.com/docs) 13, [Livewire](https://livewire.laravel.com) 4 and Tailwind 4. SQLite holds sessions and cache only; everything shown is read live from your files.

## Install

```bash
git clone https://github.com/pddevins/muster.git ~/Muster
cd ~/Muster
bin/deploy
```

The first run creates `.env` with a fresh app key, registers the demo project (`examples/demo/`), builds the assets, installs and starts both services, adds a "Muster" entry to the app launcher, and prints `Muster is up at http://localhost:18420`.

Then add your own projects (see [Projects](#projects)) and, if you want them, turn on [plugins](#plugins) and [notifications](#notifications-ntfy). Run `bin/deploy` again after changing `.env`.

## Day to day

| Task | Command |
|---|---|
| Rebuild and restart after a code or `.env` change | `bin/deploy` |
| Check every registry file and widget | `php artisan muster:check` |
| Logs | `journalctl --user -u muster -u muster-scheduler -f`, `storage/logs/` |
| Stop / start | `systemctl --user stop muster muster-scheduler` / `start` |
| Bring a spreadsheet into a project for triage | `php artisan muster:import-table <file> <slug> [path/in/project.csv]` (CSV and TSV copied; `.xlsx`, `.xls`, `.ods` converted with LibreOffice, first sheet). Prints a `triage` widget to paste |
| Preview the digest or alerts | `php artisan muster:digest --dry-run`, `php artisan muster:alerts --dry-run` |
| Tests | `php artisan test` (fixtures only; never touches Google or ntfy) |

Registry edits (`projects/*.yml`) show up on the next page load, no restart needed.

## Port and access

18420 by default (`MUSTER_PORT`). It's below Linux's ephemeral range (32768-60999), so an outgoing connection can never be handed it, it isn't in `/etc/services`, and it's clear of the usual dev ports (3000, 4321, 5173, 8000, 8080, 8888, 9000).

The server binds to 127.0.0.1 only, and any request whose Host isn't `localhost`, `127.0.0.1` or `::1` gets a 403, which blocks DNS-rebinding pages from reading it through your browser. There's no login: anyone with a shell on the machine can already read the files it shows. Don't expose it on a network.

## Projects

One YAML file per project in `projects/`. The file name is the URL slug, and files starting with `_` are ignored. Your files there are gitignored, so they never end up in a commit.

- `projects/_TEMPLATE.yml.example` lists every field.
- `examples/projects/` has ready-made files: `demo.yml` (works as is), `job-search.yml` (career-ops and Google), `homelab.yml` (endpoints and Proxmox) and `website.yml` (phases and git).

A relative `path:` resolves from the repo root, and `~` is your home folder. Widget paths resolve from the project's `path:`.

### Archiving

**Archive** in a project page's header parks a project you're not working on now. It sets `status: archived` in its file (that one line, comment kept, logged to `storage/app/private/task-log.jsonl`), and the project leaves the overview, the sidebar and search. Its widgets stop feeding alerts and the digest: no service or Proxmox alerts, no mail alerts, no overdue items or target dates, no job-search lines. Nothing is deleted, and the project page still works.

Archived projects are listed, folded, under **Archived** at the bottom of the overview, each with **Unarchive**, which sets `status: active`. Archiving never sends a "service back" message for problems it silenced. Mail that arrived while a project was archived is recorded on the next run after you unarchive it, without alerts. Setting `status:` by hand in the file works the same way.

Core widget types, always available:

| Type | Reads | Shows |
|---|---|---|
| `checklist` | A markdown file (or a glob of them) with `- [ ]` boxes, or a numbered list with done items in `~~ ~~` | Progress ring, next item, items past their "Target YYYY-MM-DD", done dates. Items can be ticked and reopened |
| `phases` | A markdown table with `done/total` counts, such as a generated `TRACKER.md` | Per-phase progress, plus other tables from the same file as short lists |
| `git` | One or more repos | Branch, last commit, uncommitted files, ahead/behind (never fetches) |
| `recent-files` | A folder | Most recently changed files, markdown ones clickable. The fallback for a project with a `path` and no other widgets, added automatically; listed beside other widgets it's dropped and reported |
| `docs` | A folder (`exclude:`, `depth:`, `media:` and `labels:` optional) | Every markdown file, grouped by top-level folder in name order, with each file's first `#` heading. `media: true` adds the folder's images, PDFs and text files after its docs, opening in a new tab; `labels:` maps a folder name to the heading shown for it (`labels: { island: Island }`). Agent instruction files (`AGENTS.md`, `CLAUDE.md`, `GEMINI.md`, `SKILL.md`, ...) and agent-only folders (`.claude/`, `.cursor/`, ...) stay hidden until **Show all** in the widget's header. Card: doc count and the last-changed doc, agent files left out. Add `wide: true` for the full project-page width. Not used by alerts or the digest |
| `triage` | A `.csv` or `.tsv` (`file:`) | Sort through a list of anything: search, sortable columns (numbers and dates sort as such), filters, and per-row flags **important / possibility / unlikely / discard** (click again to clear). The file is never written; flags go in `<file>.triage.json` beside it, keyed by `key:`, so a re-exported list keeps them. Roles are guessed and can be set: `key` (unique per row), `columns` (table, max 6 guessed), `detail` (long text under the first column), `badge`. `editable: false` makes it read-only. Card: triage progress. Not used by alerts or the digest |
| `endpoints` | URLs | Up/down and latency, checked in parallel, cached 60 s. Self-signed certificates are accepted |
| `pinned` | A few named files (`files:`) | Each file inline, side by side: images as pictures (a large one shows a preview made once with ImageMagick and kept in `storage/app/private/previews/`, and opens full size on click), `.txt` as text, `.md` rendered. Card: image thumbnails. Pair with `fold: false` to skip the 24rem fold. Not used by alerts or the digest |
| `files` | A folder (`exclude:` and `depth:` optional) | Every file of any type, by name, with size and age. Markdown opens in the doc viewer; images, PDFs and text open in a new tab; other types are listed without a link. Agent instruction files and dot-files are left out. Card: file count and the last-changed file. Not used by alerts or the digest |

Images, PDFs and text inside a project folder are served at `/p/<slug>/file?f=path` for these widgets (add `preview=1` for an image's preview). Anything outside the folder, and any other type, is a 404.

### Sub-projects

A project can sit inside another with `parent: <slug>`, for work that splits into parts that each want their own page (one folder per city, per client, per box). A sub-project is left off the overview and listed on its parent's card, on the parent's page as cards, and under the parent in the sidebar; its page links back to the parent. Nesting is one level deep, and a `parent:` that names a missing project, the project itself or another sub-project is reported by `muster:check` and ignored. Archiving the parent hides its sub-projects too. Each sub-project is still its own file with its own widgets, alerts and digest lines.

On a project page, any widget taller than 24rem starts collapsed at that height, fading out behind an **Expand** link; expanded, it shows **Collapse** at the top right and at the bottom. Every type gets this from the widget frame (`resources/views/livewire/widget.blade.php`), and the choice lasts until the page is reloaded. `fold: false` on a widget shows it at full height instead.

Markdown files inside a project folder open in the built-in viewer (`/p/<slug>/doc?f=path.md`), which links to the other markdown files in the same folder, with Prev and Next.

### Letting agents register projects

`AGENTS.md` tells coding agents (Claude Code, Codex and others that read it) how to register a project. To have agents do it everywhere, add a line like this to your global agent instructions (for Claude Code, `~/.claude/CLAUDE.md`):

> When you start a new project for me, or work in one with no file in `~/Muster/projects/`, register it by following "Registering a project" in `~/Muster/AGENTS.md`.

## Ticking items off

On a project page, click an open item's box to mark it done. The date defaults to today (change it for something finished earlier), and an optional note holds a confirmation number or similar. Click a done item's box to reopen it, which removes the date and note.

The change follows the file's own convention and touches only that one line:

| Format | Open | Done |
|---|---|---|
| checkbox | `- [ ] **Book a venue.** Agenda...` | `- [x] **Book a venue.** (2026-12-02, conf #A12) Agenda...` (no bold title: the date goes at the end of the line) |
| strikethrough | `4. **Write the README.** detail` | `4. ~~**Write the README.** detail~~ (done 2026-12-02)` |

Writes are atomic (temp file + rename) and refused if the line changed since the page loaded. Every change is appended to `storage/app/private/task-log.jsonl` with the line before and after, which is the only history for folders that aren't git repos.

Checklist options:

- `editable: false` hides the boxes.
- `reminder:` adds a line to the confirmation after a tick, such as "tick the matching box in the roadmap too".
- `file:` can be a glob (`phases/*.md`): one group per file, named from its front matter `id` and `name` or its `# ` heading. Front matter `status: done` or `planned` starts a group folded, and "Next up" comes from the `status: active` file.
- `after:` runs a command in the project folder after every change, as an argument list with no shell, for example `after: [node, scripts/build-tracker.mjs]` to regenerate a tracker. If it fails, the tick is kept and the message says what broke. A leading `node` uses `NODE_BINARY`.

## Plugins

Plugins are off until you list them in `.env`, comma separated, then run `bin/deploy`:

```bash
MUSTER_PLUGINS=google,career-ops,proxmox
```

A project that uses a plugin's widget while the plugin is off shows a clear problem in `php artisan muster:check` and on Settings, instead of failing. Settings shows which plugins are on.

### google: Calendar and Gmail (read-only)

Adds the `calendar` widget (the next N days across your selected calendars, also shown as "Coming up" on the overview) and the `gmail` widget (application, interview and rejection mail from the last 30 days, sorted by subject and sender). It also adds the `shipments` widget, described below. Scopes: `calendar.readonly` and `gmail.readonly` ([Calendar scopes](https://developers.google.com/workspace/calendar/api/auth), [Gmail scopes](https://developers.google.com/workspace/gmail/api/auth/scopes)). Muster never sends, deletes or labels mail.

**Packages.** "Coming up" also shows packages on their way, read from shipping mail in the last 30 days: carrier mail (FedEx, UPS, USPS, DHL) and shop mail that names a tracking number or an order. Each package sits on its delivery day, linked to the carrier's tracking page (or the email when there's no number), with its status: on the way, out for delivery, delivered, or a delivery problem. Packages with no date yet, late ones and later ones are listed under the days. Emails about the same tracking number merge, the newest one sets the status, and a date survives later mail that doesn't repeat it. An email with only an order number joins that order's package, or is dropped when the order split into several. A package leaves once it's delivered (it shows that day), 3 days after its date, or after 14 days with no date and no mail. Status is only as current as the last email: Muster doesn't call carriers, so ask the carrier for email updates (fedex.com, ups.com and usps.com all offer them). Each email is parsed once and kept. On a project page, the `shipments` widget lists the same packages with their tracking numbers (`query:` replaces the Gmail search), and `shipments: true` adds them to a `calendar` widget. Alerts: a delivery problem, once per email. Digest: packages arriving today or tomorrow, out for delivery, late or with a problem.

Setup, once, in the Google Cloud console:

1. [Create a project](https://console.cloud.google.com/projectcreate) (or pick an existing one).
2. Enable the [Gmail API](https://console.cloud.google.com/apis/library/gmail.googleapis.com) and the [Google Calendar API](https://console.cloud.google.com/apis/library/calendar-json.googleapis.com).
3. Set up the [OAuth consent screen](https://console.cloud.google.com/auth/overview): user type External, your own address as a test user.
4. Under [Clients](https://console.cloud.google.com/auth/clients), create an OAuth client of type **Desktop app** and download its JSON. Save it as `storage/app/private/google-client.json`, or point `GOOGLE_CLIENT_FILE` at it.
5. Under [Audience](https://console.cloud.google.com/auth/audience), publish the app (**In production**). While it's in Testing, [refresh tokens expire after 7 days](https://developers.google.com/identity/protocols/oauth2#expiration). An unverified app is fine for your own account; Google shows a warning screen once.
6. Open Settings in Muster and click **Connect Google**.

Sign-in uses the [loopback flow for desktop apps](https://developers.google.com/identity/protocols/oauth2/native-app) with PKCE. The token is stored encrypted with `APP_KEY` in `storage/app/private/`. Settings has **Disconnect and revoke**; you can also remove access from your [Google account](https://myaccount.google.com/connections).

### career-ops: job search tracker

For a checkout of [career-ops](https://github.com/santifer/career-ops). Adds the `career-ops` widget, which reads `data/applications.md`, `shortlist.md`, `active-interviews.md` and `status-log.tsv` and shows the status mix, applications per week, interviews in flight, the shortlist and the latest changes. With the google plugin on as well:

- each upcoming interview round is checked against your calendar (45 days ahead), and calendar events for tracked companies that aren't logged in `active-interviews.md` are listed;
- calendar events that name a company with an open tracker row get a badge;
- the `gmail` widget with `tracker: .` matches each message to a tracker row and flags rows where the email and the tracker disagree, with a status menu that defaults to the suggested state (Rejected, Interview or Applied) and offers every other tracker state. A Discarded row isn't flagged by later mail. Add `closed_label: "Jobs/Closed"` (a Gmail label's full name) to treat any message with that label as a rejection, whatever its wording. It asks first, re-checks on the server, then runs career-ops' own `set-status.mjs --row N <State> --source reply-watch --on <email date>`. Muster never edits the tracker file itself.

`NODE_BINARY` in `.env` pins the Node it runs with, since a systemd service doesn't see nvm or fnm.

### proxmox: Proxmox VE host

For a [Proxmox VE](https://www.proxmox.com/en/products/proxmox-virtual-environment/overview) host. Adds the `proxmox` widget: guests (with start-at-boot), CPU and memory, storage use, ZFS health, the age of each guest's newest backup, the host's own systemd timers and failed units.

The host side is `extras/proxmox/muster-status`, a Python script that prints JSON from [`pvesh`](https://pve.proxmox.com/pve-docs/pvesh.1.html), `zpool` and `systemctl`. Muster runs it over SSH with a key whose `authorized_keys` entry [forces that one command](https://man.openbsd.org/sshd.8#AUTHORIZED_KEYS_FILE_FORMAT) with `restrict`, so the key can't open a shell, forward ports or do anything else.

Setup, once (replace `pve.home.arpa` with your host):

```bash
# 1. Install the script on the host
scp extras/proxmox/muster-status root@pve.home.arpa:/usr/local/sbin/muster-status

# 2. A key for Muster only, no passphrase (the service runs unattended)
ssh-keygen -t ed25519 -N '' -C 'muster-status (forced command)' -f ~/.ssh/muster_ed25519

# 3. Allow that key to run muster-status and nothing else
printf 'restrict,command="/usr/local/sbin/muster-status" %s\n' "$(cat ~/.ssh/muster_ed25519.pub)" \
  | ssh root@pve.home.arpa 'cat >> /root/.ssh/authorized_keys'

# 4. Accept the host key once, so Muster's strict host key check passes
ssh -i ~/.ssh/muster_ed25519 -o IdentitiesOnly=yes root@pve.home.arpa >/dev/null
```

To revoke it, delete that line from `/root/.ssh/authorized_keys` on the host. Widget options: `host`, `user` (default `root`), `key` (default `~/.ssh/muster_ed25519`), `backup_max_days` (default 8), and `host_alerts: true` if the host already pushes its own alert when a timer or unit fails, so you don't get 2.

## Notifications (ntfy)

Optional push alerts and a morning digest through [ntfy](https://ntfy.sh), to the [ntfy phone app](https://docs.ntfy.sh/subscribe/phone/) or a browser. Set `NTFY_TOPIC` in `.env` (and `NTFY_SERVER` if you [run your own](https://docs.ntfy.sh/install/)). Topics on ntfy.sh are readable by anyone who knows the name, so make it long and random. Settings has **Send a test** and **Send today's digest now**.

- **Alerts**, every 5 minutes, only on changes: an endpoint failing 2 checks in a row (`MUSTER_DOWN_AFTER`), Proxmox problems (guest down, backup older than `backup_max_days`, ZFS not ONLINE, storage over 90%), then a "cleared" message when they recover. With the google plugin, new interview or rejection mail, once each, and a package delivery problem, once per email. State lives in `storage/app/private/alert-state.json`. `MUSTER_ALERTS=false` turns them off.
- **Morning digest** at `MUSTER_DIGEST_AT` (default 07:30, in `MUSTER_TIMEZONE`, which defaults to the system time zone): today's calendar, packages arriving today or tomorrow (or late, or with a problem), job-search numbers, mail from the last day, overdue checklist items, decisions waiting, service health. Each section appears only when its widget or plugin is in use. An empty value turns it off.
- Neither reads archived projects (see "Archiving" above).

## Adding a widget type

1. A class implementing `App\Muster\Sources\Source` (`type()`, `title()`, `snapshot()`). Throw on failure; the widget shows the message.
2. Core types go in `app/Muster/Sources/` and `SourceFactory::CORE`. Anything that needs an outside account or service is a plugin: a folder in `app/Plugins/` and an entry in `Plugins::SOURCES`.
3. A view at `resources/views/sources/<type>.blade.php` that handles `$mode === 'card'` (overview) and `'full'` (project page).
4. Buttons: implement `Actionable` and call `wire:click="act('name', {...})"`. Re-derive everything from fresh data in `act()`, and trust only an identifier from the browser. Return a one-line confirmation for the widget's banner, or `''` when the widget shows the change itself (the triage flags do).
5. Header actions (top right, beside **Collapse**): an optional `resources/views/sources/<type>-header.blade.php`, given `$data`, `$options` and `$project`. The docs widget's **Show all** is one.
6. View state for one viewer (search, filter, sort): read `$ui` in the view and set it with `wire:model="ui.q"` or `$set('ui', ...)`. It lives on the Livewire widget, so the 60 s poll keeps it; normalize it before use, since the browser sends it.
7. Client-side state (Alpine) survives the poll only on elements marked `wire:ignore.self` (or `wire:ignore`), as in the widget frame's collapse.
8. Document it here and in `AGENTS.md`, add a test, then `bin/deploy`.

## License

[MIT](LICENSE)

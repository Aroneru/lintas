# Setup

How to run Lintas on your own computer, how to run it as on a server, and how to check it. Tested on Windows 11 with PHP 8.5, Node.js 26 and Docker Desktop. GitHub runs the same checks on Ubuntu with PHP 8.5 and Node.js 24.

## What you need

| Tool | Version | Good to know |
|---|---|---|
| PHP | 8.4 or newer | With the extensions `intl`, `pdo_pgsql` and `zip`. `php -m` shows what you have. On Windows, `php --ini` names the settings file. Remove the `;` before `extension=intl` there, and the same for the others |
| Composer | 2 | |
| Node.js | 22.22.2, 24.15 or 26, or newer within these | |
| Docker with Compose | A recent one | Docker Desktop has to be running |
| Google Chrome | A recent one | Only for the tests in a real browser |

You don't need PostgreSQL, PostGIS or Redis. The database runs in Docker on port 5440, so it doesn't touch a PostgreSQL you already have. Waiting jobs are kept in the database.

## First start

`composer setup` does all of this. If it stops somewhere, fix the cause and continue by hand from that step.

| Step | What it does |
|---|---|
| `composer install` | Installs the PHP packages |
| Copy `.env.example` to `.env` | Your own settings. This file is never committed |
| `php artisan key:generate` | Writes a new secret key to `.env`. Do this only once: whatever was encrypted with the old key can't be read any more, such as two-factor logins |
| `docker compose up -d --wait` | Starts PostgreSQL with PostGIS, with the databases `lintas` for you and `lintas_test` for the tests |
| `php artisan migrate --seed` | Creates the tables and loads campuses, zones, buildings, gates, invented rooms, an invented schedule and the demo accounts |
| `npm install` and `npm run build` | Installs the JavaScript packages and builds the pages |

## Every day

Start Docker, then run `composer dev`. It starts the database, the app at <http://localhost:8000>, a queue worker, which checks schedules, and Vite, which shows changes in the browser right away. Ctrl+C stops everything except the database.

| Command | What it does |
|---|---|
| `php artisan lintas:seed` | Loads the files in `data/seed` again. Outlines and names that people changed in the app stay as they are. `--reset-shapes` brings back the original outlines and deleted places. `--no-invented` leaves out the invented rooms and schedule, and removes them if they are there |
| `php artisan migrate`, then `php artisan lintas:seed` | After you get a newer version of Lintas: adds new tables and loads new files. Your own changes stay |
| `php artisan lintas:travel-times` | Calculates the routes between all zones again. The page with travel times says when that is needed, for example after someone moved a zone. It takes about half a minute and needs Docker, which downloads about 250 MB the first time. `--export` also writes the routes to `data/seed/osm` |
| `php artisan migrate:fresh --seed` | **Deletes everything** in your database and starts again |
| `docker compose stop` | Stops the database and keeps its data |
| `docker compose down --volumes` | Removes the database **with its data** |

## When something goes wrong

| What you see | What to do |
|---|---|
| `could not find driver` | Turn on the PHP extension `pdo_pgsql` |
| `failed to connect to the docker API` | Start Docker, wait until it's ready, then run the command again |
| `Connection refused` on port 5440 | The database isn't running. Start Docker, then run `docker compose up -d --wait` |
| `port is already allocated` | Choose another `DB_PORT` or `APP_PORT` in `.env`. While routes are calculated, it can also be `OSRM_WALK_PORT` or `OSRM_RIDE_PORT` |
| `OSRM didn't start. Is Docker running?` | Start Docker, wait until it's ready, then run the command again. If Docker was running, the lines below the message say what went wrong. The routes you already had stay as they are |
| `Vite manifest not found` | Run `npm run build`, or keep `composer dev` running |
| The check of a schedule keeps waiting | Nothing works through the queue. `composer dev` and the app in Docker bring a worker, and `php artisan queue:work` starts one by hand |
| Pages stay empty, and the browser can't reach port 5173 | Vite stopped but left the file `public/hot` behind. Run `composer dev` again, or delete that file |
| The map shows outlines but no background | The computer is offline, or the tile server doesn't answer. Everything else still works. `MAP_TILE_URL` chooses another server |
| An email doesn't arrive | `MAIL_MAILER=log` only writes emails to `storage/logs/laravel.log` |
| Windows gets slow while Docker runs | Docker may use half of the memory. To limit it, create the file `%UserProfile%\.wslconfig` with the two lines below, save your work, and run `wsl --shutdown`. This stops everything that uses WSL |

```ini
[wsl2]
memory=4GB
```

## The app as on a server

```bash
docker compose --profile app up -d --build --wait
```

This builds an image with the code and starts it at <http://localhost:8080>. The first time takes several minutes, because PHP extensions are compiled. It differs from `composer dev`:

- Laravel Octane with FrankenPHP keeps the app in memory between requests, which makes it much faster ([why only in Docker](decisions/0009-queue-and-octane.md)).
- It runs as in production, so errors show a friendly page without details. Read the details with `docker compose --profile app logs app`. Emails appear there too.
- A second container draws the first view of every page, so people see it before the scripts have arrived ([why](decisions/0011-server-draws-first-view.md)).
- A third container deletes old change log entries every day, and uploaded files that nobody saved every hour.
- A fourth container works through waiting jobs, such as the check of a schedule.
- Changed code only counts after you run the command again.

It uses the settings in your `.env` and the same database as `composer dev`. Stop it with `docker compose --profile app stop app ssr scheduler worker`.

This isn't ready for the internet yet. HTTPS, backups, email and a server near Indonesia belong to Milestone 7.

## Checks

| Command | What it checks | Needs |
|---|---|---|
| `composer check` | Style (Pint, Oxfmt), common mistakes (Oxlint), types (Larastan, TypeScript), tests of the server (Pest) and of the pages (Vitest) | The database |
| `composer test:routing` | Our rules for walking and riding: a real OSRM looks for routes on a small invented map | Docker |
| `npm run size` | No page without the map loads more than 200 KB of compressed JavaScript | `npm run build` |
| `npm run test:browser` | The map, forms, keyboard and small screens in a real Chrome (Playwright) | `npm run build:ssr` and the database |
| `npm run taps` | On a mid-range phone, the screen reacts to every tap within 200 ms | The app in Docker |
| `npm run lighthouse` | How fast key pages open on a mid-range phone with slow 4G, and accessibility | The app in Docker, with tiles for tests |
| `BASE_URL=http://127.0.0.1:8080 npx playwright test isolation` | Nobody ever gets something that belongs to somebody else, although the app stays in memory | The app in Docker |

In PowerShell, the last one is `$env:BASE_URL='http://127.0.0.1:8080'; npx playwright test isolation`. Close that window afterwards, or the other browser tests will also use that address.

OpenStreetMap's tiles aren't there for automatic tests, so `npm run lighthouse` brings its own. Start the app like this first, in PowerShell:

```powershell
$env:MAP_TILE_URL='http://127.0.0.1:8090/{z}/{x}/{y}.png'
docker compose --profile app up -d --build --wait
npm run lighthouse
```

Run the second command again in a new window to get the real map back.

- Tests only use the database `lintas_test` and a folder of their own for files, never your own data. `composer check` and `npm run test:browser` share it, so don't run them at the same time.
- Close other programs before `npm run taps` and `npm run lighthouse`. Both first measure how fast your computer is and then slow it down to a mid-range phone, but a computer that is busy with something else still gives worse numbers.
- The limits for speed come from [the specification](spec.md) and are in [lighthouserc.cjs](../lighthouserc.cjs), [.size-limit.mjs](../.size-limit.mjs) and [taps.spec.ts](../tests/Speed/taps.spec.ts).

GitHub runs everything on each push to `main` or a milestone branch, and keeps the Lighthouse reports for 30 days.

## Optional tools

- [uv](https://docs.astral.sh/uv/) runs the Python scripts that made the files in `data`. See [data/README.md](../data/README.md).
- QGIS opens the files in `data/seed/osm`, if you want to look at the outlines in a full GIS program.

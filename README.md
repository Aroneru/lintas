# Lintas

Lintas finds, explains and prevents class schedules that people can't physically follow between the campuses of IPB University.

> **This is an independent prototype, not an official system of IPB University.** All people and rooms in it are invented. Room codes that start with `SIN-` don't exist.

## The problem

IPB University teaches at several campuses in and around Bogor. Suppose a class ends at 15:50 at Kampus Cilibende and the next one for the same students starts at 16:00 at Kampus Baranangsiang. Both rooms are free and nobody is booked twice, so a normal check for clashes finds nothing wrong. Still, nobody can be on time.

Lintas treats the way between two classes as part of the schedule. It will:

- **find** every pair of classes with too little time in between, next to the usual clashes of rooms, lecturers and student groups
- **explain** each one: who, which classes, how long the gap is, how long the trip takes and how many minutes are missing
- **prevent** them while someone makes a schedule
- **fix** them by moving as few classes as possible

## What works now

| Milestone | What it adds | Status |
|---|---|---|
| 1 | Campus map, rooms, roles, change log | **Ready to try** |
| 2 | Travel times between campuses, and between zones of one campus | Next |
| 3 | Importing a schedule and checking it | Planned |
| 4 | Pages for students and lecturers, timetable editor | Planned |
| 5 | Making a schedule automatically | Planned |
| 6 | Change requests, approval, publishing | Planned |
| 7 | Reports and a public server | Planned |

So Lintas doesn't check schedules yet. Milestone 1 is the data that needs to be right first:

- **Campus map.** Six campuses with 940 buildings, 21 zones and 59 gates. A list next to the map shows the same places, for people who use a keyboard or a screen reader. Those who are allowed to can draw, change and delete outlines. A line that crosses itself or swapped coordinates are explained, not only refused.
- **Rooms.** Search, filter, add, change, and close a room for some time. Or import up to 5,000 rooms from Excel or CSV: you first see what would change and every mistake with its row, and nothing is saved until you agree.
- **Roles.** Students, lecturers, department admins, schedulers, room managers and super admins each see and change only what they need.
- **Change log.** Who changed what and when, with the old and the new value. Entries are deleted after two years.
- **Indonesian and English**, light and dark, on phones and large screens.

![The map of the Dramaga campus with the Graha Widya Wisuda zone selected. The panel says its outline is still an estimate.](docs/images/map.png)

![The check of a file with rooms before it is imported: each mistake with its row, its column and how to fix it.](docs/images/import.png)

![The map of the Cilibende campus on a phone.](docs/images/phone.png)

<!-- Later: the timetable editor (Milestone 4), a problem with its explanation (Milestone 3), the report (Milestone 7). -->

## Try it

You need:

- PHP 8.4 or newer with the extensions `intl`, `pdo_pgsql` and `zip`
- Composer 2
- Node.js 22.22, 24.15 or 26, or a newer version of one of these
- Docker with Compose, for the database. It brings its own PostgreSQL with PostGIS

Start Docker, then run this in the project folder:

```bash
composer setup
```

It installs everything, creates `.env` with a new key, starts the database, and fills it with the map, invented rooms and demo accounts. From then on, this starts the database and the app at <http://localhost:8000>:

```bash
composer dev
```

Log in with one of these accounts. The password is always `password`.

| Email | Role | What to try |
|---|---|---|
| `admin@example.test` | Super admin, scheduler and room manager | Everything |
| `superadmin@example.test` | Super admin | Accounts, change log, outlines on the map |
| `penjadwal@example.test` | Scheduler | Outlines on the map |
| `ruang@example.test` | Room manager | Rooms, importing rooms, outlines |
| `prodi@example.test`, `dosen@example.test`, `mahasiswa@example.test` | Department admin, lecturer, student | Looking at the map and rooms |

Emails aren't sent. They are written to `storage/logs/laravel.log`.

[docs/setup.md](docs/setup.md) explains each step, what to do when something goes wrong, and how to run the app as on a server.

## Settings

All settings are environment variables. [.env.example](.env.example) lists and explains every one, and works as it is on your own computer. These are the ones you are most likely to change:

| Variable | What it is for |
|---|---|
| `APP_KEY` | Encrypts sessions. `composer setup` creates it. Keep it secret |
| `APP_URL` | The address of the app, used in emails |
| `APP_LOCALE` | Language for new visitors, `id` or `en` |
| `DB_PORT` | Port of the database, 5440 by default so it doesn't get in the way of another PostgreSQL |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database and account |
| `MAIL_MAILER`, `MAIL_HOST` and the other `MAIL_` variables | How emails are sent. `log` only writes them to a file |
| `MAP_TILE_URL`, `MAP_TILE_ATTRIBUTION`, `MAP_TILE_MAX_ZOOM` | Where the background of the map comes from, and whom to credit for it |
| `APP_PORT` | Port of the app in Docker, 8080 by default |

## How it works

```
Browser: React pages, map with Leaflet
      |
      v
Laravel app ---> Node.js: draws the first view of each page
      |
      |--------> PostgreSQL + PostGIS
      |                 ^
      v                 |
Queue worker -----------+          (from Milestone 3)
      |
      v
Solver in Python: OR-Tools CP-SAT  (from Milestone 5)
```

React normally draws pages in the browser, which means an empty screen until all scripts have arrived and run. On a phone with slow 4G, they take about two seconds just to arrive. So a small Node.js program draws the first view on the server, and people see it after a little more than one second. It runs in Docker. `composer dev` works without it. The map itself can't be drawn there, so the server also sends a picture of the campus, which shows until the map is ready. [Why](docs/decisions/0011-server-draws-first-view.md)

| Folder | What it does |
|---|---|
| `app/Gis` | Campuses, zones, buildings and gates: loading them from OpenStreetMap files, checking and saving outlines |
| `app/Academic` | Rooms, and importing them from files |
| `app/ChangeLog` | Writes down who changed what |
| `app/Http` | Connects the parts above to pages. No rules live here |
| `resources/js` | Pages and components in React. The map and its drawing tools only load when someone needs them |
| `data` | Seed data, the room template, and the scripts that made them |

`app/Gis` doesn't know about rooms, and neither part knows about web pages. A test fails when that changes.

### Algorithms

**In use now: places and distances**

- Outlines are stored as longitude and latitude, which is what maps use. A degree isn't a distance, though, so areas and metres are calculated in UTM zone 48S, a flat grid in metres that fits western Java.
- Every outline has a spatial index. It lets PostGIS look only at places nearby instead of comparing with all of them.
- A building belongs to the smallest zone that contains its middle. If none does, it gets the nearest zone within 40 metres. Zones matter because travel times will go from zone to zone, not from room to room. This is calculated again whenever an outline changes, so the map and the zones can't disagree.

**Designed, not built yet**

- **Travel times.** OSRM, a routing program, calculates the trips between all zones once, on roads and paths from OpenStreetMap. The results are stored in a table where people can correct them. No page ever waits for a routing service. [Why](docs/decisions/0004-travel-time-matrix.md)
- **Checking.** For each lecturer and each student group, sort the classes of a day by time and compare every class with the next one. The gap must be at least the travel time plus a buffer. One validator decides this for imports, the editor and generated schedules. [Why](docs/decisions/0002-one-validator.md)
- **Generating.** CP-SAT, a constraint solver, places each class at a time and in a room so that no hard rule is broken, then improves softer goals such as fewer campus changes and fewer gaps. A simple greedy method is the baseline to compare it with. [Why](docs/decisions/0001-cp-sat-generator.md)
- **Repairing.** When a room closes, free only the classes that are affected, then their neighbours, until everything fits again. Each moved class has a cost.

The full design is in [docs/plan.md](docs/plan.md), and the research behind it in [docs/research](docs/research/05-algorithms.md).

## Data and licenses

| Data | Source | License |
|---|---|---|
| Outlines of campuses and buildings, gates, paths | [OpenStreetMap](https://www.openstreetmap.org/copyright), downloaded on 18 December 2026 | [ODbL 1.0](https://opendatacommons.org/licenses/odbl/1-0/), © OpenStreetMap contributors |
| Zones in Dramaga | Drawn for this project from OpenStreetMap shapes | ODbL 1.0 |
| Facts about the campuses | Public pages of IPB University, each with its link and a confidence level in [campuses.csv](data/seed/campuses.csv) | Facts, with their source |
| Names of buildings that OpenStreetMap has no name for | Invented ("Gedung Fiktif A" and so on), except Gedung CA and CB at Cilibende, which the project owner named. See [building_names.csv](data/seed/building_names.csv) | This project |
| Rooms and people | Invented | None needed |
| Map background | OpenStreetMap's tile server by default, within its [usage policy](https://operations.osmfoundation.org/policies/tiles/) | © OpenStreetMap contributors |
| The font Barlow | [The Barlow Project Authors](https://github.com/jpt/barlow), kept in [resources/fonts](resources/fonts) | [SIL Open Font License 1.1](resources/fonts/OFL.txt) |

Data from OpenStreetMap is kept in its own tables, apart from rooms and people, because its license also applies to databases made from it. Every map shows the credit, and anyone who is logged in can download the outlines, including corrections, as GeoJSON. [Why](docs/decisions/0006-osm-data-license.md)

Nothing was taken from SIMAK or any other system behind a login. [data/README.md](data/README.md) tells how to rebuild the files.

The code is under the [MIT License](LICENSE). The data keeps the licenses in the table above: what comes from OpenStreetMap stays under ODbL 1.0, the font stays under the SIL Open Font License, and what this project made is under the MIT License too.

## Checks

```bash
composer check        # style, types and all PHP and JavaScript tests
npm run test:browser  # in a real Chrome, after "npm run build:ssr"
npm run size          # JavaScript per page, after "npm run build:ssr"
```

GitHub runs all of these on every push, and also starts the app as on a server to measure its speed. [docs/setup.md](docs/setup.md#checks) has the details.

## Performance

GitHub measures the speed on every push. The app runs as it would on a server, in Docker, with first views drawn by Node.js. The browser plays a mid-range Android phone on slow 4G (1.6 Mbit/s, 150 ms delay). It is the phone that [Lighthouse](https://github.com/GoogleChrome/lighthouse/blob/main/docs/throttling.md) plays by default: a fast desktop computer, slowed down 4 times. GitHub's computers aren't all equally fast, so the one at hand is measured first and then slowed down to that same phone. Each page is opened three times, and the middle result counts. The limits are Google's "good" values for the Core Web Vitals.

Four measurements on 23 December 2026, on computers of different speeds:

| Page | Largest paint, LCP (limit 2.5 s) | Layout shift, CLS (limit 0.1) | Blocking time, TBT (limit 200 ms) |
|---|---|---|---|
| Login | 1.1 to 1.2 s | under 0.001 | 0 ms |
| Dashboard | 1.2 s | under 0.001 | 0 ms |
| Rooms | 1.2 to 1.3 s | under 0.002 | 0 ms |
| Campus map of Dramaga, 774 buildings | 1.2 to 1.3 s | under 0.001 | 49 to 88 ms |

- **Taps and keys:** on a walk through the login, the menu, the room search and the map search, the slowest answer took 72 to 88 ms. The limit is 200 ms.
- **JavaScript:** at most 173 kB compressed for one page, and the build fails above 200 kB. The map library adds 46 kB, which loads after the page.
- **The map page is the heaviest.** React, the map library and 774 buildings keep the phone busy for about two seconds after the page appears, in pieces that are short enough to answer taps in between.
- Reports from before 23 December 2026 can't be compared with these. The phone was only about half as fast then, and mistakes in the simulated connection damaged some of the files.

## Evaluation

There are no results yet. Milestone 3 checks an invented schedule with known mistakes in it, to see whether Lintas finds all of them and nothing else. Milestone 5 compares schedules from the greedy method and from CP-SAT with the one they started from: broken rules, impossible trips, campus changes, gaps and time needed. Because that data is invented too, it can show that the method works, but not how much IPB University would gain.

## Limitations

- Schedules, travel times and the pages for students and lecturers don't exist yet.
- Nobody at IPB University has checked the data. The rooms are invented, and zones in Dramaga are a proposal.
- OpenStreetMap has no building names for Cilibende, Taman Kencana and Sukabumi, and hardly any for Gunung Gede. Until someone who knows these campuses names them, their buildings have invented names such as "Gedung Fiktif A". The outline of Gunung Gede in OpenStreetMap is 4 hectares smaller than the area IPB University gives, perhaps because that area includes Cilibende next to it.
- Facts about the campuses come from search results of official pages, because the websites didn't respond while this was made. Each one needs a second look before it is quoted.
- The map background needs an internet connection. Without it, outlines and lists still work.
- The speed above is a lab result. How fast it is for real people can only be measured with real people.

## More

- [Plan](docs/plan.md), and the [original specification](docs/spec.md)
- [Decisions](docs/decisions), each with the options that were considered
- [Research](docs/research) about campuses, maps, rooms, travel times and algorithms, with [sources](docs/research/sources.md)
- [Questions for IPB University](docs/research/06-questions.md), in Indonesian

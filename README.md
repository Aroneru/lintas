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
| 2 | Travel times between campuses, and between zones of one campus | **Ready to try** |
| 3 | Importing a schedule and checking it | Next |
| 4 | Pages for students and lecturers, timetable editor | Planned |
| 5 | Making a schedule automatically | Planned |
| 6 | Change requests, approval, publishing | Planned |
| 7 | Reports and a public server | Planned |

So Lintas doesn't check schedules yet. Milestones 1 and 2 are the data that needs to be right first:

- **Campus map.** Six campuses with 940 buildings, 21 zones and 59 gates. A list next to the map shows the same places, for people who use a keyboard or a screen reader. Those who are allowed to can draw, change and delete outlines. A line that crosses itself or swapped coordinates are explained, not only refused.
- **Travel times.** How many minutes people need between two classes, for every pair of places around Bogor, in peak hours and outside them. Each time shows its parts, its way on the map and where the number comes from. Schedulers can enter trips they timed, or set a time by hand with a reason, and that counts before the calculated one. They can also change walking speed, buffers and peak hours. For the two classes above, people need 21 minutes and have 10.
- **Rooms.** Search, filter, add, change, and close a room for some time. Or import up to 5,000 rooms from Excel or CSV: you first see what would change and every mistake with its row, and nothing is saved until you agree.
- **Roles.** Students, lecturers, department admins, schedulers, room managers and super admins each see and change only what they need.
- **Change log.** Who changed what and when, with the old and the new value. Entries are deleted after two years.
- **Indonesian and English**, light and dark at the press of a button, on phones and large screens.

![The trip from Cilibende to Baranangsiang: 19 minutes, or 21 in peak hours, with each part of the trip and the route on the map.](docs/images/travel.png)

![The table with the minutes from every place to every other place in peak hours. Darker cells need more time between two classes.](docs/images/travel-table.png)

![The map of the Dramaga campus with the Graha Widya Wisuda zone selected. The panel says its outline is still an estimate.](docs/images/map.png)

![The check of a file with rooms before it is imported: each mistake with its row, its column and how to fix it.](docs/images/import.png)

![The map of the Cilibende campus on a phone.](docs/images/phone.png)

<!-- Later: the timetable editor (Milestone 4), a problem with its explanation (Milestone 3), the report (Milestone 7). -->

## Try it

You need:

- PHP 8.4 or newer with the extensions `intl`, `pdo_pgsql` and `zip`
- Composer 2
- Node.js 22.22, 24.15 or 26, or a newer version of one of these
- Docker with Compose, for the database. It brings its own PostgreSQL with PostGIS. Only for calculating new routes, it also downloads OSRM

Start Docker, then run this in the project folder:

```bash
composer setup
```

It installs everything, creates `.env` with a new key, starts the database, and fills it with the map, the routes between all places, invented rooms and demo accounts. From then on, this starts the database and the app at <http://localhost:8000>:

```bash
composer dev
```

Log in with one of these accounts. The password is always `password`.

| Email | Role | What to try |
|---|---|---|
| `admin@example.test` | Super admin, scheduler and room manager | Everything |
| `superadmin@example.test` | Super admin | Accounts, change log, travel times, outlines on the map |
| `penjadwal@example.test` | Scheduler | Travel times: timed trips, times set by hand, settings. Outlines on the map |
| `ruang@example.test` | Room manager | Rooms, importing rooms, outlines |
| `prodi@example.test`, `dosen@example.test`, `mahasiswa@example.test` | Department admin, lecturer, student | Looking at the map, travel times and rooms |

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
| `OSRM_WALK_PORT`, `OSRM_RIDE_PORT` | Ports of OSRM while it calculates routes, 5441 and 5442 by default |

## How it works

```
Browser: React pages, map with Leaflet
      |
      v
Laravel app ---> Node.js: draws the first view of each page
      |
      |--------> PostgreSQL + PostGIS <--- OSRM: calculates routes, only when asked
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
| `app/Travel` | Routes from OSRM, times that people measured or set, and the minutes that follow from them |
| `app/Academic` | Rooms, and importing them from files |
| `app/ChangeLog` | Writes down who changed what |
| `app/Http` | Connects the parts above to pages. No rules live here |
| `resources/js` | Pages and components in React. The map and its drawing tools only load when someone needs them |
| `osrm` | Our rules for walking and riding, for OSRM |
| `data` | Seed data, the room template, and the scripts that made them |

`app/Gis` doesn't know about travel times or rooms, `app/Travel` and `app/Academic` don't know about each other, and none of them knows about web pages. A test fails when that changes.

### Algorithms

**In use now: places and distances**

- Outlines are stored as longitude and latitude, which is what maps use. A degree isn't a distance, though, so areas and metres are calculated in UTM zone 48S, a flat grid in metres that fits western Java.
- Every outline has a spatial index. It lets PostGIS look only at places nearby instead of comparing with all of them.
- A building belongs to the smallest zone that contains its middle. If none does, it gets the nearest zone within 40 metres. Zones matter because travel times go from zone to zone, not from room to room. This is calculated again whenever an outline changes, so the map and the zones can't disagree.

**In use now: travel times**

- **Streets are a graph.** Every crossing is a point. Every piece of street between two crossings is a line with a length, a speed and one or two directions. The quickest trip is then the cheapest chain of lines between two points. [OSRM](https://project-osrm.org), a routing program, finds it. It is fast because it adds shortcuts to the graph beforehand.
- **Each way of travelling has its own rules**, called a profile. On foot, one-way streets have two directions, and there are stairs and footpaths. A motorcycle has neither, but is faster. Lintas has [its own two profiles](osrm), because the usual ones refuse the private roads of the Dramaga campus.
- **The map has gaps.** The faculties in Dramaga are one long block of wings, and OpenStreetMap doesn't have the corridors through them. So 43 of the 120 walks between zones were more than twice the straight line. Lintas adds 362 corridors between buildings that touch, and 847 doors to paths nearby. Now none is that long, and a typical walk is 1.25 times the straight line. [Details](docs/decisions/0005-osrm-campus-profiles.md)
- **Minutes follow from routes.** By motorcycle taxi, a trip has four parts: walk to the driver, wait, ride, walk to the room. If walking all the way is faster, that counts. Then a buffer is added. A time set by hand counts before measured ones, and those before the calculated one. A pair without a time is reported as missing and never counts as zero.
- **No page waits for OSRM.** One command calculates all routes and stores them, with their lines for the map. The minutes are worked out when someone looks, so a changed setting counts at once. [Why](docs/decisions/0004-travel-time-matrix.md)

**Designed, not built yet**

- **Checking.** For each lecturer and each student group, sort the classes of a day by time and compare every class with the next one. The gap must be at least the travel time plus a buffer. One validator decides this for imports, the editor and generated schedules. [Why](docs/decisions/0002-one-validator.md)
- **Generating.** CP-SAT, a constraint solver, places each class at a time and in a room so that no hard rule is broken, then improves softer goals such as fewer campus changes and fewer gaps. A simple greedy method is the baseline to compare it with. [Why](docs/decisions/0001-cp-sat-generator.md)
- **Repairing.** When a room closes, free only the classes that are affected, then their neighbours, until everything fits again. Each moved class has a cost.

The full design is in [docs/plan.md](docs/plan.md), and the research behind it in [docs/research](docs/research/05-algorithms.md).

## Data and licenses

| Data | Source | License |
|---|---|---|
| Outlines of campuses and buildings, gates, paths | [OpenStreetMap](https://www.openstreetmap.org/copyright), downloaded on 18 December 2026 | [ODbL 1.0](https://opendatacommons.org/licenses/odbl/1-0/), © OpenStreetMap contributors |
| Streets and paths for calculating routes | OpenStreetMap, downloaded on 24 December 2026. The corridors and doors in Dramaga are our own guess | ODbL 1.0, © OpenStreetMap contributors |
| Routes and travel times | Calculated from those streets with [OSRM](https://github.com/Project-OSRM/osrm-backend), with [IPB's advice](docs/research/04-travel-times.md) about how long the way to Dramaga takes | ODbL 1.0 |
| Zones in Dramaga | Drawn for this project from OpenStreetMap shapes | ODbL 1.0 |
| Facts about the campuses | Public pages of IPB University, each with its link and a confidence level in [campuses.csv](data/seed/campuses.csv) | Facts, with their source |
| Names of buildings that OpenStreetMap has no name for | Invented ("Gedung Fiktif A" and so on), except Gedung CA and CB at Cilibende, which the project owner named. See [building_names.csv](data/seed/building_names.csv) | This project |
| Rooms and people | Invented | None needed |
| Map background | OpenStreetMap's tile server by default, within its [usage policy](https://operations.osmfoundation.org/policies/tiles/) | © OpenStreetMap contributors |
| The font Barlow | [The Barlow Project Authors](https://github.com/jpt/barlow), kept in [resources/fonts](resources/fonts) | [SIL Open Font License 1.1](resources/fonts/OFL.txt) |

Data from OpenStreetMap is kept in its own tables, apart from rooms and people, because its license also applies to databases made from it. Every map shows the credit. Anyone who is logged in can download the outlines as GeoJSON and the travel times as CSV, including corrections, but without the names of people or their reasons. [Why](docs/decisions/0006-osm-data-license.md)

Nothing was taken from SIMAK or any other system behind a login. [data/README.md](data/README.md) tells how to rebuild the files.

The code is under the [MIT License](LICENSE). The data keeps the licenses in the table above: what comes from OpenStreetMap stays under ODbL 1.0, the font stays under the SIL Open Font License, and what this project made is under the MIT License too.

## Checks

```bash
composer check        # style, types and all PHP and JavaScript tests
composer test:routing # our rules for walking and riding, with OSRM in Docker
npm run test:browser  # in a real Chrome, after "npm run build:ssr"
npm run size          # JavaScript per page, after "npm run build:ssr"
```

GitHub runs all of these on every push, and also starts the app as on a server to measure its speed. [docs/setup.md](docs/setup.md#checks) has the details.

## Performance

GitHub measures the speed on every push. The app runs as it would on a server, in Docker, with first views drawn by Node.js. The browser plays a mid-range Android phone on slow 4G (1.6 Mbit/s, 150 ms delay). It is the phone that [Lighthouse](https://github.com/GoogleChrome/lighthouse/blob/main/docs/throttling.md) plays by default: a fast desktop computer, slowed down 4 times. GitHub's computers aren't all equally fast, so the one at hand is measured first and then slowed down to that same phone. Each page is opened three times, and the middle result counts. The limits are Google's "good" values for the Core Web Vitals.

Seven measurements on 24 December 2026, on computers of different speeds:

| Page | Largest paint, LCP (limit 2.5 s) | Layout shift, CLS (limit 0.1) | Blocking time, TBT (limit 200 ms) |
|---|---|---|---|
| Login | 1.1 to 1.2 s | 0.001 | 0 ms |
| Dashboard | 1.1 to 1.3 s | under 0.001 | 0 to 1 ms |
| Rooms | 1.2 to 1.3 s | under 0.002 | 0 to 12 ms |
| Campus map of Dramaga, 774 buildings | 1.3 s | under 0.001 | 48 to 168 ms |
| Travel times between all places of Dramaga | 1.4 to 1.5 s | under 0.001 | 0 to 48 ms |
| One trip, with its route on a map | 1.2 to 1.3 s | 0.012 | 0 ms |

- **Taps and keys:** on a walk through the login, the menu, the room search, the map search and the travel times, the slowest answer took 80 to 144 ms. The limit is 200 ms. The slowest is the button for light and dark mode, because it paints the whole page again.
- **JavaScript:** at most 178 kB compressed for one page, and the build fails above 200 kB. The map library adds 47 kB, which loads after the page.
- **The map page is the heaviest.** React, the map library and 774 buildings keep the phone busy for about two seconds after the page appears, in pieces that are short enough to answer taps in between.
- **The same version differs from one computer to the next.** The map page was blocked for 168 ms on one of GitHub's computers and for 48 ms on another. The version from before the travel times took 55 and 76 ms on the kind of computer that gave 48, so the new pages didn't make the map slower.
- Reports from before 23 December 2026 can't be compared with these. The phone was only about half as fast then, and mistakes in the simulated connection damaged some of the files.

## Evaluation

There are no results yet. Milestone 3 checks an invented schedule with known mistakes in it, to see whether Lintas finds all of them and nothing else. Milestone 5 compares schedules from the greedy method and from CP-SAT with the one they started from: broken rules, impossible trips, campus changes, gaps and time needed. Because that data is invented too, it can show that the method works, but not how much IPB University would gain.

## Limitations

- Schedules and the pages for students and lecturers don't exist yet.
- **Nobody has timed a trip yet.** All travel times are calculated from the map and from IPB's advice for one long trip. OSRM doesn't know Bogor's traffic. The corridors and doors in Dramaga, and the exact spot of the Grab shelter there, are a guess.
- The campus bus has no travel time, because its stops and timetable aren't published. There are no step-free walking times either.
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

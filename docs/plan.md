# Lintas: plan

**Status:** approved on 2026-12-18. Milestones 1 and 2 are finished. Milestone 3 is ready to be tried ([steps](plans/2026-12-25-milestone-3.md)). It uses the [answers](research/06-questions.md#answers-so-far) that came in on 2026-12-24.
**Date:** 2026-12-18

Lintas finds, explains, prevents and repairs class schedules that people can't physically follow between IPB University's campuses. It is a portfolio project and an independent prototype, not an IPB system. It is also a way to learn scheduling algorithms and GIS.

This plan builds on [the specification](spec.md). Section 1 lists where it differs.

Background: [campuses](research/01-campuses.md) · [map data](research/02-map-data.md) · [rooms](research/03-rooms.md) · [travel times](research/04-travel-times.md) · [algorithms](research/05-algorithms.md) · [questions for IPB](research/06-questions.md) · [sources](research/sources.md) · [setup](setup.md). Codes such as [N2] refer to the sources.

## 1. Decisions

Numbers 1 to 3 were decided on 2026-12-18. Numbers 5 to 7 follow answers from IPB and from someone who knows the classes at Sekolah Vokasi. The others are starting points that can still change.

| # | Decision | Outcome | Needed for |
|---|---|---|---|
| 1 | Map library. react-leaflet uses the Hippocratic License, which isn't a standard open-source license | **Decided:** Leaflet with a small wrapper of our own ([ADR 0007](decisions/0007-leaflet-without-react-leaflet.md)) | Milestone 1 |
| 2 | Git | **Decided:** a repository on GitHub. It was private at first, and is public with the MIT License since 2026-12-22 | Milestone 1 |
| 3 | React UI kit | **Decided:** none. The components are built in React, starting from the ones in Laravel's starter kit | Milestone 1 |
| 4 | The travel mode that sets the hard limit | The faster of walking and ojol, so nobody needs their own vehicle ([ADR 0004](decisions/0004-travel-time-matrix.md)) | Milestone 2 |
| 5 | The pilot | **Decided:** Sekolah Vokasi, because it teaches at Cilibende, Gunung Gede and Sukabumi. The answers of 2026-12-24 describe its schedule | Milestone 3 |
| 6 | How long a class is | **Answered:** 50 minutes per SKS of lecture and 100 per SKS of practical, not the 170 of the regulation. So a two-unit lecture that starts at 08:00 ends at 09:40, as in PPKU's published schedule. Classes still start on the hour ([ADR 0003](decisions/0003-exact-minutes.md)) | Milestone 3 |
| 7 | Saturday and breaks | **Confirmed by IPB:** there are classes on Saturday, so the timetable has six days, Monday to Saturday. According to IPB's pages the campus bus and the shuttle between campuses only run Monday to Friday [I15, I16], so a Saturday trip can't count on them. Only some courses use Saturday, depending on the schedule that is set (answer of 2026-12-22), so any course can get a class then. Saturday has the hours and breaks of a weekday. The breaks themselves aren't confirmed: daily 12:00–13:00 and Friday 11:30–13:00 to start with. Schedulers and super admins can change them, or keep only the one on Friday | Milestone 3 |
| 8 | Real room data | From the template or an official export. Synthetic rooms until then ([ADR 0010](decisions/0010-room-and-personal-data.md)) | Any time |

Where to host it, and for how much, can wait until Milestone 7.

## 2. Scope

**Goals**

- Every problem is explained: who, which two classes, where, the gap, the time needed and the minutes missing.
- Lintas never saves a generated or repaired schedule that breaks a hard rule.
- Repairs move as few classes as possible.
- Students see their next class and when to leave, quickly on a mid-range phone and also offline.
- IPB's rules are settings, not code.

**Not included:** exam scheduling, course registration (KRS), grades, attendance, login with IPB accounts, live traffic, tracking people's location, and reading data from SIMAK or other IPB systems.

**It would fail if** schedulers stop trusting it because of false alarms, if people mistake it for an official IPB system, or if real personal data ends up in the repository.

**MVP:** Milestones 1 to 3. A scheduler imports a schedule, audits it, and sees every impossible move with an explanation and a map. That is useful even if nothing else gets built.

## 3. Milestones

Each one is tested by hand before the next one starts.

**1. Campus map and master data**
- Adds: login with roles, the campus map, editing of campus, building and zone shapes, rooms with facilities, accessibility, blocked times and CSV or XLSX import, a change log, Indonesian and English.
- Done when: one command loads the seed data, an edited zone is saved and logged, and a broken room file gives an error for each wrong row.
- Concepts: coordinates and projections, spatial indexes, OpenStreetMap's license.

**2. Travel time matrix**
- First, a small repair of Milestone 1: after the browser's back button, the list next to the map forgets the search. It should come back as it was, as after "Kembali ke daftar".
- Adds: calculated times between all zones, measured and manual values with a reason, and a peak-hour setting.
- Done when: every pair of zones has a value or is listed as missing, and a manual value wins and shows who entered it.
- Concepts: road networks as graphs, shortest paths, routing profiles.

**3. Import and audit (MVP)**
- Adds: schedule import with a preview of errors, simple forms for classes, groups and lecturers, the validator, a list of problems, and impossible moves on the map.
- Done when: the audit finds every problem planted in the synthetic schedule and reports no others, and the example from Cilibende shows the gap, the time needed and the shortfall.
- Concepts: hard and soft constraints, and how overlaps and travel are checked quickly.

**4. Portals and timetable editor**
- Adds: student and lecturer pages, the route to the next class, room search on the map, problem reports, lecturer availability, and the editor with live checks and suggestions.
- Done when: the student schedule opens offline, a move that breaks a hard rule isn't saved and says why, everything works with a keyboard, and student pages stay within the size budget.
- Concepts: searching for neighbouring solutions, and why valid slots are computed once per drag.

**5. Automatic generation**
- Adds: schedules made by CP-SAT, progress while it runs, a score for each goal, and an explanation when no schedule is possible.
- Done when: the pilot gets a schedule without hard violations, or a list of the rules that conflict, and the benchmark compares it with the greedy baseline.
- Concepts: constraint programming, and why a result can be "best", "good so far" or "ran out of time".

**6. Changes and publishing**
- Adds: requests to reschedule, make-up classes, repair with few moves, draft reviews, approval, publishing, version comparison, notifications, calendar feeds and exports.
- Done when: closing a room is repaired by moving as few classes as possible, and a published version can't be edited.
- Concepts: the minimal perturbation problem.

**7. Analytics, report and deployment**
- Adds: room use by campus and time, the before-and-after report, a running server near Jakarta or Singapore, and the README.
- Done when: one command produces the report, and the README covers everything in the specification.
- Concepts: how to read the results, and what they don't prove.

## 4. Approaches

| | A. Laravel app with a Python solver | B. UniTime with our own portals | C. Everything in Python |
|---|---|---|---|
| Idea | One app holds the data, rules and pages. A small service solves | UniTime makes the schedules. We add maps, audits and student pages | A Python backend holds the rules and the solver, with React on top |
| Good | Saving never waits for the solver. The starter kit gives login, queues and pages | Used by real universities, and it already knows travel times | One language for rules and solver |
| Bad | Two languages must agree on the rules | A large Java system with its own data model. Little left to learn | No starter kit, so login, queues and pages take longer |

**Chosen: A**, as in the specification. [ADR 0002](decisions/0002-one-validator.md) covers its weak point.

## 5. Architecture

```
Browser: pages, map, timetable editor
      |
      v
Laravel app ------------> PostgreSQL + PostGIS
      |                          ^
      v                          |
Queue worker --------------------+
      |
      v
Solver service (Python, CP-SAT)

OSRM runs only while the travel matrix is calculated.
```

| Folder | Job |
|---|---|
| `app/Gis` | Campus, building, gate and zone shapes, OpenStreetMap import |
| `app/Travel` | Routes from OSRM, times that people measured or set, the travel matrix |
| `app/Academic` | Semesters, courses, groups, lecturers, rooms, import of rooms |
| `app/ChangeLog` | Who changed what |
| `app/Validation` | The scheduling rules |
| `app/Solver` | Sends problems to the solver, keeps results, runs the benchmark |
| `app/Scheduling` | Schedules with their classes, import of schedules, audits, change requests, publishing |
| `app/Outbound` | Notifications, calendar feeds, exports |
| `resources/js` | Pages and shared components, with `map/` and `timetable/` loaded only when needed |
| `solver/` | The Python service and its tests |
| `osrm/` | Routing profiles |
| `tests/golden/` | Test cases shared by PHP, TypeScript and Python |

Rules between the parts:

- `Validation` uses no other part, no database and no clock. A test fails if that changes.
- The solver stores nothing and receives IDs, never names.
- If the solver is off, everything works except generation and repair.
- Long jobs run in the queue. The solver sends a line for each better solution, the worker saves it, and the page asks for news every two seconds.
- Route lines are stored with the travel times, so showing a route on the map never calls a routing service.
- Imports and exports go through adapters. CSV and XLSX come first, and another format won't change the rest.
- `.env.example` lists every variable the app needs.

## 6. Data model

| Area | Tables |
|---|---|
| Places, from OpenStreetMap | `campuses`, `zones`, `buildings`, `gates`, and `removed_places`, so loading the files again doesn't bring back what someone deleted |
| Rooms | `rooms`, `room_aliases`, `facilities`, `room_blocks` |
| Travel | `travel_points`, `travel_routes`, `travel_settings`, `travel_runs`, `travel_overrides` |
| Calendar and rules | `terms`, `holidays`, `schedule_rules` |
| Teaching | `courses`, `student_groups`, `lecturers`, `lecturer_times`. When a later milestone needs them: `units`, `programs`, `curriculum_courses` |
| Schedules | `schedules`, `class_sessions` with their groups, lecturers and facilities, `audits`, `audit_violations`, `solver_runs` |
| Changes | `change_requests`, `approvals`, `activity_log` |
| People | `users`, roles, `students`, `enrollments`, `calendar_tokens`, `notifications`, `problem_reports` |

The main columns:

| Table | Columns |
|---|---|
| `travel_routes` | from zone, to zone, on foot or by road, each part with metres and seconds, the lines for the map |
| `travel_settings` | walking speed, pick-up time, buffers, peak hours |
| `travel_runs` | from zone, to zone, mode, minutes, when it was, note, author |
| `travel_overrides` | from zone, to zone, mode, normal and peak minutes, reason, author |
| `terms` | first day of classes, first and last day of UTS and of UAS |
| `schedule_rules` | teaching days and hours, minutes per SKS, breaks, longest walk |
| `class_sessions` | schedule, course, lecture, practical or recitation, SKS, size, length in minutes, weeks, types of rooms that fit, on site, in the field or online, day, start minute, room or field location |
| `audit_violations` | audit, rule, who, both classes, both places, weeks, gap, required minutes, shortfall with and without the buffer |

Seven choices behind it:

1. **Travel goes from zone to zone.** Every campus has at least one zone, and Dramaga has 16. The minutes follow from the stored route, the settings and what people entered, so a changed setting counts at once.
2. **Student groups form a tree.** A practical group belongs to a lecture group. Overlaps are checked for the smallest groups.
3. **Every schedule has its own classes**, with their groups, lecturers, time and room ([ADR 0012](decisions/0012-each-schedule-has-its-own-classes.md)). At first, what must be taught was going to be apart from when and where.
4. **The database accepts invalid schedules**, because the audit has to store and show them. Only the validator judges.
5. **A published version never changes.** Every change creates a new version.
6. **The table is called `class_sessions`** because Laravel already has one called `sessions`.
7. **Weeks are numbered as in IPB's calendar:** 1 to 7, then UTS in week 8, then 9 to 15. Week 3 of a Monday class is its third Monday, so holidays and make-up days don't change the number.

## 7. Scheduling rules

**Hard rules**

| Code | Broken when |
|---|---|
| `ROOM_OVERLAP`, `LECTURER_OVERLAP`, `GROUP_OVERLAP` | Two sessions use the same room, lecturer or group at the same time |
| `ROOM_TOO_SMALL`, `ROOM_WRONG_TYPE`, `ROOM_LACKS_FACILITY` | The class doesn't fit the room |
| `ROOM_BLOCKED`, `LECTURER_UNAVAILABLE` | The time is blocked |
| `OUTSIDE_HOURS`, `BREAK_TIME` | The session is outside teaching hours or inside a break |
| `TRAVEL_TOO_SHORT` | The gap between two consecutive sessions is shorter than travel plus buffer |
| `REGION_SAME_DAY` | One person or group has sessions in Sukabumi and Bogor on the same day |
| `LONG_WALK` | Two consecutive classes inside Dramaga need a walk above the limit |

A missing travel time is reported as `TRAVEL_UNKNOWN`. It is missing data, not a violation, and never counts as zero.

**How travel is checked**

- For each lecturer and each smallest group, sessions are sorted by day and time. Every neighbouring pair that meets in the same week is checked, however long the gap.
- The peak value applies when the first class ends in peak hours.
- Online classes have no place. If one lies between two classes on site, the whole trip must fit in one of the gaps beside it.
- Field locations, such as university farms, are zones with travel times entered by hand.

**Soft rules**, with starting weights that schedulers can change:

| Goal | Cost | Weight |
|---|---|---|
| Fewer campus changes | Each change per group or lecturer per day | 20 |
| Fewer student conflicts | Each student with two clashing classes | 10 |
| Balanced days | Each teaching hour above 6 per day | 5 |
| Lecturer preferences | Each hour in an unwanted period | 4 |
| Fewer idle gaps | Each empty hour between two classes | 3 |
| Same room for one course | Each extra room | 1 |
| Shorter walks in Dramaga | Each 5 minutes above 10 | 1 |

Student conflicts come from KRS data when it exists, and from the curriculum plan otherwise. They stay soft, because mayor-minor, supporting and repeated courses can make zero conflicts impossible.

## 8. Algorithms

Details and sources: [05-algorithms.md](research/05-algorithms.md).

- **Validator.** Takes a schedule and the facts, returns a list of violations. It is the only judge.
- **Suggestions.** Try every time and room for the selected session, then swaps with one other session. Show the best five, at most five seconds later.
- **Generator.** CP-SAT chooses a time and zone for each session, then rooms. It starts from the greedy result and stops at a time limit. If no schedule exists, a second run names the groups of rules that conflict.
- **Repair.** Free only the sessions in the violation, then their neighbours, until a solution appears. Each moved class has a cost.
- **Baseline.** A greedy method that places the hardest sessions first. `php artisan lintas:benchmark` compares all methods.

The validator checks every result before it is saved. Milestone 5 starts by measuring the model's size, because I found no published CP-SAT example with travel between campuses.

## 9. What people will see

**An audit result** (from the invented schedule):

```
APK A, semester 1   Senin

o 15.00–15.50   SIN-CLB-C1.01    Logika Informatika
|               Cilibende        Responsi SIN-APK103, 37 mahasiswa
|
X Tidak mungkin, kurang 11 menit. Jeda 10 menit, perlu 21 menit.
:   Mengapa 21 menit?
:     Jalan ke Pintu 2, Jalan Kumbang                              2 menit
:     Menunggu ojol                                                5 menit
:     Naik ojol ke Pintu masuk utama, Jalan Andi Hakim Nasoetion   6 menit
:     Jalan ke Baranangsiang                                       3 menit
:     Waktu cadangan                                               5 menit
|
o 16.00–17.40   SIN-BRN-B1.01    Dasar Pemrograman
                Baranangsiang    Kuliah SIN-APK101, 37 mahasiswa
```

The line between the two classes is their way: solid during a class, dotted in between. The explanation is folded until someone asks for it, and leads to the route on the map. Each class has a button to change it. Suggestions for another time come with Milestone 4.

Travel problems have two levels, each with its own icon and words:

- **Tidak mungkin:** the trip itself doesn't fit in the gap.
- **Terlalu mepet:** the trip fits, but the buffer doesn't.

**The next-class card** on a student's phone:

```
Kelas berikutnya · Senin 16.00
Dasar Pemrograman
SIN-BRN-B1.01, Kampus Baranangsiang
Berangkat paling lambat 15.39 · perlu 21 menit dari Cilibende
[Lihat rute]
```

For the first class of the day, the student can pick a starting point. The app never tracks location.

**The editor.** Days and times run across, rooms run down. It can also show one student group, lecturer or campus. Blocks keep their length while they are dragged. Picking up a session lights up valid slots, and hovering over another slot says which rule it breaks. A move is saved only if it adds no new hard violation. Sessions can be parked in an "unplaced" list, so larger changes never need an invalid schedule. Keyboard users choose "Pindahkan" and pick from a list of valid slots.

## 10. Performance

| Target | How I check it |
|---|---|
| LCP up to 2.5 s, CLS under 0.1 | Lighthouse CI on key pages, with a mid-range phone profile on throttled 4G |
| INP under 200 ms | A page-load test can't measure INP. I use Total Blocking Time there, plus a scripted tap and drag test |
| 75th percentile | Needs real visitors. Until there are some, reports say "lab result" |
| Student pages up to 200 KB of JavaScript, without the map | `size-limit`. The build fails above it |
| Valid slots appear within 50 ms | Benchmark with the pilot data |
| 2,000 sessions audited within 5 s | Benchmark in the test suite |

The other frontend and backend rules in [the specification](spec.md) apply as written: React Compiler, server rendering ([for every page](decisions/0011-server-draws-first-view.md)), split code, lazy maps and editor, prefetching, deferred and once props, virtual lists, self-hosted fonts, query caching and database indexes.

One limit: the offline schedule can't include OpenStreetMap tiles, because their policy forbids storing them. It shows a simple campus outline of our own.

## 11. Privacy and security

- Every page says "Prototipe independen, bukan sistem resmi IPB". No IPB logo.
- Only synthetic people, until there is written permission for real data.
- Lecturer availability stores times, not reasons.
- Calendar links are random, can be revoked, and are stored as hashes.
- The offline copy on a phone is deleted at logout.
- Starting retention times: notifications 90 days, problem reports 1 year, enrollments 1 year after the term, change log 2 years.

| Role | Can see | Can change |
|---|---|---|
| Student | Own schedule, rooms | Own reports and settings |
| Lecturer | Own schedule, rooms | Own availability, change requests |
| Department admin | Classes and drafts of their unit | Classes, assignments, sizes and draft reviews of their unit |
| Scheduler | All schedules, lecturers' available times | Schedules, imports, approval, publishing, travel times |
| Room manager | Rooms and room use, without names | Rooms and blocked times |
| Super admin | Users, roles, settings, change log | Users, roles, settings, travel times |

## 12. Testing

| What | Tool |
|---|---|
| Each rule: one valid case, one broken case, one exactly on the limit | Pest |
| Shared cases, so PHP, TypeScript and Python agree | Pest, Vitest, pytest |
| Random schedules: the fast validator must match a slow, simple one | Pest |
| Small problems with a known best answer | pytest |
| The rules for walking and riding, on a small invented map | Pest with a real OSRM in Docker |
| Each role sees only what it may see | Pest |
| Map and editor with mouse and keyboard, small screens, offline schedule | Vitest, Playwright |
| Nothing of one person reaches another while the app and the program that draws pages stay in memory | Playwright against the app in Docker |
| People see a page before its scripts have arrived | Playwright, with scripts turned off |
| Style, types and speed | Pint, Larastan, TypeScript, Oxlint, Oxfmt, ruff, mypy, Lighthouse CI, size-limit |

All of them run after each milestone. What fails is fixed, and what couldn't be checked is listed.

## 13. Evaluation

The pilot dataset imitates Sekolah Vokasi: about 300 weekly sessions, 36 student groups of about 40, 60 lecturers and the 60 synthetic rooms. It includes a few classes at Baranangsiang and Dramaga, as in the specification's example. A fixed seed makes it repeatable, and the script records every problem it plants, so the right answers are known.

In the "before" schedule, each program places its own classes without looking at travel, which is my guess at how such clashes arise. The report compares it with the greedy and CP-SAT schedules on hard violations, impossible moves, campus changes, idle gaps, room use and runtime.

Milestone 5 also runs a set seven times larger, close to the school's reported 10,523 students [N2], to see where the method stops working.

Because the data is invented, this shows that the method works. It doesn't show how much IPB would gain.

## 14. Trade-offs

| Choice | What we gain | What it costs |
|---|---|---|
| Rules in PHP, solver in Python | Saving never waits for the solver | Shared test cases must keep both in step |
| Travel between zones, not rooms | A small table that people can check by hand | Large buildings get an average time |
| One weekly pattern, not a date for each class | A much smaller problem | Make-up classes and holidays need extra handling |
| Our own timetable grid | The exact behaviour in the specification, with a free license | More work in Milestone 4 |
| Page asks for progress every two seconds | No extra server | A short delay |

## 15. Risks

| Risk | What I do about it |
|---|---|
| Rough travel times cause false alarms | Two levels of travel problem, visible origin of each value, and trips timed by people |
| IPB's real rules differ | Rules are settings. The twelve most important questions come first in the list |
| The CP-SAT model is too large | Measure first, then split by time and room, or by campus cluster |
| The map has no building names in the city campuses | CA and CB have their names. The others have invented ones until someone who knows them gives them their real ones ([questions 7 and 41](research/06-questions.md)) |
| This laptop runs out of memory | Docker gets a limit, and OSRM runs only when needed ([setup](setup.md)) |
| No permission for real data | Everything works with synthetic data |
| The project is large for one person | The MVP stands on its own after Milestone 3 |

## 16. Assumptions

All of these are settings. Question numbers refer to [06-questions.md](research/06-questions.md), which has a starting value for every other question too.

| Assumption | Starting value | Confirm with |
|---|---|---|
| Buffer | 5 minutes between campuses, 2 inside one campus | Question 22 |
| Walk inside one zone | 3 minutes | Measuring |
| Pick-up or parking | 5 minutes | Question 21 |
| Peak hours | 06:30–08:30 and 15:30–18:30 on weekdays | Measuring |
| Longest walk between classes in Dramaga | 20 minutes | Question 29 |
| Teaching hours | 07:00–18:00, as in IPB's guide [I22] | Question 11 |
| Minutes per SKS | 50 for a lecture or a recitation, 100 for a practical | Questions 1 and 12 |
| Breaks | Every day 12:00–13:00, Friday 11:30–13:00 | Question 2 |
| Team teaching | A lecturer without weeks of their own attends every week | Question 4 |

## 17. Versions

**Installed in Milestone 1**, and they work together:

| Part | Versions |
|---|---|
| Backend | PHP 8.5, Laravel 13.48, Octane 2.28, laravel-magellan 2.3, Spatie permission 8.6 and activitylog 5.1, OpenSpout 5.16 |
| Frontend | Inertia 3.12, React 19.3 with React Compiler, TypeScript 5.9, Tailwind CSS 4.3, Vite+ 1.8, which brings Vite 8, Vitest, Oxlint and Oxfmt |
| Map | Leaflet 1.9, Leaflet-Geoman 2.20 (free version) |
| Services | PostGIS image 18-3.7, FrankenPHP image 1-php8.5, Node image 24 |
| Tests | Pest 5.4, Vitest 5.1, Playwright 1.66, Lighthouse CI 0.18, size-limit 14.3 |

Three of these differ from the first list. TypeScript stays at 5.9 and Vite+ replaces ESLint and Prettier, because Laravel's starter kit comes with them. Playwright replaces Pest's browser tests, because those need PHP's `sockets` extension, which isn't turned on in this PHP for Windows.

**Added in Milestone 2:** OSRM 26.11, in Docker.

**Planned**, the latest stable versions on 2026-12-18:

| Part | Versions |
|---|---|
| Editor | Pragmatic drag and drop 4.0, TanStack Virtual 3.15 |
| Solver | Python 3.13, FastAPI 0.168, OR-Tools 9.15, pytest 9.2 |

## 18. Not verified

- IPB's websites didn't respond from this machine on 18 December. Official pages were read through a search index, so the main ones still have to be opened once.
- Travel times are calculated, but nobody has timed a trip yet. In Dramaga they also depend on corridors and doors that I guessed.
- Whether CP-SAT solves the pilot within a few minutes. Milestone 5 answers that first.
- My reading of the licenses and the privacy law isn't legal advice.

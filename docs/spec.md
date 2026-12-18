# Specification

Your original request from 2026-12-18, word for word. [plan.md](plan.md) builds on it.

---

Build "Lintas", a web-based course scheduling system with GIS for IPB University's campuses. It finds and prevents schedules that students and lecturers can't physically follow, such as a class that ends at 15:50 at Kampus Cilibende followed by one that starts at 16:00 at Kampus Baranangsiang. It's a portfolio project and an independent prototype that I may propose to the university, so prioritize correct scheduling logic, verified campus data, a fast interface, clear explanations, and clean code.

## Problem
- Consecutive classes for the same lecturer or student group are sometimes placed at different campuses without enough travel time.
- Schedules can also have room, lecturer, and student group clashes, rooms that are too small, and badly balanced days.
- The system must detect and explain these problems, prevent them when schedules are made, and fix them with as few changes as possible.

## Phase 0: Research and plan, with no app code yet
1. Campuses: Verify each campus from official IPB sources. Record its address, coordinates, area, main units, gates, source URL, access date, and confidence level. Start from these leads and report anything that differs:
   - Dramaga: main campus in Kabupaten Bogor, with the rectorate, S1 to S3 teaching, and internal campus buses
   - Baranangsiang: Kota Bogor, with research, executive postgraduate programs, and the IPB International Convention Center
   - Gunung Gede: Kota Bogor, with the School of Business, and also used by Sekolah Vokasi
   - Cilibende: Jl. Kumbang No. 14, Kota Bogor, with Sekolah Vokasi
   - Taman Kencana: Kota Bogor, but sources disagree on its current use
   - Sukabumi: Sekolah Vokasi campus in Kota Sukabumi
2. Campus areas and buildings: Get campus boundaries, building footprints, names, entrances, internal roads, and footpaths from OpenStreetMap using the Overpass API. Keep OSM IDs, cache the results, and follow ODbL attribution and share-alike rules. Also research Dramaga's campus bus routes and hours.
3. Rooms: Full room lists aren't public. Never scrape SIMAK or any other login-protected IPB system.
   - Find out how room codes work, such as "CB" in my example, and ask me about anything you can't verify.
   - Create a room data template in CSV and XLSX that the academic office could fill in, with code, building, floor, capacity, type, facilities, and accessibility.
   - During development, use synthetic rooms that are clearly labeled as fake.
4. Travel times: Plan how to estimate travel times between campuses, and between buildings or zones inside Dramaga. Cover walking, campus bus, angkot, motorcycle or ojol, and car, with peak-hour adjustments for Bogor traffic and buffers for walking between the gate and the room.
5. Algorithms: Review research and tools for the university course timetabling problem (UCTP), including:
   - The ITC 2019 model, especially its SameAttendees travel-time constraint
   - UniTime's travel-time matrix and distance conflicts
   - The minimal perturbation problem
   - Google OR-Tools CP-SAT, MIP, and metaheuristics
   Also search repository.ipb.ac.id for IPB theses on course scheduling and campus GIS, and explain how this project differs.
6. Write a list of questions I should ask the academic office, lecturers, and students to confirm the real rules.

Save the results in docs/research/, data/seed/ as GeoJSON and CSV, and docs/decisions/ as short architecture decision records. Then write docs/plan.md with the scope, MVP, data model, architecture, algorithm choice, trade-offs, risks, and assumptions.

## Users and roles
- Students: weekly schedule, a next-class card with location, travel time, and when to leave, room search on the map, change notifications, problem reports, and a calendar subscription
- Lecturers: teaching schedule across campuses, availability and preferences, and requests to reschedule or hold a make-up class (kuliah pengganti), with suggested valid times and rooms
- Study program and department admins: course offerings, parallel classes, lecturer assignments, expected class sizes, and draft reviews
- Academic schedulers: terms, data imports, schedule audits, automatic generation, version comparison, approval, publishing, and change requests
- Room managers: rooms, facilities, accessibility, and blocked times such as maintenance
- Super admins: users, roles, and settings

## Scheduling rules
Time model:
- Use the Asia/Jakarta time zone.
- Make the time grid configurable. By default, use 50-minute teaching units that start on the hour, with a 10-minute changeover, Monday to Friday, and Saturday as an option.
- Support a Friday prayer break, a daily break, and longer practical (praktikum) blocks. Confirm the real rules with me.
- Support team teaching and joint classes, where one session has several lecturers or student groups.
- Support field locations, such as university farms, and online sessions that need no room or travel time.
- Exam scheduling is out of scope for now.

Hard constraints:
- No overlaps for rooms, lecturers, or student groups
- Rooms must fit the class size and room type
- Lecturer unavailability and blocked times must be respected
- For consecutive sessions of the same lecturer or student group, the gap must be at least the travel time between locations plus a buffer
- No same-day moves between Sukabumi and the Bogor campuses

Soft constraints, with adjustable weights:
- Fewer campus changes per day
- Fewer idle gaps and better-balanced daily loads
- Lecturer time preferences
- The same room for the same course where possible
- Shorter walks between buildings inside Dramaga, with a configurable limit beyond which long walks become a hard constraint
- Conflicts for individual students, based on KRS enrollments when available and the curriculum plan for each cohort otherwise. Mayor-minor programs, supporting courses, and repeated courses create conflicts that group checks miss, and electives can make zero conflicts impossible.

## Algorithm design
1. Validator: Implement the rules as deterministic, well-tested pure functions. It's the source of truth. Each violation must state who is affected, both sessions, both locations, the available gap, the required travel time, and the shortfall in minutes.
2. Generator: Use OR-Tools CP-SAT in a Python service.
   - On an hourly grid, convert each travel time into the number of free slots needed between sessions at two locations.
   - Model travel mainly at the campus level to keep the model small, and use zones for Dramaga's buildings.
   - If the full model is too large, split it by school, faculty, or campus cluster, or assign times before rooms.
   - Use time limits, fixed random seeds, and solution hints.
   - Return the solution status and a breakdown of the objective. If no solution exists, use assumption literals to show which groups of constraints conflict.
   - Re-check every result with the validator before saving it.
3. Repair: Treat mid-semester changes as a minimal perturbation problem. Keep unaffected sessions fixed, and penalize changes to the published schedule.
4. Baseline: Add a simple greedy heuristic and a benchmark command that compares hard violations, campus changes, idle gaps, room use, and runtime.

## Timetable editor
- Show the schedule as a grid of days, times, and rooms, with views by student group, lecturer, room, and campus.
- Let schedulers drag sessions to new times and rooms. Blocks must keep their length, such as a 2-hour lecture or a 3-hour practical.
- Load the relevant sessions, availability, and travel requirements into the editor so valid slots light up while dragging.
- Confirm every change with the server-side validator before saving it, and show any violations with their explanations.
- When a scheduler selects a session, suggest the best valid alternatives.

## GIS
- Store locations in PostGIS.
- Let admins draw and edit campus, building, and zone shapes on the map.
- Use OpenStreetMap tiles only as their usage policy allows, always show attribution, and make the tile source configurable.
- Precompute the travel time matrix with OSRM running locally in Docker on a small extract around Bogor. Store the results, and record whether each value was computed, measured, or set by hand. Never call a routing service on each page request.
- Map views: campuses and buildings, room search, a student's route between classes with a leave-by time, lines showing impossible transitions, and room use by campus and time.

## Performance
Targets:
- Meet Google's "good" Core Web Vitals at the 75th percentile on mobile: LCP of 2.5 seconds or less, INP under 200 ms, and CLS under 0.1.
- Test with a mid-range Android phone profile on throttled 4G.
- Set a JavaScript budget for student pages, starting at about 200 KB compressed without the map, and fail the build if a page goes over it.
- Run Lighthouse CI on key pages in the test pipeline.

Frontend:
- Enable React Compiler.
- Use Inertia SSR for student and lecturer pages.
- Split code by page, and lazy-load the map, timetable editor, and charts.
- Use Inertia prefetching for likely next pages, deferred props for slow data, and once props for data that rarely changes, such as campuses and travel times.
- In the editor, compute valid slots once when a drag starts, keep dragging entirely on the client, and send only the final drop to the server.
- Virtualize long lists and large grids.
- Move heavy calculations to a Web Worker if they block the main thread.
- Use Leaflet's canvas renderer if the map draws many shapes.
- Make the student app a PWA that caches each student's schedule for instant and offline viewing.
- Reserve space for content that's still loading to avoid layout shifts, and self-host subset fonts.

Backend:
- Cache common queries, and index the database columns used for schedule lookups.
- Send only the props each page needs.
- Deploy close to users, such as in Jakarta or Singapore.

## Data, privacy, and security
- Present the app as an independent prototype. Don't use the official IPB logo or imply that it's an official system.
- Keep real personal data out of the repository. Use synthetic data for development and demos.
- Use role-based access, so students only see their own schedules and lecturer availability stays private.
- Keep an audit log of schedule changes and approvals.
- Follow the principles of Indonesia's Personal Data Protection Law (UU PDP), including data minimization, purpose limitation, retention limits, and security.
- Exchange data with existing academic systems through import and export adapters, starting with CSV and XLSX.

## Tech stack
- Latest stable Laravel with the official React starter kit (Inertia, React, TypeScript, and Tailwind CSS)
- TypeScript in strict mode
- Laravel Octane for faster responses
- PostgreSQL with PostGIS, using clickbar/laravel-magellan
- Python with FastAPI and OR-Tools for the solver service
- Laravel queues for audit and solver jobs, with progress shown in the UI
- Leaflet through react-leaflet, with a drawing plugin for editing shapes
- A maintained drag-and-drop or calendar library for the timetable editor. Check licenses, because some calendar libraries charge for resource and timeline views.
- Docker Compose for the database, solver, and routing services
- Pest for Laravel tests, Vitest for React components, and pytest for the solver
- A .env.example file with every required variable

## Code structure
Keep these parts separate:
- GIS data and imports
- Travel time service
- Academic master data
- Validator
- Solver client and solver service
- Schedule versions, publishing, and change requests
- Notifications, calendar feeds, and exports
- React pages, shared components, and the timetable editor

## Design
- Use Indonesian as the default UI language, with English as an option.
- Create a clean, trustworthy interface that's easy to scan.
- If my React UI kit is available, reuse its components and design tokens.
- Make the student view mobile-first and every view keyboard accessible. Don't rely on color alone to show conflicts.

## Evaluation
- Create a realistic synthetic dataset for one pilot school or faculty that uses several campuses, and confirm the pilot with me.
- Include a current-style schedule with the kinds of problems I described.
- Show before-and-after metrics for hard violations, impossible transitions, campus changes, idle gaps, and room use.

## How to work
1. Check for PHP, Composer, Node.js, PostgreSQL with PostGIS, Python, and Docker. If anything is missing, tell me how to set it up.
2. Complete Phase 0, then show me the findings, sources, seed data, plan, and any decisions you need from me. Wait for my approval before writing app code.
3. Build in these milestones, stopping after each one so I can test it:
   - Milestone 1: Campus map and master data for campuses, buildings, zones, and rooms
   - Milestone 2: Travel time matrix with manual overrides
   - Milestone 3: Academic data import and schedule audit, which is the MVP
   - Milestone 4: Student and lecturer portals, plus the timetable editor with live validation and suggestions
   - Milestone 5: Automatic generation with CP-SAT
   - Milestone 6: Change requests, repair, publishing, notifications, calendar feeds, and exports
   - Milestone 7: Analytics, before-and-after report, deployment, and documentation
4. After each milestone, run the tests, static checks, type checks, build, and performance checks for the pages built so far, then fix any problems. Be clear about anything you couldn't verify.
5. I'm using this project to learn scheduling algorithms and GIS, so after each milestone, briefly explain the key concepts and why you designed things that way.
6. Write a README with the problem, overview, setup steps, environment variables, data sources and licenses, algorithm explanation, performance results, evaluation results, limitations, and placeholders for screenshots.

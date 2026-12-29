# ADR 0012: Each schedule has its own classes

**Status:** Accepted on 2026-12-25
**Date:** 2026-12-25

## Context

The first data model kept what must be taught (`class_sessions`) apart from when and where (`placements`), and all versions of a schedule shared the same classes. Two things speak against that now that schedules come in from files:

- One row of a file holds everything about a class: course, groups, lecturers, size, time and room. A corrected file can change any of these, not only the time.
- A published version must never change. With shared classes, a new lecturer in a draft would also change the published version, unless extra rules prevent it.

## Decision

- A class belongs to one schedule. It holds its course, kind, groups, lecturers, size, weeks and needs, and also its day, time and place. Those last three can be empty.
- Courses, groups, lecturers and rooms are shared by all schedules.
- An import always makes a new schedule. Nothing is overwritten, and two versions can stand next to each other.
- An audit keeps a copy of what it looked at: hours, rooms, groups and travel times. Its explanations stay true after someone edits a class, and the page says when an audit is out of date. Names of lecturers aren't copied.

## Options considered

| Option | For | Against |
|---|---|---|
| Shared classes, with a time and room per version | A change of lecturer counts everywhere at once | It also changes what was published. A file with other groups or sizes doesn't fit |
| **Each schedule has its own classes** | A version is complete and can be frozen, copied and deleted as a whole | A correction in two versions has to be made twice |
| Each version as one JSON document | Simple to copy and freeze | No foreign keys, and hard to search |

## Consequences

- A copy of the pilot's schedule is about 300 rows, so space doesn't matter.
- Comparing versions (Milestone 6) has to know which classes belong together. A copied class will remember which class it came from.
- The solver gets the classes of one schedule and nothing else.
- Rooms, groups, lecturers and courses can't be deleted while a class uses them.

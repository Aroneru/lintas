# ADR 0008: Build the timetable grid ourselves, with Pragmatic drag and drop

**Status:** Accepted on 2026-12-18
**Date:** 2026-12-18

## Context

The editor shows days, periods and rooms, lights up valid slots during a drag, keeps block lengths, handles large grids and works with a keyboard. Calendar libraries are made for free-form times, not for a fixed grid of rooms.

## Decision

Build the grid with CSS grid, TanStack Virtual for large views, and Pragmatic drag and drop for dragging.

Keyboard users select a session, choose "Pindahkan", and pick from a list of valid slots. The same list shows the best alternatives, so it is useful to everyone.

## Options considered

| Option | License | Why not |
|---|---|---|
| **Own grid and Pragmatic drag and drop 4** | Apache 2.0 | Chosen |
| Own grid and dnd-kit | MIT | The new React package is still at 0.5, and the stable one hasn't changed since 2024 |
| EventCalendar 5 | MIT | Good room views, but lighting up valid slots and virtual scrolling would fight the library |
| FullCalendar with resource views | Commercial, non-commercial or GPLv3 | Room views are in the paid part |
| react-big-calendar | MIT | Same limits as EventCalendar |

## Consequences

- More work in Milestone 4, but full control over speed and accessibility.
- Valid slots are computed once when a drag starts. The server checks only the final drop.

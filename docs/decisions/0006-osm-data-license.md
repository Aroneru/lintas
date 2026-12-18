# ADR 0006: Keep OpenStreetMap data separate, under its own license

**Status:** Accepted on 2026-12-18
**Date:** 2026-12-18

## Context

OpenStreetMap data uses the Open Database License (ODbL). It requires credit, and a database derived from it must be shared under the same license [M2]. Room lists, schedules and personal data must not fall under that rule. The OSM community guidelines treat independent data next to OSM data as a collective database, so long as each kind of data comes entirely from one side [M4].

## Decision

- Campus, building, gate, path and zone **shapes** are ODbL. They live in `data/seed/osm` and in their own database tables, with OSM IDs.
- The travel-time matrix is calculated from OSM roads, so the whole table counts as ODbL data, including corrections by hand. The names of people who entered values never leave the app.
- Rooms, schedules and user data live in other tables and only refer to a building by ID.
- Shapes that admins draw on top of the map go into the ODbL tables, and the app offers those shapes as a download.
- Every map shows "© OpenStreetMap contributors" with a link.

For map tiles, the tile address is a setting. The app sends a normal referrer, never downloads tiles in advance and never stores them for offline use, because the tile policy forbids it [M3].

## Consequences

- The offline student schedule can't include OSM map tiles. It shows our own simple campus outline instead.
- This is my reading of the license, not legal advice.

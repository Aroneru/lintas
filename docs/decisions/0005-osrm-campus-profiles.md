# ADR 0005: OSRM with our own profiles and a small Bogor extract

**Status:** Accepted on 2026-12-18
**Date:** 2026-12-18

## Context

Three findings rule out a standard OSRM setup:

1. Most roads inside Dramaga are tagged `access=private`. OSRM's walking profile refuses private ways, and its car profile refuses private service roads [M5]. Routes inside the campus would fail or take long detours.
2. The OSRM image on Docker Hub was last updated in 2021. Current releases are on `ghcr.io/project-osrm/osrm-backend`.
3. This machine has 16 GB of memory and little of it free. Processing all of Java isn't practical.

## Decision

- Write two small profiles, for walking and for motorcycles, that allow private roads inside IPB's boundaries.
- Feed OSRM a road extract of the Bogor area only. Sukabumi isn't needed, because same-day moves there are never allowed.
- Run OSRM only inside an Artisan command that fills the matrix. It isn't part of the running application.
- Draw missing footpaths as our own connectors, and offer them to OpenStreetMap.

## Consequences

- The profiles need tests: a few known routes with expected distances.
- The extract must be rebuilt when roads change. The command records the date of the map data.

## Changed on 2026-12-24, while building it

**Our own connections stay ours.** I don't offer them to OpenStreetMap, because they are a guess: 362 corridors between buildings in Dramaga that touch, and 847 doors to paths within 30 m. That map should only have what someone has seen on site. They are in `roads.osm.gz` with the tag `lintas`. Without them, 43 of the 120 walks in Dramaga were more than twice the straight line. With them, none is.

**A ride starts and ends at a pick-up point**, a place where a driver can stop, in [pickup_points.csv](../../data/seed/pickup_points.csv). OSRM calculates all combinations, and the fastest one counts.

**The profiles** are in [walk.lua](../../osrm/walk.lua) and [ride.lua](../../osrm/ride.lua):

| | On foot | By motorcycle |
|---|---|---|
| Where | Streets, paths, stairs and our own corridors | Streets, but no motorways |
| One-way streets and turn restrictions | Don't count | Count |
| Private roads | Only on a campus | Only on a campus, and not to pass through |
| Speed | 4 km/h, only to compare ways. The minutes use the speed in the settings | 20 km/h on large streets, 15 on small ones and 10 on service roads |

The 20 km/h come from IPB's advice of 45 minutes for 15 km. The other two are a guess.

**The tests** ask a real OSRM for routes on a small invented map, where each rule has its own corner. They need Docker, so they aren't part of `composer check`. GitHub runs them in a job of their own.

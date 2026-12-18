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

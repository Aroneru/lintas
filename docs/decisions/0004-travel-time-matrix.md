# ADR 0004: A stored travel-time matrix with a known origin for every value

**Status:** Accepted on 2026-12-18. The academic office still has to confirm the mode that sets the hard limit.
**Date:** 2026-12-18

## Context

Travel time is the core of this project, and no official table exists. Some values will be computed, some timed on foot, and some corrected by hand. Details: [04-travel-times.md](../research/04-travel-times.md).

## Decision

Store one row per direction, mode and time of day. Each row has its minutes, its origin (`computed`, `measured` or `manual`), a date, a note and who entered it. When several exist, `manual` wins over `measured`, and `measured` over `computed`.

The required gap is:

```
walk to the gate + ride or walk + pick-up or parking + walk to the room + buffer
```

- **Hard limit:** the fastest mode anyone can use without owning a vehicle, which is walking or a motorcycle taxi.
- **Warning:** the gap is enough by motorcycle but not by the slower modes.
- **Missing value:** reported as missing data. It never counts as zero.

Each violation shows the shortfall with and without the buffer.

## Options considered

| Option | For | Against |
|---|---|---|
| **Stored matrix** | Fast, repeatable, can be corrected by people | Must be recomputed when the map changes |
| Ask a routing service each time | Always current | Slow, and results change between checks |
| Straight-line distance | Simple | Wrong where roads are one-way or paths are missing |

## Consequences

- Neighbouring campuses sit on the edge: Cilibende to Gunung Gede is about a 9-minute walk, which fits a 10-minute gap only without the buffer. That is why both shortfalls are shown.
- Using motorcycle taxis as the limit assumes students can pay for them. The academic office should decide whether that is fair.

## Changed on 2026-12-24, while building it

- **Routes are stored, not minutes.** `travel_routes` has every part of a trip in metres and seconds, and its line on the map. The minutes follow from the route, the settings and what people entered, each time the table is read. A changed walking speed or buffer counts at once, and no old number can stay behind. On my laptop, that takes about 35 ms for all pairs.
- **Every measurement is kept**, and the middle one counts. One lucky or unlucky trip then changes little. Measurements in peak hours are counted separately.
- **A time set by hand needs a reason.** Only people who may change travel times see who entered it. Names and reasons are never in the download.
- **If someone only enters the normal time**, peak hours add the calculated extra minutes. Otherwise a trip in peak hours could look faster than outside them.
- **Missing pairs are listed** on the page for those who can do something about them. So are zones that changed after their routes were calculated.

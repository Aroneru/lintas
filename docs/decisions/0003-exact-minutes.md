# ADR 0003: Store exact minutes, and derive slots

**Status:** Accepted on 2026-12-18. IPB still has to confirm the default grid.
**Date:** 2026-12-18

## Context

The specification uses 50-minute units that start on the hour with a 10-minute changeover, so a two-unit class ends at 09:50. PPKU's published schedule agrees on the start times, and has a one-unit class from 09:00 to 09:50. But its two-unit classes have no break inside: 08:00 to 09:40, then 10:00 to 11:40 [I23].

A travel rule is only right if the gap is right. Counting slots would hide the difference between a 10-minute and a 20-minute gap. Walking from Cilibende to Gunung Gede needs about 14 minutes with a buffer, so that difference decides the result.

## Decision

- Store each placement as a day, a start minute and a length in minutes.
- Describe the grid as data: start times, unit length, changeover and breaks, per term and per unit if needed.
- The validator compares exact minutes. The solver uses slots derived from the grid, rounded up so it is never less strict than the validator.
- Store which weeks a class meets. The default is every week.

## Consequences

- Both timing patterns work without code changes.
- A practical of one SKS lasts 170 minutes by regulation [I21]. Three units on the default grid, 08:00 to 10:50, are exactly 170 minutes.
- All times are Asia/Jakarta. Calendar dates are only worked out for feeds, make-up classes and the next-class card.

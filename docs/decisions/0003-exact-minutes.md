# ADR 0003: Store exact minutes, and derive slots

**Status:** Accepted on 2026-12-18. Someone who knows the classes at Sekolah Vokasi confirmed the lengths on 2026-12-24 ([questions 1 and 12](../research/06-questions.md#answers-so-far)). The academic office hasn't.
**Date:** 2026-12-18

## Context

The specification uses 50-minute units that start on the hour with a 10-minute changeover, so a two-unit class ends at 09:50. PPKU's published schedule agrees on the start times, and has a one-unit class from 09:00 to 09:50. But its two-unit classes have no break inside: 08:00 to 09:40, then 10:00 to 11:40 [I23].

A travel rule is only right if the gap is right. Counting slots would hide the difference between a 10-minute and a 20-minute gap. Walking from Cilibende to Gunung Gede needs about 14 minutes with a buffer, so that difference decides the result.

## Decision

- Store each placement as a day, a start minute and a length in minutes.
- Describe the grid as data: class hours, minutes per SKS and breaks. They are settings for all classes. If faculties turn out to differ, they can get settings of their own.
- The validator compares exact minutes. The solver uses slots derived from the grid, rounded up so it is never less strict than the validator.
- Store which weeks a class meets. The default is every week.

## Consequences

- Both timing patterns work without code changes.
- A practical of one SKS lasts 170 minutes by regulation [I21], and 100 minutes at Sekolah Vokasi. Lintas starts with 100. A class whose length doesn't match its SKS is pointed out, but keeps the length that someone entered.
- All times are Asia/Jakarta. Calendar dates are only worked out for feeds, make-up classes and the next-class card.

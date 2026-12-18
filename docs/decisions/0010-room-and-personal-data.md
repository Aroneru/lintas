# ADR 0010: Official exports for rooms, and synthetic people until there is permission

**Status:** Accepted on 2026-12-18
**Date:** 2026-12-18

## Context

**Rooms.** The specification says full room lists aren't public. That is partly true. IPB has a public room search called TLS that shows codes, capacity and facilities for many rooms [I25]. It doesn't need a login, but copying it in bulk without asking would be a poor start for a project that may be proposed to IPB.

**People.** Government Regulation 33/2026 puts the Personal Data Protection Law into practice. According to a published summary it applies from 16 January 2027 [L1]. Schedules of real students and lecturers are personal data.

## Decision

- Ask IPB for an official room export, or have the academic office fill in the template. Don't collect data from TLS or any other IPB system in bulk.
- Use synthetic rooms until then. Their codes start with `SIN-`, and every row says that it is fake.
- Use synthetic students and lecturers everywhere: in development, tests, demos and screenshots.
- Before any pilot with real data, get written permission that names who is responsible for the data, what it is used for and when it is deleted.

## Consequences

- The import must handle messy real files later. The template has a column for alternative room codes, because one room can have two.
- Lecturers' reasons for being unavailable aren't stored, only the times.

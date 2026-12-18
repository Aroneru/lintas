# ADR 0002: One validator decides, and the others share its data

**Status:** Accepted on 2026-12-18
**Date:** 2026-12-18

## Context

Three places need to know whether a placement is valid: the server, the editor in the browser and the Python solver. If each has its own rules, they will disagree sooner or later, and users will see slots that light up but can't be saved.

## Decision

The PHP validator in Laravel is the only source of truth. It is a set of pure functions: data in, list of violations out, no database and no clock.

The browser and the solver don't reimplement travel rules. The server prepares the facts, and both read them:

- required minutes between locations, by direction and time of day
- blocked times and the allowed patterns for each session

One folder of test cases in JSON is run by Pest, Vitest and pytest, so a disagreement breaks the build.

## Options considered

| Option | For | Against |
|---|---|---|
| **Validator in PHP, shared facts** | Saving never depends on another service, one place to fix a rule | Simple overlap checks still exist in three languages |
| Validator in Python, next to the solver | One language for rules and solver | Every save needs the Python service to be running |
| Separate rules in each place | Fast to start | They drift apart |

## Consequences

- Every solver result is checked again before it is saved. A rejected result is a bug in the model, and is logged as one.
- The shared test cases are written first, in Milestone 3.

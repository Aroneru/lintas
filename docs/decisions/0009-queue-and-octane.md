# ADR 0009: Database queue, and Octane only in Docker

**Status:** Accepted on 2026-12-18
**Date:** 2026-12-18

## Context

Development happens on Windows. Laravel Horizon requires PHP's `pcntl` extension, which isn't available in PHP for Windows. Octane's documentation points Windows users of FrankenPHP to its Docker image [M8]. Memory on this machine is limited, so every extra service counts.

## Decision

- Use Laravel's database queue for audits and solver jobs, with a progress row per job that the interface reads.
- Run the normal development server on Windows.
- Run Octane with FrankenPHP in Docker for performance tests and deployment.

## Options considered

| Option | For | Against |
|---|---|---|
| **Database queue** | No extra service, works on Windows | Slower than Redis at high volume, which we don't have |
| Horizon with Redis | Good dashboard | Doesn't install on Windows, and adds Redis |
| Everything in Docker | Same as production | Slow file access on Windows, and more memory |

## Consequences

- Octane keeps the app in memory between requests. The tests include a check that one user's data can't leak into the next request.
- Performance numbers are only valid when measured in Docker, and reports will say so.

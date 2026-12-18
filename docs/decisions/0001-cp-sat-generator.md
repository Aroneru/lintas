# ADR 0001: Generate schedules with CP-SAT

**Status:** Accepted on 2026-12-18
**Date:** 2026-12-18

## Context

The generator must respect hard rules, improve soft ones, and say *why* no schedule exists when that happens. It has to run on a laptop with a time limit. Background: [05-algorithms.md](../research/05-algorithms.md).

## Decision

Use OR-Tools CP-SAT in a separate Python service. Add a greedy heuristic as a baseline.

## Options considered

| Option | For | Against |
|---|---|---|
| **CP-SAT** | Handles either-or rules well, proves infeasibility, names conflicting rules, free | Large models need splitting. No published result with travel between campuses |
| Mixed-integer programming | Took first and second place in ITC 2019 | Those results needed heavy engineering, and the fastest solvers are paid |
| Simulated annealing or genetic algorithm | Easy to start, scales well | Can't prove that no solution exists or explain why |
| Adopt UniTime | Mature and already models travel time | A large Java system with its own data model and interface. Little would be left to learn or show |

## Consequences

- Model size is the main risk. Milestone 5 starts by measuring it on the pilot data before building anything on top.
- Explaining infeasibility needs a second run with one worker, so it is slower than solving.
- Repeatable benchmarks need a fixed seed, `interleave_search` and a deterministic time limit, not only a seed.

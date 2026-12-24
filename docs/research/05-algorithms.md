# Algorithms for course timetabling

Researched 2026-12-18. Source codes such as [A1] refer to [sources.md](sources.md).

## The problem

University course timetabling (UCTP) gives every class a time and a room without breaking hard rules, then improves the result against soft rules. It gets hard quickly: 300 classes with 40 possible start times and 50 rooms already have 2,000 options each, and every choice limits the others.

Researchers usually work with one of three versions:

| Version | Conflicts come from | Fit for Lintas |
|---|---|---|
| Curriculum-based | Groups of courses that the same cohort takes | Our starting point, because KRS data may not exist when the schedule is made |
| Post-enrolment | The actual list of students in each course | Our second step, when KRS data is available |
| ITC 2019 | Both, plus room travel times, week patterns and 19 kinds of distribution constraint | The closest match to the real problem |

## ITC 2019

The International Timetabling Competition 2019 used real data from ten institutions. Its model has four cost parts: time penalties, room penalties, broken distribution constraints and student conflicts [A2].

**SameAttendees** is the constraint that matters most here. The definition used by the winning team [A1, section 4.2.12]:

> The SameAttendees constraint says that if a class is scheduled at time t in room r, then another class cannot be scheduled such that the times overlap [...] the classes must be scheduled such that the travel time between the two assigned rooms does not exceed the duration between the two assigned times.

For two classes `i` and `j` where `i` comes first:

```
start(j) >= end(i) + travel(room(i), room(j))
```

It can be hard (for example, the same teacher) or soft with a penalty. ITC 2019 gives travel times in time slots [A3]. Student conflicts count in the same way: two classes conflict when they overlap or when the travel time doesn't fit.

What Lintas changes:

| ITC 2019 | Lintas |
|---|---|
| Travel time in slots | Travel time in minutes. Slots are derived from it for the solver only |
| One value per room pair | A value per direction, mode and time of day, because Bogor has one-way streets and peak hours |
| No buffer | A configurable buffer |
| Yes or no | An explanation: who, where, how many minutes are missing |

**Who won.** The organisers' page lists Holm, Mikkelsen, Sørensen and Stidsen (Denmark) first with 489 points, Rappos et al. (Switzerland) second with 322, and Gashi and Sylejmani (Kosovo) third with 273 [A4]. The first two used mixed-integer programming, the winner inside a fix-and-optimise method, and the third used simulated annealing [A2]. There was no time limit, so these results don't show what is possible in a few minutes on a laptop. None of the top three used CP-SAT.

## UniTime

UniTime is a mature open-source timetabling system. I read its documentation [A5, A6] and the solver's source code [A7].

| Behaviour | Value in the source code |
|---|---|
| Student walking speed | 1,000 m in 15 minutes (66.7 m per minute, or 4 km/h) |
| Which travel time is used | The travel-time matrix if it has a value, otherwise straight-line distance divided by speed |
| Unknown location | Treated as the maximum, 60 minutes |
| Student distance conflict | Travel minutes are greater than the break after the first class |
| Instructor, back-to-back rooms | Up to 0 m: fine. Up to 50 m: discouraged. Up to 200 m: strongly discouraged. Beyond: prohibited |
| Classes that aren't back-to-back | Not checked unless an option is switched on |

Lessons for Lintas:

1. **Use a matrix with manual overrides.** UniTime shows computed values in blue and manual edits in black [A5]. We also record who changed a value and why.
2. **Unknown must never mean zero.** A missing travel time is reported as missing data, not treated as "no travel needed".
3. **Check more than back-to-back classes.** Getting from Dramaga to the city takes about an hour, so a class after a one-hour gap can still be impossible. Lintas checks every consecutive pair in a day.
4. **Keep suggestions small and fast.** UniTime's suggestion tool starts with two changes and a 5-second limit [A8]. Ours does the same.

## Minimal perturbation

Once a schedule is published, the best fix is usually the one that moves the fewest classes. Barták, Müller, Rudová and Murray first studied this for universities with an iterative search. Phillips, Walker, Ehrgott and Ryan solved it with integer programming on data from the University of Auckland, resolving each problem "in the smallest neighbourhood possible" [A9].

Lintas takes both ideas: minimise the cost of changes, and search in growing circles.

1. Free only the sessions in the violation, and keep the rest fixed.
2. If no solution exists, free sessions that share their lecturer, group or room.
3. Continue until a solution is found or the time limit is reached.

A change costs more when it affects more people, moves to another day or happens close to the class date.

## Choosing a method

| | CP-SAT (OR-Tools) | MIP | Metaheuristics | UniTime |
|---|---|---|---|---|
| Can prove there is no solution | Yes | Yes | No | No |
| Can say which rules conflict | Yes, with assumption literals | With extra work | No | Partly |
| Either-or rules such as travel time | Natural | Needs many extra constraints | Easy to code | Built in |
| Very large problems | Needs splitting | Best results in ITC 2019, with heavy engineering | Good | Good |
| Cost | Free, Apache 2.0 | The fastest solvers are commercial | Free | Free |

**Choice: CP-SAT**, with a greedy baseline for comparison. The main reason is explanation: the system has to say *why* a schedule is impossible, and a metaheuristic can't. See [ADR 0001](../decisions/0001-cp-sat-generator.md).

I found one paper that applies CP-SAT to real university instances, solving room by room with repair [A10]. I found none that combines CP-SAT with travel between campuses, so model size is a real risk. Milestone 5 starts by measuring it.

## Facts about CP-SAT that shape the design

| Fact | Consequence |
|---|---|
| The result is OPTIMAL, FEASIBLE, INFEASIBLE, MODEL_INVALID or UNKNOWN [A11] | UNKNOWN means "ran out of time", not "impossible". The interface must show the difference |
| Assumptions aren't compatible with parallel search, so the number of workers must be 1 [A12] | Explaining infeasibility is a separate, slower run, only after INFEASIBLE |
| The conflicting set is "minimized but not guaranteed to be minimal" [A12] | Say "these rules conflict together", not "this rule is the cause" |
| `interleave_search` makes the search deterministic whatever the number of workers. It is off by default [A13] | A fixed seed isn't enough for repeatable results. Benchmarks also need this setting and a deterministic time limit |
| `repair_hint` tries to repair a hinted solution. It is off by default [A13] | Use it when starting from the greedy or the published schedule |

## The planned model

**Variables.** Each session gets one yes/no variable per allowed pattern, where a pattern is a day, a start time and a travel zone. Patterns that break a single-session rule (wrong room type, too small, lecturer unavailable, prayer break) are removed before the solver starts.

**Travel without a huge model.** Comparing every pair of sessions and patterns grows too fast. Instead, for each lecturer or group `g`, campus `c` and slot `k`, one variable says "`g` is at `c` during `k`". If moving from `c` to `d` needs `f` free slots:

```
at(g, c, k) and at(g, d, m) can't both be true     for k < m <= k + f
```

The number of rules now depends on groups, slots and campuses, not on pairs of sessions.

**From minutes to slots.** On the default grid, `k` free slots leave a gap of `10 + 60k` minutes, so:

```
free slots = max(0, round up ((required minutes - 10) / 60))
```

Rounding up means the solver can be slightly too strict but never too loose. The validator then checks exact minutes. Both use the same table, so they can't disagree about travel.

If two-unit classes end at 09:40, as PPKU's do, some gaps are 20 minutes instead of 10 and slots become too coarse. The server then sends the solver a list of end and start times that are too close together for each pair of places. On the default grid, both methods give the same answer.

**Splitting, if needed.** First choose times and zones, with a limit on how many rooms of each size and type are in use. Then assign rooms. TU Berlin used the same order with integer programming [A14]. If that is still too large, solve one campus cluster at a time: the city campuses are close together, and Dramaga and Sukabumi are far from everything else.

## Baseline and benchmark

The greedy baseline places the hardest sessions first (fewest valid options) in the cheapest valid slot and never goes back. The benchmark runs the original schedule, greedy and CP-SAT on the same data and reports hard violations, campus changes, idle gaps, room use and runtime.

## Earlier work at IPB

I read titles and abstracts through a search index, because repository.ipb.ac.id couldn't be reached from this machine. The full texts still have to be checked before anyone cites them in a proposal.

| Work | Topic |
|---|---|
| [Integer linear programming, Program Diploma IPB (2015)](https://repository.ipb.ac.id/handle/123456789/128027) | Minimises inefficient room use, solved with LINGO 11 |
| [Mayor-minor scheduling, FMIPA (2013)](https://repository.ipb.ac.id/handle/123456789/64125) | Integer programming for mayor-minor conflicts. Assumes all rooms are identical |
| [Genetic algorithm, FMIPA (2004)](https://repository.ipb.ac.id/handle/123456789/133415) | Compares genetic operators and population sizes |
| [Genetic algorithm (2008)](https://repository.ipb.ac.id/handle/123456789/17887) | Adds room capacity and class size |
| [SIR-IPB, room information system (2007)](https://repository.ipb.ac.id/handle/123456789/14468) | Web map for finding rooms in Dramaga |
| [Lecture room map for Android (2013)](https://repository.ipb.ac.id/handle/123456789/65861) | Distance and directions from the user to a room |
| [Lecture room search (2016) and shortest routes in Dramaga (2004)](https://repository.ipb.ac.id/handle/123456789/7470/browse?rpp=20&sort_by=1&type=title&offset=14081&etal=-1&order=ASC) | Two more campus GIS projects, seen only as titles and short excerpts |

**How Lintas differs.** The scheduling projects don't mention where rooms are, and the map projects don't make schedules. In the abstracts I could read, none treats travel time between campuses as a scheduling rule. Lintas joins the two, and adds explained violations, an audit of an existing schedule and repair with few changes.

## Not verified

- The original ITC 2019 paper and its data format page. I relied on the winners' paper, a survey and the organisers' slides.
- The Phillips et al. paper beyond its abstract.
- Whether CP-SAT solves the pilot within the time limit. That needs the Milestone 5 benchmark.

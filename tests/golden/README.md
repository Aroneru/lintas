# Shared test cases

These cases say what the scheduling rules mean. Pest runs them against the validator in PHP, which decides ([ADR 0002](../../docs/decisions/0002-one-validator.md)). Later the timetable editor (TypeScript) and the solver (Python) run the same files, so the three can't drift apart.

## `validator/`

`facts.json` is a small invented world that all cases share. Every other file is a list of cases:

| Key | Meaning |
|---|---|
| `name` | What the case shows |
| `facts` | Optional. Replaces these keys of `facts.json` for this case |
| `classes` | The classes of the schedule. What is left out has the value below |
| `violations` | Everything that the validator says about them, in this order |

### Facts

| Key | Meaning |
|---|---|
| `days`, `opens`, `closes` | When there are classes. 1 is Monday |
| `breaks` | Times without classes |
| `longest_walk` | The most minutes that people may have to walk between two classes on one campus |
| `regions` | The region of each campus. Nobody can be in two regions on one day |
| `zones` | The campus of each zone |
| `rooms` | Campus, zone (or `null` if nobody knows), seats, type, facilities, `closed` for rooms that can't be used at all, and `blocked` for times when they can't |
| `groups` | The group that each group is a part of, or `null`. Two or more groups are the whole group that they belong to. If only one is known, there are also students outside it |
| `lecturers` | The times when each lecturer can't teach |
| `peak` | When traffic is slow |
| `trips` | Minutes from zone to zone, outside and in peak hours: `[trip, buffer, on foot]` |

### Classes

| Key | Left out |
|---|---|
| `id` | Always there |
| `day`, `start`, `minutes` | Monday, `"09:00"`, 100. `null` is a class without a time |
| `weeks` | All 14 weeks |
| `room` | 101. `null` is a class without a room |
| `zone` | None. A class in the field has a zone, and `null` as its room |
| `online` | `false`. An online class has `null` as its room |
| `size`, `room_types`, `facilities` | Not known, every type, none |
| `groups` | None |
| `lecturers` | None. `{"1": null}` comes every week, `{"1": [1, 2]}` in these weeks |

### Violations

| Key | Meaning |
|---|---|
| `rule` | The code of the rule |
| `level` | `broken` if left out. `tight` when only the buffer is missing, `unknown` when nobody knows the travel time |
| `classes` | One class or two, the earlier one first |
| `groups`, `lecturers` | Who is affected, each group as a whole if all its parts are. Left out for rules about one class or a room |
| `weeks` | In which weeks. All 14 if left out |
| `period` | What is in the way: the break, the closed time, the shared time of two classes, or the free time in which people have to travel |
| `gap`, `trip`, `buffer` | Only for two classes in a row: the free minutes, the trip and the buffer |
| `peak` | `true` if that trip starts in peak hours |

They come in the order of the rules in the validator, then by the time of the first class and of the second.

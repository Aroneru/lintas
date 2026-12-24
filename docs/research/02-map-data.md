# Map data and buses

Researched 2026-12-18. The streets for travel times were downloaded again on 2026-12-24. Codes such as [M1] refer to [sources.md](sources.md).

## What I downloaded

I downloaded the area around each campus from OpenStreetMap once, through the Overpass API. The raw replies are cached in `data/cache/osm`, so rebuilding the files never contacts the server again. Every shape keeps its OpenStreetMap ID.

| Campus | Buildings | With a name | Gates | Roads and paths | Their length |
|---|---|---|---|---|---|
| Dramaga | 774 | 131 | 30 | 444 | 53.0 km |
| Baranangsiang | 44 | 12 | 13 | 105 | 12.0 km |
| Gunung Gede | 60 | 1 | 9 | 57 | 10.5 km |
| Cilibende | 22 | 0 | 5 | 18 | 3.4 km |
| Taman Kencana | 17 | 0 | 2 | 29 | 4.3 km |
| Sukabumi | 23 | 0 | 0 | 24 | 4.4 km |

A building belongs to a campus when a point inside it lies within the campus boundary. Gates count when they are inside or up to 25 m outside, and roads up to 30 m outside, so the surrounding streets are included.

## What is missing

| Gap | Effect | Fix |
|---|---|---|
| No building names at Cilibende, Gunung Gede (except a mosque), Taman Kencana and Sukabumi | Real rooms can't be linked to buildings | CA and CB have their names now, and the others an invented one such as "Gedung Fiktif A". Someone who knows a campus gives its buildings their real names on the map |
| Almost no building entrances | Nobody knows where people go in | In Dramaga, Lintas puts a door wherever a path comes within 30 m of a building. Elsewhere a route ends at the nearest path |
| 235 of Dramaga's 444 roads and paths are tagged private | Standard routing refuses to use them | Our own routing profiles, see [ADR 0005](../decisions/0005-osrm-campus-profiles.md) |
| Paths that don't connect, and no paths inside buildings | Some walks look much longer than they are. Dramaga's faculty buildings join into two long blocks, and people can probably walk through them | Done in Milestone 2: Lintas adds corridors and doors of its own, see [04-travel-times.md](04-travel-times.md#inside-dramaga). They still have to be checked on foot |
| Baranangsiang's outline includes the Botani Square mall and a bus terminal | Campus area looks too large | Someone who knows the campus redraws it on the map. Until then, shops and hotels can't be the building where a trip starts |
| Almost no data on sidewalks, ramps or step-free routes | Step-free walking times can't be calculated | Ask students who need them, and survey the main routes |

## Zones inside Dramaga

Dramaga is too large to treat as one place, so I propose 16 walking zones. Twelve use areas that are already drawn in OpenStreetMap. Four (rectorate, Common Class Room, Graha Widya Wisuda, and medicine and nutrition) only have a building shape, so I drew a 20 m border around it as a placeholder.

257 of the 774 buildings are in a zone or within 40 m of one. Most of the others are housing, dormitories, greenhouses and small service buildings. The list is in [zones.csv](../../data/seed/osm/zones.csv).

![The 16 proposed zones in Dramaga](maps/dramaga-zones.png)

[Question 61](06-questions.md) asks whether these zones match the places where people have classes.

## Buses inside Dramaga

| Fact | Detail | Source |
|---|---|---|
| Hours | Monday to Friday, 06:00–18:00, except holidays | [I16] |
| Fleet | 8 air-conditioned buses. The page has no date | [I16] |
| Stops | Only at official stops | [I16, I18] |
| Corridors in 2018 | Three, all between Graha Widya Wisuda and the veterinary faculty: past the women's dormitory (1.8 km), the library (1.5 km) and the rectorate (1.2 km) | [T2] |
| Still running | Yes, in November 2025 | [I17] |

I couldn't find the current stops or how often buses come, also not on 24 December 2026. Without that, nobody can calculate a bus trip. Lintas only shows a time for the campus bus when someone has entered one. Questions 30 and 34 in [06-questions.md](06-questions.md) ask for the timetable.

## Buses between campuses

IPB started a free shuttle called Si Bolang in October 2026 [I15].

| Route | When | Useful between classes? |
|---|---|---|
| Dramaga to Bogor city and back, past Taman Kencana, the School of Business, Sekolah Vokasi and Baranangsiang | Monday to Friday, 06:00–18:00, five round trips a day | Rarely. Five trips a day leave long gaps |
| Sekolah Vokasi Bogor to Sekolah Vokasi Sukabumi | Monday, Wednesday and Friday. Leaves Bogor at 05:00 and Sukabumi at 16:00 | No. It supports the rule of no same-day moves |

City transport is mapped too: 51 bus, angkot and train routes. Examples are angkot 05 Ciampea and 17 Kampus Dalam from Terminal Laladon, and BisKita K1 between Bubulak and Cidangiang, next to Baranangsiang. None of them has a timetable in OpenStreetMap.

## License

Everything in `data/seed/osm` and `data/cache/osm` is © OpenStreetMap contributors, under the Open Database License. [ADR 0006](../decisions/0006-osm-data-license.md) explains how the rest of the project stays separate.

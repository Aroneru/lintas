# Travel times

Researched 2026-12-18. Codes such as [I19] refer to [sources.md](sources.md).

**All numbers here are estimates for planning.** Milestone 2 replaces them with routed and measured values.

## How the required gap is built

```
by vehicle:  walk to the gate + pick-up or parking + ride + walk to the room + buffer
on foot:     walk from door to door + buffer
```

The required gap is the smaller of the two, because most people can choose.

| Part | Draft value | Where it comes from |
|---|---|---|
| Walking | 1,000 m in 15 minutes | UniTime's default for students [A7]. Studies of pedestrians give 54–84 m per minute, and this is 67 [T1] |
| Motorcycle | 45 minutes for 15 km | IPB's advice for travel from Bogor city to Dramaga, April 2026 [I19] |
| Car | 60 minutes for 15 km | Same |
| Public transport (angkot) | 90 minutes for 15 km | Same. An older page says two hours [I20] |
| Peak hours | 22.5 extra minutes for 15 km | Middle of the 15–30 minutes IPB advises [I19] |
| Pick-up or parking | 5 minutes | My assumption |
| Buffer | 5 minutes | My assumption |

Short city trips use the same minutes per kilometre as the long one. That is rough, because short trips have more traffic lights.

## Your example, worked out

A class ends at 15:50 at Cilibende and the next starts at 16:00 at Baranangsiang. The gap is 10 minutes.

| Minutes | Normal | Peak |
|---|---|---|
| Walk to the gate at Cilibende | 3 | 3 |
| Pick-up | 5 | 5 |
| Ride, 1.5 km | 5 | 7 |
| Walk to the room at Baranangsiang | 5 | 5 |
| Buffer | 5 | 5 |
| **Required gap** | **23** | **25** |
| **Shortfall** | **13** | **15** |

On foot it is worse: the walk takes 23 to 33 minutes, typically 27, so the gap is 22 minutes short with the buffer.

The way back is longer. Jalan Raya Pajajaran is divided, so on the map a vehicle leaving Baranangsiang can't turn straight north:

![Road route from Cilibende to Baranangsiang and back](maps/example-route.png)

## Between campuses

| From | To | Road | Walk | Required gap | In peak hours |
|---|---|---|---|---|---|
| Dramaga | Any city campus, or back | 12–13.5 km | Too far | 63–73 min | 81–93 min |
| Cilibende | Gunung Gede, or back | 0.5–1.3 km | 2–15 min | 14 min | 14 min |
| Cilibende | Baranangsiang | 1.5 km | 23–33 min | 23 min | 25 min |
| Baranangsiang | Cilibende | 2.2 km | 23–33 min | 25 min | 28 min |
| Gunung Gede | Baranangsiang, or back | 2.2–2.3 km | 23–36 min | 32–33 min | 35–36 min |
| Taman Kencana | Cilibende or Gunung Gede, or back | 0.8–0.9 km | 9–20 min | 18–21 min | 19–21 min |
| Taman Kencana | Baranangsiang, or back | 1.7–2.4 km | 25–35 min | 23–25 min | 25–28 min |
| Sukabumi | Any Bogor campus | | | Never on the same day | |

Directions differ because of one-way streets. All values are in [travel_campuses_draft.csv](../../data/seed/travel_campuses_draft.csv).

Three lessons:

1. **No move between campuses fits a 10-minute changeover** once the buffer is included.
2. **A free hour isn't always enough.** Dramaga to the city needs 63–73 minutes, and a free hour gives 70. In peak hours it needs two free hours. That is why the validator checks every pair of consecutive classes, not only classes with no free hour between them.
3. **Cilibende to Gunung Gede is on the edge.** The walk takes about 9 minutes, so it fits in 10 minutes without the buffer but not with it. The audit must show "the trip doesn't fit" and "only the buffer is missing" as different results, or people will stop trusting it.

## Inside Dramaga

The same problem exists inside one campus. I estimated the walk between all 120 pairs of zones, as a low and a high value. The low value is the straight line plus 30 percent. The high value follows the paths on the map, which has gaps.

| Walk | Low estimate | High estimate |
|---|---|---|
| Longer than 10 minutes | 59 of 120 pairs | 92 of 120 pairs |
| Longer than 20 minutes | 6 pairs | 37 pairs |

For 49 pairs the mapped route is more than twice the straight line, so they need a real measurement. The Common Class Room to the Faculty of Fisheries, for example, could take 17 or 33 minutes. All values are in [travel_dramaga_zones_draft.csv](../../data/seed/travel_dramaga_zones_draft.csv).

## Modes and peak hours

| Mode | Used for |
|---|---|
| Walking, or ojol | The hard limit: whichever is faster. Nobody needs to own a vehicle |
| Own motorcycle | Same time as ojol in this draft |
| Car, angkot, campus bus, Si Bolang | Shown as a warning when they need more time than the gap |

Peak hours are a setting. I start with 06:30–08:30 and 15:30–18:30 on weekdays. That is my assumption, because I found no official numbers for Bogor. The class that ends first decides whether the peak value applies.

## How the final numbers are made (Milestone 2)

1. OSRM calculates walking and riding times between all zones, with our own profiles.
2. You time the routes listed at the end of [06-questions.md](06-questions.md), and enter them as measured values.
3. I compare calculated and measured times, and correct the speeds.
4. Schedulers can replace any value by hand, with a reason. The origin of every value stays visible.

## Limits

- OSRM doesn't know Bogor's traffic. Peak values depend on IPB's advice and on your measurements.
- The walk from the gate at Gunung Gede (10 minutes) is probably too long. I used one gate for the whole campus.
- In Dramaga I assumed 12 minutes from the main gate to a room, because I don't know where an ojol may drop passengers.
- There are no step-free walking times yet.

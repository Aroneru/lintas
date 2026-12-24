# Travel times

Estimated on 2026-12-18, calculated on 2026-12-24. Codes such as [I19] refer to [sources.md](sources.md).

**Nobody has timed a trip yet.** All times below come from OpenStreetMap and from IPB's advice about traffic. As soon as someone enters a measured time, Lintas uses that one.

## How the required gap is built

```
by vehicle:  walk to the driver + pick-up or parking + ride + walk to the room + buffer
on foot:     walk from door to door + buffer
```

The required gap is the smaller of the two, because most people can choose.

| Part | Value | Where it comes from |
|---|---|---|
| Walking | 1,000 m in 15 minutes | UniTime's default for students [A7]. Studies of pedestrians give 54–84 m per minute, and this is 67 [T1] |
| Motorcycle | 45 minutes for 15 km | IPB's advice for travel from Bogor city to Dramaga, April 2026 [I19]. That is 20 km/h. On small streets I use 15 and 10 km/h, which is a guess |
| Car | 60 minutes for 15 km | Same |
| Public transport (angkot) | 90 minutes for 15 km | Same. An older page says two hours [I20] |
| Peak hours | 22.5 extra minutes for 15 km | Middle of the 15–30 minutes IPB advises [I19] |
| Pick-up or parking | 5 minutes | My assumption |
| Buffer | 5 minutes between campuses, 2 inside one | My assumption |
| Another room in the same zone | 3 minutes | My assumption |

Short city trips use the same speed as the long one. That is rough, because short trips have more traffic lights.

Schedulers can change walking speed, pick-up time, buffers and peak hours on a page. All times follow at once.

## Your example, worked out

A class ends at 15:50 at Cilibende and the next starts at 16:00 at Baranangsiang. The gap is 10 minutes, and 15:50 on a weekday is in peak hours.

| Minutes | Normal | Peak | First estimate |
|---|---|---|---|
| Walk to the driver at Pintu 2, Jalan Kumbang | 2 | 2 | 3 |
| Pick-up | 5 | 5 | 5 |
| Ride, 1.3 km | 4 | 6 | 5, in peak hours 7 |
| Walk from the main entrance of Baranangsiang to the room | 3 | 3 | 5 |
| Buffer | 5 | 5 | 5 |
| **Required gap** | **19** | **21** | 23, in peak hours 25 |
| **Shortfall** | **9** | **11** | 13, in peak hours 15 |

On foot it is worse: the walk takes 24 minutes, so the gap is 19 minutes short with the buffer.

The way back is longer. Jalan Raya Pajajaran is divided, so on the map a vehicle leaving Baranangsiang can't turn straight north:

![Road route from Cilibende to Baranangsiang and back](maps/example-route.png)

## Between campuses

Distances are by road, times in minutes. "Estimate" is the first one, normal and in peak hours.

| From | To | Road | Walk | Required gap | In peak hours | Estimate |
|---|---|---|---|---|---|---|
| Dramaga | Any city campus | 11.8–14.0 km | Too far | 54–65 | 73–86 | 63–71, 81–90 |
| Any city campus | Dramaga | 11.0–13.7 km | Too far | 53–65 | 70–86 | 64–73, 82–93 |
| Cilibende | Gunung Gede, or back | 0.5 km on foot | 9 | 14 | 14 | 14, 14 |
| Cilibende | Taman Kencana, or back | 0.6–0.8 km | 14 | 17 | 18 | 18–21, 19–21 |
| Gunung Gede | Taman Kencana, or back | 0.7–1.4 km | 13 | 17–18 | 18 | 18–21, 19–21 |
| Cilibende | Baranangsiang | 1.3 km | 24 | 19 | 21 | 23, 25 |
| Baranangsiang | Cilibende | 1.7 km | 24 | 20 | 23 | 25, 28 |
| Gunung Gede | Baranangsiang | 1.4 km | 26 | 19 | 21 | 32, 35 |
| Baranangsiang | Gunung Gede | 2.7 km | 26 | 23 | 27 | 33, 36 |
| Taman Kencana | Baranangsiang | 1.6 km | 28 | 20 | 22 | 23, 25 |
| Baranangsiang | Taman Kencana | 2.0 km | 28 | 21 | 24 | 25, 28 |
| Sukabumi | Any Bogor campus | | | Never on the same day | | |

Directions differ because of one-way streets. Nearly all times are shorter than my first estimates, because I had used one gate per campus. Lintas now looks for the best place to meet a driver, for each trip. At Gunung Gede, that saves a long walk through the campus.

Four lessons:

1. **No move between campuses fits a 10-minute changeover** once the buffer is included. The shortest needs 14 minutes.
2. **After a two-unit class, most moves inside the city fit.** A class that starts at 08:00 ends at 09:40, 20 minutes before the next one starts. Outside peak hours that is enough for 10 of the 12 moves between the four city campuses. In peak hours no move from or to Baranangsiang fits.
3. **A free hour isn't always enough.** It gives 70 minutes after a class that ends at :50, and 80 after one that ends at :40. Dramaga to the city needs 54–65 outside peak hours, but 73–86 in them. That is why the validator checks every pair of consecutive classes, not only classes with no free hour between them.
4. **Cilibende to Gunung Gede is on the edge.** The walk takes about 9 minutes, so it fits in 10 minutes without the buffer but not with it. The audit must show "the trip doesn't fit" and "only the buffer is missing" as different results, or people will stop trusting it.

## Inside Dramaga

The same problem exists inside one campus. Of the 120 pairs of zones, this many are far apart:

| Walk | Calculated | First estimate, low to high |
|---|---|---|
| Longer than 10 minutes | 56 pairs | 59 to 92 pairs |
| Longer than 20 minutes | 3 pairs | 6 to 37 pairs |

The longest is from the veterinary faculty (SKHB) to the Gymnasium: 23 minutes. The Common Class Room to the Faculty of Fisheries, where I first guessed 17 or 33 minutes, now takes 15.

**OpenStreetMap alone gives wrong walks here.** The faculties are one long block of wings, and the corridors through it aren't on the map. Between the Faculty of Animal Science and the Faculty of Fisheries it finds 1,192 m, although they are 126 m apart. So Lintas adds 362 corridors between buildings that touch, and 847 doors to paths within 30 m.

Without them, the walk between 43 of the 120 pairs was more than twice the straight line. With them, that is true for none, and a typical walk is 1.25 times the straight line. Only people who work there know whether all those doors are open.

## Where rides start and end

Each campus has two or three places where a driver can stop, in [pickup_points.csv](../../data/seed/pickup_points.csv). In Dramaga they are the main gate, the gate beside the BNI bank, and the Grab shelter at the Faculty of Economics and Management, which opened in February 2025 [I29]. Motorcycles from outside may not go everywhere on that campus [I18], so no ride starts at another faculty.

The back gate isn't one of them. It never gives the fastest trip, and on the map it is closed at night and at the weekend.

## Modes and peak hours

| Mode | Used for |
|---|---|
| Walking, or ojol | The hard limit: whichever is faster. Nobody needs to own a vehicle |
| Own motorcycle | Same time as ojol |
| Car, angkot | Only information, along the same route as an ojol |
| Campus bus, Si Bolang | Only information, and only when someone enters a time. I found no timetable |

Peak hours are a setting. I start with 06:30–08:30 and 15:30–18:30 on weekdays. That is my assumption, because I found no official numbers for Bogor. The class that ends first decides whether the peak value applies.

## How a time gets better

1. OSRM calculates the routes between all zones once, with our own rules for walking and riding ([ADR 0005](../decisions/0005-osrm-campus-profiles.md)). Lintas stores the routes, and makes minutes of them with the settings.
2. Someone times a trip and enters it. The middle one of all measurements counts, and peak hours are counted separately.
3. A scheduler sets a time by hand, with a reason. It counts before everything else.

The origin of every time stays visible. The next step is yours: time the routes at the end of [06-questions.md](06-questions.md). Then we can compare them with the calculated times and correct the speeds.

## Limits

- OSRM doesn't know Bogor's traffic. Peak values depend on IPB's advice and on your measurements.
- The corridors and doors in Dramaga are a guess, and so is the exact spot of the Grab shelter.
- A zone counts as one place: the building in the middle of it. In a large zone, a room can be some minutes further.
- There are no step-free walking times yet.

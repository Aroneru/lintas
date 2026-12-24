# Campuses

Researched 2026-12-18. Codes such as [I1] refer to [sources.md](sources.md). Each campus has a full record, with its source link, in [campuses.csv](../../data/seed/campuses.csv).

IPB's websites timed out from this machine, so these facts come from search-index excerpts of official pages. The main links still have to be opened once before anyone quotes them in a proposal.

## Summary

| Campus | Address | Main use | Confidence |
|---|---|---|---|
| Dramaga | Jl. Raya Dramaga, Kabupaten Bogor 16680 | Rectorate, most faculties, S1 to S3 [I1] | High |
| Baranangsiang | Jl. Raya Pajajaran, Tegallega, Kota Bogor 16144 | Research, executive postgraduate programs, IPB International Convention Center, part of the Science Techno Park [I1, I2, I11] | High for the location, medium for current teaching |
| Gunung Gede | Jl. Lodaya II No. 9 (Sekolah Vokasi) and Jl. Raya Pajajaran (School of Business), Kota Bogor 16128 | School of Business, Sekolah Vokasi [I3, I5, I7, I10] | High for use, low for the boundary |
| Cilibende | Jl. Kumbang No. 14, Babakan, Kota Bogor 16128 | Sekolah Vokasi: buildings CA, CB and CC [I5, I6] | High |
| Taman Kencana | Taman Kencana, Kota Bogor. No street number found | Science Techno Park, business incubators [I11, I12] | Medium |
| Sukabumi | Jl. Sarasa No. 45, Cibeureum, Kota Sukabumi 43142 | Sekolah Vokasi: five applied bachelor programs [I8, I9] | High for the location, low for the area |

High means an official page and the map agree. Medium means there is only one source, or sources differ on a detail. Low means I found no official source, or the map and IPB disagree clearly.

## On the map

| Campus | Point inside the campus | Area, IPB [I1] | Area, OpenStreetMap | Gates mapped (on the boundary) | Gates with a name |
|---|---|---|---|---|---|
| Dramaga | -6.55529, 106.72410 | 267 ha | 263.1 ha | 30 (10) | Gerbang Belakang IPB, and a footpath called IPB Pintu BNI |
| Baranangsiang | -6.60109, 106.80688 | 11.5 ha | 11.0 ha | 13 (12) | Pintu Masuk Utama |
| Gunung Gede | -6.58774, 106.80717 | 14.5 ha | 10.5 ha | 9 (9) | None of its own |
| Cilibende | -6.58969, 106.80703 | 3.2 ha | 3.6 ha | 5 (5) | Pintu 1, Pintu 2, Pintu 3 |
| Taman Kencana | -6.58747, 106.80090 | 3.4 ha | 4.0 ha | 2 (2) | None |
| Sukabumi | -6.94165, 106.95462 | Not found | 11.4 ha | 0 | None |

Cilibende and Gunung Gede are next to each other, so a gate on their shared edge is counted for both.

![Outlines, buildings and gates of the six campuses, each at its own scale](maps/campus-outlines.png)

## What differs from the specification

**Dramaga** matches. One recent change: in January 2026 the Faculty of Agricultural Engineering and the School of Engineering merged into the Faculty of Engineering and Technology [I27].

**Baranangsiang** matches, and part of the Science Techno Park is also here [I11]. I found no official page about undergraduate or vocational classes at this campus. The example in the specification says there are some. [Question 39](06-questions.md) asks which programs use it.

**Gunung Gede** matches. The School of Business has Buildings A, B and C [I10]. Sekolah Vokasi has laboratories, the Dean's room and the Delta building [I7]. The outline in OpenStreetMap is 4 ha smaller than IPB's number. That number may include Cilibende: the two outlines together have 14.1 ha, and a thesis from 2024 treats the two as one campus [N3]. Its maps would settle this, but only people who can log in to IPB's repository can open them.

**Cilibende** matches. An older IPB page gives Jl. Raya Pajajaran as its address [I4].

**Taman Kencana** has conflicting sources because they describe different years. An older one mentions a planned international hospital. IPB pages from 2025 and 2026 describe a Science Techno Park with a halal incubator and the Teaching Industry Building [I12]. I found no sign of regular classes, so it stays on the map but out of the pilot.

**Sukabumi** matches. IPB publishes no area that I could find, and news reports give 11, 14, 20 or 30 hectares [N1].

## Still open

1. Which programs hold regular classes at Baranangsiang.
2. Whether IPB's 14.5 ha for Gunung Gede include Cilibende. If they do, the outline fits.
3. Whether Gedung Zeta is at Cilibende or Gunung Gede. Two IPB pages disagree.
4. Which building at Cilibende is CC, and which one at Gunung Gede is Delta. CA and CB have been on the map since 22 December 2026.

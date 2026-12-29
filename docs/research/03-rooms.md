# Rooms

Researched 2026-12-18. Codes such as [I25] refer to [sources.md](sources.md). I didn't open SIMAK or any page that needs a login.

## What the codes mean

The "CB" in the specification's example is a Sekolah Vokasi building at Cilibende.

| Code | Meaning | Evidence | Confidence |
|---|---|---|---|
| CA, CB, CC | Sekolah Vokasi buildings at Cilibende | Sekolah Vokasi's campus page [I6]. IPB's exam site also lists computer labs "CB 01" to "CB 05" there [I26] | High |
| CB 3 | A computer lab with 36 seats | Public room page [I25] | High |
| D.1.13, D.2.06 | Probably Gedung Delta at Gunung Gede, floor 1 room 13 and floor 2 room 06 | Both are Sekolah Vokasi labs [I25], and Delta is at Gunung Gede [I7]. Linking "D" to Delta is my guess | Medium |
| ICCR105 | The same room as CCR 1.05: Common Class Room, floor 1, room 05 | PPKU's schedule shows both codes [I23] | High |
| TLRKU001 | The same room as TPB.1.01 in the Teaching Lab | PPKU's exam list shows both codes [I24] | High |

Three things follow for the import:

1. One room can have two codes, so rooms need a list of alternative codes.
2. A code doesn't always show the campus, so the template asks for it.
3. Codes follow different patterns, so the system never guesses a floor or building from a code.

## Are room lists public?

Partly. IPB has a public room search called TLS that shows codes, capacity and facilities without a login [I25]. I read a few room pages through the search index to understand the codes, and didn't collect the list.

An official export from IPB would be the best source. Some TLS rooms are managed by IPB's information systems institute (LMITD), so that is a good place to ask. See [ADR 0010](../decisions/0010-room-and-personal-data.md).

## The template

[template-data-ruang.xlsx](../../data/templates/template-data-ruang.xlsx) is ready to send. It is in Indonesian and has four sheets: instructions, an empty input sheet with dropdown lists, examples and the list values. [template-data-ruang.csv](../../data/templates/template-data-ruang.csv) has the same columns for people who export from another system.

| Required | Optional |
|---|---|
| Room code, campus, building, floor, seats, room type | Facilities, wheelchair access, other codes, managing unit, status, notes |

The template asks people not to enter names or phone numbers.

## Fake rooms for development

[rooms_synthetic.csv](../../data/seed/rooms_synthetic.csv) has 60 invented rooms: 16 each at Dramaga and Gunung Gede, 14 at Cilibende, 8 at Sukabumi and 6 at Baranangsiang.

Every code starts with `SIN-`, every building is called "Gedung Fiktif", and every row says "DATA SINTETIS, bukan ruang IPB yang sebenarnya". Each room is attached to a real building shape so maps and travel times work, but the room itself doesn't exist.

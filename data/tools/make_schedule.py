"""Create an invented schedule for development, and a list of everything that is wrong with it.

First it plans about 300 classes without a problem. Then it changes some of them, until there are problems of every kind.
Its own rules are simple and slow on purpose. A test compares them with the real ones, which are in app/Validation.

usage: uv run data/tools/make_schedule.py data/seed data/templates/template-jadwal.csv
"""
import collections, csv, functools, itertools, math, pathlib, random, sys
from dataclasses import dataclass, replace
from datetime import date, timedelta
from typing import NamedTuple

WEEKS = (*range(1, 8), *range(9, 16))
ODD, EVEN = (tuple(week for week in WEEKS if week % 2 == rest) for rest in (1, 0))
DAYS = ["Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"]
MINUTES = {"kuliah": 50, "responsi": 50, "praktikum": 100}   # for each SKS
ONLINE, FIELD = "daring", "lapangan: "

# The settings that Lintas starts with. Times are in minutes since midnight.
OPENS, CLOSES, LONGEST_WALK = 7 * 60, 18 * 60, 20
PEAK = [(6 * 60 + 30, 8 * 60 + 30), (15 * 60 + 30, 18 * 60 + 30)]   # from Monday to Friday
WALKING, WAIT, PEAK_PER_KM, SAME_ZONE, SPARE_NEAR, SPARE_FAR = 4000 / 60, 5, 1.5, 3, 2, 5


@dataclass(frozen=True)
class Class:
    code: str
    name: str
    kind: str
    units: int
    semester: int | None
    groups: tuple
    size: int | None
    lecturers: tuple          # names, each with the weeks in which this person comes
    day: int | None = None    # 1 for Monday
    start: int | None = None
    place: str = ""           # a room, "daring", "lapangan: Dramaga GYM", or nothing if nobody knows yet
    weeks: tuple = WEEKS
    types: tuple = ()
    needs: tuple = ()

    @property
    def minutes(self):
        return self.units * MINUTES[self.kind]

    @property
    def end(self):
        return self.start + self.minutes

    @functools.cached_property
    def people(self):
        """Who comes, and in which weeks. A class of students is its two practical groups."""
        halves = [half for group in self.groups for half in ([group] if group[-3:-1] == " P" else [f"{group} P1", f"{group} P2"])]
        return {(self.semester, half): self.weeks for half in halves} | {
            name: tuple(week for week in weeks if week in self.weeks) for name, weeks in self.lecturers}

    def meets(self, start, end):
        return self.start < end and self.end > start


class Room(NamedTuple):
    where: tuple   # campus and zone
    seats: int
    type: str
    facilities: tuple


class Problem(NamedTuple):
    rule: str
    first: int                 # which classes, by their place in the list
    second: int | None
    groups: tuple
    lecturers: tuple
    weeks: tuple
    period: tuple | None = None
    trip: int | None = None
    buffer: int | None = None

    @property
    def gap(self):
        return self.period[1] - self.period[0] if self.rule in ("TRAVEL_TOO_SHORT", "REGION_SAME_DAY", "LONG_WALK") and self.period else None

    @property
    def short(self):
        return None if self.trip is None else max(0, self.trip + self.buffer - self.gap)

    @property
    def level(self):
        return "tight" if self.rule == "TRAVEL_TOO_SHORT" and self.trip <= self.gap else "broken"


@dataclass
class Facts:
    rooms: dict
    regions: dict   # of each campus
    trips: dict     # (from, to, in peak hours) -> (minutes, whether people ride)
    dates: dict     # (week, day) -> date
    away: dict      # lecturer -> [(day, from, until)]
    closed: dict    # room -> [(first date, last date)]

    def where(self, place):
        """The campus and zone, or None if a class is online or has no place yet."""
        if place.startswith(FIELD):
            campus, _, zone = place.removeprefix(FIELD).partition(" ")
            return campus.lower(), zone or "KAMPUS"
        return self.rooms[place].where if place in self.rooms else None

    def trip(self, here, there, peak):
        return (SAME_ZONE, False) if here == there else self.trips[here, there, peak]


def read(file):
    with open(file, encoding="utf-8") as fh:
        return list(csv.DictReader(fh))


def clock(minutes):
    return f"{minutes // 60:02d}:{minutes % 60:02d}"


def load_facts(seed):
    zones = {b["osm_id"]: b["zone"] or "KAMPUS" for b in read(seed / "osm/buildings.csv")}
    rooms = {r["kode_ruang"]: Room((r["kampus"].lower().replace(" ", "-"), zones[r["osm_building"]]), int(r["kapasitas"]), r["jenis_ruang"],
                                   tuple(r["fasilitas"].split(", "))) for r in read(seed / "rooms_synthetic.csv")}
    [term] = read(seed / "terms.csv")
    away, closed = collections.defaultdict(list), collections.defaultdict(list)
    for row in read(seed / "schedule_lecturer_times.csv"):
        start, end = (60 * int(row[column][:2]) + int(row[column][3:]) for column in ("from", "until"))
        away[row["lecturer"]].append((int(row["day"]), start, end))
    for row in read(seed / "schedule_room_blocks.csv"):
        closed[row["room"]].append((row["from"], row["until"]))
    return Facts(rooms, {c["campus"]: c["region"] for c in read(seed / "campuses.csv")}, trips(read(seed / "osm/travel_routes.csv")),
                 dates(term, read(seed / "holidays.csv")), away, closed)


def trips(steps):
    """The faster of walking and riding, in whole minutes, for normal and for peak hours."""
    minutes, ridden = collections.Counter(), collections.Counter()
    for step in steps:
        route = (step["from_campus"], step["from_zone"]), (step["to_campus"], step["to_zone"]), step["network"] != "walk"
        minutes[route] += int(step["metres"]) / WALKING if step["by"] == "walk" else WAIT + int(step["seconds"]) / 60
        ridden[route] += 0 if step["by"] == "walk" else int(step["metres"]) / 1000
    best = {}
    for (here, there, rides), needed in minutes.items():
        for peak in (False, True):
            total = math.ceil(round(needed, 6)) + (math.floor(ridden[here, there, rides] * PEAK_PER_KM + 0.5) if peak else 0)
            best[here, there, peak] = min(best.get((here, there, peak), (math.inf, True)), (total, rides))
    return best


def dates(term, holidays):
    """When the classes of each weekday meet: seven times before UTS and seven times after it."""
    free, instead = {h["date"] for h in holidays}, {h["replaced_on"]: date.fromisoformat(h["date"]).isoweekday() for h in holidays}
    found = {}
    halves = [(1, date.fromisoformat(term["starts_on"]), term["midterm_from"]), (9, date.fromisoformat(term["midterm_until"]) + timedelta(1), term["finals_from"])]
    for first, day, end in halves:
        met = collections.Counter()
        while (text := day.isoformat()) < end:
            weekday = instead.get(text, day.isoweekday())
            if text not in free and met[weekday] < 7:
                found[first + met[weekday], weekday] = text
                met[weekday] += 1
            day += timedelta(1)
    return found


def problems(classes, facts):
    """Everything that is wrong, worked out for one person and one week at a time.

    Takes a list, or a dictionary with only some of the classes of a list by their number.
    """
    classes = classes if isinstance(classes, dict) else dict(enumerate(classes))
    found = [Problem(rule, i, None, (), (), weeks, period) for i, c in classes.items() for rule, weeks, period in alone(c, facts)]
    rooms, days = collections.defaultdict(list), collections.defaultdict(list)
    wrong = collections.defaultdict(lambda: collections.defaultdict(set))   # what -> who -> weeks

    for i, c in sorted(classes.items(), key=lambda item: (item[1].start or 0, item[0])):
        if c.day:
            rooms[c.day, c.place].append(i)
            for who, weeks in c.people.items():
                days[c.day, who].append(i)
                for day, *period in facts.away.get(who, []):
                    if day == c.day and c.meets(*period):
                        wrong["LECTURER_UNAVAILABLE", i, None, tuple(period)][who].update(weeks)

    for (_, place), mine in rooms.items():
        for i, j in itertools.combinations(mine, 2):
            a, b = classes[i], classes[j]
            weeks = tuple(week for week in a.weeks if week in b.weeks)
            if place in facts.rooms and b.start < a.end and weeks:
                found.append(Problem("ROOM_OVERLAP", i, j, (), (), weeks, (b.start, min(a.end, b.end))))

    for (_, who), mine in days.items():
        same = collections.defaultdict(list)
        for week in WEEKS:
            same[tuple(i for i in mine if week in classes[i].people[who])].append(week)
        for ids, weeks in same.items():
            for what in impossible({i: classes[i] for i in ids}, facts, who):
                wrong[what][who].update(weeks)

    # Everyone with the same problem in the same weeks is one problem together.
    for (rule, first, second, *times), whose in wrong.items():
        same = collections.defaultdict(list)
        for who, weeks in whose.items():
            same[tuple(sorted(weeks))].append(who)
        for weeks, everyone in same.items():
            groups, lecturers = [who[1] for who in everyone if isinstance(who, tuple)], [who for who in everyone if isinstance(who, str)]
            found.append(Problem(rule, first, second, whole(groups), tuple(sorted(lecturers)), weeks, *times))
    return found


def whole(halves):
    """Both practical groups of a class are the class itself."""
    return tuple(sorted({half[:-3] if {half[:-1] + "1", half[:-1] + "2"} <= set(halves) else half for half in halves}))


def alone(c, facts):
    """What is wrong with a class, whatever else there is."""
    room = facts.rooms.get(c.place)
    if room and c.size and c.size > room.seats:
        yield "ROOM_TOO_SMALL", c.weeks, None
    if room and c.types and room.type not in c.types:
        yield "ROOM_WRONG_TYPE", c.weeks, None
    if room and not set(c.needs) <= set(room.facilities):
        yield "ROOM_LACKS_FACILITY", c.weeks, None
    if not c.day:
        return
    if c.day > len(DAYS) or c.start < OPENS or c.end > CLOSES:
        yield "OUTSIDE_HOURS", c.weeks, None if c.day > len(DAYS) else (OPENS, CLOSES)
    lunch = (11 * 60 + 30 if c.day == 5 else 12 * 60, 13 * 60)
    if c.day <= len(DAYS) and c.meets(*lunch):
        yield "BREAK_TIME", c.weeks, lunch
    closed = tuple(week for week in c.weeks if any(first <= facts.dates.get((week, c.day), "") <= last for first, last in facts.closed.get(c.place, [])))
    if closed:
        yield "ROOM_BLOCKED", closed, (0, 24 * 60)


def impossible(mine, facts, who):
    """What one person can't do on one day. The classes are in the order in which they start."""
    for (i, a), (j, b) in itertools.combinations(mine.items(), 2):
        here, there = facts.where(a.place), facts.where(b.place)
        far = here and there and facts.regions[here[0]] != facts.regions[there[0]]
        if b.start < a.end:
            yield "LECTURER_OVERLAP" if isinstance(who, str) else "GROUP_OVERLAP", i, j, (b.start, min(a.end, b.end))
            if far:
                yield "REGION_SAME_DAY", i, j
            continue
        if not here or not there:
            continue

        # Nobody travels to an online class, and nobody travels during one.
        between = [c.place for c in mine.values() if c.start >= a.end and c.end <= b.start and c.place != ONLINE]
        free = free_times([c for c in mine.values() if c.place == ONLINE], a.end, b.start)
        if far and not any(between):
            yield "REGION_SAME_DAY", i, j, max(free, key=lambda time: time[1] - time[0])
        if far or between or a.place == b.place in facts.rooms:
            continue

        spare = SPARE_NEAR if here[0] == there[0] else SPARE_FAR
        ways = [(facts.trip(here, there, a.day <= 5 and any(first <= start < last for first, last in PEAK)), (start, end)) for start, end in free]
        (minutes, rides), (start, end) = min(ways, key=lambda way: way[0][0] - (way[1][1] - way[1][0]))
        if minutes + spare > end - start:
            yield "TRAVEL_TOO_SHORT", i, j, (start, end), minutes, spare
        if minutes > LONGEST_WALK and here[0] == there[0] and not rides:
            yield "LONG_WALK", i, j, (start, end), minutes, spare


def free_times(online, start, end):
    """The time between two classes, without the online classes in it."""
    times, now = [], start
    for c in online:
        if c.meets(start, end):
            times += [(now, c.start)] if c.start > now else []
            now = max(now, c.end)
    return times + ([(now, end)] if end > now else []) or [(start, start)]


class Programme(NamedTuple):
    campuses: list   # one that is there twice gets twice as many classes
    lab: str
    field: str       # where the practicals of the first course of each semester are, if not in a room
    courses: list    # three for each semester. The third has a tutorial, and the others have practicals


CLB, GNG, BRN, DRM, SKB = "cilibende", "gunung-gede", "baranangsiang", "dramaga", "sukabumi"
GENERAL = {1: "Pendidikan Pancasila", 3: "Bahasa Inggris", 5: "Kewirausahaan"}
PROGRAMMES = {
    "APK": Programme([CLB, CLB, CLB, GNG, GNG, BRN], "lab komputer", "", [
        "Dasar Pemrograman", "Sistem Komputer", "Logika Informatika", "Basis Data", "Pemrograman Web", "Statistika Terapan",
        "Pemrograman Seluler", "Keamanan Jaringan", "Manajemen Proyek"]),
    "AKU": Programme([GNG, GNG, GNG, CLB, BRN], "lab komputer", "", [
        "Pengantar Akuntansi", "Aplikasi Perkantoran", "Matematika Bisnis", "Akuntansi Biaya", "Perpajakan", "Statistika Bisnis",
        "Audit Dasar", "Sistem Informasi Akuntansi", "Etika Profesi"]),
    "WIS": Programme([CLB, BRN, DRM], "lab komputer", "lapangan: Dramaga FAHUTAN", [
        "Pengantar Ekowisata", "Pemetaan Dasar", "Geografi Pariwisata", "Interpretasi Alam", "Pemanduan Wisata", "Komunikasi Wisata",
        "Perencanaan Wisata", "Fotografi Alam", "Manajemen Destinasi"]),
    "PGN": Programme([CLB, CLB, BRN, GNG], "laboratorium", "", [
        "Kimia Dasar", "Pengantar Pangan", "Biologi Dasar", "Mikrobiologi Pangan", "Analisis Pangan", "Gizi Dasar",
        "Teknologi Pengemasan", "Uji Sensori", "Jaminan Mutu"]),
    "TAN": Programme([DRM, DRM, CLB], "laboratorium", "lapangan: Dramaga FAPERTA", [
        "Dasar Budi Daya", "Ilmu Tanah", "Klimatologi", "Perbanyakan Tanaman", "Hama dan Penyakit", "Ekonomi Pertanian",
        "Pengelolaan Kebun", "Pascapanen", "Penyuluhan"]),
    "UNG": Programme([DRM, DRM, BRN], "laboratorium", "lapangan: Dramaga FAPET", [
        "Dasar Peternakan", "Anatomi Ternak", "Biokimia Dasar", "Nutrisi Unggas", "Kesehatan Ternak", "Ekonomi Peternakan",
        "Pembibitan Unggas", "Pengolahan Hasil Ternak", "Tata Niaga Ternak"]),
}
AT_SUKABUMI = ("TAN B", "UNG B")


def courses(rng):
    """All classes, without a time. Only those that aren't in a room have a place already."""
    classes = []
    for number, (programme, (_, lab, field, names)) in enumerate(PROGRAMMES.items()):
        for semester in (1, 3, 5):
            sizes = {f"{programme} {letter}": rng.randint(36, 40) for letter in "AB"}
            apart = f"{programme} B" in AT_SUKABUMI
            classes.append(Class(f"SIN-UMM{semester}01", GENERAL[semester], "kuliah", 2, semester, tuple(sizes), sum(sizes.values()),
                                 ((f"Dosen Fiktif {10 * number + 10:02d}", WEEKS),), place=ONLINE if apart else "", types=() if apart else ("kelas", "auditorium")))
            for n in range(3 * (semester // 2), 3 * (semester // 2) + 3):
                add = functools.partial(Class, f"SIN-{programme}{semester}0{n % 3 + 1}", names[n], semester=semester)
                first, second = (f"Dosen Fiktif {10 * number + (n + more) % 9 + 1:02d}" for more in (0, 1))
                team = ((first, WEEKS[:7]), (second, WEEKS[7:])) if n % 4 == 1 else ((first, WEEKS),)
                for group, size in sizes.items():
                    classes.append(add("kuliah", 3 if n == 6 else 2, groups=(group,), size=size, lecturers=team, types=("kelas",)))
                    if n % 3 == 2:
                        online = n == 8 and number % 3 == 1
                        classes.append(add("responsi", 1, groups=(group,), size=size, lecturers=((first, WEEKS),), place=ONLINE if online else "", types=() if online else ("kelas",)))
                        continue
                    place = "" if n % 3 or not field else f"{FIELD}Sukabumi" if group in AT_SUKABUMI else field
                    # The two halves are in two rooms at the same time, or take turns in one.
                    for half, students, lecturer, weeks in [("P1", (size + 1) // 2, first, ODD), ("P2", size // 2, second, EVEN)]:
                        turns = n == 4
                        classes.append(add("praktikum", 1, groups=(f"{group} {half}",), size=students, lecturers=((first if turns else lecturer, WEEKS),),
                                           place=place, weeks=weeks if turns else WEEKS, types=() if place else (lab,)))
    return classes


def places(c, where, facts):
    """Where a class can be: at a campus such as "cilibende", in a zone such as "dramaga FEM", in one room, or not in a room."""
    if where == ONLINE or where.startswith(FIELD):
        return [where]
    return [code for code, room in facts.rooms.items()
            if where in (room.where[0], " ".join(room.where), code) and room.type in c.types and room.seats >= (c.size or 0)]


def with_near(changed, classes):
    """These changes, and the classes that can have a problem with them because they share a room or people on that day."""
    return {i: c for i, c in enumerate(classes) if i not in changed and any(
        c.day == new.day and (c.place == new.place or c.people.keys() & new.people.keys()) for new in changed.values())} | changed


def plan(facts, rng):
    """A schedule without problems."""
    classes = courses(rng)

    @functools.cache
    def days(programme, semester):
        return rng.sample(range(1, 7 if rng.random() < 0.3 else 6), 4)

    @functools.cache
    def campus(programme, semester, day, afternoon):
        """Most people stay at one campus all day."""
        return campus(programme, semester, day, False) if afternoon and rng.random() < 0.7 else rng.choice(PROGRAMMES[programme].campuses)

    def options(c, anywhere):
        programme, group = c.groups[0].split()[0], c.groups[0][:5]
        for day in range(1, 7) if anywhere else days(programme, c.semester):
            for hour in range(7, 18):
                home = SKB if group in AT_SUKABUMI else campus(programme, c.semester, day, hour > 12)
                if anywhere or not c.place or c.place == ONLINE or facts.where(c.place)[0] == home:
                    yield from (replace(c, day=day, start=60 * hour, place=place) for place in places(c, c.place or home, facts))

    # Joint classes and practicals first, because few rooms fit.
    for i in sorted(range(len(classes)), key=lambda i: (len(classes[i].groups) < 2, ["praktikum", "kuliah", "responsi"].index(classes[i].kind))):
        for anywhere in (False, True):
            choices = list(options(classes[i], anywhere))
            rng.shuffle(choices)
            if classes[i].groups[0].endswith("P2"):
                other = classes[i - 1]
                choices.sort(key=lambda c: ((c.day, c.start) != (other.day, other.start), c.place != other.place))
            found = next((c for c in choices if not problems(with_near({i: c}, classes), facts)), None)
            if found:
                break
        classes[i] = found or sys.exit(f"No time and place for {classes[i]}")
    return classes


class Planting:
    """Changes a schedule until it has the problems that we want, and no others."""

    def __init__(self, classes, facts, rng):
        self.classes, self.facts, self.rng = classes, facts, rng
        self.planted = []   # a note about each change, with the problems that it makes
        self.known = problems(classes, facts)
        if self.known:
            sys.exit(f"Something is wrong already: {self.known}")

    def plant(self, note, rules, options, wanted=lambda problem: True):
        """Makes the first of these changes that leads to exactly these problems, and that changes no other."""
        for change in itertools.islice(options, 5_000):
            new = problems(with_near(change, self.classes), self.facts)
            if sorted(problem.rule for problem in new) != sorted(rules.split()) or not all(map(wanted, new)):
                continue
            after = [change.get(i, c) for i, c in enumerate(self.classes)]
            now = problems(after, self.facts)
            if sorted(now, key=str) == sorted(self.known + new, key=str):
                self.classes, self.known = after, now
                self.planted.append((note, new))
                return
        sys.exit(f"Nothing fits: {note}")

    def one(self, which, room=None, **change):
        """A change to one class. It stays at its campus, but "room" can choose other rooms there."""
        rooms = self.facts.rooms
        while True:
            i = self.rng.randrange(len(self.classes))
            c = self.classes[i]
            if c.place in rooms and which(c):
                places = [code for code in rooms if rooms[code].where == rooms[c.place].where and room(rooms[code])] if room else [c.place]
                yield from ({i: replace(c, **change, place=place)} for place in places)

    def beside(self, later, which):
        """A class in the room of another one, so many minutes after that one starts."""
        while True:
            i, j = self.rng.sample(range(len(self.classes)), 2)
            c, other = self.classes[i], self.classes[j]
            if other.place in self.facts.rooms and which(c) and which(other):
                yield {i: replace(c, day=other.day, start=other.start + later, place=other.place)}

    def moved(self, whose, days, *stops):
        """Classes of one person on one day. For each: the kind of class, and the hours and places to choose from."""
        while True:
            who, day, change = self.rng.choice(whose), self.rng.choice(days), {}
            for kind, hours, *wheres in stops:
                hour, where = self.rng.choice(hours), self.rng.choice(wheres)
                options = [(i, place) for i, c in enumerate(self.classes) if c.kind == kind and i not in change and who in c.people
                           for place in places(c, where, self.facts)]
                if not options:
                    break
                i, place = self.rng.choice(options)
                c = self.classes[i]
                change[i] = replace(c, day=day, start=60 * hour, place=place, types=c.types if place in self.facts.rooms else ())
            else:
                yield change


class Made(NamedTuple):
    classes: list
    planted: list
    facts: Facts


def make(facts):
    rng = random.Random(20261229)
    classes = plan(facts, rng)

    # What nobody has filled in yet.
    for change in 3 * [dict(day=None, start=None, place="")] + 3 * [dict(place="")] + 3 * [dict(lecturers=())] + [dict(size=None), dict(groups=(), semester=None, size=None)]:
        i = rng.choice([i for i, c in enumerate(classes) if c.place in facts.rooms and c.lecturers and c.size])
        classes[i] = replace(classes[i], **change)

    todo = Planting(classes, facts, rng)
    plant, one, beside, moved = todo.plant, todo.one, todo.beside, todo.moved
    lecture, tutorial, practical = "kuliah", "responsi", "praktikum"
    everyone, week, city = sorted({who for c in classes for who in c.people}, key=str), range(1, 6), (CLB, GNG, BRN, DRM)
    lecturers = [who for who in everyone if isinstance(who, str)]
    away = [who for who in lecturers if who in facts.away]
    both = [who for who in lecturers if len({c.groups[0] in AT_SUKABUMI for c in classes if c.groups and c.kind == lecture and who in c.people}) == 2]
    far = [who for who in everyone if isinstance(who, tuple) and who[1][:5] in AT_SUKABUMI]
    students = [who for who in everyone if isinstance(who, tuple) and who not in far]

    def always(problem): return problem.weeks == WEEKS
    def sometimes(problem): return problem.weeks != WEEKS
    def for_class(problem): return always(problem) and problem.groups and problem.groups[0][-2] != "P" and not problem.lecturers
    def for_half(problem): return always(problem) and problem.groups and problem.groups[0][-2] == "P" and not problem.lecturers
    def for_lecturer(problem): return always(problem) and not problem.groups
    def to_sukabumi(problem): return for_lecturer(problem) and todo.classes[problem.second].groups[0] in AT_SUKABUMI

    travel, region, walk = "TRAVEL_TOO_SHORT", "REGION_SAME_DAY", "LONG_WALK"
    plant("The example of the specification", travel, moved(students, [1], (tutorial, [15], CLB), (lecture, [16], BRN)), for_class)

    plant("A lecturer who can't come in the morning", "LECTURER_UNAVAILABLE", moved(away, week, (lecture, [8, 9], *city)), always)
    plant("A lecturer who can't come in the afternoon", "LECTURER_UNAVAILABLE", moved(away, week, (practical, [13, 14, 15], *city)), always)
    plant("One of two lecturers can't come at that time", "LECTURER_UNAVAILABLE", moved(away, week, (lecture, [7, 8, 9], *city)), sometimes)
    plant("One lecturer in two lectures", "LECTURER_OVERLAP", moved(lecturers, week, (lecture, [9], CLB), (lecture, [9], CLB)), always)
    plant("One lecturer in two practicals, one hour apart", "LECTURER_OVERLAP", moved(lecturers, week, (practical, [13], GNG), (practical, [14], GNG)), always)
    plant("One lecturer in two lectures, for half of the semester", "LECTURER_OVERLAP", moved(lecturers, week, (lecture, [13], DRM), (lecture, [13], DRM)), sometimes)
    plant("Two lectures for the same students", "GROUP_OVERLAP", moved(students, week, (lecture, [8], GNG), (lecture, [9], GNG)), for_class)
    plant("Half of the students have a practical during a lecture", "GROUP_OVERLAP", moved(students, week, (lecture, [13], CLB), (practical, [14], CLB)), for_half)
    plant("The same, but every other week", "GROUP_OVERLAP", moved(students, week, (practical, [9], CLB), (lecture, [10], CLB)), sometimes)

    plant("Two lectures in one room", "ROOM_OVERLAP", beside(0, lambda c: c.kind == lecture))
    plant("Two practicals in one room, one hour apart", "ROOM_OVERLAP", beside(60, lambda c: c.kind == practical), always)
    plant("In one room every other week", "ROOM_OVERLAP", beside(0, lambda c: c.weeks != WEEKS))
    plant("Two classes of students in a room for one", "ROOM_TOO_SMALL", one(lambda c: len(c.groups) > 1, lambda room: room.type == "kelas" and room.seats < 70))
    plant("More students than chairs", "ROOM_TOO_SMALL", one(lambda c: c.kind == lecture and facts.rooms[c.place].seats == 40, size=47))
    plant("A practical in a lecture room", "ROOM_WRONG_TYPE", one(lambda c: c.kind == practical, lambda room: room.type == "kelas"))
    plant("A lecture in a computer room", "ROOM_WRONG_TYPE", one(lambda c: c.kind == lecture, lambda room: room.type == "lab komputer"))
    plant("Two classes of students in a laboratory", "ROOM_TOO_SMALL ROOM_WRONG_TYPE", one(lambda c: len(c.groups) > 1, lambda room: room.type == "laboratorium"))
    plant("A practical without water", "ROOM_LACKS_FACILITY", one(lambda c: c.types == ("laboratorium",), needs=("wastafel",)))
    plant("A practical without enough computers", "ROOM_LACKS_FACILITY", one(lambda c: c.types == ("lab komputer",), needs=("proyektor", "40 komputer")))
    plant("In a computer room that is closed for a week", "ROOM_BLOCKED", moved(students, week, (practical, [13], "SIN-CLB-A2.05")))
    plant("In a room that is closed for two weeks", "ROOM_BLOCKED", moved(students, week, (lecture, [10], "SIN-GNG-D3.03")))
    plant("In a room that is needed for a conference", "ROOM_BLOCKED", moved(students, week, (lecture, [13], "SIN-BRN-B1.01")))

    plant("Too late in the evening", "OUTSIDE_HOURS", one(lambda c: c.minutes == 100, start=17 * 60))
    plant("A lecture of three SKS that starts too late", "OUTSIDE_HOURS", one(lambda c: c.minutes == 150, start=16 * 60))
    plant("Runs into the lunch break", "BREAK_TIME", one(lambda c: c.minutes == 100 and c.day != 5, start=11 * 60))
    plant("In the middle of the lunch break", "BREAK_TIME", one(lambda c: c.kind == tutorial and c.day != 5, start=12 * 60))
    plant("During the Friday prayer", "BREAK_TIME", moved(students, [5], (lecture, [11], CLB)))

    plant("The trip fits, but without time to spare", travel, moved(students, week, (lecture, [13], BRN), (lecture, [15], GNG)), for_class)
    plant("On foot between two campuses in ten minutes", travel, moved(students, week, (tutorial, [9], CLB), (lecture, [10], GNG)), for_class)
    plant("One minute short, because of the traffic after 15:30", travel, moved(students, week, (lecture, [14], CLB), (lecture, [16], BRN)), for_class)
    plant("From the city to Dramaga", travel, moved(students, week, (lecture, [8], CLB), (lecture, [10], "dramaga CCR")), for_class)
    plant("From Dramaga to the city", travel, moved(students, week, (lecture, [13], "dramaga FEM"), (lecture, [15], GNG)), for_class)
    plant("Between two faculties in ten minutes", travel, moved(students, week, (tutorial, [13], "dramaga FEM"), (lecture, [14], "dramaga FAPERTA")), for_class)
    plant("Only half of the students, after a practical", travel, moved(students, week, (practical, [14], BRN), (lecture, [16], GNG)), for_half)
    plant("The same, but every other week", travel, moved(students, week, (practical, [8], BRN), (lecture, [10], GNG)), sometimes)
    plant("An online class takes the time for the trip", travel, moved(students, week, (lecture, [13], CLB), (tutorial, [15], ONLINE), (lecture, [16], "dramaga CCR")), for_class)
    plant("Only the lecturer has to move", travel, moved(lecturers, week, (tutorial, [8], GNG), (lecture, [9], BRN)), for_lecturer)
    plant("A lecturer on the way to Dramaga", travel, moved(lecturers, week, (lecture, [13], BRN), (lecture, [15], "dramaga FAPERTA")), for_lecturer)
    plant("A lecturer who teaches half of the semester", travel, moved(lecturers, week, (lecture, [13], GNG), (lecture, [15], "dramaga FPIK")), sometimes)

    plant("Students in two cities on one day", region, moved(far, week, (lecture, [8], DRM), (lecture, [15], SKB)), for_class)
    plant("A lecturer in two cities on one day", region, moved(both, week, (lecture, [7, 8, 9], *city), (lecture, [13, 14, 15], SKB)), to_sukabumi)
    plant("A lecturer in two cities at the same time", f"LECTURER_OVERLAP {region}", moved(both, week, (lecture, [8, 9, 13, 14], *city), (lecture, [8, 9, 13, 14], SKB)), to_sukabumi)
    plant("A long walk with enough time", walk, moved(students, week, (practical, [8], "lapangan: Dramaga GYM"), (lecture, [13], "dramaga FEM")), for_half)
    plant("A long walk in twenty minutes", f"{walk} {travel}", moved(students, week, (practical, [13], "lapangan: Dramaga GYM"), (lecture, [15], "dramaga FEM")), for_half)
    return Made(todo.classes, todo.planted, facts)


def text_of(weeks):
    """Weeks as people write them: "1-7, 9-15", "ganjil" or "genap"."""
    if weeks in (ODD, EVEN):
        return "ganjil" if weeks == ODD else "genap"
    runs = [[week for _, week in run] for _, run in itertools.groupby(enumerate(weeks), key=lambda pair: pair[1] - pair[0])]
    return ", ".join(str(run[0]) if len(run) == 1 else f"{run[0]}-{run[-1]}" for run in runs)


def write(made, template, folder):
    """The schedule in the columns of the template, and its problems with the numbers of the lines in that file."""
    with open(template, encoding="utf-8-sig") as fh:
        columns = next(csv.reader(fh))
    save(folder / "schedule_synthetic.csv", columns, [{
        "kode_mk": c.code, "nama_mk": c.name, "jenis": c.kind, "sks": c.units, "semester": c.semester, "kelompok": "; ".join(c.groups), "peserta": c.size,
        "dosen": "; ".join(name if weeks == WEEKS else f"{name} ({text_of(weeks)})" for name, weeks in c.lecturers),
        "hari": c.day and DAYS[c.day - 1], "jam_mulai": c.day and clock(c.start), "jam_selesai": c.day and clock(c.end), "ruang": c.place,
        "jenis_ruang": "; ".join(c.types), "fasilitas": ", ".join(c.needs), "minggu": "" if c.weeks == WEEKS else text_of(c.weeks),
    } for c in made.classes])
    problems = [(note, problem) for note, group in made.planted for problem in group]
    save(folder / "schedule_problems.csv", ["rule", "level", "first", "second", "groups", "lecturers", "weeks", "gap", "trip", "buffer", "short", "note"], [{
        "rule": p.rule, "level": p.level, "first": p.first + 2, "second": p.second and p.second + 2, "groups": "; ".join(p.groups), "lecturers": "; ".join(p.lecturers),
        "weeks": text_of(p.weeks), "gap": p.gap, "trip": p.trip, "buffer": p.buffer, "short": p.short, "note": note,
    } for note, p in problems])


def save(file, columns, rows):
    with open(file, "w", newline="", encoding="utf-8") as fh:
        writer = csv.writer(fh, lineterminator="\n")
        writer.writerow(columns)
        writer.writerows([row[column] for column in columns] for row in rows)


if __name__ == "__main__":
    seed, template = map(pathlib.Path, sys.argv[1:3])
    made = make(load_facts(seed))
    write(made, template, seed)
    print(f"{len(made.classes)} classes, with problems:", dict(collections.Counter(problem.rule for _, group in made.planted for problem in group)))

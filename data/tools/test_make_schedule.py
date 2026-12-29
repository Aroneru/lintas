"""Tests for make_schedule.py, with the real rooms and routes from data/seed. Run them from the project folder:

uv run --with pytest --with shapely --with pyproj --with defusedxml pytest data/tools
"""
import collections, csv, functools, pathlib
from dataclasses import replace
import pytest
from make_schedule import WEEKS, Class, load_facts, make, problems, write

SEED = pathlib.Path("data/seed")
CILIBENDE, OTHER_CILIBENDE, BARANANGSIANG, SUKABUMI = "SIN-CLB-B1.01", "SIN-CLB-C1.01", "SIN-BRN-B1.01", "SIN-SKB-B3.03"


@pytest.fixture
def facts():
    return load_facts(SEED)


@functools.cache
def made():
    return make(load_facts(SEED))


def lesson(day=1, start="08:00", place=CILIBENDE, groups=("APK A",), lecturers=(), units=2, **more):
    hour, minute = map(int, start.split(":"))
    return Class("SIN-X", "Contoh", "kuliah", units, 3, tuple(groups), 40, tuple((name, WEEKS) for name in lecturers), day, hour * 60 + minute, place, **more)


def found(facts, *classes):
    return [(p.rule, p.first, p.second, p.groups, p.lecturers) for p in problems(classes, facts)]


def test_the_example_of_the_specification(facts):
    recitation = replace(lesson(start="15:00", units=1), kind="responsi")
    lecture = lesson(start="16:00", place=BARANANGSIANG)

    [problem] = problems([recitation, lecture], facts)
    assert (problem.rule, problem.first, problem.second, problem.groups) == ("TRAVEL_TOO_SHORT", 0, 1, ("APK A",))
    assert (problem.period, problem.trip, problem.buffer, problem.short) == ((950, 960), 16, 5, 11)
    assert problem.weeks == WEEKS


def test_enough_time_is_no_problem(facts):
    assert found(facts, lesson(), lesson(start="10:00", place=OTHER_CILIBENDE)) == []
    # 14 minutes and 5 to spare, outside peak hours.
    assert found(facts, lesson(), lesson(start="10:00", place=BARANANGSIANG)) == []


def test_two_classes_at_the_same_time(facts):
    first = lesson(lecturers=["Ani"])

    assert found(facts, first, lesson(place=OTHER_CILIBENDE)) == [("GROUP_OVERLAP", 0, 1, ("APK A",), ())]
    assert found(facts, first, lesson(place=OTHER_CILIBENDE, groups=["APK B"], lecturers=["Ani"])) == [("LECTURER_OVERLAP", 0, 1, (), ("Ani",))]
    assert found(facts, first, lesson(start="09:00", groups=["APK B"])) == [("ROOM_OVERLAP", 0, 1, (), ())]
    # One practical group has something else, the other one doesn't.
    assert found(facts, first, lesson(place=OTHER_CILIBENDE, groups=["APK A P2"])) == [("GROUP_OVERLAP", 0, 1, ("APK A P2",), ())]
    # Each semester has a class A of its own.
    assert found(facts, first, replace(lesson(place=OTHER_CILIBENDE), semester=5)) == []


def test_weeks_matter(facts):
    first, second = lesson(weeks=WEEKS[:7]), lesson(place=OTHER_CILIBENDE, weeks=WEEKS[5:])

    [problem] = problems([first, second], facts)
    assert problem.weeks == (6, 7)
    assert found(facts, first, replace(second, weeks=WEEKS[7:])) == []


def test_nobody_travels_during_an_online_class(facts):
    city, dramaga = lesson(start="13:00"), lesson(start="16:00", place="SIN-DRM-A2.02")

    assert found(facts, city, dramaga) == []
    # Between 14:40 and 16:00, only the first 20 minutes are long enough to count.
    [problem] = problems([city, lesson(start="15:00", units=1, place="daring"), dramaga], facts)
    assert (problem.rule, problem.first, problem.second, problem.period) == ("TRAVEL_TOO_SHORT", 0, 2, (880, 900))


def test_one_class_alone(facts):
    assert found(facts, replace(lesson(), size=61)) == [("ROOM_TOO_SMALL", 0, None, (), ())]
    assert found(facts, lesson(types=("lab komputer",))) == [("ROOM_WRONG_TYPE", 0, None, (), ())]
    assert found(facts, lesson(needs=("wastafel",))) == [("ROOM_LACKS_FACILITY", 0, None, (), ())]
    assert found(facts, lesson(start="17:00")) == [("OUTSIDE_HOURS", 0, None, (), ())]
    assert found(facts, lesson(day=7)) == [("OUTSIDE_HOURS", 0, None, (), ())]
    assert found(facts, lesson(start="11:00")) == [("BREAK_TIME", 0, None, (), ())]
    assert found(facts, lesson(day=5, start="10:00")) == [("BREAK_TIME", 0, None, (), ())]

    facts.away["Ani"] = [(1, 7 * 60, 9 * 60)]
    assert found(facts, lesson(lecturers=["Ani", "Budi"])) == [("LECTURER_UNAVAILABLE", 0, None, (), ("Ani",))]

    # Closed from Monday 14 until Wednesday 16 September. That is the fourth
    # Monday with classes, because 17 August was a holiday.
    facts.closed[CILIBENDE] = [("2026-09-14", "2026-09-16")]
    [problem] = problems([lesson()], facts)
    assert (problem.rule, problem.weeks, problem.period) == ("ROOM_BLOCKED", (4,), (0, 1440))


def test_nobody_teaches_in_two_cities_on_one_day(facts):
    morning, afternoon = lesson(lecturers=["Ani"]), lesson(start="15:00", place=SUKABUMI, groups=["TAN B"], lecturers=["Ani"])

    assert found(facts, morning, afternoon) == [("REGION_SAME_DAY", 0, 1, (), ("Ani",))]
    assert found(facts, morning, replace(afternoon, day=2)) == []


def test_a_long_walk_is_a_problem_even_with_enough_time(facts):
    assert found(facts, lesson(place="lapangan: Dramaga GYM"), lesson(start="13:00", place="SIN-DRM-B1.01")) == [("LONG_WALK", 0, 1, ("APK A",), ())]


def test_the_schedule_is_as_large_and_as_varied_as_a_real_one():
    classes = made().classes

    assert 290 <= len(classes) <= 320
    assert len({(c.semester, g[:5]) for c in classes for g in c.groups}) == 36
    assert len({name for c in classes for name, _ in c.lecturers}) == 60
    assert {c.kind for c in classes} == {"kuliah", "praktikum", "responsi"}
    assert any(len(c.groups) > 1 for c in classes) and any(len(c.lecturers) > 1 for c in classes)
    assert any(c.weeks != WEEKS for c in classes)
    places = collections.Counter(c.place.split("-")[1] if c.place.startswith("SIN-") else c.place.split(":")[0] for c in classes)
    assert set(places) == {"CLB", "GNG", "BRN", "DRM", "SKB", "daring", "lapangan", ""}
    # Some things nobody has filled in yet.
    assert any(c.day is None for c in classes) and any(not c.lecturers for c in classes)


def test_it_has_every_kind_of_problem_that_the_places_allow_and_no_others():
    result = made()
    planted = [problem for _, group in result.planted for problem in group]

    assert sorted(planted, key=str) == sorted(problems(result.classes, result.facts), key=str)
    assert {problem.rule for problem in planted} == {
        "ROOM_OVERLAP", "LECTURER_OVERLAP", "GROUP_OVERLAP", "ROOM_TOO_SMALL", "ROOM_WRONG_TYPE", "ROOM_LACKS_FACILITY", "ROOM_BLOCKED",
        "LECTURER_UNAVAILABLE", "OUTSIDE_HOURS", "BREAK_TIME", "TRAVEL_TOO_SHORT", "REGION_SAME_DAY", "LONG_WALK",
    }
    note, [example] = result.planted[0]
    assert "specification" in note
    first, second = result.classes[example.first], result.classes[example.second]
    assert (first.kind, first.day, first.start, first.place[:7], first.minutes) == ("responsi", 1, 900, "SIN-CLB", 50)
    assert (second.kind, second.day, second.start, second.place[:7]) == ("kuliah", 1, 960, "SIN-BRN")
    assert example.short == 11
    moves = [problem for problem in planted if problem.rule == "TRAVEL_TOO_SHORT"]
    assert len(moves) >= 10 and any(p.trip <= p.period[1] - p.period[0] for p in moves), "some only miss the time to spare"
    assert any(p.lecturers for p in moves) and any(p.groups for p in moves) and any(p.weeks != WEEKS for p in moves)


def test_it_is_the_same_every_time_and_the_same_as_in_the_project(tmp_path):
    write(made(), SEED / "../templates/template-jadwal.csv", tmp_path)

    for name in ["schedule_synthetic.csv", "schedule_problems.csv"]:
        assert (tmp_path / name).read_bytes().replace(b"\r\n", b"\n") == (SEED / name).read_bytes().replace(b"\r\n", b"\n"), name
    with open(SEED / "schedule_synthetic.csv", encoding="utf-8") as fh:
        rows = list(csv.DictReader(fh))
    assert all(row["kode_mk"].startswith("SIN-") and (row["dosen"] == "" or "Dosen Fiktif" in row["dosen"]) for row in rows)

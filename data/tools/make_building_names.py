"""Name the buildings that OpenStreetMap has no name for, so people can tell them apart.

The names are made up until someone who knows a campus gives the real ones:
Gedung Fiktif A, Gedung Fiktif B and so on, bigger buildings first. A building
with invented rooms gets the letter of its rooms, so room SIN-GNG-A1.01 is in
Gedung Fiktif A. Lintas uses a name from this file only while OpenStreetMap
has none, and never over a name that someone changed in Lintas.

usage: uv run data/tools/make_building_names.py data/seed/osm/buildings.csv data/seed/rooms_synthetic.csv data/seed/building_names.csv
"""
import csv, itertools, pathlib, re, string, sys

# Most buildings here have no name. Dramaga and Baranangsiang have names for
# most of their large buildings, so there only buildings with rooms get one.
CAMPUSES = {"cilibende", "gunung-gede", "sukabumi", "taman-kencana"}
# Real names, given by the project owner in Lintas on 22 December 2026.
GIVEN = {"way/161505696": "Gedung CA", "way/161505677": "Gedung CB"}


def letters():
    """A to Z, then AA to ZZ."""
    for size in (1, 2):
        for parts in itertools.product(string.ascii_uppercase, repeat=size):
            yield "".join(parts)


def names(buildings, rooms):
    room_letters = {room["osm_building"]: re.fullmatch(r"Gedung Fiktif ([A-Z]+)", room["gedung"])[1] for room in rooms}
    rows = []
    by_campus = sorted(buildings, key=lambda b: (b["campus"], -int(b["footprint_m2"]), b["osm_id"]))
    for campus, group in itertools.groupby(by_campus, key=lambda b: b["campus"]):
        unnamed = [b for b in group if not b["name"] and (campus in CAMPUSES or b["osm_id"] in room_letters)]
        taken = {room_letters[b["osm_id"]] for b in unnamed if b["osm_id"] in room_letters}
        free = (letter for letter in letters() if letter not in taken)
        for building in unnamed:
            osm_id = building["osm_id"]
            if osm_id in GIVEN:
                name, source = GIVEN[osm_id], "project owner"
            else:
                name, source = f"Gedung Fiktif {room_letters.get(osm_id) or next(free)}", "invented"
            rows.append({"osm_id": osm_id, "campus": campus, "name": name, "source": source})
    return rows


if __name__ == "__main__":
    buildings_csv, rooms_csv, out = map(pathlib.Path, sys.argv[1:4])
    with open(buildings_csv, encoding="utf-8", newline="") as fh:
        buildings = list(csv.DictReader(fh))
    with open(rooms_csv, encoding="utf-8", newline="") as fh:
        rooms = list(csv.DictReader(fh))
    rows = names(buildings, rooms)
    with open(out, "w", encoding="utf-8", newline="") as fh:
        w = csv.DictWriter(fh, ["osm_id", "campus", "name", "source"], lineterminator="\n")
        w.writeheader()
        w.writerows(rows)
    # checks: one name per building, no name twice on a campus, every room in a named building
    named = {b["osm_id"] for b in buildings if b["name"]} | {r["osm_id"] for r in rows}
    assert len({r["osm_id"] for r in rows}) == len(rows)
    assert len({(r["campus"], r["name"]) for r in rows}) == len(rows)
    assert not {room["osm_building"] for room in rooms} - named
    assert all(b["name"] or b["osm_id"] in named for b in buildings if b["campus"] in CAMPUSES)
    print(f"{len(rows)} names, {sum(r['source'] == 'invented' for r in rows)} of them invented")

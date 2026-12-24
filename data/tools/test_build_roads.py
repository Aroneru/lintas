"""Tests for build_roads.py on a small invented campus. Run them from the project folder:

uv run --with pytest --with shapely --with pyproj --with defusedxml pytest data/tools
"""
import gzip, json
import xml.etree.ElementTree as ET
import pytest
from shapely.geometry import LineString, Polygon, box
import build_roads
from build_roads import Building, connect, degrees, metres

EAST, NORTH = 700_000, 9_270_000   # a corner in Bogor, in metres (UTM 48S)
CAMPUS = {"contoh": box(EAST, NORTH, EAST + 500, NORTH + 500)}


def at(x, y):
    return EAST + x, NORTH + y


def house(x, y, width=10, depth=10):
    return Building("contoh", box(*at(x, y), *at(x + width, y + depth)))


def streets(*lines, **tags):
    """A map with one way per list of points, given in metres from the corner."""
    osm, ways, number = ET.Element("osm"), [], 0
    for index, line in enumerate(lines, start=1):
        way = ET.Element("way", id=str(index))
        for x, y in line:
            number += 1
            lon, lat = degrees(*at(x, y))
            ET.SubElement(osm, "node", id=str(number), lat=f"{lat:.7f}", lon=f"{lon:.7f}")
            ET.SubElement(way, "nd", ref=str(number))
        for key, value in ({"highway": "footway"} | tags).items():
            ET.SubElement(way, "tag", k=key, v=value)
        ways.append(way)
    osm.extend(ways)
    return osm


def added(osm, kind):
    """Our own ways of one kind, as lists of points in metres from the corner."""
    places = {n.get("id"): metres(float(n.get("lon")), float(n.get("lat"))) for n in osm.iter("node")}
    return [[(round(places[p.get("ref")][0] - EAST), round(places[p.get("ref")][1] - NORTH)) for p in way.iter("nd")]
            for way in osm.iter("way") if any(t.get("k") == "lintas" and t.get("v") == kind for t in way.iter("tag"))]


def test_buildings_that_touch_get_a_corridor_between_their_middles():
    osm = streets()
    connect(osm, CAMPUS, [house(100, 100), house(110, 100)], [])
    assert added(osm, "corridor") == [[(105, 105), (110, 105), (115, 105)]]


def test_buildings_with_a_gap_between_them_get_no_corridor():
    osm = streets()
    connect(osm, CAMPUS, [house(100, 100), house(112, 100)], [])
    assert added(osm, "corridor") == []


def test_a_building_gets_a_door_to_every_path_within_reach():
    osm = streets([(0, 80), (300, 80)], [(0, 141), (300, 141)], [(125, 0), (125, 300)])
    diamond = Polygon([at(105, 100), at(110, 105), at(105, 110), at(100, 105)])
    connect(osm, CAMPUS, [Building("contoh", diamond)], [])
    # Not to the second path, which is 31 metres away.
    assert added(osm, "door") == [[(105, 105), (105, 100), (105, 80)], [(105, 105), (110, 105), (125, 105)]]


@pytest.mark.parametrize("obstacle", [
    LineString([at(0, 90), at(300, 90)]),                                   # a fence or a wall
    Polygon([at(0, 85), at(300, 85), at(300, 95), at(0, 95)]),              # water
])
def test_no_door_leads_through_a_fence_or_water(obstacle):
    osm = streets([(0, 80), (300, 80)])
    connect(osm, CAMPUS, [house(100, 100)], [obstacle])
    assert added(osm, "door") == []


def test_no_door_leads_through_another_building():
    osm = streets([(0, 80), (300, 80)])
    connect(osm, CAMPUS, [house(100, 100), house(90, 86, width=40, depth=8)], [])
    assert added(osm, "door") == [[(110, 90), (90, 86), (90, 80)]]


@pytest.mark.parametrize("x, doors", [(-3, 0), (3, 0), (7, 1)])
def test_a_street_along_the_edge_of_the_campus_gets_no_door(x, doors):
    osm = streets([(x, 0), (x, 300)])
    connect(osm, CAMPUS, [house(12, 100)], [])
    assert len(added(osm, "door")) == doors


@pytest.mark.parametrize("tags", [{"highway": "motorway"}, {"access": "no"}, {"foot": "no"}, {"highway": "proposed"}])
def test_a_street_that_nobody_may_walk_on_gets_no_door(tags):
    osm = streets([(0, 80), (300, 80)], **tags)
    connect(osm, CAMPUS, [house(100, 100)], [])
    assert added(osm, "door") == []


def test_doors_become_points_of_the_path_in_the_right_order():
    osm = streets([(0, 80), (200, 80), (400, 80)])
    connect(osm, CAMPUS, [house(300, 85, width=0.4), house(60, 85, width=0.4), house(20, 85, width=0.4)], [])
    places = {n.get("id"): metres(float(n.get("lon")), float(n.get("lat")))[0] - EAST for n in osm.iter("node")}
    path = [round(places[p.get("ref")]) for p in osm.find("way").iter("nd")]
    assert path == [0, 20, 60, 200, 300, 400]


def test_a_door_at_the_end_of_a_path_uses_the_point_that_is_there():
    osm = streets([(105, 0), (105, 80)])
    connect(osm, CAMPUS, [house(100, 100)], [])
    assert len(added(osm, "door")) == 1
    assert [p.get("ref") for p in osm.find("way").iter("nd")] == ["1", "2"]


def test_everything_stays_in_the_order_that_osrm_needs():
    osm = streets([(0, 80), (300, 80)])
    ET.SubElement(osm, "relation", id="1")
    connect(osm, CAMPUS, [house(100, 100), house(110, 100)], [])
    kinds = [element.tag for element in osm]
    assert kinds == sorted(kinds, key=["node", "way", "relation"].index)
    for kind in ("node", "way"):
        ids = [int(e.get("id")) for e in osm.iter(kind)]
        assert ids == sorted(set(ids))
        assert all(0 < i < 2**40 for i in ids)   # OSRM keeps ids in 40 bits
    ours = [w for w in osm.iter("way") if int(w.get("id")) >= build_roads.FIRST_ID]
    assert len(ours) == 3 and all(w.find("tag[@k='highway']").get("v") == "corridor" for w in ours)


@pytest.fixture
def folders(tmp_path):
    """The files that the tool reads, for one divided campus."""
    cache, seed = tmp_path / "cache", tmp_path / "seed"
    cache.mkdir(), seed.mkdir()

    def feature(shape, **properties):
        ring = [list(degrees(*point)) for point in shape.exterior.coords]
        return {"type": "Feature", "geometry": {"type": "Polygon", "coordinates": [ring]}, "properties": properties}

    def building(x, y, number, **properties):
        return feature(house(x, y).shape, campus="contoh", osm_id=f"way/{number}", **properties)

    def write(name, features):
        (seed / name).write_text(json.dumps({"type": "FeatureCollection", "features": features}), encoding="utf-8")

    write("campuses.geojson", [feature(CAMPUS["contoh"], campus="contoh")])
    write("buildings.geojson", [building(100, 100, 1, building="university", zone="A"), building(110, 100, 2, building="university", zone="A"),
                                building(200, 100, 3, building="commercial", zone="A"), building(300, 100, 4, building="yes")])
    (cache / "roads.osm.gz").write_bytes(gzip.compress(ET.tostring(streets([(0, 80), (400, 80)]))))
    (cache / "contoh.json.gz").write_bytes(gzip.compress(json.dumps({"elements": []}).encode()))
    return cache, seed


def test_shops_and_buildings_outside_the_zones_of_a_divided_campus_stay_out(folders):
    build_roads.build(*folders)
    osm = ET.fromstring(gzip.decompress((folders[1] / "roads.osm.gz").read_bytes()))
    assert len(added(osm, "corridor")) == 1
    assert sorted(door[0][0] for door in added(osm, "door")) == [105, 115]


def test_the_same_input_always_gives_the_same_file(folders):
    build_roads.build(*folders)
    first = (folders[1] / "roads.osm.gz").read_bytes()
    build_roads.build(*folders)
    assert (folders[1] / "roads.osm.gz").read_bytes() == first

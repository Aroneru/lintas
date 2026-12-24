"""Add our own connections to the streets and paths of OpenStreetMap, for the routes that OSRM calculates.

usage: uv run --with shapely --with pyproj --with defusedxml data/tools/build_roads.py data/cache/osm data/seed/osm

OpenStreetMap hardly knows the ways inside and between buildings. Dramaga's faculties are long blocks of
wings that people walk through, so along the mapped paths alone, two neighbours can be a kilometre apart.
This adds:

- a corridor between two buildings that touch each other
- a door from a building to every street and path of the campus close to it, unless something is in the way

Our ways have the tag "lintas" and ids from FIRST_ID on, so nobody mistakes them for data from
OpenStreetMap. Whether people can really walk through every building is a guess. ADR 0005 explains it.
Output: ODbL 1.0, (c) OpenStreetMap contributors.
"""
import collections, gzip, json, pathlib, sys, typing
import xml.etree.ElementTree as ET
import defusedxml.ElementTree
import shapely
from pyproj import Transformer
from shapely.geometry import LineString, Point, Polygon, shape
from shapely.geometry.base import BaseGeometry
from shapely.ops import nearest_points

TOUCH_M = 1            # buildings this close share a wall, or the map isn't more precise
REACH_M = 30           # how far a door may be from a street or path
EDGE_M = 5             # doors end at least this far inside a campus: along its edge, people need a gate
FIRST_ID = 10**12      # OpenStreetMap is at 10^10. OSRM can't read ids below zero or above 2^40
NOT_OURS = {"commercial", "retail", "hotel", "roof"}
BARRIERS = {"fence", "wall", "hedge", "retaining_wall"}
# The same as in osrm/walk.lua.
WALKABLE = {"trunk", "trunk_link", "primary", "primary_link", "secondary", "secondary_link", "tertiary", "tertiary_link",
            "unclassified", "residential", "living_street", "service", "road", "track", "pedestrian", "footway", "path",
            "steps", "cycleway", "corridor"}

metres = Transformer.from_crs(4326, 32748, always_xy=True).transform    # UTM 48S, a flat map of this part of Java
degrees = Transformer.from_crs(32748, 4326, always_xy=True).transform


class Building(typing.NamedTuple):
    campus: str
    shape: BaseGeometry     # in metres, like every shape in connect()


class Way(typing.NamedTuple):
    element: ET.Element
    nodes: list[str]
    line: LineString


def connect(osm: ET.Element, campuses: dict[str, BaseGeometry], buildings: list[Building],
            obstacles: list[BaseGeometry]) -> collections.Counter:
    """Add corridors and doors to a map, and return how many of each."""
    ways = walkable_ways(osm)
    new_nodes, new_ways, made = [], [], collections.Counter()
    new_points = collections.defaultdict(list)     # way id => (segment, metres along the way, node id)

    def node(point):
        lon, lat = degrees(point.x, point.y)
        new_nodes.append(ET.Element("node", id=str(FIRST_ID + len(new_nodes)), lat=f"{lat:.7f}", lon=f"{lon:.7f}"))
        return new_nodes[-1].get("id")

    def way(kind, *ids):
        element = ET.Element("way", id=str(FIRST_ID + len(new_ways)))
        for ref in ids:
            ET.SubElement(element, "nd", ref=ref)
        ET.SubElement(element, "tag", k="highway", v="corridor")
        ET.SubElement(element, "tag", k="lintas", v=kind)
        new_ways.append(element)
        made[kind] += 1

    in_the_way = shapely.STRtree(obstacles)
    for campus, outline in campuses.items():
        shapes = [b.shape for b in buildings if b.campus == campus]
        middles = [node(middle(s)) for s in shapes]
        all_shapes = shapely.STRtree(shapes)
        inside = outline.buffer(-EDGE_M)
        near = [w for w in ways if w.line.intersects(inside)]
        near_lines = shapely.STRtree([w.line for w in near])

        for a, home in enumerate(shapes):
            for b in sorted(all_shapes.query(home, predicate="dwithin", distance=TOUCH_M)):
                if a < b:
                    passage = home.buffer(TOUCH_M).intersection(shapes[b].buffer(TOUCH_M)).centroid
                    way("corridor", middles[a], node(passage), middles[b])

            for index in sorted(near_lines.query(home, predicate="dwithin", distance=REACH_M)):
                path = near[index]
                door, spot = nearest_points(home, path.line)
                step = LineString([door, spot])
                blocked = len(in_the_way.query(step, predicate="intersects")) > 0 or any(
                    step.intersection(shapes[b]).length > TOUCH_M for b in all_shapes.query(step) if b != a)
                if inside.contains(spot) and not blocked:
                    way("door", middles[a], node(door), point_on(path, spot, new_points, node))

    insert_points(ways, new_points)
    first_way = next((i for i, e in enumerate(osm) if e.tag == "way"), len(osm))
    first_relation = next((i for i, e in enumerate(osm) if e.tag == "relation"), len(osm))
    osm[first_relation:first_relation] = new_ways
    osm[first_way:first_way] = new_nodes
    return made


def walkable_ways(osm):
    places = {n.get("id"): n for n in osm.iter("node")}
    ways = []
    for element in osm.iter("way"):
        tags = {t.get("k"): t.get("v") for t in element.iter("tag")}
        if tags.get("highway") in WALKABLE and tags.get("foot", tags.get("access")) != "no":
            nodes = [n.get("ref") for n in element.iter("nd")]
            x, y = metres([float(places[n].get("lon")) for n in nodes], [float(places[n].get("lat")) for n in nodes])
            ways.append(Way(element, nodes, LineString(zip(x, y))))
    return ways


def middle(home):
    """The middle of a building, or a point well inside it if the middle is in a courtyard."""
    return home.centroid if home.contains(home.centroid) else home.representative_point()


def point_on(path, spot, new_points, node):
    """The id of the point where a door meets a path. A new one, unless the path has one right there."""
    along = path.line.project(spot)
    start = 0.0
    corners = [Point(c) for c in path.line.coords]
    for segment, (a, b) in enumerate(zip(corners, corners[1:])):
        end = start + a.distance(b)
        if along <= end or segment == len(corners) - 2:
            break
        start = end
    for corner, index in ((a, segment), (b, segment + 1)):
        if corner.distance(spot) < 0.1:
            return path.nodes[index]
    new = node(spot)
    new_points[path.element.get("id")].append((segment, along, new))
    return new


def insert_points(ways, new_points):
    for path in ways:
        extra = collections.defaultdict(list)
        for segment, _, ref in sorted(new_points.get(path.element.get("id"), []), key=lambda p: p[:2]):
            extra[segment].append(ET.Element("nd", ref=ref))
        old = path.element.findall("nd")
        for segment in sorted(extra, reverse=True):
            at = list(path.element).index(old[segment]) + 1
            path.element[at:at] = extra[segment]


def features(path):
    for feature in json.loads(path.read_text(encoding="utf-8"))["features"]:
        yield feature["properties"], shapely.transform(shape(feature["geometry"]), metres, interleaved=False)


def read_obstacles(cache, campus):
    """Fences, walls and water around a campus."""
    for element in json.loads(gzip.decompress((cache / f"{campus}.json.gz").read_bytes()))["elements"]:
        tags = element.get("tags", {})
        points = [metres(p["lon"], p["lat"]) for p in element.get("geometry", []) if p]
        if tags.get("natural") == "water" and len(points) > 3:
            yield Polygon(points).buffer(0)
        elif tags.get("barrier") in BARRIERS and len(points) > 1:
            yield LineString(points)


def build(cache: pathlib.Path, seed: pathlib.Path) -> collections.Counter:
    campuses = {properties["campus"]: outline for properties, outline in features(seed / "campuses.geojson")}
    homes = sorted(features(seed / "buildings.geojson"), key=lambda home: home[0]["osm_id"])
    divided = {properties["campus"] for properties, _ in homes if "zone" in properties}
    # Outside the zones of a divided campus are houses, dormitories and greenhouses. Nobody walks through those.
    buildings = [Building(p["campus"], s) for p, s in homes
                 if p.get("building") not in NOT_OURS and ("zone" in p or p["campus"] not in divided)]
    obstacles = [o for campus in campuses for o in read_obstacles(cache, campus)]

    osm = defusedxml.ElementTree.fromstring(gzip.decompress((cache / "roads.osm.gz").read_bytes()))
    made = connect(osm, campuses, buildings, obstacles)
    text = b'<?xml version="1.0" encoding="UTF-8"?>\n' + ET.tostring(osm, encoding="utf-8")
    (seed / "roads.osm.gz").write_bytes(gzip.compress(text, mtime=0))
    return made


if __name__ == "__main__":
    counts = build(pathlib.Path(sys.argv[1]), pathlib.Path(sys.argv[2]))
    print(", ".join(f"{count} {kind}s" for kind, count in counts.items()))

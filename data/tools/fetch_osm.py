"""Download OpenStreetMap features around each IPB campus, and all roads around Bogor, and cache the replies.

usage: python data/tools/fetch_osm.py data/cache/osm

A cached file is never downloaded again: delete it to refresh that area. Queries run one after
another because the public Overpass server allows few parallel requests per address.
"""
import gzip, json, pathlib, sys, time, urllib.error, urllib.parse, urllib.request

ENDPOINT = "https://overpass-api.de/api/interpreter"
AGENT = "campus-map-research/1.0"
# south, west, north, east: the campus boundary plus 150 m, to keep gates and frontage roads
CAMPUS_BOXES = {
    "dramaga": "-6.567165,106.711942,-6.543415,106.738133",
    "baranangsiang": "-6.604256,106.803672,-6.597924,106.810092",
    "gunung-gede": "-6.590657,106.803856,-6.584829,106.810488",
    "cilibende": "-6.591781,106.804387,-6.587594,106.809668",
    "taman-kencana": "-6.590214,106.798543,-6.584731,106.803252",
    "sukabumi": "-6.944927,106.950683,-6.938366,106.958552",
}
CAMPUS_QUERY = """[out:json][timeout:150][bbox:{box}];
(
  nwr["building"]; nwr["amenity"]; nwr["office"]; nwr["leisure"]; nwr["landuse"];
  way["highway"]; node["highway"]; nwr["public_transport"];
  node["entrance"]; nwr["barrier"]; nwr["natural"="water"]; nwr["tourism"]; nwr["place"];
);
out body geom;"""
OTHER_QUERIES = {
    "transit-routes": """[out:json][timeout:150];
relation["type"="route"]["route"~"^(bus|share_taxi|minibus|train|light_rail)$"](-6.66,106.68,-6.53,106.85);
out tags bb;""",
    "main-roads": """[out:json][timeout:150];
way["highway"~"^(motorway|trunk|primary|secondary|tertiary|unclassified)(_link)?$"](-6.63,106.70,-6.53,106.83);
out body geom;""",
}
# Every street and path from Dramaga to the city, with forbidden turns. OSRM reads XML, not JSON, and
# needs the points before the ways.
ROADS_QUERY = """[out:xml][timeout:180][bbox:-6.63,106.70,-6.53,106.83];
way["highway"]->.roads;
node(w.roads)->.points;
relation["type"="restriction"](bw.roads)->.turns;
(.points; .roads; .turns;);
out body;"""


def run(query, read=json.load):
    """Send one query, backing off when the shared server is busy."""
    body = urllib.parse.urlencode({"data": query}).encode()
    for attempt in range(1, 6):
        try:
            request = urllib.request.Request(ENDPOINT, body, {"User-Agent": AGENT})
            with urllib.request.urlopen(request, timeout=200) as reply:
                data = read(reply)
            # Overpass reports its own timeouts here, with HTTP 200.
            if (b"<remark>" if isinstance(data, bytes) else "remark") in data:
                raise RuntimeError(f"incomplete reply: {data[-300:] if isinstance(data, bytes) else data['remark']}")
            return data
        except (urllib.error.URLError, RuntimeError, TimeoutError, json.JSONDecodeError) as error:
            print(f"  attempt {attempt} failed: {error}", flush=True)
            time.sleep(15 * attempt)
    raise SystemExit("Overpass kept failing; stopped.")


if __name__ == "__main__":
    cache = pathlib.Path(sys.argv[1])
    cache.mkdir(parents=True, exist_ok=True)
    queries = {name: CAMPUS_QUERY.format(box=box) for name, box in CAMPUS_BOXES.items()} | OTHER_QUERIES
    for name, query in queries.items():
        target = cache / f"{name}.json.gz"
        if target.exists():
            print(f"{name}: cached")
            continue
        data = run(query)
        target.write_bytes(gzip.compress(json.dumps(data, ensure_ascii=False).encode(), mtime=0))
        print(f"{name}: {len(data['elements'])} elements, {target.stat().st_size / 1e6:.1f} MB", flush=True)
    target = cache / "roads.osm.gz"
    if target.exists():
        print("roads: cached")
    else:
        target.write_bytes(gzip.compress(run(ROADS_QUERY, lambda reply: reply.read()), mtime=0))
        print(f"roads: {target.stat().st_size / 1e6:.1f} MB")

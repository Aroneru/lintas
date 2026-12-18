"""Draft travel times from OpenStreetMap, for planning only.

usage: uv run --with shapely data/tools/draft_travel_times.py data/cache/osm data/seed

Writes travel_dramaga_zones_draft.csv and travel_campuses_draft.csv. Milestone 2 replaces both with
OSRM results and field measurements. docs/research/04-travel-times.md explains the assumptions.
"""
import collections, csv, gzip, heapq, json, math, pathlib, statistics, sys
import shapely

WALK = 1000 / 15             # metres per minute: UniTime's default student speed (4 km/h)
BRIDGE_M = 30                # mapped paths that end this close to the main network are joined to it
DETOUR = 1.3                 # usual ratio of walking distance to straight line, as a cross-check
RIDE_15KM = {"motorcycle": 45, "car": 60, "public_transport": 90}   # minutes, published by IPB (April 2026)
PEAK_EXTRA = 22.5            # minutes per 15 km: middle of the 15-30 minutes IPB advises for congestion
PICKUP_MIN, BUFFER_MIN = 5, 5     # assumptions: ordering or parking a motorcycle; safety margin
CHANGEOVER_MIN, SLOT_MIN = 10, 60 # default hourly grid: k free slots leave a gap of 10 + 60k minutes
GATES = {  # main gate used for vehicles, from OpenStreetMap
    "dramaga": (-6.56209, 106.72730), "taman-kencana": (-6.58747, 106.80090), "gunung-gede": (-6.58616, 106.80562),
    "cilibende": (-6.58926, 106.80690), "baranangsiang": (-6.59968, 106.80570)}
NOT_WALKABLE = {"motorway", "motorway_link", "construction", "proposed", "raceway"}


def metres(a, b):
    x = math.radians(b[1] - a[1]) * math.cos(math.radians((a[0] + b[0]) / 2))
    return 6_371_000 * math.hypot(x, math.radians(b[0] - a[0]))


def load_network(files):
    """Positions, a two-way walking graph and a one-way-aware driving graph from cached extracts."""
    pos, walk, drive = {}, collections.defaultdict(dict), collections.defaultdict(dict)
    for file in files:
        for way in json.loads(gzip.decompress(file.read_bytes()))["elements"]:
            tags = way.get("tags", {})
            if way["type"] != "way" or tags.get("highway", "construction") in NOT_WALKABLE:
                continue
            oneway = tags.get("oneway", "yes" if tags.get("junction") == "roundabout" else "no")
            pts = [(n, (p["lat"], p["lon"])) for n, p in zip(way["nodes"], way["geometry"]) if p]
            pos.update(pts)
            for (a, pa), (b, pb) in zip(pts, pts[1:]):
                d = metres(pa, pb)
                if tags.get("foot") != "no":
                    walk[a][b] = walk[b][a] = d
                if tags["highway"] in ("footway", "path", "steps", "pedestrian", "cycleway"):
                    continue
                if oneway != "-1":
                    drive[a][b] = d
                if oneway not in ("yes", "true", "1"):
                    drive[b][a] = d
    return pos, walk, drive


def pieces(graph):
    """Connected parts of a two-way graph, largest first."""
    left, parts = set(graph), []
    while left:
        seen = {next(iter(left))}
        stack = list(seen)
        while stack:
            for n in graph[stack.pop()].keys() - seen:
                seen.add(n)
                stack.append(n)
        parts.append(seen)
        left -= seen
    return sorted(parts, key=len, reverse=True)


def nearest(pos, nodes):
    """Function returning (node, metres) of the closest of `nodes` to a (lat, lon) point."""
    ids = list(nodes)
    tree = shapely.STRtree([shapely.Point(pos[n][1], pos[n][0]) for n in ids])
    def find(point):
        node = ids[tree.nearest(shapely.Point(point[1], point[0]))]
        return node, metres(point, pos[node])
    return find


def join_gaps(pos, graph):
    """Connect pieces that end within BRIDGE_M of the largest one. Returns (largest piece, gaps joined)."""
    joined = []
    while True:
        main, *rest = pieces(graph)
        find = nearest(pos, main)
        options = [(gap, n, m) for part in rest for n in part for m, gap in [find(pos[n])] if gap <= BRIDGE_M]
        if not options:
            return main, joined
        gap, a, b = min(options)
        graph[a][b] = graph[b][a] = gap
        joined.append(round(gap, 1))


def distances(graph, start):
    best, heap = {start: 0.0}, [(0.0, start)]
    while heap:
        d, n = heapq.heappop(heap)
        if d > best[n]:
            continue
        for m, w in graph[n].items():
            if d + w < best.get(m, math.inf):
                best[m] = d + w
                heapq.heappush(heap, (d + w, m))
    return best


def features(path):
    return [f["properties"] for f in json.loads(path.read_text(encoding="utf-8"))["features"]]


def write(path, rows):
    with open(path, "w", newline="", encoding="utf-8") as fh:
        w = csv.DictWriter(fh, rows[0])
        w.writeheader()
        w.writerows(rows)


def zone_rows(walk, find, seed):
    """Walks between Dramaga zones, and from the main gate (GATE) to each zone."""
    places = {"GATE": GATES["dramaga"]} | {z["zone"]: (z["lat"], z["lon"]) for z in features(seed / "osm/zones.geojson")}
    snap, rows, names = {k: find(p) for k, p in places.items()}, [], list(places)
    for i, a in enumerate(names):
        reach = distances(walk, snap[a][0])
        for b in names[i + 1:]:
            network = reach[snap[b][0]] + snap[a][1] + snap[b][1]
            straight = metres(places[a], places[b])
            rows.append({"from_zone": a, "to_zone": b, "straight_m": round(straight), "network_m": round(network),
                         "walk_min_low": math.ceil(straight * DETOUR / WALK), "walk_min_high": math.ceil(max(network, straight * DETOUR) / WALK),
                         "needs_measuring": "yes" if network > 2 * straight else "no", "source": "estimate"})
    return rows


def campus_rows(pos, walk, drive, find, seed, dramaga_gate_walk):
    hub = find(GATES["baranangsiang"])[0]
    back = collections.defaultdict(dict)
    for a in drive:
        for b, d in drive[a].items():
            back[b][a] = d
    road = nearest(pos, distances(drive, hub).keys() & distances(back, hub).keys())   # drivable there and back
    gate = {c: road(p) for c, p in GATES.items()}
    homes = collections.defaultdict(list)
    for b in features(seed / "osm/buildings.geojson"):
        if b["campus"] in GATES and b["campus"] != "dramaga":
            homes[b["campus"]].append(find((b["lat"], b["lon"])))
    reach = {n: distances(walk, n) for c in homes for n, _ in homes[c]}
    to_gate = {c: statistics.median(reach[n][find(GATES[c])[0]] + off for n, off in homes[c]) / WALK for c in homes}
    to_gate["dramaga"] = dramaga_gate_walk
    rows = []
    for a in GATES:
        by_road = distances(drive, gate[a][0])
        for b in GATES:
            if a == b:
                continue
            km = (by_road[gate[b][0]] + gate[a][1] + gate[b][1]) / 1000
            row = {"from_campus": a, "to_campus": b, "road_km": round(km, 2)}
            near = [(reach[n][m] + o + q) / WALK for n, o in homes[a] for m, q in homes[b]] if a in homes and b in homes else []
            for label, pick in (("walk_min_shortest", min), ("walk_min_typical", statistics.median), ("walk_min_longest", max)):
                row[label] = math.ceil(pick(near)) if near else ""
            for mode, minutes in RIDE_15KM.items():
                row[f"{mode}_min"], row[f"{mode}_min_peak"] = math.ceil(km / 15 * minutes), math.ceil(km / 15 * (minutes + PEAK_EXTRA))
            ends = to_gate[a] + to_gate[b] + PICKUP_MIN
            for peak in ("", "_peak"):
                options = {"motorcycle": row[f"motorcycle_min{peak}"] + ends} | ({"walk": row["walk_min_typical"]} if near else {})
                mode = min(options, key=options.get)
                need = math.ceil(options[mode] + BUFFER_MIN)
                row |= {f"fastest_mode{peak}": mode, f"required_gap_min{peak}": need, f"free_slots{peak}": max(0, math.ceil((need - CHANGEOVER_MIN) / SLOT_MIN))}
            rows.append(row | {"source": "estimate"})
    return rows, to_gate


if __name__ == "__main__":
    cache, seed = pathlib.Path(sys.argv[1]), pathlib.Path(sys.argv[2])
    pos, walk, drive = load_network([cache / f"{n}.json.gz" for n in (*GATES, "main-roads")])
    before = pieces(walk)
    main, joined = join_gaps(pos, walk)
    find = nearest(pos, main)
    print(f"walking network: {len(walk)} nodes in {len(before)} pieces; {len(joined)} gaps joined; largest piece now {len(main) / len(walk):.1%}")
    zones = zone_rows(walk, find, seed)
    write(seed / "travel_dramaga_zones_draft.csv", zones)
    gate_walk = statistics.median(r["walk_min_low"] for r in zones if r["from_zone"] == "GATE")
    campuses, to_gate = campus_rows(pos, walk, drive, find, seed, gate_walk)
    write(seed / "travel_campuses_draft.csv", campuses)
    pairs = [r for r in zones if r["from_zone"] != "GATE"]
    print(f"Dramaga zone pairs: {len(pairs)}; need measuring: {sum(r['needs_measuring'] == 'yes' for r in pairs)}")
    for limit in (10, 20):
        print(f"  over {limit} min on foot: {sum(r['walk_min_low'] > limit for r in pairs)} (low estimate) to {sum(r['walk_min_high'] > limit for r in pairs)} (high estimate)")
    print("typical minutes from gate to room:", {c: round(v, 1) for c, v in to_gate.items()})
    for r in campuses:
        print(" | ".join(str(v) for v in r.values()))

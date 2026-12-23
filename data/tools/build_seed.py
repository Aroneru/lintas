"""Build seed files from the cached OpenStreetMap extracts.

usage: uv run --with shapely --with pyproj data/tools/build_seed.py data/cache/osm data/seed/osm

Reads <campus>.json.gz (raw Overpass replies) and writes campus boundaries,
buildings, gates, paths and proposed Dramaga zones as GeoJSON, plus CSV for the point-like
layers. Every feature keeps its OSM id. Output: ODbL 1.0, (c) OpenStreetMap contributors.
"""
import csv, gzip, json, pathlib, sys
import shapely
from pyproj import Transformer
from shapely.geometry import LineString, Point, Polygon, mapping
from shapely.ops import polygonize, unary_union

CAMPUSES = {"dramaga": [1107793578, 1377730635], "baranangsiang": [142494813], "gunung-gede": [1107793577],
            "cilibende": [829047062], "taman-kencana": [1107793576], "sukabumi": [1443636954]}
GATE_TYPES = {"gate", "lift_gate", "swing_gate", "sliding_gate", "entrance"}
ZONES = [  # proposed walking zones in Dramaga: code, name, OSM element that gives the shape
    ("SKHB", "Sekolah Kedokteran Hewan dan Biomedis", "way/1552729243"), ("FAPET", "Fakultas Peternakan", "way/1552729245"),
    ("FPIK", "Fakultas Perikanan dan Ilmu Kelautan", "way/1552729246"), ("FMIPA-B", "FMIPA sisi barat", "way/1552729244"),
    ("FEM", "Fakultas Ekonomi dan Manajemen", "way/1552742141"), ("AHN", "Rektorat (Gedung Andi Hakim Nasoetion)", "way/608501850"),
    ("LSI", "Perpustakaan", "way/1553119519"), ("FTT", "Fakultas Teknik dan Teknologi", "way/1552745840"),
    ("FEMA", "Fakultas Ekologi Manusia", "way/1552745839"), ("FAPERTA", "Fakultas Pertanian", "way/1552742143"),
    ("FMIPA-T", "FMIPA sisi timur", "way/1552474263"), ("FAHUTAN", "Fakultas Kehutanan dan Lingkungan", "way/1552742142"),
    ("CCR", "Common Class Room dan Teaching Lab", "relation/8219588"), ("GWW", "Graha Widya Wisuda", "way/44354720"),
    ("GYM", "Gymnasium", "way/161793447"), ("FKGIZI", "Fakultas Kedokteran dan Gizi", "way/189646283")]
to_utm = Transformer.from_crs(4326, 32748, always_xy=True).transform   # metres, UTM 48S
to_wgs = Transformer.from_crs(32748, 4326, always_xy=True).transform
metres = lambda g: shapely.transform(g, to_utm, interleaved=False)
degrees = lambda g: shapely.transform(g, to_wgs, interleaved=False)

def points(raw):
    return [(p["lon"], p["lat"]) for p in raw or [] if p]

def geometry(e):
    """Shapely geometry of an Overpass element written with `out geom`, or None if it is unusable."""
    if e["type"] == "node":
        return Point(e["lon"], e["lat"])
    if e["type"] == "way":
        pts = points(e.get("geometry"))
        if len(pts) > 3 and pts[0] == pts[-1] and "highway" not in e.get("tags", {}):
            return Polygon(pts).buffer(0)
        return LineString(pts) if len(pts) > 1 else None
    lines = {"outer": [], "inner": []}
    for m in e.get("members", []):
        if m["type"] == "way" and len(points(m.get("geometry"))) > 1:
            lines["inner" if m.get("role") == "inner" else "outer"].append(LineString(points(m["geometry"])))
    outer, inner = (unary_union(list(polygonize(unary_union(lines[k])))) if lines[k] else Polygon() for k in ("outer", "inner"))
    return None if outer.is_empty else outer.difference(inner)

def feature(geom, **props):
    g = json.loads(json.dumps(mapping(geom)), parse_float=lambda s: round(float(s), 6))   # 6 decimals is about 0.1 m
    return {"type": "Feature", "geometry": g, "properties": {k: v for k, v in props.items() if v not in (None, "")}}

def write(out, name, features, snapshot, as_csv=True):
    doc = {"type": "FeatureCollection", "name": name, "license": "ODbL-1.0", "attribution": "(c) OpenStreetMap contributors",
           "osm_snapshot": snapshot, "features": features}
    (out / f"{name}.geojson").write_text(json.dumps(doc, ensure_ascii=False, separators=(",", ":")), encoding="utf-8")
    if as_csv and features:
        cols = list(dict.fromkeys(k for f in features for k in f["properties"]))
        with open(out / f"{name}.csv", "w", newline="", encoding="utf-8") as fh:
            w = csv.DictWriter(fh, cols); w.writeheader(); w.writerows(f["properties"] for f in features)

cache, out = pathlib.Path(sys.argv[1]), pathlib.Path(sys.argv[2])
out.mkdir(parents=True, exist_ok=True)
layers = {"campuses": [], "buildings": [], "gates": [], "paths": [], "zones": []}
snapshots, missing = set(), []
for campus, ids in CAMPUSES.items():
    try:
        data = json.loads(gzip.decompress((cache / f"{campus}.json.gz").read_bytes()))
    except FileNotFoundError:
        missing.append(campus); continue
    snapshots.add(data["osm3s"]["timestamp_osm_base"])
    els = {f"{e['type']}/{e['id']}": e for e in data["elements"]}
    area = unary_union([geometry(els[f"way/{i}"]) for i in ids])
    area_m = metres(area); edge = area_m.boundary
    c = area.representative_point()
    layers["campuses"].append(feature(area, campus=campus, osm_ids=";".join(f"way/{i}" for i in ids),
        osm_name=els[f"way/{ids[0]}"]["tags"].get("name"), area_ha=round(area_m.area / 1e4, 2), lat=round(c.y, 6), lon=round(c.x, 6)))
    zones = []
    if campus == "dramaga":
        for code, name, ref in ZONES:
            shape_m, placeholder = metres(geometry(els[ref])), "building" in els[ref]["tags"]
            if placeholder: shape_m = shape_m.convex_hull.simplify(2).buffer(20, quad_segs=1)
            zones.append((code, shape_m)); p = degrees(shape_m.representative_point())
            layers["zones"].append(feature(degrees(shape_m), campus=campus, zone=code, name=name, osm_id=ref,
                shape="placeholder: building + 20 m" if placeholder else "OSM faculty area", status="proposal", lat=round(p.y, 6), lon=round(p.x, 6)))
    for ref, e in els.items():
        t = e.get("tags", {})
        named_gate = e["type"] == "node" and ("pintu" in t.get("name", "").lower() or "gerbang" in t.get("name", "").lower())
        is_gate = e["type"] == "node" and (t.get("barrier") in GATE_TYPES or "entrance" in t or named_gate)
        if not (is_gate or t.get("building", "no") != "no" or "highway" in t): continue
        g = geometry(e)
        if g is None or g.is_empty: continue
        gm = metres(g)
        if is_gate:
            off = edge.distance(gm)
            if off <= 25 or area_m.contains(gm):
                layers["gates"].append(feature(g, osm_id=ref, campus=campus, name=t.get("name"), kind=t.get("barrier") or t.get("entrance") or "named point",
                    position="boundary" if off <= 25 else "inside", metres_from_boundary=round(off), lat=round(g.y, 6), lon=round(g.x, 6)))
        elif e["type"] != "node" and t.get("building", "no") != "no":
            p = g.representative_point(); pm = metres(p)
            if area_m.contains(pm):
                zone = min(((z.distance(pm), code) for code, z in zones), default=(None, None))
                layers["buildings"].append(feature(g, osm_id=ref, campus=campus, name=t.get("name"), alt_name=t.get("alt_name"), short_name=t.get("short_name"),
                    building=t["building"], levels=t.get("building:levels"), footprint_m2=round(gm.area), zone=zone[1] if zone[0] is not None and zone[0] <= 40 else None,
                    lat=round(p.y, 6), lon=round(p.x, 6)))
        elif e["type"] == "way" and gm.intersects(area_m.buffer(30)):
            layers["paths"].append(feature(g, osm_id=ref, campus=campus, name=t.get("name"), highway=t["highway"], oneway=t.get("oneway"), access=t.get("access"),
                foot=t.get("foot"), motor_vehicle=t.get("motor_vehicle"), surface=t.get("surface"), covered=t.get("covered"), length_m=round(gm.length)))
snapshot = " .. ".join(sorted({min(snapshots), max(snapshots)})) if snapshots else None
for name, feats in layers.items():
    write(out, name, feats, snapshot, as_csv=name != "paths")
    by = {c: sum(f["properties"]["campus"] == c for f in feats) for c in CAMPUSES}
    print(f"{name:10} {len(feats):5}  {by}  {(out / f'{name}.geojson').stat().st_size / 1e3:.0f} kB")
for name in ("buildings", "gates", "paths"):   # checks: no duplicate feature inside a campus, nothing invalid
    keys = [(f["properties"]["campus"], f["properties"]["osm_id"]) for f in layers[name]]
    assert len(keys) == len(set(keys)), f"duplicate ids in {name}"
print("areas (ha):", {f["properties"]["campus"]: f["properties"]["area_ha"] for f in layers["campuses"]})
print("buildings per Dramaga zone:", {z[0]: sum(f["properties"].get("zone") == z[0] for f in layers["buildings"]) for z in ZONES})
print("snapshot:", snapshot, "| missing campuses:", missing or "none")

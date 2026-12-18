"""Draw preview maps of the seed data, to check it by eye.

usage: uv run --with matplotlib --with shapely data/tools/preview_maps.py data docs/research/maps
"""
import collections, json, math, pathlib, sys
import matplotlib
matplotlib.use("Agg")
import matplotlib.pyplot as plt
from matplotlib import patheffects
from matplotlib.lines import Line2D
from matplotlib.patches import Patch
from shapely.geometry import shape
from draft_travel_times import GATES, distances, load_network, nearest

INK, MUTED, LAND, BUILDING, ROAD, BLUE, ORANGE = "#191919", "#666666", "#f5f5f3", "#c4c4c0", "#d6d6d2", "#257de0", "#f47230"
NAMES = {"dramaga": "Dramaga", "baranangsiang": "Baranangsiang", "gunung-gede": "Gunung Gede", "cilibende": "Cilibende",
         "taman-kencana": "Taman Kencana", "sukabumi": "Sukabumi"}
CREDIT = "© OpenStreetMap contributors (ODbL), downloaded 2026-12-18"
HALO = [patheffects.withStroke(linewidth=3, foreground="white")]
plt.rcParams.update({"font.family": ["Segoe UI", "DejaVu Sans"], "text.color": INK, "font.size": 10})


def layer(data, name):
    return json.loads((data / f"seed/osm/{name}.geojson").read_text(encoding="utf-8"))["features"]


def fill(ax, geometry, **style):
    for part in getattr(geometry, "geoms", [geometry]):
        ax.fill(*part.exterior.xy, **style)


def frame(ax, box, bar_m):
    """Fix the visible area, keep true proportions and add a scale bar."""
    west, south, east, north = box
    ax.set(xlim=(west, east), ylim=(south, north), xticks=[], yticks=[], aspect=1 / math.cos(math.radians(south)))
    ax.spines[:].set_visible(False)
    length = bar_m / (111_195 * math.cos(math.radians(south)))
    x, y = west + (east - west) * 0.03, south + (north - south) * 0.03
    ax.plot([x, x + length], [y, y], color=INK, lw=2, solid_capstyle="butt")
    ax.text(x + length / 2, y + (north - south) * 0.012, f"{bar_m} m", ha="center", va="bottom", fontsize=9, path_effects=HALO)


def grow(bounds, share):
    west, south, east, north = bounds
    dx, dy = (east - west) * share, (north - south) * share
    return west - dx, south - dy, east + dx, north + dy


def gate_marks(ax, gates, size=52):
    ax.scatter([g["lon"] for g in gates], [g["lat"] for g in gates], marker="^", s=size, color=ORANGE, edgecolor="white", linewidth=1, zorder=5)


def save(fig, path):
    fig.text(0.99, 0.008, CREDIT, ha="right", va="bottom", fontsize=8.5, color=MUTED)
    fig.savefig(path, dpi=150, facecolor="white")
    plt.close(fig)
    print(path.name, f"{path.stat().st_size / 1e3:.0f} kB")


def outlines(data, out):
    """One panel per campus: outline, buildings and gates, each at its own scale."""
    campuses = {f["properties"]["campus"]: f for f in layer(data, "campuses")}
    buildings, gates = layer(data, "buildings"), [g["properties"] for g in layer(data, "gates")]
    fig, axes = plt.subplots(2, 3, figsize=(12, 8.6))
    for ax, (key, name) in zip(axes.flat, NAMES.items()):
        area = shape(campuses[key]["geometry"])
        fill(ax, area, facecolor=LAND, edgecolor=INK, lw=1.2)
        for b in buildings:
            if b["properties"]["campus"] == key:
                fill(ax, shape(b["geometry"]), facecolor=BUILDING, lw=0)
        gate_marks(ax, [g for g in gates if g["campus"] == key and g["position"] == "boundary"], 40)
        frame(ax, grow(area.bounds, 0.08), 500 if key == "dramaga" else 100)
        ax.set_title(f"{name}, {campuses[key]['properties']['area_ha']:.1f} ha", fontsize=12, loc="left", weight="bold")
    fig.legend(handles=[Patch(facecolor=LAND, edgecolor=INK, label="Campus outline"), Patch(facecolor=BUILDING, label="Building"),
                        Line2D([], [], marker="^", color=ORANGE, ls="", ms=8, label="Gate on the boundary")], loc="lower left", ncols=3, frameon=False, bbox_to_anchor=(0.01, -0.005))
    fig.subplots_adjust(left=0.01, right=0.99, top=0.95, bottom=0.06, wspace=0.05, hspace=0.12)
    save(fig, out / "campus-outlines.png")


def zones(data, out):
    """The proposed walking zones in Dramaga."""
    items = layer(data, "zones")
    shapes = [shape(f["geometry"]) for f in items]
    box = grow((min(s.bounds[0] for s in shapes), min(s.bounds[1] for s in shapes), max(s.bounds[2] for s in shapes), max(s.bounds[3] for s in shapes)), 0.07)
    tall = (box[3] - box[1]) / ((box[2] - box[0]) * math.cos(math.radians(box[1])))
    fig, ax = plt.subplots(figsize=(12, 12 * tall + 0.35))
    for f in layer(data, "campuses"):
        if f["properties"]["campus"] == "dramaga":
            fill(ax, shape(f["geometry"]), facecolor=LAND, edgecolor=INK, lw=1.2)
    for p in layer(data, "paths"):
        if p["properties"]["campus"] == "dramaga":
            ax.plot(*shape(p["geometry"]).xy, color=ROAD, lw=0.9, zorder=1)
    for b in layer(data, "buildings"):
        if b["properties"]["campus"] == "dramaga":
            fill(ax, shape(b["geometry"]), facecolor=BUILDING, lw=0, zorder=2)
    for f, s in zip(items, shapes):
        placeholder = f["properties"]["shape"].startswith("placeholder")
        fill(ax, s, facecolor=BLUE, alpha=0.18, lw=0, zorder=3)
        for part in getattr(s, "geoms", [s]):
            ax.plot(*part.exterior.xy, color=BLUE, lw=1.6, ls="--" if placeholder else "-", zorder=3)
        ax.text(f["properties"]["lon"], f["properties"]["lat"], f["properties"]["zone"], ha="center", va="center", fontsize=10, weight="bold", path_effects=HALO, zorder=6)
    frame(ax, box, 200)
    ax.legend(handles=[Patch(facecolor="#d5e5f8", edgecolor=BLUE, label="Zone from an area in OpenStreetMap"), Patch(facecolor="#d5e5f8", edgecolor=BLUE, ls="--", label="Placeholder: one building plus 20 m"),
                       Patch(facecolor=BUILDING, label="Building")], loc="upper left", frameon=True, facecolor="white", edgecolor="none", framealpha=0.9)
    fig.subplots_adjust(left=0.01, right=0.99, top=0.99, bottom=0.035)
    save(fig, out / "dramaga-zones.png")


def example_route(data, out):
    """City campuses, with the road route of the Cilibende - Baranangsiang example in both directions."""
    pos, _, drive = load_network([data / f"cache/osm/{n}.json.gz" for n in (*GATES, "main-roads")])
    back = collections.defaultdict(dict)
    for a in drive:
        for b, d in drive[a].items():
            back[b][a] = d
    hub = nearest(pos, drive)(GATES["baranangsiang"])[0]
    snap = nearest(pos, distances(drive, hub).keys() & distances(back, hub).keys())
    ends = {c: snap(GATES[c])[0] for c in ("cilibende", "baranangsiang")}
    box = (106.7978, -6.6046, 106.8122, -6.5843)
    fig, ax = plt.subplots(figsize=(8.2, 11.4))
    for a in drive:
        for b in drive[a]:
            if all(box[0] - .002 < pos[n][1] < box[2] + .002 and box[1] - .002 < pos[n][0] < box[3] + .002 for n in (a, b)):
                ax.plot([pos[a][1], pos[b][1]], [pos[a][0], pos[b][0]], color=ROAD, lw=1.1, zorder=1, solid_capstyle="round")
    for f in layer(data, "campuses"):
        key = f["properties"]["campus"]
        if key not in ("dramaga", "sukabumi"):
            fill(ax, shape(f["geometry"]), facecolor=LAND, edgecolor=INK, lw=1.2, zorder=2)
            c, down = shape(f["geometry"]).centroid, 0.0011 if key == "baranangsiang" else 0   # keep the label off the route
            ax.text(c.x, c.y - down, NAMES[key].replace("Taman ", "Taman\n"), ha="center", va="center", fontsize=12, weight="bold", path_effects=HALO, zorder=6)
    for start, goal, color, style, width in (("cilibende", "baranangsiang", BLUE, "-", 3), ("baranangsiang", "cilibende", ORANGE, (0, (3, 1.6)), 2.4)):
        left, path = distances(back, ends[goal]), [ends[start]]
        while path[-1] != ends[goal]:
            here = path[-1]
            path.append(min(drive[here], key=lambda n: drive[here][n] + left.get(n, math.inf)))
        km = left[ends[start]] / 1000
        ax.plot([pos[n][1] for n in path], [pos[n][0] for n in path], color=color, lw=width, ls=style, zorder=4, label=f"{NAMES[start]} to {NAMES[goal]}, {km:.1f} km by road")
        print(start, "->", goal, f"{km:.2f} km, {len(path)} points")
    for c, n in ends.items():
        ax.scatter(pos[n][1], pos[n][0], s=70, color=INK, edgecolor="white", linewidth=1.5, zorder=5)
    frame(ax, box, 200)
    ax.legend(loc="lower right", frameon=True, facecolor="white", edgecolor="none", framealpha=0.95, fontsize=10.5)
    fig.subplots_adjust(left=0.01, right=0.99, top=0.99, bottom=0.03)
    save(fig, out / "example-route.png")


if __name__ == "__main__":
    data, out = pathlib.Path(sys.argv[1]), pathlib.Path(sys.argv[2])
    out.mkdir(parents=True, exist_ok=True)
    outlines(data, out)
    zones(data, out)
    example_route(data, out)

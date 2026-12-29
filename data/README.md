# Data

## Files

| File | What it is | License |
|---|---|---|
| `seed/campuses.csv` | Facts about the six campuses from IPB sources, with confidence levels | Coordinates, map areas and gate names: ODbL 1.0, © OpenStreetMap contributors. The rest: this project |
| `seed/osm/` | Campus outlines, buildings, gates, paths and proposed Dramaga zones | ODbL 1.0, © OpenStreetMap contributors |
| `seed/osm/roads.osm.gz` | The streets and paths around Bogor from 2026-12-24, for calculating routes. With our own corridors and doors between Dramaga's buildings, which are a guess ([why](../docs/decisions/0005-osrm-campus-profiles.md)). They have the tag `lintas` | ODbL 1.0, © OpenStreetMap contributors |
| `seed/building_names.csv` | Names for 122 buildings that OpenStreetMap has no name for. 120 are **invented**; Gedung CA and CB at Cilibende were named by the project owner. Lintas uses them only while OpenStreetMap has no name, and never over a name changed in Lintas | This project |
| `seed/rooms_synthetic.csv` | 60 **invented** rooms for development | This project |
| `seed/schedule_synthetic.csv` | An **invented** schedule with 306 classes for 36 classes of students and 60 lecturers, in the columns of the template. The programmes, courses and lecturers don't exist | This project |
| `seed/schedule_problems.csv` | The 50 problems that were put into that schedule, with their minutes. "first" and "second" are lines of its file. A test checks that Lintas finds exactly these | This project |
| `seed/schedule_lecturer_times.csv`, `seed/schedule_room_blocks.csv` | When some of those lecturers can't come, and when some of the rooms are closed | This project |
| `seed/terms.csv`, `seed/holidays.csv` | The semester from IPB's academic calendar, with the days on which classes don't meet | Dates: IPB. The rest: this project |
| `seed/pickup_points.csv` | Where a driver can stop at each campus, for calculating routes | Coordinates: ODbL 1.0, © OpenStreetMap contributors. The rest: this project |
| `seed/osm/travel_points.csv` | The building where the routes from and to each zone start and end | ODbL 1.0, © OpenStreetMap contributors |
| `seed/osm/travel_routes.csv` | The routes between all zones around Bogor, one line per step, with metres, seconds for rides, and the line on the map as an [encoded polyline](https://developers.google.com/maps/documentation/utilities/polylinealgorithm) | ODbL 1.0, calculated from OpenStreetMap |
| `templates/` | Templates for rooms and for a schedule, in Indonesian | This project |
| `cache/osm/` | Raw OpenStreetMap downloads from 2026-12-18, streets and paths from 2026-12-24 | ODbL 1.0, © OpenStreetMap contributors |

Don't add real names, student numbers or real schedules to this folder.

## Rebuild

Run these from the project folder. They need [uv](https://docs.astral.sh/uv/).

```bash
# Download from OpenStreetMap. Skips areas that are already cached.
uv run data/tools/fetch_osm.py data/cache/osm

# Build the campus, building, gate, path and zone files.
uv run --with shapely --with pyproj data/tools/build_seed.py data/cache/osm data/seed/osm

# Add our own corridors and doors to the streets and paths, for calculating routes.
uv run --with shapely --with pyproj --with defusedxml data/tools/build_roads.py data/cache/osm data/seed/osm

# Test that tool and the one that makes the invented schedule.
uv run --with pytest --with shapely --with pyproj --with defusedxml pytest data/tools

# Calculate the routes between all zones, and write them to seed/osm. Needs Docker and the database.
php artisan lintas:travel-times --export

# Draw the preview maps in docs/research/maps.
uv run --with matplotlib --with shapely data/tools/preview_maps.py data docs/research/maps

# Create the room template and the synthetic rooms.
uv run --with openpyxl data/tools/make_rooms.py data/seed/osm/buildings.csv data/templates data/seed

# Create the template for a schedule.
uv run --with openpyxl data/tools/make_schedule_template.py data/templates

# Create the invented schedule and the list of its problems. Needs the rooms, the routes, and the two files with times.
uv run data/tools/make_schedule.py data/seed data/templates/template-jadwal.csv

# Name the buildings that have no name, after the rooms, which give some of them their letter.
uv run data/tools/make_building_names.py data/seed/osm/buildings.csv data/seed/rooms_synthetic.csv data/seed/building_names.csv
```

To refresh an area, delete its file in `cache/osm` and run the first command again.

# Setup check

Checked on this computer on 2026-12-18. Nothing was installed or changed.

| Tool | Found | Status |
|---|---|---|
| PHP | 8.5.13 from Laragon, with the PostgreSQL extensions | Ready |
| Composer, Laravel installer | 2.10.3, 5.13.0 | Ready |
| Node.js, npm | 26.14.0, 11.21.3 | Ready |
| Python | 3.10.6 by default. 3.13.1 and 3.14.6 through uv 0.11.23 | Ready. FastAPI needs 3.11 or newer, so the solver uses uv |
| PostgreSQL with PostGIS | 16.4 on port 5432 and 18.4 on port 5434, **both without PostGIS** | Use Docker instead |
| Docker Desktop | 29.6.1 with Compose 5.2.0, **not running** | Start it |
| Git, GitHub CLI | 2.56.0, 2.105.0 | Ready. This folder isn't a repository yet |
| Memory | 15.7 GB, 2.6 GB free at the time | Tight. See step 1 |
| Disk | 28.6 GB free on C:, 82.2 GB on D: | Enough |

## Before Milestone 1

**1. Limit Docker's memory.** If Docker Desktop uses WSL 2, which is the default, create the file `%UserProfile%\.wslconfig` with:

```ini
[wsl2]
memory=4GB
```

Without it, WSL 2 may use up to half of your memory. Then run `wsl --shutdown`. This stops everything that runs in WSL, so save your work there first.

**2. Start Docker Desktop** and check it with `docker run --rm hello-world`.

That is all. The Docker Compose file from Milestone 1 brings its own PostGIS on port 5440, so your two existing PostgreSQL servers stay untouched.

## You don't need

- PostGIS for Windows, because Docker provides it
- Redis, because the queue uses the database
- A newer default Python, because uv manages it for this project only

QGIS 3.40 is already installed. You can open the files in `data/seed/osm` with it to look at the campus shapes.

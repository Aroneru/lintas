#!/bin/bash
# Prepares the networks for walking and riding, then answers questions about
# them. Runs in the container "osrm" of compose.yaml.
set -euo pipefail

# Where the profiles find OSRM's own functions.
export LUA_PATH='/opt/?.lua;;'

# When the data comes from. OSRM repeats it in every answer.
map_date=$(zcat /in/roads.osm.gz | grep -m 1 -o 'osm_base="[^"]*"' | cut -d '"' -f 2 || true)

prepare() {
  osrm-extract /in/roads.osm.gz --output "/tmp/$1" --profile "/osrm/$1.lua" --data_version "$map_date" \
    --location-dependent-data /in/campuses.geojson --threads 2 --verbosity WARNING
  osrm-contract "/tmp/$1" --threads 2 --verbosity WARNING
}

# At the same time. If one fails, the container stops, so nobody ever gets
# answers from half of the data.
prepare walk &
prepare ride &
wait -n
wait -n

osrm-routed /tmp/walk --port 5001 --max-table-size 1000 --verbosity WARNING &
osrm-routed /tmp/ride --port 5002 --max-table-size 1000 --verbosity WARNING &
wait -n

-- How people walk, for OSRM: https://project-osrm.org/docs/v26.11.0/profiles
--
-- OSRM's own rules for walking refuse every private road, and most roads in
-- Dramaga are private. Here they are open on a campus and closed elsewhere,
-- see docs/decisions/0005. "campus" is a property of the outlines that
-- start.sh gives to osrm-extract.

api_version = 4

local find_access_tag = require('lib/access').find_access_tag

-- In km/h, the same everywhere. Lintas counts minutes from the metres and its
-- own setting, so this only decides which way is the shortest.
local SPEED = 4

-- data/tools/build_roads.py has the same list.
local WAYS = {}
for _, way in ipairs({
  'trunk', 'trunk_link', 'primary', 'primary_link', 'secondary', 'secondary_link',
  'tertiary', 'tertiary_link', 'unclassified', 'residential', 'living_street',
  'service', 'road', 'track', 'pedestrian', 'footway', 'path', 'steps', 'cycleway',
  'corridor',
}) do
  WAYS[way] = true
end

local ACCESS = { 'foot', 'access' }

local function closed(place)
  local access = find_access_tag(place, ACCESS)
  return access == 'no' or (access == 'private' and not place:get_location_tag('campus'))
end

function setup()
  return {
    properties = {
      weight_name = 'duration',
      continue_straight_at_waypoint = false,
      use_turn_restrictions = false,
    },
  }
end

function process_node(profile, node, result)
  local barrier = node:get_value_by_key('barrier')
  result.barrier = barrier == 'wall' or barrier == 'fence' or closed(node)
end

-- One-way streets are only one-way for vehicles.
function process_way(profile, way, result)
  if WAYS[way:get_value_by_key('highway')] and not closed(way) then
    result.forward_mode = mode.walking
    result.backward_mode = mode.walking
    result.forward_speed = SPEED
    result.backward_speed = SPEED
  end
end

function process_turn(profile, turn)
end

return {
  setup = setup,
  process_node = process_node,
  process_way = process_way,
  process_turn = process_turn,
}

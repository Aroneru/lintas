-- How a motorcycle taxi rides, for OSRM: https://project-osrm.org/docs/v26.11.0/profiles
--
-- Slower than the law allows. IPB advises 45 minutes for the 15 km from Bogor
-- to Dramaga, which is 20 km/h with lights and traffic, see
-- docs/research/04-travel-times.md. The speeds on smaller streets are a guess.

api_version = 4

local find_access_tag = require('lib/access').find_access_tag

-- In km/h. Motorways are missing, because motorcycles may not use them.
local SPEEDS = {
  trunk = 20, trunk_link = 20, primary = 20, primary_link = 20,
  secondary = 20, secondary_link = 20, tertiary = 20, tertiary_link = 20,
  unclassified = 15, residential = 15,
  living_street = 10, service = 10, road = 10,
}

-- The most exact tag counts.
local ACCESS = { 'motorcycle', 'motor_vehicle', 'vehicle', 'access' }

-- Fine for someone who has to be there, but not to pass through.
local ONLY_TO_ARRIVE = { private = true, destination = true, customers = true, delivery = true, permit = true }

local BLOCKS = { wall = true, fence = true, bollard = true, block = true }

local function closed(place, access)
  return access == 'no' or (access == 'private' and not place:get_location_tag('campus'))
end

function setup()
  return {
    properties = {
      weight_name = 'routability',
      continue_straight_at_waypoint = true,
      use_turn_restrictions = true,
      left_hand_driving = true,
      u_turn_penalty = 20,
    },
    restrictions = { 'motorcycle', 'motor_vehicle', 'vehicle' },
  }
end

function process_node(profile, node, result)
  result.barrier = BLOCKS[node:get_value_by_key('barrier')] or closed(node, find_access_tag(node, ACCESS))
end

function process_way(profile, way, result)
  local speed = SPEEDS[way:get_value_by_key('highway')]
  local access = find_access_tag(way, ACCESS)

  if not speed or closed(way, access) then
    return
  end

  local oneway = way:get_value_by_key('oneway')
  local junction = way:get_value_by_key('junction')

  if not oneway and (junction == 'roundabout' or junction == 'circular') then
    oneway = 'yes'
  end

  if oneway ~= '-1' then
    result.forward_mode = mode.driving
    result.forward_speed = speed
    result.forward_rate = speed / 3.6
  end

  if oneway ~= 'yes' and oneway ~= 'true' and oneway ~= '1' then
    result.backward_mode = mode.driving
    result.backward_speed = speed
    result.backward_rate = speed / 3.6
  end

  if ONLY_TO_ARRIVE[access] then
    result.forward_restricted = true
    result.backward_restricted = true
  end
end

function process_turn(profile, turn)
  if turn.is_u_turn then
    turn.duration = profile.properties.u_turn_penalty
  end

  turn.weight = turn.duration

  -- From a public street onto one that is only to arrive.
  if turn.target_restricted and not turn.source_restricted then
    turn.weight = constants.max_turn_weight
  end
end

return {
  setup = setup,
  process_node = process_node,
  process_way = process_way,
  process_turn = process_turn,
}

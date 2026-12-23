import type { PathOptions } from 'leaflet';

export type Styles = Record<
    | 'campus'
    | 'zone'
    | 'estimate'
    | 'building'
    | 'rooms'
    | 'gate'
    | 'selected'
    | 'editing',
    PathOptions
>;

/**
 * A canvas can't use CSS, so this reads the colors of the current theme from
 * resources/css/map.css. Kinds of shapes also differ in line and dashes, so
 * nobody has to tell them apart by color.
 */
export function readStyles(element: Element): Styles {
    const css = getComputedStyle(element);
    const color = (name: string) =>
        css.getPropertyValue(`--map-${name}`).trim();

    const zone = {
        color: color('zone'),
        weight: 2,
        fillColor: color('zone'),
        fillOpacity: 0.08,
    };
    const selected = {
        color: color('selected'),
        weight: 3,
        fillColor: color('selected-fill'),
    };

    return {
        campus: { color: color('campus'), weight: 3, fill: false },
        zone: { ...zone, dashArray: '8 5' },
        estimate: { ...zone, dashArray: '1 6', weight: 3, lineCap: 'round' },
        building: {
            color: color('building'),
            weight: 1,
            fillColor: color('building-fill'),
            fillOpacity: 0.45,
        },
        rooms: {
            color: color('rooms'),
            weight: 1.5,
            fillColor: color('rooms-fill'),
            fillOpacity: 0.7,
        },
        gate: {
            color: color('gate'),
            weight: 2,
            fillColor: color('gate-fill'),
            fillOpacity: 1,
        },
        selected: { ...selected, fillOpacity: 0.75 },
        editing: { ...selected, fillOpacity: 0.35 },
    };
}

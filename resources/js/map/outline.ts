import type { Building, Shape, Zone } from '@/map/types';

const read = new WeakMap<Zone | Building, Shape>();

/**
 * The outline of a zone or building. It comes as text, which the browser
 * copies into its history much faster than thousands of numbers, and is read
 * when it is needed first.
 */
export function outlineOf(place: Zone | Building): Shape {
    let shape = read.get(place);

    if (!shape) {
        shape = JSON.parse(place.shape) as Shape;
        read.set(place, shape);
    }

    return shape;
}

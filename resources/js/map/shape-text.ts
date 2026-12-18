import type { Position } from 'geojson';
import { locale, t } from '@/lib/i18n';
import type { MessageKey } from '@/lib/i18n';
import type { Shape } from '@/map/types';

/** The same limit as in app/Gis/Rules/ValidShape.php. */
const MAX_POINTS = 2000;

class Problem extends Error {
    constructor(key: MessageKey, values?: Record<string, string>) {
        super(t(key, values));
    }
}

/**
 * Reads an outline that someone typed or pasted. The server checks it again.
 * This is here so people see what is wrong before they save.
 */
export function readShape(text: string): { shape: Shape } | { error: string } {
    try {
        const shape = simplify(toShape(parse(text)));
        checkPlace(points(shape));

        return { shape };
    } catch (problem) {
        if (problem instanceof Problem) {
            return { error: problem.message };
        }

        throw problem;
    }
}

/** One point per line, so it is easy to find and change one. */
export function writeShape(shape: Shape): string {
    return JSON.stringify(simplify(shape), null, 2).replace(
        /\[\s+(-?[\d.]+),\s+(-?[\d.]+)\s+\]/g,
        '[$1, $2]',
    );
}

/** One polygon is easier to read and to edit than a list with one polygon. */
export function simplify(shape: Shape): Shape {
    return shape.type === 'MultiPolygon' && shape.coordinates.length === 1
        ? { type: 'Polygon', coordinates: shape.coordinates[0] }
        : shape;
}

export function points(shape: Shape): Position[] {
    return shape.type === 'Polygon'
        ? shape.coordinates.flat()
        : shape.coordinates.flat(2);
}

function parse(text: string): unknown {
    try {
        return JSON.parse(text);
    } catch {
        throw new Problem('shapes.not_json');
    }
}

type Json = { [key: string]: unknown };

const isObject = (value: unknown): value is Json =>
    typeof value === 'object' && value !== null;

/** Other tools often copy a Feature, or a collection with one Feature. */
function toShape(value: unknown): Shape {
    if (!isObject(value)) {
        throw new Problem('shapes.incomplete');
    }

    switch (value.type) {
        case 'FeatureCollection': {
            const features = list(value.features);

            if (features.length > 1) {
                throw new Problem('shapes.one_place');
            }

            return toShape(features[0]);
        }
        case 'Feature':
            return toShape(value.geometry);
        case 'Polygon':
            return {
                type: 'Polygon',
                coordinates: list(value.coordinates).map(toRing),
            };
        case 'MultiPolygon':
            return {
                type: 'MultiPolygon',
                coordinates: list(value.coordinates).map((polygon) =>
                    list(polygon).map(toRing),
                ),
            };
        default:
            throw new Problem('shapes.incomplete');
    }
}

function list(value: unknown): unknown[] {
    if (!Array.isArray(value) || value.length === 0) {
        throw new Problem('shapes.incomplete');
    }

    return value;
}

/** Closes the ring if the last point isn't the first one again. */
function toRing(value: unknown): Position[] {
    const ring = list(value).map((point): Position => {
        const [longitude, latitude] = list(point);

        if (typeof longitude !== 'number' || typeof latitude !== 'number') {
            throw new Problem('shapes.incomplete');
        }

        return [longitude, latitude];
    });
    const [first] = ring;
    const last = ring[ring.length - 1];

    if (first[0] !== last[0] || first[1] !== last[1]) {
        ring.push(first);
    }

    if (ring.length < 4) {
        throw new Problem('shapes.incomplete');
    }

    return ring;
}

const inIndonesia = (longitude: number, latitude: number): boolean =>
    longitude >= 95 &&
    longitude <= 141.1 &&
    latitude >= -11.1 &&
    latitude <= 6.1;

function checkPlace(all: Position[]): void {
    if (all.length > MAX_POINTS) {
        throw new Problem('shapes.too_many_points', {
            count: all.length.toLocaleString(locale()),
            max: MAX_POINTS.toLocaleString(locale()),
        });
    }

    if (!all.every(([x, y]) => inIndonesia(x, y))) {
        throw new Problem(
            all.every(([x, y]) => inIndonesia(y, x))
                ? 'shapes.swapped'
                : 'shapes.outside_indonesia',
        );
    }
}

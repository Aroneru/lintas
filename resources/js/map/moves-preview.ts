import type { Point } from '@/map/arcs';
import { nearby, waysOf } from '@/map/move-ways';
import { lookOf, widthOf, worstLevel } from '@/schedules/moves';
import type { MoveLine, MovePlace } from '@/schedules/types';

/**
 * How long and how short a side of the drawing can be. Browsers count a picture
 * at the size it is shown only if it is at least that large itself.
 */
const LONGEST = 1600;
const SHORTEST = 800;

/** Free on every side, because lines are wide. */
const ROOM = 160;

/** On a phone this is about as large as the ring on the map. */
const RING = 64;

/**
 * The colors of the light theme, from app.css and map.css: a picture can't read
 * them there. The page turns the drawing around for the dark theme.
 */
const COLORS = {
    broken: '#b3261e',
    tight: '#a87400',
    unknown: '#4c5f62',
    around: '#ffffff',
    place: '#0b4636',
};

/**
 * A drawing of the lines on the map of moves, for until that map is ready. On a
 * slow phone its code and its background take seconds. This is part of the page
 * from the start, because the server can draw it too. Returns the address of a
 * picture.
 */
export function movesPreview(lines: MoveLine[]): string {
    const ways = waysOf(lines, project);
    const drawn = nearby(
        lines.map((line, index) => ({ line, way: ways[index] })),
    );
    const { width, height, spot } = frame(drawn.flatMap(({ way }) => way));

    const draw = (way: Point[], look: string): string => {
        const spots = way.map(spot);
        const [first] = spots;

        return spots.length === 1
            ? `<circle cx='${first.x}' cy='${first.y}' r='${RING}' ${look}/>`
            : `<path d='M${spots.map(({ x, y }) => `${x} ${y}`).join(' ')}' ${look}/>`;
    };

    // The worst line comes last, so it is on top.
    const lowestFirst = drawn.toReversed();
    const around = lowestFirst.map(({ line, way }) =>
        draw(way, stroke(COLORS.around, widthOf(line) + 5)),
    );
    const themselves = lowestFirst.map(({ line, way }) => {
        const level = worstLevel(line);
        const { dashes, cap } = lookOf(level, widthOf(line));

        return draw(
            way,
            `${stroke(COLORS[level], widthOf(line))} stroke-linecap='${cap}'` +
                (dashes ? ` stroke-dasharray='${dashes}'` : ''),
        );
    });
    // A line without a length is a dot, because its ends are round. So it has
    // the same size on every screen.
    const places = drawn
        .flatMap(({ line }) => line.between)
        .map(({ at }) => spot(project(at)))
        .map(({ x, y }) => `M${x} ${y}L${x} ${y}`);
    const dots = [stroke(COLORS.place, 13), stroke(COLORS.around, 7)].map(
        (look) => `<path d='${[...new Set(places)].join('')}' ${look}/>`,
    );

    const svg =
        `<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 ${width} ${height}' width='${width}' height='${height}' fill='none' stroke-linecap='round'>` +
        [...around, ...themselves, ...dots].join('') +
        '</svg>';

    // Only "#" needs escaping, as it would end the address.
    return `data:image/svg+xml,${svg.replaceAll('#', '%23')}`;
}

const stroke = (color: string, width: number): string =>
    `stroke='${color}' stroke-width='${width}' vector-effect='non-scaling-stroke'`;

/** Where a place is on the map (Web Mercator). The scale doesn't matter. */
function project([latitude, longitude]: MovePlace['at']): Point {
    const angle = (latitude * Math.PI) / 180;

    return {
        x: (longitude * Math.PI) / 180,
        y: -Math.log(Math.tan(Math.PI / 4 + angle / 2)),
    };
}

/** A frame around these points, and where each one is in it. */
function frame(points: Point[]) {
    const [across, down] = (['x', 'y'] as const).map((axis) => {
        const all = points.map((point) => point[axis]);
        const start = Math.min(...all);

        return { start, length: Math.max(...all) - start };
    });
    // One place alone has no size.
    const scale =
        (LONGEST - 2 * ROOM) / (Math.max(across.length, down.length) || 1);
    const [width, height] = [across, down].map(({ length }) =>
        Math.max(Math.round(length * scale) + 2 * ROOM, SHORTEST),
    );
    const place = (value: number, side: typeof across, size: number): number =>
        Math.round((value - side.start - side.length / 2) * scale + size / 2);

    return {
        width,
        height,
        spot: ({ x, y }: Point): Point => ({
            x: place(x, across, width),
            y: place(y, down, height),
        }),
    };
}

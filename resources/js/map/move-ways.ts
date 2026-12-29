import { arc, bends } from '@/map/arcs';
import type { Line, Point } from '@/map/arcs';
import type { MoveLine, MovePlace } from '@/schedules/types';

/** Two rooms in the same zone: there is no line, only a ring around it. */
export const isRing = ({ between: [one, other] }: MoveLine): boolean =>
    one.name === other.name;

/**
 * Where each line goes on a flat map: along a curve, or it is one point for a
 * ring. Give it all lines, because they avoid each other.
 */
export function waysOf(
    lines: MoveLine[],
    project: (at: MovePlace['at']) => Point,
): Point[][] {
    const ends = lines.map(({ between: [from, to] }): Line => [
        project(from.at),
        project(to.at),
    ]);

    return bends(ends).map((bend, index) =>
        isRing(lines[index]) ? [ends[index][0]] : arc(ends[index], bend),
    );
}

/** What people see first: everything, except what is far from Bogor. */
export function nearby<T extends { line: MoveLine }>(drawn: T[]): T[] {
    const near = drawn.filter(({ line }) => !line.far);

    return near.length > 0 ? near : drawn;
}

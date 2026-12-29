import type { Point } from '@/map/arcs';

/** Something to read on the map. */
export type Label = {
    width: number;
    height: number;
    /** Where its middle could be, the best one first. */
    spots: Point[];
};

/** Something with its middle here. */
export type Box = Point & { width: number; height: number };

/** Closer together than this, two names read as one. */
const GAP = 3;

/**
 * Finds a spot for each label where it covers none of the ones before it, and
 * nothing that is there already. Without such a spot it's null: far away there
 * isn't room for everything, and people can zoom in.
 */
export function arrange(
    labels: Label[],
    already: Box[] = [],
): (Point | null)[] {
    const taken = [...already];

    return labels.map(({ width, height, spots }) => {
        const free = spots.find((spot) =>
            taken.every(
                (box) =>
                    Math.abs(box.x - spot.x) >= (box.width + width) / 2 + GAP ||
                    Math.abs(box.y - spot.y) >= (box.height + height) / 2 + GAP,
            ),
        );

        if (free === undefined) {
            return null;
        }

        taken.push({ ...free, width, height });

        return free;
    });
}
